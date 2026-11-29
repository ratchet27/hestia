<?php

declare(strict_types = 1);

namespace App\Service;

use App\Entity\Product;
use App\Exception\Barcode\BarcodeNotFoundException;
use App\Repository\BarcodeRepository;

/**
 * Barcode lookup for the scan flow. Barcodes are written only through product
 * save (ProductService::syncBarcodes).
 */
final readonly class BarcodeService
{
    public function __construct(
        private BarcodeRepository $barcodeRepository
    ) {
    }

    public function lookupBarcode(string $code): Product
    {
        return ( $this->barcodeRepository->findByCode($code) ?? throw new BarcodeNotFoundException(
            $code
        ) )->getProduct();
    }
}
