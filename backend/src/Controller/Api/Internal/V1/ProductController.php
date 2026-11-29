<?php

declare(strict_types = 1);

namespace App\Controller\Api\Internal\V1;

use App\OpenApi\DataResponse;
use App\OpenApi\ListResponse;
use App\OpenApi\ProblemResponse;
use App\Request\ProductDeleteQuery;
use App\Request\ProductListQuery;
use App\Request\SaveProductRequest;
use App\Response\Product\ProductResponse;
use App\Service\ProductService;
use OpenApi\Attributes as OA;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\ObjectMapper\ObjectMapperInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Uid\Uuid;

#[OA\Tag(name: 'Products')]
final class ProductController extends AbstractController
{
    public function __construct(
        private readonly ProductService $productService,
        private readonly ObjectMapperInterface $mapper
    ) {
    }

    #[Route('/products', name: 'api_products_list', methods: ['GET'])]
    #[OA\Get(
        description: 'Returns a list of products. By default only active products are returned. Use include_archived=true to include inactive products.',
        summary: 'List products'
    )]
    #[OA\Parameter(
        name: 'include_archived',
        description: 'Include archived/inactive products',
        in: 'query',
        schema: new OA\Schema(type: 'boolean')
    )]
    #[ListResponse(ProductResponse::class, 'List of products')]
    public function list(
        #[MapQueryString]
        ProductListQuery $query = new ProductListQuery()
    ): JsonResponse {
        $products = $this->productService->listProducts($query->toFilters());

        $data = array_map(fn($product) => $this->mapper->map($product, ProductResponse::class), $products);

        return $this->json(ListResponse::body($data));
    }

    #[Route(
        '/products/{uuid}',
        name: 'api_products_show',
        requirements: ['uuid' => Requirement::UUID_V7],
        methods: ['GET']
    )]
    #[OA\Get(description: 'Returns a single product by its UUID.', summary: 'Get product')]
    #[DataResponse(ProductResponse::class, 'Product details')]
    #[ProblemResponse(Response::HTTP_NOT_FOUND, 'Product not found (PRODUCT_NOT_FOUND)')]
    public function show(Uuid $uuid): JsonResponse
    {
        $product = $this->productService->getProduct($uuid);

        return $this->json(DataResponse::body($this->mapper->map($product, ProductResponse::class)));
    }

    #[Route('/products', name: 'api_products_create', methods: ['POST'])]
    #[OA\Post(description: 'Creates a new product in the inventory.', summary: 'Create product')]
    #[DataResponse(ProductResponse::class, 'Product created', Response::HTTP_CREATED)]
    #[ProblemResponse(
        Response::HTTP_CONFLICT,
        'Another product has this name (PRODUCT_NAME_TAKEN), or a barcode belongs to another product (BARCODE_ALREADY_EXISTS)'
    )]
    #[ProblemResponse(
        Response::HTTP_UNPROCESSABLE_ENTITY,
        'Validation failed (VALIDATION_ERROR), or the category or location does not exist (INVALID_CATEGORY_REFERENCE, INVALID_LOCATION_REFERENCE)'
    )]
    public function create(
        #[MapRequestPayload]
        SaveProductRequest $request
    ): JsonResponse {
        $product = $this->productService->createProduct($request);

        return $this->json(
            DataResponse::body($this->mapper->map($product, ProductResponse::class)),
            Response::HTTP_CREATED
        );
    }

    #[Route(
        '/products/{uuid}',
        name: 'api_products_update',
        requirements: ['uuid' => Requirement::UUID_V7],
        methods: ['PUT']
    )]
    #[OA\Put(description: 'Updates an existing product.', summary: 'Update product')]
    #[DataResponse(ProductResponse::class, 'Product updated')]
    #[ProblemResponse(Response::HTTP_NOT_FOUND, 'Product not found (PRODUCT_NOT_FOUND)')]
    #[ProblemResponse(
        Response::HTTP_CONFLICT,
        'Another product has this name (PRODUCT_NAME_TAKEN), or a barcode belongs to another product (BARCODE_ALREADY_EXISTS)'
    )]
    #[ProblemResponse(
        Response::HTTP_UNPROCESSABLE_ENTITY,
        'Validation failed (VALIDATION_ERROR), or the category or location does not exist (INVALID_CATEGORY_REFERENCE, INVALID_LOCATION_REFERENCE)'
    )]
    public function update(
        Uuid $uuid,
        #[MapRequestPayload]
        SaveProductRequest $request
    ): JsonResponse {
        $product = $this->productService->updateProduct($uuid, $request);

        return $this->json(DataResponse::body($this->mapper->map($product, ProductResponse::class)));
    }

    #[Route(
        '/products/{uuid}',
        name: 'api_products_delete',
        requirements: ['uuid' => Requirement::UUID_V7],
        methods: ['DELETE']
    )]
    #[OA\Delete(
        description: 'Soft-deletes a product. Use ?hard=true for permanent deletion.',
        summary: 'Delete product'
    )]
    #[OA\Response(response: 204, description: 'Product deleted')]
    #[ProblemResponse(Response::HTTP_NOT_FOUND, 'Product not found (PRODUCT_NOT_FOUND)')]
    #[ProblemResponse(
        Response::HTTP_CONFLICT,
        'Hard delete of a product still used by a recipe or stock (PRODUCT_IN_USE)'
    )]
    public function delete(
        Uuid $uuid,
        #[MapQueryString]
        ProductDeleteQuery $query = new ProductDeleteQuery()
    ): JsonResponse {
        if ($query->hard) {
            $this->productService->hardDelete($uuid);

            return $this->json(null, Response::HTTP_NO_CONTENT);
        }

        $this->productService->softDelete($uuid);

        return $this->json(null, Response::HTTP_NO_CONTENT);
    }
}
