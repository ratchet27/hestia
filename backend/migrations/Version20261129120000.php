<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Both chore columns held household (+05:00) wall-clock time in TIMESTAMP WITHOUT TIME ZONE,
 * while every other timestamp is UTC:
 *
 * - next_due_at held household midnight of the due day, so casting it to DATE keeps the due day.
 * - last_done_at was 5 hours ahead of the UTC instant in every row (Asia/Almaty has been UTC+5
 *   throughout), so all rows shift back by exactly 5 hours.
 */
final class Version20261129120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Chores: next_due_at becomes the DATE next_due_date, last_done_at becomes UTC';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE chores RENAME COLUMN next_due_at TO next_due_date');
        $this->addSql('ALTER TABLE chores ALTER next_due_date TYPE DATE USING next_due_date::date');
        $this->addSql("UPDATE chores SET last_done_at = last_done_at - INTERVAL '5 hours' WHERE last_done_at IS NOT NULL");
    }

    public function down(Schema $schema): void
    {
        $this->addSql("UPDATE chores SET last_done_at = last_done_at + INTERVAL '5 hours' WHERE last_done_at IS NOT NULL");
        $this->addSql('ALTER TABLE chores ALTER next_due_date TYPE TIMESTAMP(0) WITHOUT TIME ZONE USING next_due_date::timestamp');
        $this->addSql('ALTER TABLE chores RENAME COLUMN next_due_date TO next_due_at');
    }
}
