<?php

declare(strict_types = 1);

namespace App\Security;

use App\Exception\ApiProblem;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Core\Exception\TooManyLoginAttemptsAuthenticationException;
use Symfony\Component\Security\Http\Authentication\AuthenticationFailureHandlerInterface;

final class AuthenticationFailureHandler implements AuthenticationFailureHandlerInterface
{
    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): Response
    {
        $problem = $exception instanceof TooManyLoginAttemptsAuthenticationException
            ? new ApiProblem(
                title: 'Too many login attempts',
                type: 'TOO_MANY_LOGIN_ATTEMPTS',
                code: Response::HTTP_TOO_MANY_REQUESTS,
                // Minutes until the lockout lifts (login_throttling's interval).
                extraData: ['retry_after_minutes' => (int) ( $exception->getMessageData()['%minutes%'] ?? 1 )]
            )
            : new ApiProblem(
                title: 'Invalid credentials',
                type: 'INVALID_CREDENTIALS',
                code: Response::HTTP_UNAUTHORIZED
            );

        return $problem->toResponse();
    }
}
