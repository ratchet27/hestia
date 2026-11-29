<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * products.unit becomes App\Enum\ProductUnit. Until now it was free text: the SPA's form stored
 * Cyrillic abbreviations ("шт", "кг", …) while the backend defaulted to "piece". Every value the
 * form could write maps to a neutral code; "piece" stays.
 *
 * Any other value aborts the migration instead of being guessed: a unit is a measurement, so
 * silently turning an unknown "кор" or "liters" into "piece" would mislabel the product, and
 * nothing could recover the original afterwards. Only a direct API call could have stored such
 * a value; fix those rows by hand (the error lists them) and run the migration again.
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

    /**
     * ProductUnit code → the old form's value. "piece" goes back to "шт", the value the old form
     * offers; rows that held the backend default "piece" before the migration come back as "шт".
     */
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
