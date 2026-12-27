<?php

namespace App\Tests;

use App\Entity\CafeTable;
use App\Entity\CashSession;
use App\Entity\Category;
use App\Entity\Order;
use App\Entity\OrderItem;
use App\Entity\Product;
use App\Entity\User;
use App\Enum\OrderStatusEnum;
use Doctrine\ORM\EntityManagerInterface;

class PaymentTest extends ApiTestCase
{
    // ---------- What works ----------

    public function testPayCashWithChange(): void
    {
        $this->createUserWithSession('sami');
        $order = $this->createOrder(1, '15.800');

        $payment = $this->send('Pay 15.800 with a 20 note', 'POST', '/api/payments', $this->cash($order, '15.8', '20'));

        $this->assertResponseStatusCodeSame(201);
        $this->assertSame('CASH', $payment['type']);
        $this->assertSame('15.800', $payment['amount']);
        $this->assertSame('20.000', $payment['amountGiven']);
        $this->assertSame('4.200', $payment['changeReturned']);
        $this->assertSame(['id' => $order->getId(), 'status' => 'PAID'], $payment['order']);

        $saved = $this->send('Read it again', 'GET', '/api/payments/'.$payment['id']);
        $this->assertSame('4.200', $saved['changeReturned']);

        $savedOrder = $this->send('Check that the order is PAID', 'GET', '/api/orders/'.$order->getId());
        $this->assertSame('PAID', $savedOrder['status']);
    }

    public function testPayByCard(): void
    {
        $this->createUserWithSession('sami');
        $order = $this->createOrder(1, '10.000');

        $payment = $this->send('Pay by card', 'POST', '/api/payments', $this->card($order, '10.000'));

        $this->assertResponseStatusCodeSame(201);
        $this->assertSame('CARD', $payment['type']);
        $this->assertSame('AUTH-123', $payment['authorizationNumber']);
        $this->assertArrayNotHasKey('changeReturned', $payment);
        $this->assertSame('PAID', $payment['order']['status']);
    }

    public function testSeveralPayments(): void
    {
        $this->createUserWithSession('sami');
        $order = $this->createOrder(1, '10.000');

        $payment = $this->send('First payment: 3.333 in cash', 'POST', '/api/payments', $this->cash($order, '3.333', '5.000'));
        $this->assertResponseStatusCodeSame(201);
        $this->assertSame('OPEN', $payment['order']['status']);

        $payment = $this->send('Second payment: 3.333 by card', 'POST', '/api/payments', $this->card($order, '3.333'));
        $this->assertResponseStatusCodeSame(201);
        $this->assertSame('OPEN', $payment['order']['status']);

        $payment = $this->send('Last payment: 3.334 in cash', 'POST', '/api/payments', $this->cash($order, '3.334', '3.334'));
        $this->assertResponseStatusCodeSame(201);
        $this->assertSame('0.000', $payment['changeReturned']);
        $this->assertSame('PAID', $payment['order']['status']);

        $payments = $this->send('List the payments', 'GET', '/api/payments');
        $this->assertSame(['CASH', 'CARD', 'CASH'], array_column($payments, 'type'));
    }

    public function testCashDifference(): void
    {
        $user = $this->createUserWithSession('sami');
        $sessionUrl = '/api/cash-sessions/'.$this->findSessionId($user);
        $order = $this->createOrder(1, '10.000');

        $this->send('Pay 6.000 in cash with a 20 note', 'POST', '/api/payments', $this->cash($order, '6.000', '20.000'));
        $this->send('Pay 4.000 by card', 'POST', '/api/payments', $this->card($order, '4.000'));

        // 100.000 at the start + 6.000 in cash. The card is not in the drawer.
        $session = $this->send('See the expected money', 'GET', $sessionUrl);
        $this->assertSame('106.000', $session['expectedAmount']);
        $this->assertNull($session['difference']);

        $this->send('Close with 105.500: 0.500 is missing', 'PUT', $sessionUrl.'/close', '{"countedAmount":"105.500"}');
        $this->assertResponseStatusCodeSame(200);

        $session = $this->send('Read the closed session', 'GET', $sessionUrl);
        $this->assertSame('106.000', $session['expectedAmount']);
        $this->assertSame('-0.500', $session['difference']);
    }

