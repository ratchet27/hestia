<?php

declare(strict_types = 1);

namespace App\Doctrine;

use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Types\DateTimeImmutableType;
use Doctrine\DBAL\Types\Exception\InvalidFormat;

/**
 * `datetime_immutable` for `TIMESTAMP WITHOUT TIME ZONE` columns that always hold UTC.
 *
 * The stock type writes a value's wall-clock time in whatever zone the object carries, so an
 * instant in the household zone (+05) would be stored five hours off and read back as UTC. This one
 * converts every value to UTC on the way in and reads every value as UTC on the way out, so what
 * is stored does not depend on the object's zone or on PHP's `date.timezone`. Registered over
 * the built-in type in `config/packages/doctrine.yaml`; it applies to query parameters too.
 */
final class UtcDateTimeImmutableType extends DateTimeImmutableType
{
    public function convertToDatabaseValue(mixed $value, AbstractPlatform $platform): ?string
    {
        if ($value instanceof \DateTimeImmutable) {
            $value = $value->setTimezone(new \DateTimeZone('UTC'));
        }

        return parent::convertToDatabaseValue($value, $platform);
    }

    public function convertToPHPValue(mixed $value, AbstractPlatform $platform): ?\DateTimeImmutable
    {
        if ($value === null || $value instanceof \DateTimeImmutable) {
            return $value;
        }

        $dateTime = \DateTimeImmutable::createFromFormat(
            $platform->getDateTimeFormatString(),
            (string) $value,
            new \DateTimeZone('UTC')
        );

        if ($dateTime === false) {
            throw InvalidFormat::new((string) $value, self::class, $platform->getDateTimeFormatString());
        }

        return $dateTime;
    }
}
