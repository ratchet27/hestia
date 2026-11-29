<?php

declare(strict_types = 1);

namespace App\Serializer;

use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

/**
 * Instants go on the wire as ISO-8601 in UTC, whatever zone the value carries, so a write
 * response and a later read of the same row agree character for character.
 */
final class DateTimeImmutableNormalizer implements NormalizerInterface
{
    public function normalize(mixed $data, ?string $format = null, array $context = []): string
    {
        /** @var \DateTimeImmutable $data */
        return $data->setTimezone(new \DateTimeZone('UTC'))->format(\DateTimeInterface::ATOM);
    }

    public function supportsNormalization(mixed $data, ?string $format = null, array $context = []): bool
    {
        return $data instanceof \DateTimeImmutable;
    }

    public function getSupportedTypes(?string $format): array
    {
        return [\DateTimeImmutable::class => true];
    }
}
