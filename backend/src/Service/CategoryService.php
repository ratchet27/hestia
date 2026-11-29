<?php

declare(strict_types = 1);

namespace App\Service;

use App\Entity\Category;
use App\Exception\Category\CategoryInUseException;
use App\Exception\Category\CategoryNameTakenException;
use App\Exception\Category\CategoryNotFoundException;
use App\Repository\CategoryRepository;
use App\Repository\ProductRepository;
use App\Request\SaveCategoryRequest;
use App\Response\Category\CategoryListItemResponse;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Uid\Uuid;

/**
 * Category and Location are deliberately parallel (entity, repository, service, controller, requests,
 * responses, exceptions): a change to one is expected in the other. The only intended difference is
 * what counts as usage (here: products in the category).
 */
readonly class CategoryService
{
    public function __construct(
        private EntityManagerInterface $em,
        private CategoryRepository $categoryRepository,
        private ProductRepository $productRepository
    ) {
    }

    /**
     * List items with usage counts: two queries total, not one COUNT per row.
     *
     * @return CategoryListItemResponse[]
     */
    public function list(): array
    {
        $usage = $this->productRepository->countByCategoryGrouped();

        return array_map(
            static fn(Category $category): CategoryListItemResponse => new CategoryListItemResponse(
                $category->getId(),
                $category->getName(),
                $usage[$category->getId()->toRfc4122()] ?? 0
            ),
            $this->categoryRepository->findAllOrderedByName()
        );
    }

    public function create(SaveCategoryRequest $request): CategoryListItemResponse
    {
        $category = new Category();
        $category->setName($request->name);

        $this->em->persist($category);
        UniqueConstraint::flushOr(
            $this->em,
            static fn(): CategoryNameTakenException => new CategoryNameTakenException($request->name)
        );

        return $this->toListItem($category);
    }

    public function update(Uuid $id, SaveCategoryRequest $request): CategoryListItemResponse
    {
        $category = $this->getCategory($id);

        if ($request->name !== $category->getName()) {
            $category->setName($request->name);
            UniqueConstraint::flushOr(
                $this->em,
                static fn(): CategoryNameTakenException => new CategoryNameTakenException($request->name)
            );
        }

        return $this->toListItem($category);
    }

    public function delete(Uuid $id): void
    {
        $category = $this->getCategory($id);

        $usage = $this->usageCount($category);
        if ($usage > 0) {
            throw new CategoryInUseException($usage);
        }

        $this->em->remove($category);
        $this->em->flush();
    }

    private function toListItem(Category $category): CategoryListItemResponse
    {
        return new CategoryListItemResponse($category->getId(), $category->getName(), $this->usageCount($category));
    }

    private function usageCount(Category $category): int
    {
        return $this->productRepository->count(['category' => $category]);
    }

    private function getCategory(Uuid $id): Category
    {
        return $this->categoryRepository->find($id) ?? throw new CategoryNotFoundException($id);
    }
}