    public function testAfterFirstPaymentWeCanOnlyAdd(): void
    {
        // A waiter can change the orders and take the payments
        $this->createUserWithSession('sami', 'ROLE_WAITER');
        $order = $this->createOrder(1, '10.000');
        $item = $order->getItems()[0];
        $url = '/api/orders/'.$order->getId();

        $this->send('Pay a part', 'POST', '/api/payments', $this->cash($order, '4.000', '4.000'));
        $this->assertResponseStatusCodeSame(201);

        $error = $this->send('Remove an item', 'DELETE', $url.'/items/'.$item->getId());
        $this->assertResponseStatusCodeSame(409);
        $this->assertSame('This order has a payment, so we can only add products.', $error['message']);

        $this->send('Cancel the order', 'PUT', $url.'/cancel');
        $this->assertResponseStatusCodeSame(409);

        $saved = $this->send('Add a product', 'POST', $url.'/items', '{"productId":'.$item->getProduct()->getId().',"quantity":1}');
        $this->assertResponseStatusCodeSame(201);
        $this->assertSame('20.000', $saved['total']);

        $payment = $this->send('Pay the rest', 'POST', '/api/payments', $this->cash($order, '16.000', '16.000'));
        $this->assertResponseStatusCodeSame(201);
        $this->assertSame('PAID', $payment['order']['status']);
    }

    // ---------- What must be refused ----------

    public function testRefuseMoreThanTotal(): void
    {
        $this->createUserWithSession('sami');
        $order = $this->createOrder(1, '10.000');

        $this->send('Pay more than the total', 'POST', '/api/payments', $this->cash($order, '10.001', '20.000'));
        $this->assertResponseStatusCodeSame(409);

        $this->send('Pay a part', 'POST', '/api/payments', $this->cash($order, '6.000', '6.000'));
        $this->assertResponseStatusCodeSame(201);

        $error = $this->send('Pay more than the rest', 'POST', '/api/payments', $this->card($order, '4.001'));
        $this->assertResponseStatusCodeSame(409);
        $this->assertSame('The amount is more than the rest to pay (4.000).', $error['message']);

        $this->assertCount(1, $this->send('Check that there is only one payment', 'GET', '/api/payments'));
        $this->assertSame('OPEN', $this->send('Check that the order is still open', 'GET', '/api/orders/'.$order->getId())['status']);
    }

    public function testRefuseNegativeChange(): void
    {
        $this->createUserWithSession('sami');
        $order = $this->createOrder(1, '10.000');

        $error = $this->send('Pay 10.000 but give only 5.000', 'POST', '/api/payments', $this->cash($order, '10.000', '5.000'));

        $this->assertResponseStatusCodeSame(409);
        $this->assertSame('The amountGiven is less than the amount.', $error['message']);
        $this->assertSame([], $this->send('Check that nothing was saved', 'GET', '/api/payments'));
    }

    public function testRefuseWithoutOpenSession(): void
    {
        $leila = $this->createUser('leila', 'ROLE_CASHIER');
        $user = $this->createUserWithSession('sami');
        $order = $this->createOrder(1, '10.000');

        $this->loginAs($leila);

        $error = $this->send('Pay without a session', 'POST', '/api/payments', $this->cash($order, '10.000', '10.000'));
        $this->assertResponseStatusCodeSame(409);
        $this->assertSame('Open a cash session before taking a payment.', $error['message']);

        $this->loginAs($user);
        $this->send('Close the session of sami', 'PUT', '/api/cash-sessions/'.$this->findSessionId($user).'/close', '{"countedAmount":"100.000"}');
        $this->assertResponseStatusCodeSame(200);

        $this->send('Pay with a closed session', 'POST', '/api/payments', $this->cash($order, '10.000', '10.000'));
        $this->assertResponseStatusCodeSame(409);

        $this->assertSame([], $this->send('Check that nothing was saved', 'GET', '/api/payments'));
    }

    public function testRefuseToPayClosedOrEmptyOrder(): void
    {
        $this->createUserWithSession('sami');
        $paid = $this->createOrder(1, '10.000', OrderStatusEnum::Paid);
        $cancelled = $this->createOrder(2, '10.000', OrderStatusEnum::Cancelled);
        $empty = $this->createOrder(3);

        $this->send('Pay a PAID order', 'POST', '/api/payments', $this->cash($paid, '1.000', '1.000'));
        $this->assertResponseStatusCodeSame(409);

        $this->send('Pay a CANCELLED order', 'POST', '/api/payments', $this->cash($cancelled, '1.000', '1.000'));
        $this->assertResponseStatusCodeSame(409);

        $this->send('Pay an order without products', 'POST', '/api/payments', $this->cash($empty, '1.000', '1.000'));
        $this->assertResponseStatusCodeSame(409);
    }

