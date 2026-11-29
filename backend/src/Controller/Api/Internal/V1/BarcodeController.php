<?php

declare(strict_types = 1);

namespace App\Controller\Api\Internal\V1;

use App\OpenApi\DataResponse;
use App\OpenApi\ListResponse;
use App\OpenApi\ProblemResponse;
use App\Request\CreateBarcodeRequest;
use App\Response\Barcode\BarcodeResponse;
use App\Response\Product\ProductResponse;
use App\Service\BarcodeService;
use OpenApi\Attributes as OA;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\ObjectMapper\ObjectMapperInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Uid\Uuid;

#[OA\Tag(name: 'Barcodes')]
final class BarcodeController extends AbstractController
{
    public function __construct(
        private readonly BarcodeService $barcodeService,
        private readonly ObjectMapperInterface $mapper
    ) {
    }

    #[Route(
        '/products/{uuid}/barcodes',
        name: 'api_products_barcodes_list',
        requirements: ['uuid' => Requirement::UUID_V7],
        methods: ['GET']
    )]
    #[OA\Get(description: 'Returns all barcodes associated with a product.', summary: 'List product barcodes')]
    #[ListResponse(BarcodeResponse::class, 'List of barcodes for a product')]
    #[ProblemResponse(Response::HTTP_NOT_FOUND, 'Product not found (PRODUCT_NOT_FOUND)')]
    public function listForProduct(Uuid $uuid): JsonResponse
    {
        $barcodes = $this->barcodeService->listBarcodes($uuid);

        $data = array_map(fn($barcode) => $this->mapper->map($barcode, BarcodeResponse::class), $barcodes);

        return $this->json(ListResponse::body($data));
    }

    #[Route(
        '/products/{uuid}/barcodes',
        name: 'api_products_barcodes_create',
        requirements: ['uuid' => Requirement::UUID_V7],
        methods: ['POST']
    )]
    #[OA\Post(description: 'Associates a new barcode with a product.', summary: 'Add barcode to product')]
    #[DataResponse(BarcodeResponse::class, 'Barcode added to product', Response::HTTP_CREATED)]
    #[ProblemResponse(Response::HTTP_NOT_FOUND, 'Product not found (PRODUCT_NOT_FOUND)')]
    #[ProblemResponse(Response::HTTP_CONFLICT, 'Barcode already exists (BARCODE_ALREADY_EXISTS)')]
    public function addToProduct(
        Uuid $uuid,
        #[MapRequestPayload]
        CreateBarcodeRequest $request
    ): JsonResponse {
        $barcode = $this->barcodeService->addBarcode($uuid, $request->barcode);

        return $this->json(
            DataResponse::body($this->mapper->map($barcode, BarcodeResponse::class)),
            Response::HTTP_CREATED
        );
    }

    #[Route('/barcodes/{code}', name: 'api_barcodes_delete', methods: ['DELETE'])]
    #[OA\Delete(description: 'Removes a barcode from the system.', summary: 'Delete barcode')]
    #[OA\Response(response: 204, description: 'Barcode deleted')]
    #[ProblemResponse(Response::HTTP_NOT_FOUND, 'Barcode not found (BARCODE_NOT_FOUND)')]
    public function delete(string $code): JsonResponse
    {
        $this->barcodeService->removeBarcode($code);

        return $this->json(null, Response::HTTP_NO_CONTENT);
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
