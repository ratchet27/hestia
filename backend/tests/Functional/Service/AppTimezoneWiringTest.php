<?php

declare(strict_types = 1);

namespace App\Tests\Functional\Service;

use App\Service\Time\AppTimezone;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * AppTimezone has no constructor defaults: both values come from config/services.yaml
 * (APP_TIMEZONE and app.timezone_name). This pins that wiring.
 */
final class AppTimezoneWiringTest extends KernelTestCase
{
    public function testContainerBuildsTheHouseholdZoneFromConfiguration(): void
    {
        self::bootKernel();
        $container = self::getContainer();

        static::assertSame('+05:00', $container->getParameter('app.timezone'));
        static::assertSame('Asia/Almaty', $container->getParameter('app.timezone_name'));

        $timezone = $container->get(AppTimezone::class)->get();
        static::assertSame(5 * 3600, $timezone->getOffset(new \DateTimeImmutable('2026-06-01T12:00:00+00:00')));
        static::assertContains($timezone->getName(), ['Asia/Almaty', '+05:00']);
    }
}
