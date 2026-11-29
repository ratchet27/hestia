<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Chores used to be scheduled with an instant in the household zone (+05:00) that the stock
 * datetime type wrote as wall-clock time into TIMESTAMP WITHOUT TIME ZONE, while every other
 * timestamp is UTC:
 *
 * - next_due_at held household midnight of the due day. It becomes next_due_date (DATE); the
 *   date part of the stored value is the due day, so the cast keeps it.
 * - last_done_at held the household wall-clock time of completion, 5 hours ahead of the UTC
 *   instant. Every write since scheduling moved to the household zone (2ea7a67, before any
 *   real row existed) did so, and Asia/Almaty has been UTC+5 throughout, so all rows shift
 *   back by exactly 5 hours.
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
