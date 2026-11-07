<?php

declare(strict_types=1);

namespace App\Module\Article\Domain\Repository;

use App\Module\Article\Domain\Entity\Article;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;

interface ArticleRepositoryInterface
{
    public function findById(int $id): ?Article;

    public function findWithDeleted(int $id): ?Article;

    /**
     * @return PaginatedResult<Article>
     */
    public function findPage(
        PaginationParams $params,
        ?string $type = null,
        ?int $categoryId = null,
        ?string $search = null,
        ?bool $isActive = null,
    ): PaginatedResult;

    public function findByNameAndType(string $name, string $type): ?Article;

    public function save(Article $article): void;

    public function delete(Article $article): void;
}
