<?php

namespace App\Tests;

use App\Entity\CafeTable;
use App\Entity\Category;
use App\Entity\Order;
use App\Entity\OrderItem;
use App\Entity\Product;
use App\Enum\OrderStatusEnum;

class OrderTest extends ApiTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->loginAs($this->createUser('sami', 'ROLE_WAITER'));
    }

    public function testOpenOrder(): void
    {
        $table = $this->createTable(5);

        $order = $this->send('Open an order', 'POST', '/api/orders', '{"tableId":'.$table->getId().'}');

        $this->assertResponseStatusCodeSame(201);
        $this->assertSame('OPEN', $order['status']);
        $this->assertSame('sami', $order['waiter']);
        $this->assertSame(['id' => $table->getId(), 'number' => 5], $order['cafeTable']);
        $this->assertSame([], $order['items']);
        $this->assertSame('0.000', $order['total']);

        $saved = $this->send('Read it again', 'GET', '/api/orders/'.$order['id']);

        $this->assertResponseStatusCodeSame(200);
        $this->assertSame($order, $saved);
    }

    public function testWaiterNeverComesFromRequest(): void
    {
        $table = $this->createTable(1);

        $order = $this->send('Try to give another waiter', 'POST', '/api/orders', '{"tableId":'.$table->getId().',"waiter":"leila"}');

        $this->assertResponseStatusCodeSame(201);
        $this->assertSame('sami', $order['waiter']);
    }

    public function testAddProductsAndSeeTotal(): void
    {
        $espresso = $this->createProduct('Espresso', '2.100');
        $cake = $this->createProduct('Cake', '4.750');
        $url = '/api/orders/'.$this->createOrder(1)->getId();

        $order = $this->send('Add 3 espressos', 'POST', $url.'/items', '{"productId":'.$espresso->getId().',"quantity":3}');
        $this->assertResponseStatusCodeSame(201);
        $this->assertSame('6.300', $order['total']);

        $this->send('Add 2 cakes', 'POST', $url.'/items', '{"productId":'.$cake->getId().',"quantity":2}');
        $this->assertResponseStatusCodeSame(201);

        // 3 x 2.100 + 2 x 4.750 = 15.800
        $order = $this->send('See the total', 'GET', $url);
        $this->assertCount(2, $order['items']);
        $this->assertSame('15.800', $order['total']);
        $this->assertSame(['id' => $espresso->getId(), 'name' => 'Espresso'], $order['items'][0]['product']);
    }

    public function testListOrders(): void
    {
        $this->createOrder(1);
        $this->createOrder(2);

        $orders = $this->send('List the orders', 'GET', '/api/orders');

        $this->assertResponseStatusCodeSame(200);
        $this->assertCount(2, $orders);
    }

    public function testPriceNeverComesFromRequest(): void
    {
        $product = $this->createProduct('Espresso', '2.100');
        $url = '/api/orders/'.$this->createOrder(1)->getId();

        $order = $this->send('Try to give another price', 'POST', $url.'/items', '{"productId":'.$product->getId().',"quantity":1,"unitPrice":"0.001"}');

        $this->assertResponseStatusCodeSame(201);
        $this->assertSame('2.100', $order['items'][0]['unitPrice']);
        $this->assertSame('2.100', $order['total']);
    }

    public function testOrderKeepsOldPrice(): void
    {
        $product = $this->createProduct('Espresso', '2.100');
        $order = $this->createOrder(1);
        $this->createItem($order, $product);

        // Only an admin can do this
        $this->loginAs($this->createUser('admin', 'ROLE_ADMIN'));
        $this->send('Change the price of the product', 'PUT', '/api/products/'.$product->getId(), '{"name":"Espresso","price":"9.000","categoryId":'.$product->getCategory()->getId().'}');
        $this->assertResponseStatusCodeSame(200);

        $saved = $this->send('Check that the order did not change', 'GET', '/api/orders/'.$order->getId());
        $this->assertSame('2.100', $saved['total']);
    }

    public function testRemoveItem(): void
    {
        $order = $this->createOrder(1);
        $espresso = $this->createItem($order, $this->createProduct('Espresso', '2.100'));
        $this->createItem($order, $this->createProduct('Cake', '4.750'));

        $this->send('Remove the espresso', 'DELETE', '/api/orders/'.$order->getId().'/items/'.$espresso->getId());
        $this->assertResponseStatusCodeSame(204);

        $saved = $this->send('See the new total', 'GET', '/api/orders/'.$order->getId());
        $this->assertCount(1, $saved['items']);
        $this->assertSame('4.750', $saved['total']);
    }

    public function testRefuseToRemoveItemOfAnotherOrder(): void
    {
        $order = $this->createOrder(1);
        $otherOrder = $this->createOrder(2);
        $item = $this->createItem($otherOrder, $this->createProduct('Espresso', '2.100'));

        $error = $this->send('Remove an item of another order', 'DELETE', '/api/orders/'.$order->getId().'/items/'.$item->getId());

        $this->assertResponseStatusCodeSame(404);
        $this->assertSame('Item not found in this order.', $error['message']);

        $saved = $this->send('Check that the item is still there', 'GET', '/api/orders/'.$otherOrder->getId());
        $this->assertCount(1, $saved['items']);
    }

    public function testOnlyOneOpenOrderPerTable(): void
    {
        $order = $this->createOrder(1);
        $body = '{"tableId":'.$order->getCafeTable()->getId().'}';

        $error = $this->send('Open a second order on the same table', 'POST', '/api/orders', $body);
        $this->assertResponseStatusCodeSame(409);
        $this->assertSame('This table already has an open order.', $error['message']);

        $cancelled = $this->send('Cancel the first order', 'PUT', '/api/orders/'.$order->getId().'/cancel');
        $this->assertResponseStatusCodeSame(200);
        $this->assertSame('CANCELLED', $cancelled['status']);

        $this->send('Now the table is free', 'POST', '/api/orders', $body);
        $this->assertResponseStatusCodeSame(201);
    }

    public function testRefuseToChangeClosedOrder(): void
    {
        $product = $this->createProduct('Espresso', '2.100');
        $paid = $this->createOrder(1, OrderStatusEnum::Paid);
        $cancelled = $this->createOrder(2, OrderStatusEnum::Cancelled);
        $items = [
            [$paid->getId(), $this->createItem($paid, $product)->getId(), 'PAID'],
            [$cancelled->getId(), $this->createItem($cancelled, $product)->getId(), 'CANCELLED'],
        ];

        foreach ($items as [$orderId, $itemId, $status]) {
            $url = '/api/orders/'.$orderId;

            $error = $this->send('Add a product to a '.$status.' order', 'POST', $url.'/items', '{"productId":'.$product->getId().',"quantity":1}');
            $this->assertResponseStatusCodeSame(409);
            $this->assertSame('This order is '.$status.', so it cannot be changed.', $error['message']);

            $this->send('Remove an item of a '.$status.' order', 'DELETE', $url.'/items/'.$itemId);
            $this->assertResponseStatusCodeSame(409);

            $this->send('Cancel a '.$status.' order', 'PUT', $url.'/cancel');
            $this->assertResponseStatusCodeSame(409);

            $saved = $this->send('Check that the order did not change', 'GET', $url);
            $this->assertSame($status, $saved['status']);
            $this->assertCount(1, $saved['items']);
        }
    }

    public function testRefuseUnavailableProduct(): void
    {
        $product = $this->createProduct('Espresso', '2.100', false);
        $url = '/api/orders/'.$this->createOrder(1)->getId();

        $error = $this->send('Order a product that is not available', 'POST', $url.'/items', '{"productId":'.$product->getId().',"quantity":1}');

        $this->assertResponseStatusCodeSame(409);
        $this->assertSame('This product is not available.', $error['message']);
        $this->assertSame([], $this->send('Check that the order is empty', 'GET', $url)['items']);
    }

    public function testRefuseWrongData(): void
    {
        $productId = $this->createProduct('Espresso', '2.100')->getId();
        $order = $this->createOrder(1);
        $url = '/api/orders/'.$order->getId().'/items';

        $wrongOrders = [
            '{}',
            '{"tableId":"one"}',
            '{"tableId":',
        ];

        foreach ($wrongOrders as $body) {
            $this->send('Open with wrong data', 'POST', '/api/orders', $body);
            $this->assertResponseStatusCodeSame(400);
        }

        $wrongItems = [
            '{"quantity":1}',
            '{"productId":'.$productId.'}',
            '{"productId":'.$productId.',"quantity":0}',
            '{"productId":'.$productId.',"quantity":-1}',
            '{"productId":'.$productId.',"quantity":1.5}',
            '{"productId":'.$productId.',"quantity":101}',
            '{"productId":',
        ];

        foreach ($wrongItems as $body) {
            $this->send('Add with wrong data', 'POST', $url, $body);
            $this->assertResponseStatusCodeSame(400);
        }

        $orders = $this->send('Check that nothing was saved', 'GET', '/api/orders');
        $this->assertCount(1, $orders);
        $this->assertSame([], $orders[0]['items']);
    }

    public function testNotFound(): void
    {
        $url = '/api/orders/'.$this->createOrder(1)->getId();

        $error = $this->send('Read an order that does not exist', 'GET', '/api/orders/999999');
        $this->assertResponseStatusCodeSame(404);
        $this->assertSame('Order not found.', $error['message']);

        $error = $this->send('Open on a table that does not exist', 'POST', '/api/orders', '{"tableId":999999}');
        $this->assertResponseStatusCodeSame(404);
        $this->assertSame('Table not found.', $error['message']);

        $error = $this->send('Add a product that does not exist', 'POST', $url.'/items', '{"productId":999999,"quantity":1}');
        $this->assertResponseStatusCodeSame(404);
        $this->assertSame('Product not found.', $error['message']);
    }

    public function testRefuseToDeleteOrderedProduct(): void
    {
        $product = $this->createProduct('Espresso', '2.100');
        $this->createItem($this->createOrder(1), $product);

        // Only an admin can do this
        $this->loginAs($this->createUser('admin', 'ROLE_ADMIN'));
        $error = $this->send('Delete a product already ordered', 'DELETE', '/api/products/'.$product->getId());
        $this->assertResponseStatusCodeSame(409);
        $this->assertSame('This product was already ordered, so it cannot be deleted.', $error['message']);

        $this->send('Check that the product is still there', 'GET', '/api/products/'.$product->getId());
        $this->assertResponseStatusCodeSame(200);
    }

    public function testRefuseToDeleteTableWithOrders(): void
    {
        $tableId = $this->createOrder(1)->getCafeTable()->getId();

        // Only an admin can do this
        $this->loginAs($this->createUser('admin', 'ROLE_ADMIN'));
        $error = $this->send('Delete a table that has an order', 'DELETE', '/api/tables/'.$tableId);
        $this->assertResponseStatusCodeSame(409);
        $this->assertSame('This table has orders, so it cannot be deleted.', $error['message']);

        $this->send('Check that the table is still there', 'GET', '/api/tables/'.$tableId);
        $this->assertResponseStatusCodeSame(200);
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

    private function createOrder(int $tableNumber, OrderStatusEnum $status = OrderStatusEnum::Open): Order
    {
        $order = new Order();
        $order->setWaiter('sami');
        $order->setCafeTable($this->createTable($tableNumber));
        $order->setStatus($status);
        $this->save($order);

        return $order;
    }

    private function createItem(Order $order, Product $product): OrderItem
    {
        $item = new OrderItem();
        $item->setProduct($product);
        $item->setQuantity(1);
        $item->setUnitPrice($product->getPrice());
        $order->addItem($item);
        $this->save($item);

        return $item;
    }
}
