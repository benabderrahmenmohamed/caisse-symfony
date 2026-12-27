<?php

namespace App\Tests;

use Lexik\Bundle\JWTAuthenticationBundle\Encoder\JWTEncoderInterface;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

class SecurityTest extends ApiTestCase
{
    // ---------- Login ----------

    public function testLoginAndUseToken(): void
    {
        $this->createUser('sami', 'ROLE_CASHIER');

        $answer = $this->send('Log in', 'POST', '/api/login', '{"username":"sami","password":"secret123"}');
        $this->assertResponseStatusCodeSame(200);
        $this->assertSame(['token'], array_keys($answer));

        $this->token = $answer['token'];
        $this->send('Read the products with the token', 'GET', '/api/products');
        $this->assertResponseStatusCodeSame(200);
    }

    public function testRefuseWrongLogin(): void
    {
        $this->createUser('sami', 'ROLE_CASHIER');

        $error = $this->send('Wrong password', 'POST', '/api/login', '{"username":"sami","password":"wrong"}');
        $this->assertResponseStatusCodeSame(401);

        // The same message: we do not say if the username exists
        $otherError = $this->send('Wrong username', 'POST', '/api/login', '{"username":"nobody","password":"secret123"}');
        $this->assertResponseStatusCodeSame(401);
        $this->assertSame($error, $otherError);

        $this->send('Without a password', 'POST', '/api/login', '{"username":"sami"}');
        $this->assertResponseStatusCodeSame(400);
    }

    // ---------- 401: not logged in ----------

    public function testRefuseWithoutToken(): void
    {
        $urls = ['categories', 'products', 'tables', 'orders', 'users', 'cash-sessions', 'payments'];

        foreach ($urls as $url) {
            $this->send('Read without a token', 'GET', '/api/'.$url);
            $this->assertResponseStatusCodeSame(401);

            $this->send('Create without a token', 'POST', '/api/'.$url, '{}');
            $this->assertResponseStatusCodeSame(401);
        }
    }

    public function testRefuseWrongToken(): void
    {
        $user = $this->createUser('sami', 'ROLE_CASHIER');
        $encoder = static::getContainer()->get(JWTEncoderInterface::class);

        $this->token = 'abc';
        $this->send('A token that is not a token', 'GET', '/api/products');
        $this->assertResponseStatusCodeSame(401);

        // We keep the signature of sami, but we change the content
        $this->loginAs($user);
        [$header, , $signature] = explode('.', $this->token);
        $this->token = $header.'.'.base64_encode('{"username":"admin","exp":9999999999}').'.'.$signature;
        $this->send('A token with a changed content', 'GET', '/api/products');
        $this->assertResponseStatusCodeSame(401);

        $this->token = $encoder->encode(['username' => 'sami', 'exp' => time() - 60]);
        $this->send('A token that is too old', 'GET', '/api/products');
        $this->assertResponseStatusCodeSame(401);

        $this->token = $encoder->encode(['username' => 'nobody']);
        $this->send('A token of a user who does not exist', 'GET', '/api/products');
        $this->assertResponseStatusCodeSame(401);
    }

    // ---------- 403: logged in, but not allowed ----------

    public function testAdminRights(): void
    {
        $this->loginAs($this->createUser('admin', 'ROLE_ADMIN'));

        $this->checkCreate(
            allowed: ['categories', 'products', 'tables', 'users'],
            denied: ['orders', 'payments', 'cash-sessions'],
        );
    }

    public function testWaiterRights(): void
    {
        $this->loginAs($this->createUser('sami', 'ROLE_WAITER'));

        $this->checkCreate(
            allowed: ['orders', 'payments', 'cash-sessions'],
            denied: ['categories', 'products', 'tables', 'users'],
        );
    }

    public function testCashierRights(): void
    {
        $this->loginAs($this->createUser('leila', 'ROLE_CASHIER'));

        $this->checkCreate(
            allowed: ['payments', 'cash-sessions'],
            denied: ['categories', 'products', 'tables', 'users', 'orders'],
        );
    }

    public function testOnlyAdminCanChangeOrDelete(): void
    {
        $this->loginAs($this->createUser('sami', 'ROLE_WAITER'));

        foreach (['categories', 'products', 'tables', 'users'] as $url) {
            $this->send('A waiter changes', 'PUT', '/api/'.$url.'/1', '{}');
            $this->assertResponseStatusCodeSame(403);

            $this->send('A waiter deletes', 'DELETE', '/api/'.$url.'/1');
            $this->assertResponseStatusCodeSame(403);
        }
    }

    public function testEveryUserCanReadExceptUsers(): void
    {
        $users = [
            $this->createUser('admin', 'ROLE_ADMIN'),
            $this->createUser('sami', 'ROLE_WAITER'),
            $this->createUser('leila', 'ROLE_CASHIER'),
        ];

        foreach ($users as $user) {
            $this->loginAs($user);

            foreach (['categories', 'products', 'tables', 'orders', 'cash-sessions', 'payments'] as $url) {
                $this->send($user->getUsername().' reads', 'GET', '/api/'.$url);
                $this->assertResponseStatusCodeSame(200);
            }

            $this->send($user->getUsername().' reads the users', 'GET', '/api/users');
            $this->assertResponseStatusCodeSame($user->getUsername() === 'admin' ? 200 : 403);
        }
    }

    // ---------- The first admin ----------

    public function testCreateAdminCommand(): void
    {
        $this->assertSame(Command::SUCCESS, $this->runCreateAdmin('boss', 'secret123'));

        $answer = $this->send('The new admin logs in', 'POST', '/api/login', '{"username":"boss","password":"secret123"}');
        $this->assertResponseStatusCodeSame(200);

        $this->token = $answer['token'];
        $this->assertSame(['ROLE_ADMIN'], $this->send('The new admin reads the users', 'GET', '/api/users')[0]['roles']);
    }

    public function testCreateAdminCommandRefusesShortPassword(): void
    {
        $this->assertSame(Command::FAILURE, $this->runCreateAdmin('boss', 'short'));

        $this->send('This admin does not exist', 'POST', '/api/login', '{"username":"boss","password":"short"}');
        $this->assertResponseStatusCodeSame(401);
    }

    /**
     * We send empty data: 400 means that the security said yes, and then the service refused the data.
     */
    private function checkCreate(array $allowed, array $denied): void
    {
        foreach ($allowed as $url) {
            $this->send('Allowed', 'POST', '/api/'.$url, '{}');
            $this->assertResponseStatusCodeSame(400);
        }

        foreach ($denied as $url) {
            $this->send('Denied', 'POST', '/api/'.$url, '{}');
            $this->assertResponseStatusCodeSame(403);
        }
    }

    private function runCreateAdmin(string $username, string $password): int
    {
        $command = (new Application(static::$kernel))->find('app:create-admin');
        $tester = new CommandTester($command);
        $tester->setInputs([$password]);

        return $tester->execute(['username' => $username, 'email' => $username.'@cafe.tn']);
    }
}
