<?php

namespace App\Tests;

use App\Entity\Category;
use App\Entity\Product;
use Doctrine\ORM\EntityManagerInterface;

class ProductTest extends ApiTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->loginAs($this->createUser('admin', 'ROLE_ADMIN'));
    }

    public function testCreateProduct(): void
    {
        $category = $this->createCategory('Hot drinks');

        $product = $this->send('Create a product', 'POST', '/api/products', '{"name":"Espresso","price":"2.5","description":"Small coffee","categoryId":'.$category->getId().'}');

        $this->assertResponseStatusCodeSame(201);
        $this->assertSame('Espresso', $product['name']);
        $this->assertSame('2.500', $product['price']);
        $this->assertTrue($product['available']);
        // The category is in the JSON, but without its products: no infinite loop
        $this->assertSame(['id' => $category->getId(), 'title' => 'Hot drinks'], $product['category']);

        $saved = $this->send('Read it again', 'GET', '/api/products/'.$product['id']);

        $this->assertResponseStatusCodeSame(200);
        $this->assertSame($product, $saved);
    }

    public function testListProducts(): void
    {
        $category = $this->createCategory('Hot drinks');
        $this->createProduct('Espresso', $category);
        $this->createProduct('Tea', $category);

        $products = $this->send('List the products', 'GET', '/api/products');

        $this->assertResponseStatusCodeSame(200);
        $this->assertCount(2, $products);
    }

    public function testUpdateProduct(): void
    {
        $drinks = $this->createCategory('Hot drinks');
        $cakes = $this->createCategory('Cakes');
        $id = $this->createProduct('Cake', $drinks)->getId();

        $this->send('Change the product', 'PUT', '/api/products/'.$id, '{"name":"Chocolate cake","price":"4.750","available":false,"categoryId":'.$cakes->getId().'}');
        $this->assertResponseStatusCodeSame(200);

        $saved = $this->send('Read it again', 'GET', '/api/products/'.$id);
        $this->assertSame('Chocolate cake', $saved['name']);
        $this->assertSame('4.750', $saved['price']);
        $this->assertFalse($saved['available']);
        $this->assertSame('Cakes', $saved['category']['title']);

        $saved = $this->send('Change it without "available"', 'PUT', '/api/products/'.$id, '{"name":"Cake","price":"4.750","categoryId":'.$cakes->getId().'}');
        $this->assertFalse($saved['available']);
    }

    public function testDeleteProduct(): void
    {
        $id = $this->createProduct('Tea', $this->createCategory('Hot drinks'))->getId();

        $this->send('Delete the product', 'DELETE', '/api/products/'.$id);
        $this->assertResponseStatusCodeSame(204);

        $this->send('Read the deleted product', 'GET', '/api/products/'.$id);
        $this->assertResponseStatusCodeSame(404);
    }

    public function testRefuseWrongPrices(): void
    {
        $categoryId = $this->createCategory('Hot drinks')->getId();

        // Without quotes, 2.5 is a float
        $wrongPrices = ['2.5', '""', '"abc"', '"-1.000"', '"0.000"', '"2.5005"', '"12345678"', '"2.500\n"'];

        foreach ($wrongPrices as $price) {
            $this->send('Create with the price '.$price, 'POST', '/api/products', '{"name":"Tea","price":'.$price.',"categoryId":'.$categoryId.'}');
            $this->assertResponseStatusCodeSame(400);
        }

        $this->assertSame([], $this->send('Check that nothing was saved', 'GET', '/api/products'));
    }

    public function testRefuseWrongData(): void
    {
        $categoryId = $this->createCategory('Hot drinks')->getId();

        $error = $this->send('Create without a name', 'POST', '/api/products', '{"price":"2.500","categoryId":'.$categoryId.'}');
        $this->assertResponseStatusCodeSame(400);
        $this->assertSame('The name is required.', $error['message']);

        $error = $this->send('Create with a wrong "available"', 'POST', '/api/products', '{"name":"Tea","price":"2.500","available":"yes","categoryId":'.$categoryId.'}');
        $this->assertResponseStatusCodeSame(400);
        $this->assertSame('Available must be true or false.', $error['message']);

        $this->send('Create without a category', 'POST', '/api/products', '{"name":"Tea","price":"2.500"}');
        $this->assertResponseStatusCodeSame(400);

        $this->send('Send wrong JSON', 'POST', '/api/products', '{"name":');
        $this->assertResponseStatusCodeSame(400);
    }

    public function testCategoryOfProductNotFound(): void
    {
        $error = $this->send('Create with a category that does not exist', 'POST', '/api/products', '{"name":"Tea","price":"2.500","categoryId":999999}');

        $this->assertResponseStatusCodeSame(404);
        $this->assertSame('Category not found.', $error['message']);
    }

    public function testProductNotFound(): void
    {
        $error = $this->send('Read a product that does not exist', 'GET', '/api/products/999999');

        $this->assertResponseStatusCodeSame(404);
        $this->assertSame('Product not found.', $error['message']);
    }

    public function testRefuseToDeleteCategoryWithProducts(): void
    {
        $category = $this->createCategory('Hot drinks');
        $this->createProduct('Tea', $category);

        $error = $this->send('Delete a category that has a product', 'DELETE', '/api/categories/'.$category->getId());
        $this->assertResponseStatusCodeSame(409);
        $this->assertSame('This category has products, so it cannot be deleted.', $error['message']);

        $this->send('Check that the category is still there', 'GET', '/api/categories/'.$category->getId());
        $this->assertResponseStatusCodeSame(200);
    }

    // Puts a category in the database
    private function createCategory(string $title): Category
    {
        $category = new Category();
        $category->setTitle($title);

        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->persist($category);
        $em->flush();

        return $category;
    }

    // Puts a product in the database
    private function createProduct(string $name, Category $category): Product
    {
        $product = new Product();
        $product->setName($name);
        $product->setPrice('2.500');
        $product->setCategory($category);

        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->persist($product);
        $em->flush();

        return $product;
    }
}
