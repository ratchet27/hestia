<?php

declare(strict_types = 1);

namespace App\Exception\Barcode;

use App\Exception\ApiException;
use App\Exception\ApiProblem;
use Symfony\Component\HttpFoundation\Response;

final class BarcodeAlreadyExistsException extends ApiException
{
    /** @param string $productName the product the barcode already belongs to */
    public function __construct(string $barcode, string $productName)
    {
        parent::__construct(new ApiProblem(
            title: 'Barcode already exists',
            type: 'BARCODE_ALREADY_EXISTS',
            code: Response::HTTP_CONFLICT,
            extraData: ['barcode' => $barcode, 'product_name' => $productName]
        ));
    }
}
