<?php

declare(strict_types=1);

namespace App\Module\Article\Api\Presenter;

use App\Api\Shared\Presenter\PresenterInterface;
use App\Module\Article\Domain\Entity\Article;
use App\Module\Category\Domain\Repository\CategoryRepositoryInterface;

/**
 * @implements PresenterInterface<Article>
 */
final readonly class ArticlePresenter implements PresenterInterface
{
    public function __construct(private CategoryRepositoryInterface $categories)
    {
    }

    public function present(mixed $value): array
    {
        if (!$value instanceof Article) {
            return [];
        }

        $categoryId = $value->getCategoryId();
        $categoryName = $categoryId === null
            ? null
            : $this->categories->findById($categoryId)?->getName();

        return [
            'id' => $value->getId(),
            'name' => $value->getName(),
            'type' => $value->getType(),
            'categoryId' => $categoryId,
            'categoryName' => $categoryName,
            'isActive' => $value->isActive(),
            'description' => $value->getDescription(),
            'createdAt' => $value->getCreatedAt()->format(DATE_ATOM),
            'updatedAt' => $value->getUpdatedAt()?->format(DATE_ATOM),
        ];
    }
}
