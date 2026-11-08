<?php

declare(strict_types=1);

namespace App\Module\Article\Domain\Service;

use App\Module\Article\Domain\Entity\Article;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;

interface ArticleServiceInterface
{
    public function create(array $data): Article;

    public function update(int $id, array $data): Article;

    public function delete(int $id): void;

    public function restore(int $id): Article;

    public function findById(int $id): Article;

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
}
