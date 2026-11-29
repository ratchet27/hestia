<?php

declare(strict_types = 1);

namespace App\Controller\Api\Internal\V1;

use App\Entity\User;
use App\OpenApi\DataResponse;
use App\OpenApi\ProblemResponse;
use App\Response\Auth\UserResponse;
use OpenApi\Attributes as OA;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\ObjectMapper\ObjectMapperInterface;
use Symfony\Component\Routing\Attribute\Route;

#[OA\Tag(name: 'Auth')]
final class AuthController extends AbstractController
{
    public function __construct(
        private readonly ObjectMapperInterface $mapper
    ) {
    }

    #[Route('/auth/login', name: 'api_auth_login', methods: ['POST'])]
    #[OA\Post(description: 'Authenticate with username and password.', summary: 'Log in')]
    #[OA\RequestBody(content: new OA\JsonContent(properties: [
        new OA\Property(property: 'username', type: 'string'),
        new OA\Property(property: 'password', type: 'string')
    ]))]
    #[DataResponse(UserResponse::class, 'Logged in')]
    #[ProblemResponse(Response::HTTP_BAD_REQUEST, 'Malformed JSON, or username/password missing (BAD_REQUEST)')]
    #[ProblemResponse(Response::HTTP_UNAUTHORIZED, 'Invalid credentials (INVALID_CREDENTIALS)')]
    #[ProblemResponse(
        Response::HTTP_TOO_MANY_REQUESTS,
        'Too many failed attempts; locked out (TOO_MANY_LOGIN_ATTEMPTS)'
    )]
    public function login(): never
    {
        // Intercepted by the json_login authenticator; never executed.
        throw new \LogicException('Handled by the security firewall.');
    }

    #[Route('/auth/logout', name: 'api_auth_logout', methods: ['POST'])]
    #[OA\Post(description: 'Log out and clear the session.', summary: 'Log out')]
    #[OA\Response(response: 204, description: 'Logged out')]
    public function logout(): never
    {
        // Intercepted by the logout listener; never executed.
        throw new \LogicException('Handled by the security firewall.');
    }

    #[Route('/auth/me', name: 'api_auth_me', methods: ['GET'])]
    #[OA\Get(description: 'Return the currently authenticated user.', summary: 'Current user')]
    #[DataResponse(UserResponse::class, 'Current user')]
    public function me(): JsonResponse
    {
        /** @var User $user */
        $user = $this->getUser();

        return $this->json(DataResponse::body($this->mapper->map($user, UserResponse::class)));
    }

    #[Route('/auth/csrf', name: 'api_auth_csrf', methods: ['GET'])]
    #[OA\Get(description: 'Issue a CSRF double-submit cookie.', summary: 'CSRF token')]
    #[OA\Response(response: 204, description: 'CSRF cookie set')]
    public function csrf(): Response
    {
        // CsrfDoubleSubmitSubscriber sets the XSRF-TOKEN cookie on every API response
        // that lacks one; this endpoint only exists as a cheap first request to trigger it.
        return new Response(null, Response::HTTP_NO_CONTENT);
    }
}
