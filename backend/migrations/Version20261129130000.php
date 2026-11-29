<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * products.unit goes from free text (the SPA stored "шт", "кг", …; the backend defaulted to
 * "piece") to App\Enum\ProductUnit codes.
 *
 * Any other value aborts instead of being guessed: turning an unknown "кор" into "piece" would
 * mislabel the product irrecoverably. Fix the listed rows by hand and run the migration again.
 *
 * The column stays VARCHAR(50) DEFAULT 'piece' (no native PostgreSQL enum).
 */
final class Version20261129130000 extends AbstractMigration
{
    /** Stored value written by the old form (or the old backend default) → ProductUnit code. */
    private const array UP = [
        'piece' => 'piece',
        'шт' => 'piece',
        'кг' => 'kg',
        'г' => 'g',
        'л' => 'l',
        'мл' => 'ml',
        'уп' => 'pack',
    ];

    /** ProductUnit code → the old form's value; rows that held the old default "piece" come back as "шт". */
    private const array DOWN = [
        'piece' => 'шт',
        'kg' => 'кг',
        'g' => 'г',
        'l' => 'л',
        'ml' => 'мл',
        'pack' => 'уп',
    ];

    public function getDescription(): string
    {
        return 'Products: unit becomes a ProductUnit code (шт→piece, кг→kg, г→g, л→l, мл→ml, уп→pack); aborts on any other stored value';
    }

    public function up(Schema $schema): void
    {
        $unknown = $this->connection->fetchFirstColumn(
            'SELECT DISTINCT unit FROM products WHERE unit NOT IN (?) ORDER BY unit',
            [array_keys(self::UP)],
            [ArrayParameterType::STRING]
        );
        $this->abortIf(
            $unknown !== [],
            sprintf('products.unit holds values with no ProductUnit code: "%s". Fix those rows first.', implode('", "', $unknown))
        );

        $this->addSql($this->remap(self::UP));
    }

    public function down(Schema $schema): void
    {
        $this->addSql($this->remap(self::DOWN));
    }

    /** @param array<string, string> $map */
    private function remap(array $map): string
    {
        $cases = '';
        foreach ($map as $from => $to) {
            $cases .= sprintf(' WHEN %s THEN %s', $this->connection->quote($from), $this->connection->quote($to));
        }

        return sprintf(
            'UPDATE products SET unit = CASE unit%s END WHERE unit IN (%s)',
            $cases,
            implode(', ', array_map($this->connection->quote(...), array_keys($map)))
        );
    }
}
