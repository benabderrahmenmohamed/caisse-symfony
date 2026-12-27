<?php

namespace App\Tests;

use Symfony\Component\DomCrawler\Crawler;

/**
 * The parent of the tests that use the pages (Twig), like a person with a browser.
 */
abstract class PageTestCase extends ApiTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // When a page sends us to another page, we go there, like a browser
        $this->client->followRedirects();
    }

    // Opens a page and prints it
    protected function openPage(string $action, string $url): Crawler
    {
        $this->client->request('GET', $url);

        return $this->printPage($action, 'GET '.$url);
    }

    // Writes in the form of the page, and clicks on the button
    protected function sendForm(string $action, string $button, array $fields): Crawler
    {
        $this->client->submitForm($button, $fields);

        return $this->printPage($action, 'form "'.$button.'"');
    }

    // Clicks on the button of the form that has this address
    protected function clickButton(string $action, string $url): Crawler
    {
        $button = $this->client->getCrawler()->filter('form[action="'.$url.'"] button');
        $this->client->submit($button->form());

        return $this->printPage($action, 'POST '.$url);
    }

    // Logs in with the login page
    protected function logInOnPage(string $username, string $password = 'secret123'): Crawler
    {
        $this->openPage('Open the login page', '/login');

        return $this->sendForm('Log in: '.$username, 'Log in', ['username' => $username, 'password' => $password]);
    }

    private function printPage(string $action, string $request): Crawler
    {
        $crawler = $this->client->getCrawler();

        echo "\n\nACTION  : ".$action;
        echo "\nREQUEST : ".$request;
        echo "\nCODE    : ".$this->client->getResponse()->getStatusCode();
        echo "\nPAGE    : ".$this->client->getRequest()->getPathInfo();
        echo "\nTEXT    : ".$crawler->filter('main')->text('');

        return $crawler;
    }
}
