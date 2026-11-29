# Backend Contributing Guide

This document outlines the conventions and patterns used in the Hestia backend.

## Entities

### UUID Primary Keys

All entities use UUID v7 for primary keys. Use the `UuidType::NAME` constant for type declarations:

```php
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

#[ORM\Id]
#[ORM\Column(type: UuidType::NAME, unique: true)]
private Uuid $id;

public function __construct()
{
    $this->id = Uuid::v7();
}
```

### Timestamps

- `createdAt` - Required on entities that track creation time. Set in constructor.
- `updatedAt` - Nullable. Only set when entity is actually updated (via `#[ORM\PreUpdate]`).

```php
#[ORM\Column]
private \DateTimeImmutable $createdAt;

#[ORM\Column(nullable: true)]
private ?\DateTimeImmutable $updatedAt = null;

public function __construct()
{
    $this->createdAt = new \DateTimeImmutable();
}

#[ORM\PreUpdate]
public function updateTimestamp(): void
{
    $this->updatedAt = new \DateTimeImmutable();
}
```

**Note:** Static reference data entities (like Category, Location) may omit timestamps in v1.

## DTOs

### Request DTOs

Location: `src/Request/`

Request DTOs are readonly classes that validate incoming request data:

```php
namespace App\Request;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class CreateProductRequest
{
    public function __construct(
        #[Assert\NotBlank]
        #[Assert\Length(max: 255)]
        public string $name,

        #[Assert\NotBlank]
        #[Assert\Uuid]
        public string $categoryId,
    ) {}
}
```

### Response DTOs

Location: `src/Response/<Domain>/`

Response DTOs are readonly classes that structure API responses. How to build
them from entities is covered in "Response mapping" in `AGENTS.md`.

**Important:** Do not add `toArray()` methods to DTOs. Symfony's serializer handles JSON conversion automatically when you pass objects to `$this->json()`.

## Services

Services accept DTOs directly, not arrays:

```php
// Good
public function createProduct(CreateProductRequest $request): Product
{
    $product->setName($request->name);
}

// Bad - don't use arrays
public function createProduct(array $data): Product
{
    $product->setName($data['name']);
}
```

## Controllers

### Response Serialization

Pass response objects directly to `$this->json()`, wrapped in the envelope helper
(`DataResponse::body()` / `ListResponse::body()`, see "OpenAPI" in `AGENTS.md`):

```php
// Good
return $this->json(DataResponse::body($this->mapper->map($product, ProductResponse::class)));

// Bad - don't call toArray(), don't hand-build the envelope
return $this->json([
    'data' => $this->mapper->map($product, ProductResponse::class)->toArray(),
]);
```

### OpenAPI Documentation

Declare each response once with the attributes in `src/OpenApi/` (the full rules are
under "OpenAPI" in `AGENTS.md`):

```php
use App\OpenApi\DataResponse;
use App\OpenApi\ListResponse;
use App\OpenApi\ProblemResponse;
use OpenApi\Attributes as OA;

#[OA\Tag(name: 'Products')]
final class ProductController extends AbstractController
{
    #[Route('/products', methods: ['GET'])]
    #[ListResponse(ProductResponse::class, 'List of products')]
    public function list(): JsonResponse
    {
        return $this->json(ListResponse::body($products));
    }

    #[Route('/products/{uuid}', methods: ['GET'])]
    #[DataResponse(ProductResponse::class, 'Product details')]
    #[ProblemResponse(Response::HTTP_NOT_FOUND, 'Product not found (PRODUCT_NOT_FOUND)')]
    public function show(Uuid $uuid): JsonResponse
    {
        return $this->json(DataResponse::body($product));
    }
}
```

Then run `make openapi` and commit `openapi.json`.

## Directory Structure

```
src/
├── Controller/
│   └── Api/
│       └── Internal/
│           └── V1/           # Versioned internal API controllers
├── Entity/                   # Doctrine entities
├── Repository/               # Doctrine repositories
├── Request/                  # Request DTOs
├── Response/
│   └── <Domain>/            # Response DTOs grouped by domain
├── Service/                  # Business logic services

tests/
└── Factory/                  # Foundry factories
```
