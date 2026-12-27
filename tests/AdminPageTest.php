<?php

namespace App\Tests;

use App\Entity\CafeTable;
use App\Entity\Category;
use App\Entity\Product;

class AdminPageTest extends PageTestCase
{
    // ---------- What works ----------

    public function testLoginShowsProductsToAdmin(): void
    {
        $this->logInAsAdmin();

        $this->assertRouteSame('admin_product_list');
        $this->assertSelectorTextContains('main', 'The menu is empty.');
    }

    public function testCategoryPages(): void
    {
        $id = $this->createCategory('Drinks')->getId();
        $this->logInAsAdmin();

        $this->openPage('Open the form', '/admin/categories/new');
        $this->sendForm('Create a category', 'Save', ['category[title]' => 'Cakes', 'category[description]' => 'Homemade']);
        $this->assertRouteSame('admin_category_list');
        $this->assertSelectorTextSame('.success', 'The category is created.');
        $this->assertSelectorTextContains('table', 'Homemade');

        $page = $this->openPage('Open the category', '/admin/categories/'.$id.'/edit');
        $this->assertSame('Drinks', $page->filter('#category_title')->attr('value'));
        $this->sendForm('Change it', 'Save', ['category[title]' => 'Hot drinks']);
        $this->assertSelectorTextContains('table', 'Hot drinks');

        $this->clickButton('Delete it', '/admin/categories/'.$id.'/delete');
        $this->assertSelectorTextSame('.success', 'The category is deleted.');
        $this->assertSelectorTextNotContains('table', 'Hot drinks');
    }

    public function testProductPages(): void
    {
        $category = $this->createCategory('Drinks');
        $id = $this->createProduct('Tea', $category)->getId();
        $this->logInAsAdmin();

        $this->openPage('Open the form', '/admin/products/new');
        $this->sendForm('Create a product', 'Save', [
            'product[name]' => 'Coffee',
            'product[price]' => '2.5',
            'product[categoryId]' => $category->getId(),
        ]);
        $this->assertRouteSame('admin_product_list');
        $this->assertSelectorTextSame('h2', 'Drinks');
        $this->assertSelectorTextContains('.menu', 'Coffee 2.500');

        $page = $this->openPage('Open the tea', '/admin/products/'.$id.'/edit');
        $this->assertSame('1.200', $page->filter('#product_price')->attr('value'));
        $this->assertSame((string) $category->getId(), $page->filter('#product_categoryId option[selected]')->attr('value'));
        $this->sendForm('The tea is not available', 'Save', ['product[available]' => false]);
        $this->assertSelectorTextContains('.menu', 'Tea (not available) 1.200');

        $this->clickButton('Delete the tea', '/admin/products/'.$id.'/delete');
        $this->assertSelectorTextNotContains('.menu', 'Tea');
    }

    public function testTablePages(): void
    {
        $this->logInAsAdmin();

        $this->openPage('Open the form', '/admin/tables/new');
        $page = $this->sendForm('Create a table', 'Save', ['cafe_table[number]' => 7, 'cafe_table[seats]' => 4]);
        $this->assertSelectorTextSame('.success', 'The table is created.');

        $url = $page->filter('td a')->attr('href');
        $this->openPage('Open the table', $url);
        $this->sendForm('Change the seats', 'Save', ['cafe_table[seats]' => 6]);
        $this->assertSelectorTextContains('table', '7 6');

        $this->clickButton('Delete the table', str_replace('/edit', '/delete', $url));
        $this->assertSelectorTextContains('table', 'No table yet.');
    }

    public function testUserPages(): void
    {
        $this->logInAsAdmin();

        // The checkboxes: 0 = Admin, 1 = Waiter, 2 = Cashier
        $this->openPage('Open the form', '/admin/users/new');
        $page = $this->sendForm('Create a user', 'Save', [
            'user[username]' => 'sami',
            'user[email]' => 'sami@cafe.tn',
            'user[password]' => 'secret123',
            'user[roles][1]' => true,
        ]);
        $this->assertSelectorTextSame('.success', 'The user is created.');
        $this->assertSelectorTextContains('table', 'sami sami@cafe.tn Waiter');

        $this->openPage('Open sami', $page->filter('a[aria-label="Edit sami"]')->attr('href'));
        $this->sendForm('Add a role, without a password', 'Save', ['user[roles][2]' => true]);
        $this->assertSelectorTextContains('table', 'Waiter, Cashier');

        // The old password still works
        $this->openPage('Log out', '/logout');
        $this->logInOnPage('sami');
        $this->assertSelectorTextSame('h1', 'Hello sami');
    }

    // ---------- What must be refused ----------

