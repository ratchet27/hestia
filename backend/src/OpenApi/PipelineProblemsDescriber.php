<?php

declare(strict_types = 1);

namespace App\OpenApi;

use App\Security\CsrfDoubleSubmitSubscriber;
use Nelmio\ApiDocBundle\OpenApiPhp\Util;
use Nelmio\ApiDocBundle\RouteDescriber\RouteDescriberInterface;
use OpenApi\Annotations as OA;
use OpenApi\Attributes as OAT;
use OpenApi\Generator;
use OpenApi\Undefined;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Route;
use Symfony\Component\Security\Core\Authorization\Voter\AuthenticatedVoter;
use Symfony\Component\Security\Http\AccessMapInterface;

/**
 * Documents the failures an action inherits from the request pipeline rather than
 * from its own code, derived from the same rules that produce them at runtime:
 *
 * - 401 `SecurityError`: the firewall, unless `access_control` makes the path public.
 * - 403 `SecurityError`: CsrfDoubleSubmitSubscriber, for the requests it protects.
 * - 400 `ApiProblem` (BAD_REQUEST): `#[MapRequestPayload]` given a malformed or empty JSON body.
 * - 422 `ApiProblem` (VALIDATION_ERROR): `#[MapRequestPayload]` / `#[MapQueryString]` failing
 *   validation (normalised by ApiExceptionListener).
 *
 * A status the action already declares itself (e.g. a 422 that also covers an
 * unresolvable reference) is left as declared.
 */
#[AutoconfigureTag('nelmio_api_doc.route_describer')]
final readonly class PipelineProblemsDescriber implements RouteDescriberInterface
{
    /** The schema is declared in config/packages/nelmio_api_doc.yaml, next to ApiProblem. */
    private const string SECURITY_ERROR_SCHEMA = '#/components/schemas/SecurityError';

    public function __construct(
        #[Autowire(service: 'security.access_map')]
        private AccessMapInterface $accessMap
    ) {
    }

    #[\Override]
    public function describe(OA\OpenApi $api, Route $route, \ReflectionMethod $reflectionMethod): void
    {
        $path = Util::getPath($api, $route->getPath());
        $hasPayload = self::hasParameterWith($reflectionMethod, MapRequestPayload::class);
        $hasQuery = self::hasParameterWith($reflectionMethod, MapQueryString::class);

        foreach ($route->getMethods() as $method) {
            $operation = Util::getOperation($path, strtolower($method));

            if (!$this->isPublic($route->getPath(), $method)) {
                self::add($operation, Response::HTTP_UNAUTHORIZED, 'Not authenticated');
            }

            if (CsrfDoubleSubmitSubscriber::protects($method, $route->getPath())) {
                self::add(
                    $operation,
                    Response::HTTP_FORBIDDEN,
                    'Missing or invalid CSRF token (the X-CSRF-Token header must echo the XSRF-TOKEN cookie)'
                );
            }

            if ($hasPayload) {
                self::add($operation, Response::HTTP_BAD_REQUEST, 'Malformed or empty JSON body (BAD_REQUEST)');
            }

            if ($hasPayload || $hasQuery) {
                self::add($operation, Response::HTTP_UNPROCESSABLE_ENTITY, 'Validation failed (VALIDATION_ERROR)');
            }
        }
    }

    private function isPublic(string $path, string $method): bool
    {
        [$attributes] = $this->accessMap->getPatterns(Request::create($path, $method));

        return $attributes === [AuthenticatedVoter::PUBLIC_ACCESS];
    }

    /**
     * @param class-string $attribute
     */
    private static function hasParameterWith(\ReflectionMethod $method, string $attribute): bool
    {
        return array_any(
            $method->getParameters(),
            static fn(\ReflectionParameter $parameter): bool => $parameter->getAttributes($attribute) !== []
        );
    }

    private static function add(OA\Operation $operation, int $status, string $description): void
    {
        if (!Undefined::isDefault($operation->responses)) {
            foreach ($operation->responses as $declared) {
                if ((int) $declared->response === $status) {
                    return;
                }
            }
        }

        // swagger-php takes an annotation's parent from its global context. Built
        // without one, the response counts as top-level and lands in components.responses.
        Generator::$context = Util::createContext(['nested' => $operation], $operation->_context);
        try {
            $operation->merge([match ($status) {
                // The firewall and the CSRF subscriber answer `{message}`, not a problem document.
                Response::HTTP_UNAUTHORIZED, Response::HTTP_FORBIDDEN => new OAT\Response(
                    response: $status,
                    description: $description,
                    content: new OAT\MediaType(
                        mediaType: 'application/json',
                        schema: new OAT\Schema(ref: self::SECURITY_ERROR_SCHEMA)
                    )
                ),
                default => new ProblemResponse($status, $description)
            }]);
        } finally {
            Generator::$context = null;
        }
    }
}
