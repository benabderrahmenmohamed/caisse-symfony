<?php

namespace App\Tests;

/**
 * One full day in the cafe, from the morning to the evening.
 * Everything goes through the API, like a real client. Only the first admin is created directly.
 */
class FullDayTest extends ApiTestCase
{
    public function testFullDay(): void
    {
        $this->createUser('admin', 'ROLE_ADMIN');
        $admin = $this->login('admin');

        // ---------- 1. The admin prepares the cafe ----------
        $this->token = $admin;
        $this->create('Create the waiter', '/api/users', '{"username":"sami","email":"sami@cafe.tn","password":"secret123","roles":["ROLE_WAITER"]}');
        $this->create('Create the cashier', '/api/users', '{"username":"leila","email":"leila@cafe.tn","password":"secret123","roles":["ROLE_CASHIER"]}');

        $drinks = $this->create('Create a category', '/api/categories', '{"title":"Drinks"}');
        $coffee = $this->create('Create the coffee', '/api/products', '{"name":"Coffee","price":"2.500","categoryId":'.$drinks['id'].'}');
        $tea = $this->create('Create the tea', '/api/products', '{"name":"Tea","price":"1.200","categoryId":'.$drinks['id'].'}');

        $table1 = $this->create('Create table 1', '/api/tables', '{"number":1,"seats":4}');
        $table2 = $this->create('Create table 2', '/api/tables', '{"number":2,"seats":2}');

        // ---------- 2. The waiter and the cashier open their cash sessions ----------
        $waiter = $this->login('sami');
        $cashier = $this->login('leila');

        $this->token = $waiter;
        $samiSession = $this->create('Sami opens a session', '/api/cash-sessions', '{"openingAmount":"20.000"}');
        $this->token = $cashier;
        $leilaSession = $this->create('Leila opens a session', '/api/cash-sessions', '{"openingAmount":"100.000"}');

        // ---------- 3. Table 1: one order, two payments ----------
        $this->token = $waiter;
        $order1 = $this->create('Open an order at table 1', '/api/orders', '{"tableId":'.$table1['id'].'}');
        $this->assertSame('sami', $order1['waiter']);
        $order1Url = '/api/orders/'.$order1['id'];

        $order = $this->create('Add 3 coffees', $order1Url.'/items', '{"productId":'.$coffee['id'].',"quantity":3}');
        $this->assertSame('7.500', $order['total']);

        $this->send('Open a second order at table 1', 'POST', '/api/orders', '{"tableId":'.$table1['id'].'}');
        $this->assertResponseStatusCodeSame(409);

        // 7.500 - 5.000 = 2.500 to pay
        $this->token = $cashier;
        $payment = $this->create('Leila takes 5.000 in cash', '/api/payments', '{"orderId":'.$order1['id'].',"type":"CASH","amount":"5.000","amountGiven":"10.000"}');
        $this->assertSame('5.000', $payment['changeReturned']);
        $this->assertSame('OPEN', $payment['order']['status']);

        $this->token = $waiter;
        $this->send('Cancel an order that has a payment', 'PUT', $order1Url.'/cancel');
        $this->assertResponseStatusCodeSame(409);

        // 2.500 + 1.200 = 3.700 to pay
        $order = $this->create('Add 1 tea', $order1Url.'/items', '{"productId":'.$tea['id'].',"quantity":1}');
        $this->assertSame('8.700', $order['total']);

        $this->token = $cashier;
        $payment = $this->create('Leila takes the rest by card', '/api/payments', '{"orderId":'.$order1['id'].',"type":"CARD","amount":"3.700","authorizationNumber":"AUTH-1"}');
        $this->assertSame('PAID', $payment['order']['status']);

        // ---------- 4. The price of the coffee changes ----------
        $this->token = $admin;
        $this->send('Change the price of the coffee', 'PUT', '/api/products/'.$coffee['id'], '{"name":"Coffee","price":"3.000","categoryId":'.$drinks['id'].'}');
        $this->assertResponseStatusCodeSame(200);

        // ---------- 5. Table 1 is free again: a new order with the new price ----------
        $this->token = $waiter;
        $order2 = $this->create('Open a new order at table 1', '/api/orders', '{"tableId":'.$table1['id'].'}');
        $order = $this->create('Add 1 coffee', '/api/orders/'.$order2['id'].'/items', '{"productId":'.$coffee['id'].',"quantity":1}');
        $this->assertSame('3.000', $order['total']);

        $payment = $this->create('Sami takes 3.000 in cash', '/api/payments', '{"orderId":'.$order2['id'].',"type":"CASH","amount":"3.000","amountGiven":"5.000"}');
        $this->assertSame('2.000', $payment['changeReturned']);

        // ---------- 6. Table 2: the customers leave ----------
        $order3 = $this->create('Open an order at table 2', '/api/orders', '{"tableId":'.$table2['id'].'}');
        $this->send('Cancel the order', 'PUT', '/api/orders/'.$order3['id'].'/cancel');
        $this->assertResponseStatusCodeSame(200);

        // ---------- 7. The evening: everybody counts the money ----------
        // Sami: 20.000 + 3.000 = 23.000
        $session = $this->send('Sami closes the session', 'PUT', '/api/cash-sessions/'.$samiSession['id'].'/close', '{"countedAmount":"23.000"}');
        $this->assertResponseStatusCodeSame(200);
        $this->assertSame('23.000', $session['expectedAmount']);
        $this->assertSame('0.000', $session['difference']);

        // Leila: 100.000 + 5.000 = 105.000 (the card is not in the drawer), and 0.500 is missing
        $this->token = $cashier;
        $session = $this->send('Leila closes the session', 'PUT', '/api/cash-sessions/'.$leilaSession['id'].'/close', '{"countedAmount":"104.500"}');
        $this->assertResponseStatusCodeSame(200);
        $this->assertSame('105.000', $session['expectedAmount']);
        $this->assertSame('-0.500', $session['difference']);

        // ---------- 8. The admin checks the day ----------
        $this->token = $admin;
        $orders = $this->send('Read the orders', 'GET', '/api/orders');
        $this->assertSame(['PAID', 'PAID', 'CANCELLED'], array_column($orders, 'status'));
        // The first order keeps the old price of the coffee
        $this->assertSame(['8.700', '3.000', '0.000'], array_column($orders, 'total'));

        $payments = $this->send('Read the payments', 'GET', '/api/payments');
        $this->assertSame(['5.000', '3.700', '3.000'], array_column($payments, 'amount'));

        $sessions = $this->send('Read the cash sessions', 'GET', '/api/cash-sessions');
        $this->assertSame(['0.000', '-0.500'], array_column($sessions, 'difference'));
    }

    // A real login: returns the token
    private function login(string $username): string
    {
        $answer = $this->send('Log in: '.$username, 'POST', '/api/login', '{"username":"'.$username.'","password":"secret123"}');
        $this->assertResponseStatusCodeSame(200);

        return $answer['token'];
    }

    // Sends a POST that must work (201)
    private function create(string $action, string $url, string $body): array
    {
        $answer = $this->send($action, 'POST', $url, $body);
        $this->assertResponseStatusCodeSame(201);

        return $answer;
    }
}
