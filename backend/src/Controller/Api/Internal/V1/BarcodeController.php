<?php

declare(strict_types = 1);

namespace App\Controller\Api\Internal\V1;

use App\OpenApi\DataResponse;
use App\OpenApi\ProblemResponse;
use App\Response\Product\ProductResponse;
use App\Service\BarcodeService;
use OpenApi\Attributes as OA;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\ObjectMapper\ObjectMapperInterface;
use Symfony\Component\Routing\Attribute\Route;

#[OA\Tag(name: 'Barcodes')]
final class BarcodeController extends AbstractController
{
    public function __construct(
        private readonly BarcodeService $barcodeService,
        private readonly ObjectMapperInterface $mapper
    ) {
    }

    #[Route('/barcodes/{code}', name: 'api_barcodes_lookup', methods: ['GET'])]
    #[OA\Get(description: 'Finds the product associated with a barcode.', summary: 'Lookup barcode')]
    #[DataResponse(ProductResponse::class, 'Product found by barcode')]
    #[ProblemResponse(Response::HTTP_NOT_FOUND, 'Barcode not found (BARCODE_NOT_FOUND)')]
    public function lookup(string $code): JsonResponse
    {
        $product = $this->barcodeService->lookupBarcode($code);

        return $this->json(DataResponse::body($this->mapper->map($product, ProductResponse::class)));
    }
}
