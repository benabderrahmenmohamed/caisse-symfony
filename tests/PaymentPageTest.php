<?php

namespace App\Tests;

use App\Entity\CafeTable;
use App\Entity\CashSession;
use App\Entity\Category;
use App\Entity\Order;
use App\Entity\OrderItem;
use App\Entity\Product;
use App\Entity\User;

class PaymentPageTest extends PageTestCase
{
    // ---------- What works ----------

    public function testOpenAndCloseSession(): void
    {
        $this->createUser('leila', 'ROLE_CASHIER');
        $this->logInOnPage('leila');

        $this->openPage('Open the form', '/cash-sessions/new');
        $this->sendForm('Open a session', 'Save', ['open_session[openingAmount]' => '100']);
        $this->assertRouteSame('cash_session_page_show');
        $this->assertSelectorTextSame('.success', 'The cash session is open.');
        $this->assertSelectorTextSame('h1', 'Cash session of leila');
        $this->assertSelectorTextContains('.drawer', 'At the start 100.000');

        $this->openPage('The list shows my open session', '/cash-sessions');
        $this->assertSelectorTextSame('.title .button', 'My open session');
        $this->client->clickLink('My open session');

        $this->sendForm('Close it, with 1.500 missing', 'Close', ['close_session[countedAmount]' => '98.5']);
        $this->assertSelectorTextSame('.success', 'The cash session is closed.');
        $this->assertSelectorTextContains('.drawer', 'Counted 98.500');
        $this->assertSelectorTextSame('.total', 'Difference -1.500 money is missing');
        $this->assertSelectorNotExists('main form');

        $this->openPage('We can open a new one', '/cash-sessions');
        $this->assertSelectorTextContains('table', '-1.500');
        $this->assertSelectorTextSame('.title .button', 'Open a cash session');
    }

    public function testPayInTwoTimes(): void
    {
        $order = $this->createOrder('12.500');
        $sessionId = $this->logInWithSession('leila', 'ROLE_CASHIER')->getId();
        $url = '/orders/'.$order->getId();

        // First payment, by cash
        $this->openPage('Open the order', $url);
        $this->client->clickLink('Pay by cash');
        $this->assertSame('12.500', $this->client->getCrawler()->filter('#cash_payment_amount')->attr('value'));
        $this->sendForm('Pay 7.500 with 10', 'Save', ['cash_payment[amount]' => '7.5', 'cash_payment[amountGiven]' => '10']);
        $this->assertRouteSame('order_page_show');
        $this->assertSelectorTextSame('.success', 'The payment is saved. Change to give back: 2.500');
        $this->assertSelectorTextContains('.payments', 'CASH given 10.000, change 2.500 7.500');
        $this->assertSelectorTextContains('.payments', 'Left to pay 5.000');
        $this->assertSelectorTextContains('main', 'OPEN, opened by sami');

        // Second payment, by card: the page proposes the rest
        $this->client->clickLink('Pay by card');
        $this->assertSame('5.000', $this->client->getCrawler()->filter('#card_payment_amount')->attr('value'));
        $this->sendForm('Pay the rest by card', 'Save', ['card_payment[authorizationNumber]' => 'AUTH-123']);
        $this->assertSelectorTextSame('.success', 'The payment is saved.');
        $this->assertSelectorTextContains('.payments', 'Left to pay 0.000');
        $this->assertSelectorTextContains('main', 'PAID, opened by sami');
        $this->assertSelectorNotExists('.pay');

        // Only the cash is in the drawer: 100 + 7.500
        $this->openPage('Open the session', '/cash-sessions/'.$sessionId);
        $this->assertSelectorTextContains('.menu', 'CARD 5.000');
        $this->assertSelectorTextContains('.drawer', 'Expected (start + cash payments) 107.500');
        $this->sendForm('Close it, with 0.500 too much', 'Close', ['close_session[countedAmount]' => '108']);
        $this->assertSelectorTextSame('.total', 'Difference 0.500 too much money');
    }

