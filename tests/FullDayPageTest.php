<?php

namespace App\Tests;

use Symfony\Component\DomCrawler\Crawler;

/**
 * The same day as FullDayTest, but only with the pages, like a person with a browser.
 * Only the first admin is created directly.
 */
class FullDayPageTest extends PageTestCase
{
    public function testFullDay(): void
    {
        $this->createUser('admin', 'ROLE_ADMIN');

        // ---------- 1. The admin prepares the cafe ----------
        $this->logInOnPage('admin');

        // The checkboxes: 1 = Waiter, 2 = Cashier
        $this->fillPage('Create the waiter', '/admin/users/new', ['user[username]' => 'sami', 'user[email]' => 'sami@cafe.tn', 'user[password]' => 'secret123', 'user[roles][1]' => true]);
        $this->fillPage('Create the cashier', '/admin/users/new', ['user[username]' => 'leila', 'user[email]' => 'leila@cafe.tn', 'user[password]' => 'secret123', 'user[roles][2]' => true]);
        $this->fillPage('Create a category', '/admin/categories/new', ['category[title]' => 'Drinks']);
        $this->createProduct('Coffee', '2.500');
        $this->createProduct('Tea', '1.200');
        $this->fillPage('Create table 1', '/admin/tables/new', ['cafe_table[number]' => 1, 'cafe_table[seats]' => 4]);
        $this->fillPage('Create table 2', '/admin/tables/new', ['cafe_table[number]' => 2, 'cafe_table[seats]' => 2]);

        // ---------- 2. The waiter and the cashier open their cash sessions ----------
        $this->changeUser('leila');
        $this->fillPage('Leila opens a session', '/cash-sessions/new', ['open_session[openingAmount]' => '100']);
        $this->changeUser('sami');
        $this->fillPage('Sami opens a session', '/cash-sessions/new', ['open_session[openingAmount]' => '20']);

        // ---------- 3. Table 1: one order, two payments ----------
        $order1 = $this->openOrder(1);
        $this->assertSelectorTextContains('main', 'OPEN, opened by sami');
        $this->addProduct('Coffee - 2.500', 3);
        $this->assertSelectorTextSame('.total', 'Total 7.500');

        // 7.500 - 5.000 = 2.500 to pay
        $this->changeUser('leila');
        $this->openPage('Leila opens the order', $order1);
        $this->client->clickLink('Pay by cash');
        $this->sendForm('Leila takes 5.000 in cash', 'Save', ['cash_payment[amount]' => '5', 'cash_payment[amountGiven]' => '10']);
        $this->assertSelectorTextSame('.success', 'The payment is saved. Change to give back: 5.000');
        $this->assertSelectorTextContains('.payments', 'Left to pay 2.500');

        // 2.500 + 1.200 = 3.700 to pay. After a payment, we can only add products.
        $this->changeUser('sami');
        $this->openPage('Sami opens the order', $order1);
        $this->assertSelectorNotExists('.delete');
        $this->addProduct('Tea - 1.200', 1);
        $this->assertSelectorTextSame('.total', 'Total 8.700');

        $this->changeUser('leila');
        $this->openPage('Leila opens the order again', $order1);
        $this->client->clickLink('Pay by card');
        $this->assertSame('3.700', $this->client->getCrawler()->filter('#card_payment_amount')->attr('value'));
        $this->sendForm('Leila takes the rest by card', 'Save', ['card_payment[authorizationNumber]' => 'AUTH-1']);
        $this->assertSelectorTextContains('main', 'PAID, opened by sami');

        // ---------- 4. The price of the coffee changes ----------
        $this->changeUser('admin');
        $page = $this->openPage('Open the products', '/admin/products');
        $this->openPage('Open the coffee', $page->filter('a[aria-label="Edit Coffee"]')->attr('href'));
        $this->sendForm('Change the price of the coffee', 'Save', ['product[price]' => '3']);
        $this->assertSelectorTextContains('.menu', 'Coffee 3.000');

        // ---------- 5. Table 1 is free again: a new order with the new price ----------
        $this->changeUser('sami');
        $this->openOrder(1);
        $this->addProduct('Coffee - 3.000', 1);
        $this->assertSelectorTextSame('.total', 'Total 3.000');
        $this->client->clickLink('Pay by cash');
        $this->sendForm('Sami takes 3.000 in cash', 'Save', ['cash_payment[amountGiven]' => '5']);
        $this->assertSelectorTextSame('.success', 'The payment is saved. Change to give back: 2.000');

        // ---------- 6. Table 2: the customers leave ----------
        $this->openOrder(2);
        $this->sendForm('Cancel the order', 'Cancel the order', []);
        $this->assertSelectorTextContains('main', 'CANCELLED, opened by sami');

        // ---------- 7. The evening: everybody counts the money ----------
        // Sami: 20.000 + 3.000 = 23.000
        $this->closeSession('23');
        $this->assertSelectorTextContains('.drawer', 'Expected (start + cash payments) 23.000');
        $this->assertSelectorTextSame('.total', 'Difference 0.000');

        // Leila: 100.000 + 5.000 = 105.000 (the card is not in the drawer), and 0.500 is missing
        $this->changeUser('leila');
        $this->closeSession('104.5');
        $this->assertSelectorTextContains('.drawer', 'Expected (start + cash payments) 105.000');
        $this->assertSelectorTextSame('.total', 'Difference -0.500 money is missing');

        // ---------- 8. The admin checks the day ----------
        $this->changeUser('admin');
        $page = $this->openPage('The two tables are free', '/orders');
        $this->assertSame(['free', 'free'], $page->filter('td.note')->extract(['_text']));

        // The first order keeps the old price of the coffee
        $this->openPage('Open the first order', $order1);
        $this->assertSelectorTextContains('.menu', '3 x Coffee 2.500 7.500');
        $this->assertSelectorTextSame('.total', 'Total 8.700');

        // The newest session first: sami, then leila
        $page = $this->openPage('Open the cash sessions', '/cash-sessions');
        $this->assertSame(['0.000', '-0.500'], $page->filter('td.price')->extract(['_text']));
    }

