<?php

declare(strict_types=1);

namespace App\Tests\Unit\Article;

use App\Module\Article\Application\Service\ArticleService;
use App\Module\Article\Domain\Entity\Article;
use App\Module\Article\Domain\Exception\ArticleNameAlreadyExistsException;
use App\Module\Article\Domain\Exception\ArticleNotFoundException;
use App\Module\Article\Domain\Exception\ArticleValidationException;
use App\Module\Article\Domain\Repository\ArticleRepositoryInterface;
use App\Module\Category\Domain\Entity\Category;
use App\Module\Category\Domain\Exception\CategoryNotFoundException;
use App\Module\Category\Domain\Repository\CategoryRepositoryInterface;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use Codeception\Test\Unit;

final class ArticleServiceTest extends Unit
{
    public function testCreateAppliesDefaultsAndTrimsName(): void
    {
        $repository = new FakeArticleRepository();
        $service = $this->service(
            $repository,
            new FakeCategoryRepository([3 => new Category('Аренда', Article::TYPE_EXPENSE)]),
        );

        $article = $service->create([
            'name' => '  Аренда  ',
            'type' => Article::TYPE_EXPENSE,
            'categoryId' => 3,
        ]);

        self::assertSame('Аренда', $article->getName());
        self::assertSame(Article::TYPE_EXPENSE, $article->getType());
        self::assertSame(3, $article->getCategoryId());
        self::assertTrue($article->isActive());
        self::assertCount(1, $repository->saved);
    }

    public function testCreateRejectsDuplicateNameIgnoringCase(): void
    {
        $repository = new FakeArticleRepository();
        $repository->items[1] = $this->article(1, 'Аренда', Article::TYPE_EXPENSE);
        $service = $this->service($repository);

        $this->expectException(ArticleNameAlreadyExistsException::class);

        $service->create(['name' => 'аренда', 'type' => Article::TYPE_EXPENSE]);
    }

    public function testCreateRejectsCategoryTypeMismatch(): void
    {
        $service = $this->service(
            new FakeArticleRepository(),
            new FakeCategoryRepository([3 => new Category('Выручка', Article::TYPE_INCOME)]),
        );

        $this->expectException(ArticleValidationException::class);

        $service->create([
            'name' => 'Аренда',
            'type' => Article::TYPE_EXPENSE,
            'categoryId' => 3,
        ]);
    }

    public function testCreateRejectsUnknownCategory(): void
    {
        $service = $this->service(new FakeArticleRepository(), new FakeCategoryRepository([]));

        $this->expectException(CategoryNotFoundException::class);

        $service->create([
            'name' => 'Аренда',
            'type' => Article::TYPE_EXPENSE,
            'categoryId' => 99,
        ]);
    }

    public function testUpdateChangesFieldsAndRejectsTypeChange(): void
    {
        $repository = new FakeArticleRepository();
        $repository->items[1] = $this->article(1, 'Аренда', Article::TYPE_EXPENSE);
        $service = $this->service($repository);

        $updated = $service->update(1, ['name' => 'Аренда офиса', 'isActive' => false]);

        self::assertSame('Аренда офиса', $updated->getName());
        self::assertFalse($updated->isActive());

        $this->expectException(ArticleValidationException::class);
        $service->update(1, ['type' => Article::TYPE_INCOME]);
    }

    public function testSoftDeleteAndRestore(): void
    {
        $repository = new FakeArticleRepository();
        $repository->items[1] = $this->article(1, 'Аренда', Article::TYPE_EXPENSE);
        $service = $this->service($repository);

        $service->delete(1);
        self::assertTrue($repository->items[1]->isDeleted());

        $restored = $service->restore(1);
        self::assertFalse($restored->isDeleted());
    }

    public function testFindByIdThrowsForDeletedArticle(): void
    {
        $repository = new FakeArticleRepository();
        $article = $this->article(1, 'Аренда', Article::TYPE_EXPENSE);
        $article->markDeleted();
        $repository->items[1] = $article;
        $service = $this->service($repository);

        $this->expectException(ArticleNotFoundException::class);

        $service->findById(1);
    }

    private function service(
        FakeArticleRepository $repository,
        ?FakeCategoryRepository $categories = null,
    ): ArticleService {
        return new ArticleService($repository, $categories ?? new FakeCategoryRepository([]));
    }

    private function article(int $id, string $name, string $type): Article
    {
        $article = new Article($name, $type);
        $property = new \ReflectionProperty(Article::class, 'id');
        $property->setValue($article, $id);

        return $article;
    }
}

final class FakeArticleRepository implements ArticleRepositoryInterface
{
    /** @var array<int, Article> */
    public array $items = [];
    /** @var list<Article> */
    public array $saved = [];

    public function findById(int $id): ?Article
    {
        $article = $this->items[$id] ?? null;

        return $article !== null && !$article->isDeleted() ? $article : null;
    }

    public function findWithDeleted(int $id): ?Article
    {
        return $this->items[$id] ?? null;
    }

    public function findPage(
        PaginationParams $params,
        ?string $type = null,
        ?int $categoryId = null,
        ?string $search = null,
        ?bool $isActive = null,
            ?int $departmentId = null,
    ): PaginatedResult {
        $items = array_values(array_filter(
            $this->items,
            static fn (Article $article): bool => !$article->isDeleted()
                && ($type === null || $article->getType() === $type)
                && ($categoryId === null || $article->getCategoryId() === $categoryId)
                && ($isActive === null || $article->isActive() === $isActive)
                && ($search === null || mb_stripos($article->getName(), $search) !== false),
        ));

        return new PaginatedResult(
            array_slice($items, $params->offset(), $params->perPage),
            count($items),
            $params->page,
            $params->perPage,
        );
    }

    public function findByNameAndType(string $name, string $type): ?Article
    {
        $needle = mb_strtolower(trim($name));
        foreach ($this->items as $article) {
            if (!$article->isDeleted() && $article->getType() === $type && mb_strtolower($article->getName()) === $needle) {
                return $article;
            }
        }

        return null;
    }

    public function save(Article $article): void
    {
        $this->saved[] = $article;
        $id = $article->getId();
        if ($id !== null) {
            $this->items[$id] = $article;
        }
    }

    public function delete(Article $article): void
    {
        $article->markDeleted();
    }
}

final class FakeCategoryRepository implements CategoryRepositoryInterface
{
    /** @param array<int, Category> $items */
    public function __construct(private readonly array $items)
    {
    }

    public function findById(int $id): ?Category
    {
        return $this->items[$id] ?? null;
    }

    public function findAll(bool $includeDeleted = false, ?int $departmentId = null): array
    {
        return array_values($this->items);
    }

    public function findPage(
        PaginationParams $params,
        ?string $type = null,
        bool $includeDeleted = false,
            ?int $departmentId = null,
    ): PaginatedResult {
        return new PaginatedResult([], 0, $params->page, $params->perPage);
    }

    public function findChildren(int $parentId): array
    {
        return [];
    }

    public function findRoot(): array
    {
        return [];
    }

    public function findByNameAndType(string $name, string $type): ?Category
    {
        return null;
    }

    public function findWithDeleted(int $id): ?Category
    {
        return $this->items[$id] ?? null;
    }

    public function save(Category $category): void
    {
    }

    public function delete(Category $category): void
    {
    }

    public function restore(Category $category): void
    {
    }
}
