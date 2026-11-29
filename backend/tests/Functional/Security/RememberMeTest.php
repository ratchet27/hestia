<?php

declare(strict_types = 1);

namespace App\Tests\Functional\Security;

use App\Tests\Factory\UserFactory;
use App\Tests\Functional\Trait\ApiTestTrait;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * `always_remember_me` (security.yaml): every login is remembered for seven days, and
 * a request that comes back on the REMEMBERME cookie alone is authenticated again but
 * still has to pass the CSRF double-submit check on writes.
 */
class RememberMeTest extends WebTestCase
{
    use ApiTestTrait;
    use Factories;
    use ResetDatabase;

    private const string COOKIE = 'REMEMBERME';

    private const int LIFETIME = 604_800;

    // @mago-ignore lint:no-literal-password
    private const string PASSWORD = 'secret123';

    protected function setUp(): void
    {
        $this->client = static::createClient();
        // Every cookie involved is Secure; the browser only returns them over HTTPS.
        $this->client->setServerParameter('HTTPS', 'on');
        UserFactory::createOne(['username' => 'remembered', 'plainPassword' => self::PASSWORD]);
    }

    public function testLoginSetsTheRememberMeCookie(): void
    {
        $response = $this->login();

        $cookie = $this->responseCookie($response);
        static::assertNotNull($cookie, 'a successful login must set REMEMBERME without any opt-in field');
        static::assertNotSame('', (string) $cookie->getValue());
        static::assertTrue($cookie->isHttpOnly());
        static::assertTrue($cookie->isSecure());
        static::assertSame(Cookie::SAMESITE_LAX, $cookie->getSameSite());
        static::assertSame('/', $cookie->getPath());
        static::assertEqualsWithDelta(time() + self::LIFETIME, $cookie->getExpiresTime(), 60);
    }

    public function testFailedLoginSetsNoRememberMeCookie(): void
    {
        // @mago-ignore lint:no-literal-password
        $response = $this->apiPost('/auth/login', ['username' => 'remembered', 'password' => 'wrong']);

        static::assertSame(Response::HTTP_UNAUTHORIZED, $response->getStatusCode());
        // Symfony answers a failed login with a clearing cookie, never a live one.
        $cookie = $this->responseCookie($response);
        static::assertTrue($cookie === null || $cookie->isCleared());
    }

    public function testLogoutClearsTheRememberMeCookie(): void
    {
        $this->login();

        $response = $this->apiPost('/auth/logout', []);

        static::assertSame(Response::HTTP_NO_CONTENT, $response->getStatusCode());
        $cookie = $this->responseCookie($response);
        static::assertNotNull($cookie, 'logout must send a clearing REMEMBERME cookie');
        static::assertTrue($cookie->isCleared());
        static::assertNull($this->client->getCookieJar()->get(self::COOKIE));
    }

    public function testRememberMeCookieAloneAuthenticatesAgain(): void
    {
        $this->login();
        $this->dropSession();

        $data = static::assertJsonResponse($this->apiGet('/auth/me'), Response::HTTP_OK);

        static::assertSame('remembered', $data['data']['username']);
    }

    public function testWithoutTheRememberMeCookieTheDroppedSessionIsLoggedOut(): void
    {
        // Control for the test above: dropping the session really does log out.
        $this->login();
        $this->dropSession();
        $this->client->getCookieJar()->expire(self::COOKIE);

        static::assertErrorResponse($this->apiGet('/auth/me'), Response::HTTP_UNAUTHORIZED);
    }

    public function testRememberMeAuthenticationStillRequiresTheCsrfTokenOnWrites(): void
    {
        $this->login();
        $this->dropSession();

        $this->client->request(
            Request::METHOD_POST,
            self::API_PREFIX . '/tasks',
            [],
            [],
            self::JSON_HEADERS,
            '{"name":"x"}'
        );
        $problem = static::assertErrorResponse($this->client->getResponse(), Response::HTTP_FORBIDDEN);
        static::assertSame('CSRF_TOKEN_INVALID', $problem['type']);

        $response = $this->apiPost('/tasks', ['name' => 'Buy milk']);
        static::assertSame(Response::HTTP_CREATED, $response->getStatusCode());
    }

    private function login(): Response
    {
        $response = $this->apiPost('/auth/login', ['username' => 'remembered', 'password' => self::PASSWORD]);
        static::assertSame(Response::HTTP_OK, $response->getStatusCode());

        return $response;
    }

    /** The browser's session cookie is gone (expired, server restarted); REMEMBERME stays. */
    private function dropSession(): void
    {
        $jar = $this->client->getCookieJar();
        foreach ($jar->all() as $cookie) {
            if (in_array($cookie->getName(), [self::COOKIE, 'XSRF-TOKEN'], true)) {
                continue;
            }

            $jar->expire($cookie->getName(), $cookie->getPath(), $cookie->getDomain());
        }

        static::assertNotNull($jar->get(self::COOKIE));
    }

    private function responseCookie(Response $response): ?Cookie
    {
        foreach ($response->headers->getCookies() as $cookie) {
            if ($cookie->getName() === self::COOKIE) {
                return $cookie;
            }
        }

        return null;
    }
}