    public function testRefuseToChangeOrDeletePayment(): void
    {
        $this->createUserWithSession('sami');
        $order = $this->createOrder(1, '10.000');
        $payment = $this->send('Pay', 'POST', '/api/payments', $this->cash($order, '10.000', '10.000'));
        $url = '/api/payments/'.$payment['id'];

        // 405 = this method does not exist for this address
        $this->send('Change the payment', 'PUT', $url, '{"amount":"1.000"}');
        $this->assertResponseStatusCodeSame(405);

        $this->send('Delete the payment', 'DELETE', $url);
        $this->assertResponseStatusCodeSame(405);

        $this->assertSame('10.000', $this->send('Check that it did not change', 'GET', $url)['amount']);
    }

    public function testRefuseWrongData(): void
    {
        $this->createUserWithSession('sami');
        $order = $this->createOrder(1, '10.000');
        $start = '{"orderId":'.$order->getId();

        $wrongPayments = [
            '{"type":"CASH","amount":"1.000","amountGiven":"1.000"}',
            $start.',"amount":"1.000","amountGiven":"1.000"}',
            $start.',"type":"CHEQUE","amount":"1.000"}',
            $start.',"type":"CASH","amountGiven":"1.000"}',
            $start.',"type":"CASH","amount":"1.000"}',
            $start.',"type":"CASH","amount":1.5,"amountGiven":"2.000"}',
            $start.',"type":"CASH","amount":"0.000","amountGiven":"1.000"}',
            $start.',"type":"CASH","amount":"-1.000","amountGiven":"1.000"}',
            $start.',"type":"CASH","amount":"1.0005","amountGiven":"2.000"}',
            $start.',"type":"CASH","amount":"1.000","amountGiven":"abc"}',
            $start.',"type":"CARD","amount":"1.000"}',
            $start.',"type":"CARD","amount":"1.000","authorizationNumber":123}',
            '{"orderId":',
        ];

        foreach ($wrongPayments as $body) {
            $this->send('Pay with wrong data', 'POST', '/api/payments', $body);
            $this->assertResponseStatusCodeSame(400);
        }

        $this->assertSame([], $this->send('Check that nothing was saved', 'GET', '/api/payments'));
    }

    public function testNotFound(): void
    {
        $this->createUserWithSession('sami');

        $error = $this->send('Read a payment that does not exist', 'GET', '/api/payments/999999');
        $this->assertResponseStatusCodeSame(404);
        $this->assertSame('Payment not found.', $error['message']);

        $error = $this->send('Pay an order that does not exist', 'POST', '/api/payments', '{"orderId":999999,"type":"CASH","amount":"1.000","amountGiven":"1.000"}');
        $this->assertResponseStatusCodeSame(404);
        $this->assertSame('Order not found.', $error['message']);
    }

    // The next 2 methods write the JSON of a payment

    private function cash(Order $order, string $amount, string $amountGiven): string
    {
        return '{"orderId":'.$order->getId().',"type":"CASH","amount":"'.$amount.'","amountGiven":"'.$amountGiven.'"}';
    }

    private function card(Order $order, string $amount): string
    {
        return '{"orderId":'.$order->getId().',"type":"CARD","amount":"'.$amount.'","authorizationNumber":"AUTH-123"}';
    }

    // The next methods put data in the database

    // Creates a user with an open session (100.000), and logs in
    private function createUserWithSession(string $username, string $role = 'ROLE_CASHIER'): User
    {
        $user = $this->createUser($username, $role);
        $this->loginAs($user);

        $session = new CashSession();
        $session->setUser($user);
        $session->setOpeningAmount('100.000');
        $this->save($session);

        return $user;
    }

    // Creates an order with one product. Without a price, the order is empty.
    private function createOrder(int $tableNumber, ?string $price = null, OrderStatusEnum $status = OrderStatusEnum::Open): Order
    {
        $table = new CafeTable();
        $table->setNumber($tableNumber);
        $table->setSeats(4);
        $this->save($table);

        $order = new Order();
        $order->setWaiter('sami');
        $order->setCafeTable($table);
        $order->setStatus($status);
        $this->save($order);

        if ($price === null) {
            return $order;
        }

        $category = new Category();
        $category->setTitle('Menu');
        $this->save($category);

        $product = new Product();
        $product->setName('Breakfast');
        $product->setPrice($price);
        $product->setCategory($category);
        $this->save($product);

        $item = new OrderItem();
        $item->setProduct($product);
        $item->setQuantity(1);
        $item->setUnitPrice($price);
        $order->addItem($item);
        $this->save($item);

        return $order;
    }

    private function findSessionId(User $user): int
    {
        $em = static::getContainer()->get(EntityManagerInterface::class);

        return $em->getRepository(CashSession::class)->findOneBy(['user' => $user->getId()])->getId();
    }
}
