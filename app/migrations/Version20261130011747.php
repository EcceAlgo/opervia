<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261130011747 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add requested services and dates, archiving flags, and invoice details';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE service_order_requested_type (service_order_id INT NOT NULL, service_type_id INT NOT NULL, PRIMARY KEY (service_order_id, service_type_id))');
        $this->addSql('CREATE INDEX IDX_A5F380374E93605 ON service_order_requested_type (service_order_id)');
        $this->addSql('CREATE INDEX IDX_A5F3803AC8DE0F ON service_order_requested_type (service_type_id)');
        $this->addSql('ALTER TABLE service_order_requested_type ADD CONSTRAINT FK_A5F380374E93605 FOREIGN KEY (service_order_id) REFERENCES service_order (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE service_order_requested_type ADD CONSTRAINT FK_A5F3803AC8DE0F FOREIGN KEY (service_type_id) REFERENCES service_type (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE address ADD archived BOOLEAN DEFAULT false NOT NULL');
        $this->addSql('ALTER TABLE customer ADD archived BOOLEAN DEFAULT false NOT NULL');
        $this->addSql('ALTER TABLE invoice ADD details JSON DEFAULT NULL');
        $this->addSql('ALTER TABLE service_order ADD requested_for DATE DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE service_order_requested_type DROP CONSTRAINT FK_A5F380374E93605');
        $this->addSql('ALTER TABLE service_order_requested_type DROP CONSTRAINT FK_A5F3803AC8DE0F');
        $this->addSql('DROP TABLE service_order_requested_type');
        $this->addSql('ALTER TABLE address DROP archived');
        $this->addSql('ALTER TABLE customer DROP archived');
        $this->addSql('ALTER TABLE invoice DROP details');
        $this->addSql('ALTER TABLE service_order DROP requested_for');
    }
}
