<?php

declare(strict_types=1);

namespace App\Module\Article\Application\Service;

use App\Module\Article\Domain\Entity\Article;
use App\Module\Article\Domain\Exception\ArticleNameAlreadyExistsException;
use App\Module\Article\Domain\Exception\ArticleNotFoundException;
use App\Module\Article\Domain\Exception\ArticleValidationException;
use App\Module\Article\Domain\Repository\ArticleRepositoryInterface;
use App\Module\Article\Domain\Service\ArticleServiceInterface;
use App\Module\Category\Domain\Exception\CategoryNotFoundException;
use App\Module\Category\Domain\Repository\CategoryRepositoryInterface;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;

use function array_key_exists;
use function in_array;
use function is_bool;
use function is_string;
use function trim;

final readonly class ArticleService implements ArticleServiceInterface
{
    public function __construct(
        private ArticleRepositoryInterface $articles,
        private CategoryRepositoryInterface $categories,
    ) {
    }

    public function create(array $data): Article
    {
        $name = $this->requireName($data);
        $type = $this->requireType($data);
        $categoryId = $this->intOrNull($data['categoryId'] ?? null);
        $this->assertCategory($categoryId, $type);

        if ($this->articles->findByNameAndType($name, $type) !== null) {
            throw ArticleNameAlreadyExistsException::forName($name, $type);
        }

        $article = new Article(
            $name,
            $type,
            $categoryId,
            $this->boolOrDefault($data['isActive'] ?? null, true),
            $this->stringOrNull($data['description'] ?? null),
        );
        $this->articles->save($article);

        return $article;
    }

    public function update(int $id, array $data): Article
    {
        $article = $this->findById($id);
        $type = $article->getType();

        if (array_key_exists('type', $data)) {
            $type = $this->requireType($data);
            if ($type !== $article->getType()) {
                throw ArticleValidationException::invalidField('type');
            }
        }

        if (array_key_exists('name', $data)) {
            $name = $this->requireName($data);
            $duplicate = $this->articles->findByNameAndType($name, $type);
            if ($duplicate !== null && $duplicate->getId() !== $article->getId()) {
                throw ArticleNameAlreadyExistsException::forName($name, $type);
            }
            $article->changeName($name);
        }

        if (array_key_exists('categoryId', $data)) {
            $categoryId = $this->intOrNull($data['categoryId']);
            $this->assertCategory($categoryId, $type);
            $article->changeCategory($categoryId);
        }

        if (array_key_exists('isActive', $data)) {
            $article->changeActive($this->boolOrDefault($data['isActive'], true));
        }

        if (array_key_exists('description', $data)) {
            $article->changeDescription($this->stringOrNull($data['description']));
        }

        $this->articles->save($article);

        return $article;
    }

    public function delete(int $id): void
    {
        $this->articles->delete($this->findById($id));
    }

    public function restore(int $id): Article
    {
        $article = $this->articles->findWithDeleted($id);
        if ($article === null) {
            throw ArticleNotFoundException::forId($id);
        }
        $article->restore();
        $this->articles->save($article);

        return $article;
    }

    public function findById(int $id): Article
    {
        $article = $this->articles->findById($id);
        if ($article === null) {
            throw ArticleNotFoundException::forId($id);
        }

        return $article;
    }

    public function findPage(
        PaginationParams $params,
        ?string $type = null,
        ?int $categoryId = null,
        ?string $search = null,
        ?bool $isActive = null,
    ): PaginatedResult {
        return $this->articles->findPage($params, $type, $categoryId, $search, $isActive);
    }

    private function assertCategory(?int $categoryId, string $type): void
    {
        if ($categoryId === null) {
            return;
        }

        $category = $this->categories->findById($categoryId);
        if ($category === null) {
            throw CategoryNotFoundException::forId($categoryId);
        }
        if ($category->getType() !== $type) {
            throw ArticleValidationException::categoryTypeMismatch();
        }
    }

    private function requireName(array $data): string
    {
        $name = $this->stringOrNull($data['name'] ?? null);
        if ($name === null || trim($name) === '') {
            throw ArticleValidationException::invalidField('name');
        }

        return trim($name);
    }

    private function requireType(array $data): string
    {
        $type = $this->stringOrNull($data['type'] ?? null);
        if ($type === null || !in_array($type, Article::TYPES, true)) {
            throw ArticleValidationException::invalidField('type');
        }

        return $type;
    }

    private function intOrNull(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value > 0 ? $value : null;
        }
        if (is_string($value) && ctype_digit($value) && (int) $value > 0) {
            return (int) $value;
        }

        return null;
    }

    private function stringOrNull(mixed $value): ?string
    {
        return is_string($value) ? $value : null;
    }

    private function boolOrDefault(mixed $value, bool $default): bool
    {
        return is_bool($value) ? $value : $default;
    }
}
