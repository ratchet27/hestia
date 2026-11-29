<?php

declare(strict_types = 1);

namespace App\Exception\Stock;

use App\Exception\ApiException;
use App\Exception\ApiProblem;
use Symfony\Component\HttpFoundation\Response;

final class InsufficientStockException extends ApiException
{
    private function __construct(int $requested, int $available, string $where)
    {
        parent::__construct(new ApiProblem(
            title: 'Insufficient stock',
            type: 'INSUFFICIENT_STOCK',
            // 409: the request is well-formed; the current stock state conflicts with it
            // (same class of failure as RECIPE_NOT_COOKABLE).
            code: Response::HTTP_CONFLICT,
            extraData: ['requested' => $requested, 'available' => $available],
            detail: sprintf('Cannot consume %d units, only %d available %s', $requested, $available, $where)
        ));
    }

    /** `available` counts the units at the one location consumed from. */
    public static function atLocation(int $requested, int $available): self
    {
        return new self($requested, $available, 'at this location');
    }

    /** `available` counts the product's units in every location. */
    public static function acrossLocations(int $requested, int $available): self
    {
        return new self($requested, $available, 'across all locations');
    }
}
