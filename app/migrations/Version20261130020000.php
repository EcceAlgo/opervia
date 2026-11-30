<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261130020000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Distinguish manager-created orders from protected incoming and historical requests';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE service_order ADD manual BOOLEAN DEFAULT false NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE service_order DROP manual');
    }
}
