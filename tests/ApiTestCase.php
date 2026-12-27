<?php

namespace App\Tests;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Lexik\Bundle\JWTAuthenticationBundle\Services\JWTTokenManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * The parent of all our tests: the methods that every test needs.
 */
abstract class ApiTestCase extends WebTestCase
{
    protected KernelBrowser $client;

    // null = not logged in
    protected ?string $token = null;

    // Runs before each test: we start with empty tables
    protected function setUp(): void
    {
        $this->client = static::createClient();

        $em = static::getContainer()->get(EntityManagerInterface::class);
        // First the tables that have the foreign keys
        $em->createQuery('DELETE FROM App\Entity\Payment p')->execute();
        $em->createQuery('DELETE FROM App\Entity\OrderItem i')->execute();
        $em->createQuery('DELETE FROM App\Entity\Order o')->execute();
        $em->createQuery('DELETE FROM App\Entity\Product p')->execute();
        $em->createQuery('DELETE FROM App\Entity\Category c')->execute();
        $em->createQuery('DELETE FROM App\Entity\CafeTable t')->execute();
        $em->createQuery('DELETE FROM App\Entity\CashSession s')->execute();
        $em->createQuery('DELETE FROM App\Entity\User u')->execute();
    }

    // Puts a user in the database. The password is "secret123".
    protected function createUser(string $username, string $role): User
    {
        $user = new User();
        $user->setUsername($username);
        $user->setEmail($username.'@cafe.tn');
        $user->setPassword(password_hash('secret123', PASSWORD_DEFAULT));
        $user->setRoles([$role]);
        $this->save($user);

        return $user;
    }

    // Creates a real token for this user. The login itself is tested in SecurityTest.
    protected function loginAs(User $user): void
    {
        $this->token = static::getContainer()->get(JWTTokenManagerInterface::class)->create($user);
    }

    protected function save(object $entity): void
    {
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->persist($entity);
        $em->flush();
    }

    // Sends a request, prints everything, and returns the JSON as an array
    protected function send(string $action, string $method, string $url, string $body = ''): ?array
    {
        $headers = ['CONTENT_TYPE' => 'application/json'];

        if ($this->token !== null) {
            $headers['HTTP_AUTHORIZATION'] = 'Bearer '.$this->token;
        }

        $this->client->request($method, $url, [], [], $headers, $body);
        $response = $this->client->getResponse();

        echo "\n\nACTION  : ".$action;
        echo "\nREQUEST : ".$method.' '.$url.' '.$body;
        echo "\nCODE    : ".$response->getStatusCode();
        echo "\nJSON    : ".$response->getContent();

        return json_decode($response->getContent(), true);
    }
}
