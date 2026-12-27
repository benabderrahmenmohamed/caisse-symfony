<?php

namespace App\Tests;

use App\Entity\CafeTable;
use App\Entity\CardPayment;
use App\Entity\CashSession;
use App\Entity\Category;
use App\Entity\Order;
use App\Entity\Product;
use App\Entity\User;
use App\Service\OrderService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DomCrawler\Crawler;

class OrderPageTest extends PageTestCase
{
    // ---------- What works ----------

    public function testOpenOrder(): void
    {
        $table = $this->createTable(7);
        $this->createTable(3);
        $this->logInAsWaiter();

        $page = $this->openPage('Open the tables', '/orders');
        // The tables are sorted by number
        $this->assertSame(['3', '7'], $page->filter('td:first-child')->extract(['_text']));

        $this->clickOpen('Open an order for table 7', $table);
        $this->assertRouteSame('order_page_show');
        $this->assertSelectorTextSame('h1', 'Table 7');
        $this->assertSelectorTextContains('main', 'OPEN, opened by sami');
        $this->assertSelectorTextContains('.menu', 'No product in this order.');
        $this->assertSelectorTextSame('.total', 'Total 0.000');

        // The table is not free now
        $page = $this->openPage('Go back to the tables', '/orders');
        $this->assertSame('See the order', $page->filter('tr:contains("7") a')->text());
        $this->assertSame('Open an order', $page->filter('tr:contains("3") button')->text());
    }

    public function testAddAndRemoveProducts(): void
    {
        $coffee = $this->createProduct('Coffee', '2.500');
        $cake = $this->createProduct('Cake', '6.350');
        $order = $this->createOrder(7);
        $this->logInAsWaiter();

        $this->openPage('Open the order', '/orders/'.$order->getId());
        $this->addProduct('Add 2 coffees', $coffee, 2);
        $this->assertSelectorTextSame('.success', 'The product is added.');
        $page = $this->addProduct('Add 3 cakes', $cake, 3);

        $this->assertSelectorTextContains('.menu', '2 x Coffee 2.500 5.000');
        $this->assertSelectorTextContains('.menu', '3 x Cake 6.350 19.050');
        $this->assertSelectorTextSame('.total', 'Total 24.050');

        $url = $page->filter('button[aria-label="Delete Coffee"]')->closest('form')->attr('action');
        $this->clickButton('Remove the coffees', $url);
        $this->assertSelectorTextSame('.success', 'The product is removed.');
        $this->assertSelectorTextNotContains('.menu', 'Coffee');
        $this->assertSelectorTextSame('.total', 'Total 19.050');

        $this->openPage('The tables show the total', '/orders');
        $this->assertSelectorTextSame('.price', '19.050');
    }

    public function testCancelOrder(): void
    {
        $order = $this->createOrder(7);
        $this->logInAsWaiter();

        $this->openPage('Open the order', '/orders/'.$order->getId());
        $this->sendForm('Cancel it', 'Cancel the order', []);

        $this->assertSelectorTextSame('.success', 'The order is cancelled.');
        $this->assertSelectorTextContains('main', 'CANCELLED, opened by sami');
        // We cannot change it now
        $this->assertSelectorNotExists('main form');

        $this->openPage('The table is free again', '/orders');
        $this->assertSelectorTextContains('table', 'free');
    }

    public function testOnlyAvailableProductsInList(): void
    {
        $this->createProduct('Coffee', '2.500');
        $this->createProduct('Cake', '6.350', false);
        $order = $this->createOrder(7);
        $this->logInAsWaiter();

        $page = $this->openPage('Open the order', '/orders/'.$order->getId());

        $this->assertSame(['Choose a product', 'Coffee - 2.500'], $page->filter('option')->extract(['_text']));
    }

    // ---------- What must be refused ----------

    public function testRefuseSecondOpenOrder(): void
    {
        $table = $this->createTable(7);
        $this->logInAsWaiter();

        // The page is open, and another waiter opens an order for the same table
        $this->openPage('Open the tables', '/orders');
        $this->openOrderInDatabase($table);
        $this->clickOpen('Open a second order', $table);

        $this->assertRouteSame('order_page_list');
        $this->assertSelectorTextSame('.error', 'This table already has an open order.');
    }

    public function testRefuseWrongProductOrQuantity(): void
    {
        $coffee = $this->createProduct('Coffee', '2.500');
        $order = $this->createOrder(7);
        $this->logInAsWaiter();
        $this->openPage('Open the order', '/orders/'.$order->getId());

        $this->addProduct('Quantity 0', $coffee, 0);
        $this->assertSelectorTextSame('.error', 'The quantity must be between 1 and 100.');

        // The page is open, and the admin changes the product
        $this->changeAvailable($coffee, false);
        $this->addProduct('A product that is not available now', $coffee, 1);
        $this->assertResponseStatusCodeSame(422);
        $this->assertSelectorTextSame('.form ul', 'This product is not available.');

        $this->assertSelectorTextSame('.total', 'Total 0.000');
    }

    public function testAfterPaymentWeCanOnlyAdd(): void
    {
        $coffee = $this->createProduct('Coffee', '2.500');
        $order = $this->createOrder(7);
        $this->logInAsWaiter();
        $this->openPage('Open the order', '/orders/'.$order->getId());
        $page = $this->addProduct('Add 2 coffees', $coffee, 2);

        // The page still has its buttons, but the order has a payment now
        $this->payInDatabase($order, '1.000');
        $url = $page->filter('button[aria-label="Delete Coffee"]')->closest('form')->attr('action');
        $this->clickButton('Remove the coffees', $url);
        $this->assertSelectorTextSame('.error', 'This order has a payment, so we can only add products.');
        $this->assertSelectorNotExists('.delete');

        $this->addProduct('Add 1 coffee', $coffee, 1);
        $this->assertSelectorTextSame('.total', 'Total 7.500');
    }