    public function testRefuseWrongData(): void
    {
        $category = $this->createCategory('Drinks');
        $this->createTable(7);
        $this->logInAsAdmin();

        $this->openPage('Open the form', '/admin/categories/new');
        $this->sendForm('A category without a title', 'Save', ['category[title]' => '']);
        $this->assertSelectorTextSame('.form ul', 'The title is required.');

        $this->openPage('Open the form', '/admin/products/new');
        $page = $this->sendForm('A product with a wrong price', 'Save', [
            'product[name]' => 'Coffee',
            'product[price]' => '2,5',
            'product[categoryId]' => $category->getId(),
        ]);
        $this->assertSelectorTextSame('.form ul', 'The price must look like "2.500".');
        // The form keeps what we wrote
        $this->assertSame('Coffee', $page->filter('#product_name')->attr('value'));

        $this->openPage('Open the form', '/admin/tables/new');
        $this->sendForm('A table with the same number', 'Save', ['cafe_table[number]' => 7, 'cafe_table[seats]' => 4]);
        $this->assertSelectorTextSame('.form ul', 'This table number already exists.');

        $this->openPage('Open the form', '/admin/users/new');
        $this->sendForm('A user with a short password', 'Save', [
            'user[username]' => 'sami',
            'user[email]' => 'sami@cafe.tn',
            'user[password]' => 'short',
            'user[roles][1]' => true,
        ]);
        $this->assertSelectorTextSame('.form ul', 'The password is required (8 to 72 characters).');
    }

    public function testRefuseToDeleteCategoryWithProducts(): void
    {
        $category = $this->createCategory('Drinks');
        $this->createProduct('Tea', $category);
        $this->logInAsAdmin();

        $this->openPage('Open the categories', '/admin/categories');
        $this->clickButton('Delete a category that has products', '/admin/categories/'.$category->getId().'/delete');

        $this->assertSelectorTextSame('.error', 'This category has products, so it cannot be deleted.');
        $this->assertSelectorTextContains('table', 'Drinks');
    }

    public function testMistakeOnOwnAccountKeepsLogin(): void
    {
        $this->createUser('sami', 'ROLE_WAITER');
        $this->logInAsAdmin();

        $page = $this->openPage('Open the users', '/admin/users');
        $this->openPage('Open my own account', $page->filter('a[aria-label="Edit admin"]')->attr('href'));
        $this->sendForm('Take the username of sami', 'Save', ['user[username]' => 'sami']);
        $this->assertSelectorTextSame('.form ul', 'This username already exists.');

        $this->openPage('Open the users again', '/admin/users');
        $this->assertRouteSame('admin_user_list');
        $this->assertSelectorTextSame('.user', 'admin');
    }

    public function testRefuseDeleteWithoutCsrfToken(): void
    {
        $url = '/admin/categories/'.$this->createCategory('Drinks')->getId().'/delete';
        $this->logInAsAdmin();

        $this->client->request('POST', $url);
        $this->assertResponseStatusCodeSame(403);

        // A simple link cannot delete
        $this->client->request('GET', $url);
        $this->assertResponseStatusCodeSame(405);

        $this->openPage('Check that it is still here', '/admin/categories');
        $this->assertSelectorTextContains('table', 'Drinks');
    }

    public function testOnlyAdminCanOpenAdminPages(): void
    {
        $urls = ['/admin/products', '/admin/categories/new', '/admin/tables', '/admin/users'];

        foreach ($urls as $url) {
            $this->openPage('Without a login', $url);
            $this->assertRouteSame('app_login');
        }

        foreach (['ROLE_WAITER', 'ROLE_CASHIER'] as $role) {
            $user = $this->createUser(strtolower($role), $role);
            $this->client->loginUser($user);

            foreach ($urls as $url) {
                $this->client->request('GET', $url);
                echo "\n".$role.' opens '.$url.' : '.$this->client->getResponse()->getStatusCode();
                $this->assertResponseStatusCodeSame(403);
            }
        }
    }

    public function testNotFound(): void
    {
        $this->logInAsAdmin();

        $this->client->request('GET', '/admin/products/999999/edit');

        $this->assertResponseStatusCodeSame(404);
    }

    private function logInAsAdmin(): void
    {
        $this->createUser('admin', 'ROLE_ADMIN');
        $this->logInOnPage('admin');
    }

    // The next methods put data in the database

    private function createCategory(string $title): Category
    {
        $category = new Category();
        $category->setTitle($title);
        $this->save($category);

        return $category;
    }

    private function createProduct(string $name, Category $category): Product
    {
        $product = new Product();
        $product->setName($name);
        $product->setPrice('1.200');
        $product->setCategory($category);
        $this->save($product);

        return $product;
    }

    private function createTable(int $number): void
    {
        $table = new CafeTable();
        $table->setNumber($number);
        $table->setSeats(4);
        $this->save($table);
    }
}
