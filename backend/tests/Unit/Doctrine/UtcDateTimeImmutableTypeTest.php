<?php

declare(strict_types = 1);

namespace App\Tests\Unit\Doctrine;

use App\Doctrine\UtcDateTimeImmutableType;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Types\ConversionException;
use PHPUnit\Framework\TestCase;

final class UtcDateTimeImmutableTypeTest extends TestCase
{
    private UtcDateTimeImmutableType $type;

    private PostgreSQLPlatform $platform;

    protected function setUp(): void
    {
        $this->type = new UtcDateTimeImmutableType();
        $this->platform = new PostgreSQLPlatform();
    }

    public function testStoresAnyZonedInstantAsUtc(): void
    {
        $householdInstant = new \DateTimeImmutable('2026-06-06 03:30:00', new \DateTimeZone('+05:00'));

        static::assertSame('2026-06-05 22:30:00', $this->type->convertToDatabaseValue(
            $householdInstant,
            $this->platform
        ));
    }

    public function testReadsTheStoredValueAsUtc(): void
    {
        $value = $this->type->convertToPHPValue('2026-06-05 22:30:00', $this->platform);

        static::assertSame('2026-06-05T22:30:00+00:00', $value->format(\DateTimeInterface::ATOM));
    }

    public function testPassesObjectsThrough(): void
    {
        $instant = new \DateTimeImmutable();

        static::assertSame($instant, $this->type->convertToPHPValue($instant, $this->platform));
    }

    public function testRejectsAValueInAnotherFormat(): void
    {
        $this->expectException(ConversionException::class);

        $this->type->convertToPHPValue('yesterday', $this->platform);
    }
}
