<?php

declare(strict_types = 1);

namespace App\Tests\Functional\Trait;

use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\HttpFoundation\Response;

trait ApiTestTrait
{
    private KernelBrowser $client;

    private const string API_PREFIX = '/api/internal/v1';

    /** @var array<string, string> */
    private const array JSON_HEADERS = [
        'HTTP_ACCEPT' => 'application/json',
        'CONTENT_TYPE' => 'application/json'
    ];

    protected function loginAs(\App\Entity\User $user): void
    {
        $this->client->loginUser($user);
    }

    /** @param array<string, mixed> $parameters */
    protected function apiGet(string $uri, array $parameters = []): Response
    {
        $this->client->request('GET', self::API_PREFIX . $uri, $parameters, [], self::JSON_HEADERS);

        return $this->client->getResponse();
    }

    /** @param array<string, mixed> $data */
    protected function apiPost(string $uri, array $data): Response
    {
        $this->client->request(
            'POST',
            self::API_PREFIX . $uri,
            [],
            [],
            $this->csrfHeaders(),
            json_encode($data, JSON_THROW_ON_ERROR)
        );

        return $this->client->getResponse();
    }

    /** @param array<string, mixed> $data */
    protected function apiPut(string $uri, array $data): Response
    {
        $this->client->request(
            'PUT',
            self::API_PREFIX . $uri,
            [],
            [],
            $this->csrfHeaders(),
            json_encode($data, JSON_THROW_ON_ERROR)
        );

        return $this->client->getResponse();
    }

    /** @param array<string, mixed> $data */
    protected function apiPatch(string $uri, array $data): Response
    {
        $this->client->request(
            'PATCH',
            self::API_PREFIX . $uri,
            [],
            [],
            $this->csrfHeaders(),
            json_encode($data, JSON_THROW_ON_ERROR)
        );

        return $this->client->getResponse();
    }

    /** @param array<string, mixed> $parameters */
    protected function apiDelete(string $uri, array $parameters = []): Response
    {
        $queryString = $parameters ? '?' . http_build_query($parameters) : '';
        $this->client->request('DELETE', self::API_PREFIX . $uri . $queryString, [], [], $this->csrfHeaders());

        return $this->client->getResponse();
    }

    /** @return array<string, string> */
    private function csrfHeaders(): array
    {
        $this->client->request('GET', self::API_PREFIX . '/auth/csrf');
        $token = $this->client->getCookieJar()->get('XSRF-TOKEN')?->getValue() ?? '';

        return self::JSON_HEADERS + ['HTTP_X_CSRF_TOKEN' => $token];
    }

    /** @return array<string, mixed> */
    protected static function assertJsonResponse(Response $response, int $expectedStatusCode): array
    {
        static::assertSame($expectedStatusCode, $response->getStatusCode());
        static::assertSame('application/json', $response->headers->get('Content-Type'));

        return json_decode($response->getContent(), true, 512, JSON_THROW_ON_ERROR);
    }

    /** @return array<string, mixed> */
    protected static function assertErrorResponse(Response $response, int $expectedStatusCode): array
    {
        static::assertSame($expectedStatusCode, $response->getStatusCode());
        static::assertSame('application/problem+json', $response->headers->get('Content-Type'));

        /** @var array<string, mixed> $problem */
        $problem = json_decode($response->getContent(), true, 512, JSON_THROW_ON_ERROR);
        // backend/AGENTS.md "Errors": every problem field is snake_case. Checked on
        // every problem response the suite asserts, so a new exception cannot slip.
        static::assertSame($expectedStatusCode, $problem['code'] ?? null, 'problem `code` must equal the HTTP status');
        foreach (array_keys($problem) as $key) {
            static::assertMatchesRegularExpression('/^[a-z][a-z0-9_]*$/', (string) $key, 'problem keys are snake_case');
        }

        return $problem;
    }

    /** @param array<string, mixed> $data */
    protected static function assertListResponse(array $data, int $expectedTotal): void
    {
        static::assertArrayHasKey('data', $data);
        static::assertArrayHasKey('meta', $data);
        static::assertArrayHasKey('total', $data['meta']);
        static::assertSame($expectedTotal, $data['meta']['total']);
        static::assertCount($expectedTotal, $data['data']);
    }

    /**
     * Assert that an entity exists in the database with the given criteria.
     *
     * @param class-string $entityClass
     * @param array<string, mixed> $criteria
     */
    protected function assertDatabaseHas(string $entityClass, array $criteria): void
    {
        /** @var \Doctrine\Persistence\ManagerRegistry $doctrine */
        $doctrine = static::getContainer()->get('doctrine');
        $doctrine->getManager()->clear();

        $entity = $doctrine->getRepository($entityClass)->findOneBy($criteria);

        static::assertNotNull($entity, sprintf(
            'Failed asserting that %s exists with criteria: %s',
            $entityClass,
            json_encode($criteria)
        ));
    }

    /**
     * Assert that an entity does NOT exist in the database with the given criteria.
     *
     * @param class-string $entityClass
     * @param array<string, mixed> $criteria
     */
    protected function assertDatabaseMissing(string $entityClass, array $criteria): void
    {
        /** @var \Doctrine\Persistence\ManagerRegistry $doctrine */
        $doctrine = static::getContainer()->get('doctrine');
        $doctrine->getManager()->clear();

        $entity = $doctrine->getRepository($entityClass)->findOneBy($criteria);

        static::assertNull($entity, sprintf(
            'Failed asserting that %s does NOT exist with criteria: %s',
            $entityClass,
            json_encode($criteria)
        ));
    }
}
