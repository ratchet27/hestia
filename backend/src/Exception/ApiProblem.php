<?php

declare(strict_types = 1);

namespace App\Exception;

use JsonSerializable;
use Symfony\Component\HttpFoundation\JsonResponse;

/**
 * RFC 7807 Problem Details value object.
 */
final readonly class ApiProblem implements JsonSerializable
{
    /**
     * @param array<string, mixed> $extraData
     */
    public function __construct(
        public string $title,
        public string $type,
        /** The HTTP status. Required: a problem without one would silently become a 400. */
        public int $code,
        public array $extraData = [],
        /** Human-readable specifics for this occurrence (RFC 7807 `detail`); title stays generic. */
        public ?string $detail = null
    ) {
    }

    /**
     * The one place a problem becomes an HTTP response, for ApiExceptionListener
     * and the security handlers alike.
     */
    public function toResponse(): JsonResponse
    {
        return new JsonResponse(data: $this, status: $this->code, headers: [
            'Content-Type' => 'application/problem+json'
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return [
            'title' => $this->title,
            'type' => $this->type,
            'code' => $this->code,
            ...( $this->detail !== null ? ['detail' => $this->detail] : [] ),
            ...$this->extraData
        ];
    }
}