    // Logs out, and logs in with another user
    private function changeUser(string $username): void
    {
        $this->openPage('Log out', '/logout');
        $this->logInOnPage($username);
        $this->assertSelectorTextSame('.user', $username);
    }

    // Opens a page, fills its form and saves. It must work.
    private function fillPage(string $action, string $url, array $fields): void
    {
        $this->openPage('Open the form', $url);
        $this->sendForm($action, 'Save', $fields);
        $this->assertSelectorExists('.success');
    }

    private function createProduct(string $name, string $price): void
    {
        $page = $this->openPage('Open the form', '/admin/products/new');
        $this->sendForm('Create the product '.$name, 'Save', [
            'product[name]' => $name,
            'product[price]' => $price,
            'product[categoryId]' => $this->findOption($page, 'Drinks'),
        ]);
        $this->assertSelectorTextContains('.menu', $name.' '.$price);
    }

    // Returns the address of the new order
    private function openOrder(int $tableNumber): string
    {
        $page = $this->openPage('Open the tables', '/orders');
        $button = $page->filter('button[aria-label="Open an order for table '.$tableNumber.'"]');
        $this->clickButton('Open an order at table '.$tableNumber, $button->closest('form')->attr('action'));
        $this->assertSelectorTextSame('h1', 'Table '.$tableNumber);

        return $this->client->getRequest()->getPathInfo();
    }

    private function addProduct(string $option, int $quantity): void
    {
        $this->sendForm('Add '.$quantity.' x '.$option, 'Add', [
            'order_item[productId]' => $this->findOption($this->client->getCrawler(), $option),
            'order_item[quantity]' => $quantity,
        ]);
        $this->assertSelectorTextSame('.success', 'The product is added.');
    }

    private function closeSession(string $countedAmount): void
    {
        $this->openPage('Open the cash sessions', '/cash-sessions');
        $this->client->clickLink('My open session');
        $this->sendForm('Close the session', 'Close', ['close_session[countedAmount]' => $countedAmount]);
        $this->assertSelectorTextSame('.success', 'The cash session is closed.');
    }

    // The value of an option in a list, from the text that the user sees
    private function findOption(Crawler $page, string $text): string
    {
        return $page->filterXPath('//option[normalize-space()="'.$text.'"]')->attr('value');
    }
}
