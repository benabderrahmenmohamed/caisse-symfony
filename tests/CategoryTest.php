<?php

namespace App\Tests;

use App\Entity\Category;
use Doctrine\ORM\EntityManagerInterface;

class CategoryTest extends ApiTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->loginAs($this->createUser('admin', 'ROLE_ADMIN'));
    }

    public function testCreateCategory(): void
    {
        $category = $this->send('Create a category', 'POST', '/api/categories', '{"title":"Hot drinks","description":"Coffee and tea"}');

        $this->assertResponseStatusCodeSame(201);
        $this->assertSame('Hot drinks', $category['title']);
        $this->assertSame('Coffee and tea', $category['description']);

        // We read it again to be sure that it is in the database
        $saved = $this->send('Read it again', 'GET', '/api/categories/'.$category['id']);

        $this->assertResponseStatusCodeSame(200);
        $this->assertSame($category, $saved);
    }

    public function testListCategories(): void
    {
        $this->createCategory('Hot drinks');
        $this->createCategory('Cakes');

        $categories = $this->send('List the categories', 'GET', '/api/categories');

        $this->assertResponseStatusCodeSame(200);
        $this->assertCount(2, $categories);
    }

    public function testUpdateCategory(): void
    {
        $id = $this->createCategory('Hot drink');

        $this->send('Change the title', 'PUT', '/api/categories/'.$id, '{"title":"Hot drinks"}');
        $this->assertResponseStatusCodeSame(200);

        $saved = $this->send('Read it again', 'GET', '/api/categories/'.$id);
        $this->assertSame('Hot drinks', $saved['title']);
    }

    public function testDeleteCategory(): void
    {
        $id = $this->createCategory('Cakes');

        $this->send('Delete the category', 'DELETE', '/api/categories/'.$id);
        $this->assertResponseStatusCodeSame(204);

        $this->send('Read the deleted category', 'GET', '/api/categories/'.$id);
        $this->assertResponseStatusCodeSame(404);
    }

    public function testRefuseEmptyTitle(): void
    {
        $error = $this->send('Create without a title', 'POST', '/api/categories', '{"title":""}');

        $this->assertResponseStatusCodeSame(400);
        $this->assertSame('The title is required.', $error['message']);

        $this->assertSame([], $this->send('Check that nothing was saved', 'GET', '/api/categories'));
    }

    public function testRefuseTitleThatIsNotText(): void
    {
        $error = $this->send('Create with a list as title', 'POST', '/api/categories', '{"title":["Cakes"]}');

        $this->assertResponseStatusCodeSame(400);
        $this->assertSame('The title must be a text.', $error['message']);
    }

    public function testRefuseWrongJson(): void
    {
        $error = $this->send('Send wrong JSON', 'POST', '/api/categories', '{"title":');

        $this->assertResponseStatusCodeSame(400);
        $this->assertSame('The JSON is not valid.', $error['message']);
    }

    public function testRefuseWrongUpdate(): void
    {
        $id = $this->createCategory('Cakes');

        $this->send('Update with an empty title', 'PUT', '/api/categories/'.$id, '{"title":""}');
        $this->assertResponseStatusCodeSame(400);

        $saved = $this->send('Check that the title did not change', 'GET', '/api/categories/'.$id);
        $this->assertSame('Cakes', $saved['title']);
    }

    public function testCategoryNotFound(): void
    {
        $error = $this->send('Read a category that does not exist', 'GET', '/api/categories/999999');

        $this->assertResponseStatusCodeSame(404);
        $this->assertSame('Category not found.', $error['message']);
    }

    // Puts a category in the database and returns its id
    private function createCategory(string $title): int
    {
        $category = new Category();
        $category->setTitle($title);

        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->persist($category);
        $em->flush();

        return $category->getId();
    }
}
