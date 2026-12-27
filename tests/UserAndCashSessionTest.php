<?php

namespace App\Tests;

use App\Entity\CashSession;
use App\Entity\User;
use App\Repository\UserRepository;

class UserAndCashSessionTest extends ApiTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->loginAs($this->createUser('admin', 'ROLE_ADMIN'));
    }

    // ---------- User ----------

    public function testCreateUser(): void
    {
        $user = $this->send('Create a user', 'POST', '/api/users', '{"username":"sami","email":"sami@cafe.tn","password":"secret123","roles":["ROLE_CASHIER"]}');

        $this->assertResponseStatusCodeSame(201);
        // Exactly these fields: the password is not in the JSON
        $this->assertSame(['id', 'username', 'email', 'roles'], array_keys($user));
        $this->assertSame('sami', $user['username']);
        $this->assertSame(['ROLE_CASHIER'], $user['roles']);

        $saved = $this->send('Read it again', 'GET', '/api/users/'.$user['id']);
        $this->assertResponseStatusCodeSame(200);
        $this->assertSame($user, $saved);

        // The admin and sami
        $this->assertCount(2, $this->send('List the users', 'GET', '/api/users'));
    }

    public function testPasswordIsHashed(): void
    {
        $user = $this->send('Create a user', 'POST', '/api/users', '{"username":"sami","email":"sami@cafe.tn","password":"secret123","roles":["ROLE_CASHIER"]}');

        $hash = $this->findPassword($user['id']);
        $this->assertNotSame('secret123', $hash);
        $this->assertTrue(password_verify('secret123', $hash));
    }

    public function testUpdateUser(): void
    {
        $id = $this->createUser('sami', 'ROLE_CASHIER')->getId();
        $oldHash = $this->findPassword($id);

        $user = $this->send('Change the role, without the password', 'PUT', '/api/users/'.$id, '{"username":"sami","email":"sami@cafe.tn","roles":["ROLE_WAITER"]}');
        $this->assertResponseStatusCodeSame(200);
        $this->assertSame(['ROLE_WAITER'], $user['roles']);
        $this->assertSame($oldHash, $this->findPassword($id));

        $this->send('Change the password', 'PUT', '/api/users/'.$id, '{"username":"sami","email":"sami@cafe.tn","password":"newsecret","roles":["ROLE_WAITER"]}');
        $this->assertResponseStatusCodeSame(200);
        $this->assertTrue(password_verify('newsecret', $this->findPassword($id)));
    }

    public function testDeleteUser(): void
    {
        $id = $this->createUser('sami', 'ROLE_CASHIER')->getId();

        $this->send('Delete the user', 'DELETE', '/api/users/'.$id);
        $this->assertResponseStatusCodeSame(204);

        $error = $this->send('Read the deleted user', 'GET', '/api/users/'.$id);
        $this->assertResponseStatusCodeSame(404);
        $this->assertSame('User not found.', $error['message']);
    }

    public function testRefuseSameUsernameOrEmail(): void
    {
        $this->createUser('sami', 'ROLE_CASHIER');

        $error = $this->send('Create with the same username', 'POST', '/api/users', '{"username":"sami","email":"other@cafe.tn","password":"secret123","roles":["ROLE_WAITER"]}');
        $this->assertResponseStatusCodeSame(409);
        $this->assertSame('This username already exists.', $error['message']);

        $error = $this->send('Create with the same email', 'POST', '/api/users', '{"username":"other","email":"sami@cafe.tn","password":"secret123","roles":["ROLE_WAITER"]}');
        $this->assertResponseStatusCodeSame(409);
        $this->assertSame('This email already exists.', $error['message']);
    }

    public function testRefuseWrongUser(): void
    {
        $wrongUsers = [
            '{"email":"sami@cafe.tn","password":"secret123","roles":["ROLE_WAITER"]}',
            '{"username":"sami","email":"not an email","password":"secret123","roles":["ROLE_WAITER"]}',
            '{"username":"sami","email":"sami@cafe.tn","roles":["ROLE_WAITER"]}',
            '{"username":"sami","email":"sami@cafe.tn","password":"short","roles":["ROLE_WAITER"]}',
            '{"username":"sami","email":"sami@cafe.tn","password":"secret123"}',
            '{"username":"sami","email":"sami@cafe.tn","password":"secret123","roles":[]}',
            '{"username":"sami","email":"sami@cafe.tn","password":"secret123","roles":["ROLE_BOSS"]}',
            '{"username":',
        ];

        foreach ($wrongUsers as $body) {
            $this->send('Create a wrong user', 'POST', '/api/users', $body);
            $this->assertResponseStatusCodeSame(400);
        }

        // Only the admin
        $this->assertCount(1, $this->send('Check that nothing was saved', 'GET', '/api/users'));
    }

    public function testRefuseToDeleteUserWithCashSessions(): void
    {
        $user = $this->createUser('sami', 'ROLE_CASHIER');
        $this->createSession($user);

        $error = $this->send('Delete a user who has a cash session', 'DELETE', '/api/users/'.$user->getId());
        $this->assertResponseStatusCodeSame(409);
        $this->assertSame('This user has cash sessions, so it cannot be deleted.', $error['message']);

        $this->send('Check that the user is still there', 'GET', '/api/users/'.$user->getId());
        $this->assertResponseStatusCodeSame(200);
    }

    // ---------- CashSession ----------

    public function testOpenAndCloseSession(): void
    {
        $user = $this->createUser('sami', 'ROLE_CASHIER');
        $this->loginAs($user);

        $session = $this->send('Open the session', 'POST', '/api/cash-sessions', '{"openingAmount":"100"}');
        $this->assertResponseStatusCodeSame(201);
        $this->assertSame('100.000', $session['openingAmount']);
        $this->assertNull($session['closedAt']);
        $this->assertNull($session['countedAmount']);
        // The user is in the JSON, but without the email and the password
        $this->assertSame(['id' => $user->getId(), 'username' => 'sami'], $session['user']);

        $this->send('Close the session', 'PUT', '/api/cash-sessions/'.$session['id'].'/close', '{"countedAmount":"98.500"}');
        $this->assertResponseStatusCodeSame(200);

        $saved = $this->send('Read it again', 'GET', '/api/cash-sessions/'.$session['id']);
        $this->assertSame('98.500', $saved['countedAmount']);
        $this->assertNotNull($saved['closedAt']);
        $this->assertSame($session['openedAt'], $saved['openedAt']);
    }

    public function testUserNeverComesFromRequest(): void
    {
        $leila = $this->createUser('leila', 'ROLE_CASHIER');
        $this->loginAs($this->createUser('sami', 'ROLE_CASHIER'));

        $session = $this->send('Try to open a session for leila', 'POST', '/api/cash-sessions', '{"userId":'.$leila->getId().',"openingAmount":"100.000"}');

        $this->assertResponseStatusCodeSame(201);
        $this->assertSame('sami', $session['user']['username']);
    }

    public function testListSessions(): void
    {
        $this->createSession($this->createUser('sami', 'ROLE_CASHIER'));
        $this->createSession($this->createUser('leila', 'ROLE_CASHIER'));

        $sessions = $this->send('List the sessions', 'GET', '/api/cash-sessions');

        $this->assertResponseStatusCodeSame(200);
        $this->assertCount(2, $sessions);
    }

    public function testOnlyOneOpenSessionPerUser(): void
    {
        $sami = $this->createUser('sami', 'ROLE_CASHIER');
        $leila = $this->createUser('leila', 'ROLE_CASHIER');
        $session = $this->createSession($sami);
        $body = '{"openingAmount":"50.000"}';

        $this->loginAs($sami);
        $error = $this->send('Open a second session', 'POST', '/api/cash-sessions', $body);
        $this->assertResponseStatusCodeSame(409);
        $this->assertSame('This user already has an open cash session.', $error['message']);

        $this->loginAs($leila);
        $this->send('Another user can open one', 'POST', '/api/cash-sessions', $body);
        $this->assertResponseStatusCodeSame(201);

        $this->loginAs($sami);
        $this->send('Close the first session', 'PUT', '/api/cash-sessions/'.$session->getId().'/close', '{"countedAmount":"100.000"}');
        $this->assertResponseStatusCodeSame(200);

        $this->send('Now the user can open a new one', 'POST', '/api/cash-sessions', $body);
        $this->assertResponseStatusCodeSame(201);
    }

    public function testRefuseToCloseSessionOfAnotherUser(): void
    {
        $session = $this->createSession($this->createUser('sami', 'ROLE_CASHIER'));
        $this->loginAs($this->createUser('leila', 'ROLE_CASHIER'));

        $error = $this->send('Close the session of another user', 'PUT', '/api/cash-sessions/'.$session->getId().'/close', '{"countedAmount":"100.000"}');
        $this->assertResponseStatusCodeSame(403);
        $this->assertSame('This cash session belongs to another user.', $error['message']);

        $saved = $this->send('Check that it is still open', 'GET', '/api/cash-sessions/'.$session->getId());
        $this->assertNull($saved['closedAt']);
    }

    public function testRefuseToCloseTwice(): void
    {
        $user = $this->createUser('sami', 'ROLE_CASHIER');
        $this->loginAs($user);
        $url = '/api/cash-sessions/'.$this->createSession($user)->getId();

        $this->send('Close the session', 'PUT', $url.'/close', '{"countedAmount":"100.000"}');
        $this->assertResponseStatusCodeSame(200);

        $error = $this->send('Close it again', 'PUT', $url.'/close', '{"countedAmount":"5.000"}');
        $this->assertResponseStatusCodeSame(409);
        $this->assertSame('This cash session is already closed.', $error['message']);

        $saved = $this->send('Check that the amount did not change', 'GET', $url);
        $this->assertSame('100.000', $saved['countedAmount']);
    }

    public function testRefuseWrongAmounts(): void
    {
        $sami = $this->createUser('sami', 'ROLE_CASHIER');
        $leila = $this->createUser('leila', 'ROLE_CASHIER');
        $url = '/api/cash-sessions/'.$this->createSession($sami)->getId();

        // Without quotes, 100.5 is a float
        $wrongAmounts = ['null', '100.5', '""', '"abc"', '"-1.000"', '"1.0005"', '"12345678"', '"1.000\n"'];

        foreach ($wrongAmounts as $amount) {
            $this->loginAs($leila);
            $this->send('Open with a wrong amount', 'POST', '/api/cash-sessions', '{"openingAmount":'.$amount.'}');
            $this->assertResponseStatusCodeSame(400);

            $this->loginAs($sami);
            $this->send('Close with a wrong amount', 'PUT', $url.'/close', '{"countedAmount":'.$amount.'}');
            $this->assertResponseStatusCodeSame(400);
        }

        $sessions = $this->send('Check that nothing changed', 'GET', '/api/cash-sessions');
        $this->assertCount(1, $sessions);
        $this->assertNull($sessions[0]['closedAt']);
    }

    public function testWrongJsonAndSessionNotFound(): void
    {
        $this->loginAs($this->createUser('sami', 'ROLE_CASHIER'));

        $this->send('Send wrong JSON', 'POST', '/api/cash-sessions', '{"openingAmount":');
        $this->assertResponseStatusCodeSame(400);

        $error = $this->send('Read a session that does not exist', 'GET', '/api/cash-sessions/999999');
        $this->assertResponseStatusCodeSame(404);
        $this->assertSame('Cash session not found.', $error['message']);
    }

    // Puts an open session in the database
    private function createSession(User $user): CashSession
    {
        $session = new CashSession();
        $session->setUser($user);
        $session->setOpeningAmount('100.000');
        $this->save($session);

        return $session;
    }

    // Reads the password in the database, because it is not in the JSON
    private function findPassword(int $userId): string
    {
        return static::getContainer()->get(UserRepository::class)->find($userId)->getPassword();
    }
}
