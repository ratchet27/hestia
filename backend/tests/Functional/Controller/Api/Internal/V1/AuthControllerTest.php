<?php

declare(strict_types = 1);

namespace App\Tests\Functional\Controller\Api\Internal\V1;

use App\Tests\Factory\UserFactory;
use App\Tests\Functional\Trait\ApiTestTrait;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

class AuthControllerTest extends WebTestCase
{
    use ApiTestTrait;
    use Factories;
    use ResetDatabase;

    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    public function testLoginSucceedsWithValidCredentials(): void
    {
        // @mago-ignore lint:no-literal-password
        UserFactory::createOne(['username' => 'pavel', 'name' => 'Pavel', 'plainPassword' => 'secret123']);

        // @mago-ignore lint:no-literal-password
        $response = $this->apiPost('/auth/login', ['username' => 'pavel', 'password' => 'secret123']);
        $data = static::assertJsonResponse($response, Response::HTTP_OK);

        static::assertSame('pavel', $data['data']['username']);
        static::assertSame('Pavel', $data['data']['name']);
        static::assertContains('ROLE_USER', $data['data']['roles']);
    }

    public function testLoginFailsWithBadPassword(): void
    {
        // @mago-ignore lint:no-literal-password
        UserFactory::createOne(['username' => 'pavel', 'plainPassword' => 'secret123']);

        // @mago-ignore lint:no-literal-password
        $response = $this->apiPost('/auth/login', ['username' => 'pavel', 'password' => 'wrong']);
        $data = static::assertErrorResponse($response, Response::HTTP_UNAUTHORIZED);

        static::assertSame('INVALID_CREDENTIALS', $data['type']);
    }

    public function testLoginIsThrottledAfterFiveFailures(): void
    {
        // @mago-ignore lint:no-literal-password
        UserFactory::createOne(['username' => 'pavel', 'plainPassword' => 'secret123']);
        // The limiter state persists in a filesystem cache; start clean and leave
        // clean, or the lockout leaks into other tests (and runs) for a minute.
        $this->clearLoginThrottling();

        try {
            for ($attempt = 0; $attempt < 5; $attempt++) {
                // @mago-ignore lint:no-literal-password
                $this->apiPost('/auth/login', ['username' => 'pavel', 'password' => 'wrong']);
            }

            // Locked out even with the right password.
            // @mago-ignore lint:no-literal-password
            $response = $this->apiPost('/auth/login', ['username' => 'pavel', 'password' => 'secret123']);
        } finally {
            $this->clearLoginThrottling();
        }

        $data = static::assertErrorResponse($response, Response::HTTP_TOO_MANY_REQUESTS);

        static::assertSame('TOO_MANY_LOGIN_ATTEMPTS', $data['type']);
        static::assertSame(1, $data['retry_after_minutes']);
    }

    public function testMeReturns401WhenAnonymous(): void
    {
        $response = $this->apiGet('/auth/me');
        $data = static::assertErrorResponse($response, Response::HTTP_UNAUTHORIZED);

        static::assertSame('UNAUTHENTICATED', $data['type']);
    }

    public function testMeReturnsCurrentUserWhenAuthenticated(): void
    {
        $user = UserFactory::createOne(['username' => 'anna', 'name' => 'Anna']);
        $this->loginAs($user);

        $response = $this->apiGet('/auth/me');
        $data = static::assertJsonResponse($response, Response::HTTP_OK);

        static::assertSame('anna', $data['data']['username']);
    }

    public function testLogoutClearsSession(): void
    {
        $user = UserFactory::createOne(['username' => 'pavel']);
        $this->loginAs($user);

        $this->apiPost('/auth/logout', []);
        $response = $this->apiGet('/auth/me');

        static::assertSame(Response::HTTP_UNAUTHORIZED, $response->getStatusCode());
    }

    private function clearLoginThrottling(): void
    {
        /** @var CacheItemPoolInterface $pool */
        $pool = static::getContainer()->get('cache.rate_limiter');
        $pool->clear();
    }
}
