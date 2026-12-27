<?php

namespace App\Tests;

use App\Entity\CafeTable;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;

class CafeTableTest extends ApiTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->loginAs($this->createUser('admin', 'ROLE_ADMIN'));
    }

    public function testCreateTable(): void
    {
        $table = $this->send('Create a table', 'POST', '/api/tables', '{"number":5,"seats":4}');

        $this->assertResponseStatusCodeSame(201);
        $this->assertSame(5, $table['number']);
        $this->assertSame(4, $table['seats']);

        $saved = $this->send('Read it again', 'GET', '/api/tables/'.$table['id']);

        $this->assertResponseStatusCodeSame(200);
        $this->assertSame($table, $saved);
    }

    public function testListTables(): void
    {
        $this->createTable(1);
        $this->createTable(2);

        $tables = $this->send('List the tables', 'GET', '/api/tables');

        $this->assertResponseStatusCodeSame(200);
        $this->assertCount(2, $tables);
    }

    public function testUpdateTable(): void
    {
        $id = $this->createTable(1);

        $this->send('Change the number and the seats', 'PUT', '/api/tables/'.$id, '{"number":10,"seats":6}');
        $this->assertResponseStatusCodeSame(200);

        $saved = $this->send('Read it again', 'GET', '/api/tables/'.$id);
        $this->assertSame(10, $saved['number']);
        $this->assertSame(6, $saved['seats']);
    }

    public function testUpdateSeatsAndKeepNumber(): void
    {
        $id = $this->createTable(1);

        $table = $this->send('Change only the seats', 'PUT', '/api/tables/'.$id, '{"number":1,"seats":8}');

        $this->assertResponseStatusCodeSame(200);
        $this->assertSame(1, $table['number']);
        $this->assertSame(8, $table['seats']);
    }

    public function testDeleteTable(): void
    {
        $id = $this->createTable(1);

        $this->send('Delete the table', 'DELETE', '/api/tables/'.$id);
        $this->assertResponseStatusCodeSame(204);

        $this->send('Read the deleted table', 'GET', '/api/tables/'.$id);
        $this->assertResponseStatusCodeSame(404);
    }

    public function testRefuseToCreateSameNumber(): void
    {
        $this->createTable(1);

        $error = $this->send('Create a second table number 1', 'POST', '/api/tables', '{"number":1,"seats":2}');

        $this->assertResponseStatusCodeSame(409);
        $this->assertSame('This table number already exists.', $error['message']);

        $this->assertCount(1, $this->send('Check that there is only one table', 'GET', '/api/tables'));
    }

    public function testRefuseToUpdateToSameNumber(): void
    {
        $this->createTable(1);
        $id = $this->createTable(2);

        $error = $this->send('Give the number 1 to table 2', 'PUT', '/api/tables/'.$id, '{"number":1,"seats":4}');

        $this->assertResponseStatusCodeSame(409);
        $this->assertSame('This table number already exists.', $error['message']);

        $saved = $this->send('Check that the number did not change', 'GET', '/api/tables/'.$id);
        $this->assertSame(2, $saved['number']);
    }

    // Without the service: the database refuses it too
    public function testDatabaseRefusesSameNumber(): void
    {
        $this->createTable(1);

        $this->expectException(UniqueConstraintViolationException::class);
        $this->createTable(1);
    }

    public function testRefuseWrongData(): void
    {
        $wrongData = [
            '{"seats":4}',
            '{"number":1}',
            '{"number":"one","seats":4}',
            '{"number":1.5,"seats":4}',
            '{"number":0,"seats":4}',
            '{"number":1001,"seats":4}',
            '{"number":1,"seats":0}',
            '{"number":1,"seats":101}',
            '{"number":',
        ];

        foreach ($wrongData as $body) {
            $this->send('Create with wrong data', 'POST', '/api/tables', $body);
            $this->assertResponseStatusCodeSame(400);
        }

        $this->assertSame([], $this->send('Check that nothing was saved', 'GET', '/api/tables'));
    }

    public function testTableNotFound(): void
    {
        $error = $this->send('Read a table that does not exist', 'GET', '/api/tables/999999');

        $this->assertResponseStatusCodeSame(404);
        $this->assertSame('Table not found.', $error['message']);
    }

    // Puts a table in the database and returns its id
    private function createTable(int $number): int
    {
        $table = new CafeTable();
        $table->setNumber($number);
        $table->setSeats(4);

        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->persist($table);
        $em->flush();

        return $table->getId();
    }
}