    public function testWaiterCanPayToo(): void
    {
        $order = $this->createOrder('12.500');
        $this->logInWithSession('sami', 'ROLE_WAITER');

        $this->openPage('Open the page', '/payments/cash/'.$order->getId());
        $this->sendForm('Pay everything', 'Save', ['cash_payment[amountGiven]' => '12.500']);

        $this->assertSelectorTextSame('.success', 'The payment is saved. Change to give back: 0.000');
        $this->assertSelectorTextContains('main', 'PAID, opened by sami');
    }

    // ---------- What must be refused ----------

    public function testPaymentNeedsOpenSession(): void
    {
        $order = $this->createOrder('12.500');
        $this->createUser('leila', 'ROLE_CASHIER');
        $this->logInOnPage('leila');

        $this->openPage('Pay without a session', '/payments/cash/'.$order->getId());

        // The page to open a session
        $this->assertRouteSame('cash_session_page_new');
        $this->assertSelectorTextSame('.error', 'Open a cash session before taking a payment.');
    }

    public function testRefuseWrongPayment(): void
    {
        $order = $this->createOrder('12.500');
        $this->logInWithSession('leila', 'ROLE_CASHIER');
        $id = $order->getId();

        $refused = [
            ['cash', ['cash_payment[amount]' => '2,5', 'cash_payment[amountGiven]' => '10'], 'The amount must look like "2.500".'],
            ['cash', ['cash_payment[amount]' => '10', 'cash_payment[amountGiven]' => '5'], 'The amountGiven is less than the amount.'],
            ['cash', ['cash_payment[amount]' => '20', 'cash_payment[amountGiven]' => '20'], 'The amount is more than the rest to pay (12.500).'],
            ['card', ['card_payment[amount]' => '5', 'card_payment[authorizationNumber]' => ''], 'The authorizationNumber is required and must be a text.'],
        ];

        foreach ($refused as [$type, $fields, $message]) {
            $this->openPage('Open the page', '/payments/'.$type.'/'.$id);
            $this->sendForm('A wrong payment', 'Save', $fields);
            $this->assertResponseStatusCodeSame(422);
            $this->assertSelectorTextSame('.form ul', $message);
        }

        $this->openPage('Nothing is paid', '/orders/'.$id);
        $this->assertSelectorNotExists('.payments');
    }

    public function testRefuseToPayPaidOrder(): void
    {
        $order = $this->createOrder('12.500');
        $this->logInWithSession('leila', 'ROLE_CASHIER');
        $url = '/payments/card/'.$order->getId();
        $fields = ['card_payment[amount]' => '12.500', 'card_payment[authorizationNumber]' => 'AUTH-123'];

        $this->openPage('Open the page', $url);
        $this->sendForm('Pay everything', 'Save', $fields);
        $this->openPage('Open the page again', $url);
        $this->sendForm('Pay a second time', 'Save', $fields);

        $this->assertSelectorTextSame('.form ul', 'This order is PAID, so it cannot be changed.');
    }

    public function testRefuseSecondOpenSession(): void
    {
        $this->logInWithSession('leila', 'ROLE_CASHIER');

        $this->openPage('Open the form', '/cash-sessions/new');
        $this->sendForm('Open a second session', 'Save', ['open_session[openingAmount]' => '50']);

        $this->assertSelectorTextSame('.form ul', 'This user already has an open cash session.');
    }

    public function testRefuseWrongCountedAmount(): void
    {
        $id = $this->logInWithSession('leila', 'ROLE_CASHIER')->getId();

        $this->openPage('Open my session', '/cash-sessions/'.$id);
        $this->sendForm('Close with a wrong amount', 'Close', ['close_session[countedAmount]' => 'abc']);

        $this->assertSelectorTextSame('.error', 'The countedAmount must look like "100.000".');
        $this->assertSelectorTextContains('main', 'still open');
    }

