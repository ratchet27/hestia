<?php

declare(strict_types = 1);

namespace App\Security;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\Cookie;
use App\Exception\ApiProblem;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

final class CsrfDoubleSubmitSubscriber implements EventSubscriberInterface
{
    private const string API_PREFIX = '/api/internal/v1';

    private const string COOKIE_NAME = 'XSRF-TOKEN';

    private const string HEADER_NAME = 'X-CSRF-Token';

    private const array SAFE_METHODS = ['GET', 'HEAD', 'OPTIONS'];

    /** @return array<string, array{0: string, 1: int}> */
    public static function getSubscribedEvents(): array
    {
        return [
            KernelEvents::REQUEST => ['onRequest', 6],
            KernelEvents::RESPONSE => ['onResponse', 0]
        ];
    }

    public function onRequest(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $request = $event->getRequest();
        if (!$this->isProtected($request)) {
            return;
        }

        $cookie = $request->cookies->get(self::COOKIE_NAME);
        $header = $request->headers->get(self::HEADER_NAME);

        if ($cookie === null || $header === null || !hash_equals($cookie, $header)) {
            $event->setResponse(
                new ApiProblem(
                    title: 'Invalid CSRF token',
                    type: 'CSRF_TOKEN_INVALID',
                    code: Response::HTTP_FORBIDDEN
                )->toResponse()
            );
        }
    }

    public function onResponse(ResponseEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $request = $event->getRequest();
        if (!str_starts_with($request->getPathInfo(), self::API_PREFIX)) {
            return;
        }

        // A cookie planted before login, or left over after logout, must not stay
        // valid for the next session: rotate at every auth boundary, otherwise
        // only issue a token when the client has none.
        if (!$this->isAuthBoundary($request) && $request->cookies->has(self::COOKIE_NAME)) {
            return;
        }

        $token = bin2hex(random_bytes(32));
        $event
            ->getResponse()
            ->headers->setCookie(
                Cookie::create(self::COOKIE_NAME, $token)
                    ->withSecure(true)
                    ->withHttpOnly(false)
                    ->withSameSite(\Symfony\Component\HttpFoundation\Cookie::SAMESITE_LAX)
                    ->withPath('/')
            );
    }

    private function isAuthBoundary(Request $request): bool
    {
        $path = $request->getPathInfo();

        return (
            $request->isMethod('POST')
            && (
                str_starts_with($path, self::API_PREFIX . '/auth/login')
                || str_starts_with($path, self::API_PREFIX . '/auth/logout')
            )
        );
    }

    private function isProtected(Request $request): bool
    {
        return self::protects($request->getMethod(), $request->getPathInfo());
    }

    /**
     * Whether a `$method` request to `$path` must carry the CSRF token. Public so the
     * OpenAPI spec documents the 403 from this very rule (PipelineProblemsDescriber).
     */
    public static function protects(string $method, string $path): bool
    {
        if (in_array($method, self::SAFE_METHODS, true)) {
            return false;
        }

        if (!str_starts_with($path, self::API_PREFIX)) {
            return false;
        }

        return (
            !str_starts_with($path, self::API_PREFIX . '/auth/login')
            && !str_starts_with($path, self::API_PREFIX . '/auth/logout')
        );
    }
}