    public function testRefuseToChangeCancelledOrder(): void
    {
        $coffee = $this->createProduct('Coffee', '2.500');
        $order = $this->createOrder(7);
        $this->logInAsWaiter();

        // The page is open, and another waiter cancels the order
        $this->openPage('Open the order', '/orders/'.$order->getId());
        static::getContainer()->get(OrderService::class)->cancel($order->getId());
        $this->addProduct('Add a coffee', $coffee, 1);

        $this->assertSelectorTextSame('.error', 'This order is CANCELLED, so it cannot be changed.');
        $this->assertSelectorTextSame('.total', 'Total 0.000');
    }

    public function testOnlyWaiterCanChangeOrders(): void
    {
        $order = $this->createOrder(7);
        $free = $this->createTable(8);
        $url = '/orders/'.$order->getId();

        $this->openPage('Without a login', '/orders');
        $this->assertRouteSame('app_login');

        foreach (['ROLE_CASHIER', 'ROLE_ADMIN'] as $role) {
            $this->client->loginUser($this->createUser(strtolower($role), $role));

            // They can read, but they have no button
            $this->openPage($role.' opens the tables', '/orders');
            $this->assertResponseStatusCodeSame(200);
            $this->assertSelectorNotExists('main form');
            $this->openPage($role.' opens the order', $url);
            $this->assertResponseStatusCodeSame(200);
            $this->assertSelectorNotExists('main form');

            foreach ([$url, $url.'/cancel', $url.'/items/1/delete', '/orders/tables/'.$free->getId().'/open'] as $postUrl) {
                $this->client->request('POST', $postUrl);
                echo "\n".$role.' sends POST '.$postUrl.' : '.$this->client->getResponse()->getStatusCode();
                $this->assertResponseStatusCodeSame(403);
            }
        }
    }

    public function testRefuseWithoutCsrfToken(): void
    {
        $order = $this->createOrder(7);
        $free = $this->createTable(8);
        $url = '/orders/'.$order->getId();
        $this->logInAsWaiter();

        foreach ([$url.'/cancel', $url.'/items/1/delete', '/orders/tables/'.$free->getId().'/open'] as $postUrl) {
            $this->client->request('POST', $postUrl);
            $this->assertResponseStatusCodeSame(403);
        }

        $this->openPage('The order is still open', $url);
        $this->assertSelectorTextContains('main', 'OPEN, opened by sami');
    }

    public function testNotFound(): void
    {
        $this->logInAsWaiter();

        $this->client->request('GET', '/orders/999999');

        $this->assertResponseStatusCodeSame(404);
    }

    private function logInAsWaiter(): void
    {
        $this->createUser('sami', 'ROLE_WAITER');
        $this->logInOnPage('sami');
    }

    private function clickOpen(string $action, CafeTable $table): void
    {
        $this->clickButton($action, '/orders/tables/'.$table->getId().'/open');
    }

    private function addProduct(string $action, Product $product, int $quantity): Crawler
    {
        return $this->sendForm($action, 'Add', [
            'order_item[productId]' => $product->getId(),
            'order_item[quantity]' => $quantity,
        ]);
    }

    // The next methods put data in the database

    private function createTable(int $number): CafeTable
    {
        $table = new CafeTable();
        $table->setNumber($number);
        $table->setSeats(4);
        $this->save($table);

        return $table;
    }

    private function createOrder(int $tableNumber): Order
    {
        $order = new Order();
        $order->setWaiter('sami');
        $order->setCafeTable($this->createTable($tableNumber));
        $this->save($order);

        return $order;
    }

    private function createProduct(string $name, string $price, bool $available = true): Product
    {
        $category = new Category();
        $category->setTitle('Menu');
        $this->save($category);

        $product = new Product();
        $product->setName($name);
        $product->setPrice($price);
        $product->setAvailable($available);
        $product->setCategory($category);
        $this->save($product);

        return $product;
    }

    // After a request, Doctrine starts again: we must find the objects again with their id

    private function openOrderInDatabase(CafeTable $table): void
    {
        $order = new Order();
        $order->setWaiter('leila');
        $order->setCafeTable($this->findAgain(CafeTable::class, $table->getId()));
        $this->save($order);
    }

    private function changeAvailable(Product $product, bool $available): void
    {
        $product = $this->findAgain(Product::class, $product->getId());
        $product->setAvailable($available);
        $this->save($product);
    }

    private function payInDatabase(Order $order, string $amount): void
    {
        $em = static::getContainer()->get(EntityManagerInterface::class);

        $session = new CashSession();
        $session->setUser($em->getRepository(User::class)->findOneBy(['username' => 'sami']));
        $session->setOpeningAmount('100.000');
        $this->save($session);

        $payment = new CardPayment();
        $payment->setAmount($amount);
        $payment->setAuthorizationNumber('AUTH-123');
        $payment->setOrder($this->findAgain(Order::class, $order->getId()));
        $payment->setCashSession($session);
        $this->save($payment);
    }

    private function findAgain(string $class, int $id): object
    {
        return static::getContainer()->get(EntityManagerInterface::class)->find($class, $id);
    }
}
