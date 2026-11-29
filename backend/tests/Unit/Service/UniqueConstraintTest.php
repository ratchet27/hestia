<?php

declare(strict_types = 1);

namespace App\Tests\Unit\Service;

use App\Exception\Product\ProductNameTakenException;
use App\Service\UniqueConstraint;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;

final class UniqueConstraintTest extends TestCase
{
    public function testAViolationBecomesTheDomainConflict(): void
    {
        $em = $this->createStub(EntityManagerInterface::class);
        $em->method('flush')->willThrowException($this->createStub(UniqueConstraintViolationException::class));

        $this->expectException(ProductNameTakenException::class);
        UniqueConstraint::flushOr($em, static fn(): ProductNameTakenException => new ProductNameTakenException('Milk'));
    }

    public function testAnUnidentifiedViolationIsRethrownAsIs(): void
    {
        $violation = $this->createStub(UniqueConstraintViolationException::class);
        $em = $this->createStub(EntityManagerInterface::class);
        $em->method('flush')->willThrowException($violation);

        try {
            UniqueConstraint::flushOr($em, static fn(): null => null);
            static::fail('expected the violation');
        } catch (UniqueConstraintViolationException $uniqueConstraintViolationException) {
            static::assertSame($violation, $uniqueConstraintViolationException);
        }
    }

    public function testASuccessfulFlushNeverAsksForAConflict(): void
    {
        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects($this->once())->method('flush');

        UniqueConstraint::flushOr($em, static fn(): never => throw new \LogicException('not called'));
    }
}
