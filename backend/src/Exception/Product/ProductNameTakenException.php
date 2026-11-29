<?php

declare(strict_types = 1);

namespace App\Exception\Product;

use App\Exception\ApiException;
use App\Exception\ApiProblem;
use Symfony\Component\HttpFoundation\Response;

final class ProductNameTakenException extends ApiException
{
    public function __construct(string $name)
    {
        parent::__construct(new ApiProblem(
            title: 'Product name already exists',
            type: 'PRODUCT_NAME_TAKEN',
            code: Response::HTTP_CONFLICT,
            extraData: ['name' => $name]
        ));
    }
}