    public function testRefuseToCloseSessionOfAnotherUser(): void
    {
        $mine = $this->logInWithSession('leila', 'ROLE_CASHIER');
        $other = $this->createSession($this->createUser('omar', 'ROLE_CASHIER'));

        // I can read it, but there is no form
        $this->openPage('Open the session of omar', '/cash-sessions/'.$other->getId());
        $this->assertSelectorTextSame('h1', 'Cash session of omar');
        $this->assertSelectorNotExists('main form');

        // I open my page, and I change the address of the form
        $page = $this->openPage('Open my session', '/cash-sessions/'.$mine->getId());
        $form = $page->selectButton('Close')->form(['close_session[countedAmount]' => '100']);
        $this->client->request('POST', '/cash-sessions/'.$other->getId(), $form->getPhpValues());

        $this->assertSelectorTextSame('.error', 'This cash session belongs to another user.');
        $this->assertSelectorTextContains('main', 'still open');
    }

    public function testAdminCanOnlyRead(): void
    {
        $order = $this->createOrder('12.500');
        $session = $this->createSession($this->createUser('leila', 'ROLE_CASHIER'));

        foreach (['/cash-sessions', '/payments/cash/'.$order->getId()] as $url) {
            $this->openPage('Without a login', $url);
            $this->assertRouteSame('app_login');
        }

        $this->client->loginUser($this->createUser('admin', 'ROLE_ADMIN'));

        $this->openPage('The admin opens the sessions', '/cash-sessions');
        $this->assertSelectorTextContains('table', 'leila');
        $this->assertSelectorNotExists('.title .button');
        $this->openPage('The admin opens the order', '/orders/'.$order->getId());
        $this->assertSelectorNotExists('.pay');

        $refused = [
            ['GET', '/cash-sessions/new'],
            ['POST', '/cash-sessions/'.$session->getId()],
            ['GET', '/payments/cash/'.$order->getId()],
            ['POST', '/payments/card/'.$order->getId()],
        ];

        foreach ($refused as [$method, $url]) {
            $this->client->request($method, $url);
            echo "\nADMIN sends ".$method.' '.$url.' : '.$this->client->getResponse()->getStatusCode();
            $this->assertResponseStatusCodeSame(403);
        }
    }

    public function testRefuseWithoutCsrfToken(): void
    {
        $order = $this->createOrder('12.500');
        $this->logInWithSession('leila', 'ROLE_CASHIER');

        $this->client->request('POST', '/payments/cash/'.$order->getId(), [
            'cash_payment' => ['amount' => '12.500', 'amountGiven' => '20'],
        ]);

        $this->assertResponseStatusCodeSame(422);
        $this->assertSelectorTextContains('.form ul', 'The CSRF token is invalid.');
    }

    public function testNotFound(): void
    {
        $this->logInWithSession('leila', 'ROLE_CASHIER');

        foreach (['/cash-sessions/999999', '/payments/cash/999999', '/payments/check/1'] as $url) {
            $this->client->request('GET', $url);
            $this->assertResponseStatusCodeSame(404);
        }
    }

    // The next methods put data in the database

    // Creates a user with an open session (100.000), and logs in
    private function logInWithSession(string $username, string $role): CashSession
    {
        $session = $this->createSession($this->createUser($username, $role));
        $this->logInOnPage($username);

        return $session;
    }

    private function createSession(User $user): CashSession
    {
        $session = new CashSession();
        $session->setUser($user);
        $session->setOpeningAmount('100.000');
        $this->save($session);

        return $session;
    }

    // Creates an order of sami, with one product that has this price
    private function createOrder(string $price): Order
    {
        $table = new CafeTable();
        $table->setNumber(7);
        $table->setSeats(4);
        $this->save($table);

        $category = new Category();
        $category->setTitle('Menu');
        $this->save($category);

        $product = new Product();
        $product->setName('Breakfast');
        $product->setPrice($price);
        $product->setCategory($category);
        $this->save($product);

        $order = new Order();
        $order->setWaiter('sami');
        $order->setCafeTable($table);
        $this->save($order);

        $item = new OrderItem();
        $item->setProduct($product);
        $item->setQuantity(1);
        $item->setUnitPrice($price);
        $order->addItem($item);
        $this->save($item);

        return $order;
    }
}
