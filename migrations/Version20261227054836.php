<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261227054836 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE payment (id INT AUTO_INCREMENT NOT NULL, amount NUMERIC(10, 3) NOT NULL, date DATETIME NOT NULL, order_id INT NOT NULL, cash_session_id INT NOT NULL, type VARCHAR(10) NOT NULL, amount_given NUMERIC(10, 3) DEFAULT NULL, change_returned NUMERIC(10, 3) DEFAULT NULL, authorization_number VARCHAR(50) DEFAULT NULL, INDEX IDX_6D28840D8D9F6D38 (order_id), INDEX IDX_6D28840DD5D1E5D5 (cash_session_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE payment ADD CONSTRAINT FK_6D28840D8D9F6D38 FOREIGN KEY (order_id) REFERENCES orders (id)');
        $this->addSql('ALTER TABLE payment ADD CONSTRAINT FK_6D28840DD5D1E5D5 FOREIGN KEY (cash_session_id) REFERENCES cash_session (id)');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE payment DROP FOREIGN KEY FK_6D28840D8D9F6D38');
        $this->addSql('ALTER TABLE payment DROP FOREIGN KEY FK_6D28840DD5D1E5D5');
        $this->addSql('DROP TABLE payment');
    }
}
