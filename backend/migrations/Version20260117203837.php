<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20260117203837 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Make products.updated_at nullable';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE products ALTER updated_at DROP NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE products ALTER updated_at SET NOT NULL');
    }
}
