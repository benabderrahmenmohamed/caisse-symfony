<?php

namespace App\Tests;

class LoginPageTest extends PageTestCase
{
    // ---------- What works ----------

    public function testLoginShowsHomePage(): void
    {
        $this->createUser('sami', 'ROLE_WAITER');

        $this->logInOnPage('sami');

        $this->assertResponseStatusCodeSame(200);
        $this->assertRouteSame('homepage');
        $this->assertSelectorTextSame('h1', 'Hello sami');
        $this->assertSelectorTextContains('.navbar', 'Log out');
    }

    public function testLogout(): void
    {
        $this->createUser('sami', 'ROLE_WAITER');
        $this->logInOnPage('sami');

        $this->openPage('Log out', '/logout');
        $this->assertRouteSame('app_login');
        $this->assertSelectorTextNotContains('.navbar', 'Log out');

        $this->openPage('Open the home page after the logout', '/');
        $this->assertRouteSame('app_login');
    }

    public function testHomePageShowsRole(): void
    {
        $roles = ['ROLE_ADMIN' => 'Admin', 'ROLE_WAITER' => 'Waiter', 'ROLE_CASHIER' => 'Cashier'];

        foreach (array_keys($roles) as $role) {
            $this->createUser(strtolower($role), $role);
        }

        foreach ($roles as $role => $title) {
            $this->logInOnPage(strtolower($role));
            $page = $this->openPage('Open the home page', '/');

            // Only one title: the user does not see the other roles
            $this->assertSame([$title], $page->filter('h2')->extract(['_text']));

            $this->openPage('Log out', '/logout');
        }
    }

    public function testLoginPageWhenAlreadyLoggedIn(): void
    {
        $this->createUser('sami', 'ROLE_WAITER');
        $this->logInOnPage('sami');

        $this->openPage('Open the login page again', '/login');

        $this->assertRouteSame('homepage');
    }

    // ---------- What must be refused ----------

    public function testHomePageNeedsLogin(): void
    {
        $this->openPage('Open the home page without a login', '/');

        $this->assertRouteSame('app_login');
        $this->assertSelectorTextSame('h1', 'Log in');
    }

    public function testRefuseWrongLogin(): void
    {
        $this->createUser('sami', 'ROLE_WAITER');

        $page = $this->logInOnPage('sami', 'wrong');
        $this->assertRouteSame('app_login');
        $this->assertSelectorTextSame('.error', 'Invalid credentials.');
        // The username is still in the form, but not the password
        $this->assertSame('sami', $page->filter('#username')->attr('value'));
        $this->assertNull($page->filter('#password')->attr('value'));

        // The same message: we do not say if the username exists
        $this->logInOnPage('nobody');
        $this->assertSelectorTextSame('.error', 'Invalid credentials.');
    }

    public function testRefuseFormFromAnotherSite(): void
    {
        $this->createUser('sami', 'ROLE_WAITER');

        $this->openPage('Open the login page', '/login');
        $this->sendForm('Log in with a wrong CSRF token', 'Log in', ['username' => 'sami', 'password' => 'secret123', '_csrf_token' => 'wrong']);

        $this->assertRouteSame('app_login');
        $this->assertSelectorTextSame('.error', 'Invalid CSRF token.');
    }

    public function testTwigProtectsFromHtml(): void
    {
        $page = $this->logInOnPage('"><script>alert(1)</script>');

        // The text is in the form, but it is not a real script
        $this->assertSame('"><script>alert(1)</script>', $page->filter('#username')->attr('value'));
        $this->assertCount(0, $page->filter('script'));
    }

    // ---------- The pages and the API are separate ----------

    public function testPagesAndApiAreSeparate(): void
    {
        $user = $this->createUser('sami', 'ROLE_WAITER');

        $this->logInOnPage('sami');
        $this->send('The session does not work for the API', 'GET', '/api/products');
        $this->assertResponseStatusCodeSame(401);

        $this->openPage('Log out', '/logout');
        $this->loginAs($user);
        $this->send('The token does not work for the pages', 'GET', '/');
        $this->assertRouteSame('app_login');
    }
}
