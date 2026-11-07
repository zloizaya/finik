<?php

declare(strict_types=1);

namespace App\Module\Article\Infrastructure\Repository;

use App\Module\Article\Domain\Entity\Article;
use App\Module\Article\Domain\Repository\ArticleRepositoryInterface;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;
use Cycle\ORM\Select\QueryBuilder;

final class CycleArticleRepository extends AbstractCycleRepository implements ArticleRepositoryInterface
{
    protected function entityClass(): string
    {
        return Article::class;
    }

    public function findById(int $id): ?Article
    {
        /** @var Article|null $article */
        $article = $this->repository()->select()
            ->where('id', $id)
            ->where('deletedAt', null)
            ->fetchOne();

        return $article;
    }

    public function findWithDeleted(int $id): ?Article
    {
        /** @var Article|null $article */
        $article = $this->repository()->select()->where('id', $id)->fetchOne();

        return $article;
    }

    public function findPage(
        PaginationParams $params,
        ?string $type = null,
        ?int $categoryId = null,
        ?string $search = null,
        ?bool $isActive = null,
    ): PaginatedResult {
        $select = $this->repository()->select()->where('deletedAt', null);
        if ($type !== null && $type !== '') {
            $select = $select->where('type', $type);
        }
        if ($categoryId !== null) {
            $select = $select->where('categoryId', $categoryId);
        }
        if ($isActive !== null) {
            $select = $select->where('isActive', $isActive);
        }
        if ($search !== null && $search !== '') {
            $term = '%' . $search . '%';
            $select = $select->where(static function (QueryBuilder $query) use ($term): void {
                $query->where('name', 'like', $term);
            });
        }

        /** @var PaginatedResult<Article> $result */
        $result = $this->paginate($select, ['name' => 'ASC', 'id' => 'ASC'], $params);

        return $result;
    }

    public function findByNameAndType(string $name, string $type): ?Article
    {
        /** @var list<Article> $items */
        $items = iterator_to_array(
            $this->repository()->select()
                ->where('deletedAt', null)
                ->where('type', $type)
                ->fetchAll(),
            false,
        );

        $needle = mb_strtolower(trim($name));
        foreach ($items as $item) {
            if (mb_strtolower($item->getName()) === $needle) {
                return $item;
            }
        }

        return null;
    }

    public function save(Article $article): void
    {
        $this->persist($article);
    }

    public function delete(Article $article): void
    {
        $article->markDeleted();
        $this->persist($article);
    }
}
