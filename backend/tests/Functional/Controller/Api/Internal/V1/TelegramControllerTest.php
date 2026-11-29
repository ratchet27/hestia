<?php

declare(strict_types = 1);

namespace App\Tests\Functional\Controller\Api\Internal\V1;

use App\Tests\Factory\UserFactory;
use App\Tests\Functional\Trait\ApiTestTrait;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

class TelegramControllerTest extends WebTestCase
{
    use ApiTestTrait;
    use Factories;
    use ResetDatabase;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->loginAs(UserFactory::createOne());
    }

    // The test env runs with the "not configured" default TELEGRAM_DSN=null://null
    // (.env); the configured state is covered by the unit test, which owns the DSN.

    public function testStatusReportsNotConfiguredWithTheNullTransport(): void
    {
        $response = $this->apiGet('/telegram/status');
        $data = static::assertJsonResponse($response, Response::HTTP_OK);

        static::assertSame(['configured' => false, 'daily_summary_time' => '08:30'], $data['data']);
    }

    public function testSendingATestWithoutConfigurationReportsNotConfigured(): void
    {
        $response = $this->apiPost('/telegram/test', []);
        $data = static::assertJsonResponse($response, Response::HTTP_OK);

        static::assertSame(['ok' => false, 'error' => 'not_configured'], $data['data']);
    }
}
