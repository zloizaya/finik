<?php

declare(strict_types=1);

namespace Tests\Unit\DocumentTemplate;

use App\Module\DocumentTemplate\Domain\Entity\DocumentTemplate;
use App\Module\DocumentTemplate\Domain\Enum\DocumentType;
use App\Module\DocumentTemplate\Domain\Exception\DocumentTemplateNotSelectableException;
use App\Module\DocumentTemplate\Domain\Exception\MultipleTemplatesException;
use App\Module\DocumentTemplate\Domain\Exception\NoActiveTemplateException;
use App\Module\DocumentTemplate\Domain\Repository\DocumentTemplateRepositoryInterface;
use App\Module\DocumentTemplate\Domain\Service\DocumentTemplateResolver;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use Codeception\Test\Unit;
use ReflectionProperty;

use function array_filter;
use function array_slice;
use function array_values;
use function ceil;
use function count;
use function max;
use function min;

final class DocumentTemplateResolverTest extends Unit
{
    private ResolverDocumentTemplateRepository $repository;

    private DocumentTemplateResolver $resolver;

    protected function _before(): void
    {
        $this->repository = new ResolverDocumentTemplateRepository();
        $this->resolver = new DocumentTemplateResolver($this->repository);
    }

    public function testThrowsWhenNoActiveTemplateExists(): void
    {
        $this->repository->save($this->template(DocumentType::INVOICE, false));

        try {
            $this->resolver->resolve(DocumentType::INVOICE->value);
            $this->fail('Expected NoActiveTemplateException.');
        } catch (NoActiveTemplateException $exception) {
            $this->assertSame('document_template_missing', $exception->errorCode());
            $this->assertSame('invoice', $exception->documentType());
            $this->assertSame([], $exception->availableTemplates());
        }
    }

    public function testReturnsSingleActiveTemplate(): void
    {
        $this->repository->save($this->template(DocumentType::INVOICE, false));
        $active = $this->template(DocumentType::INVOICE, true);
        $this->repository->save($active);

        $this->assertSame($active, $this->resolver->resolve(DocumentType::INVOICE->value));
    }

    public function testThrowsWhenSeveralTemplatesAreActive(): void
    {
        $this->repository->save($this->template(DocumentType::INVOICE, true));
        $this->repository->save($this->template(DocumentType::INVOICE, true));

        try {
            $this->resolver->resolve(DocumentType::INVOICE->value);
            $this->fail('Expected MultipleTemplatesException.');
        } catch (MultipleTemplatesException $exception) {
            $this->assertSame('document_template_ambiguous', $exception->errorCode());
            $this->assertCount(2, $exception->availableTemplates());
        }
    }

    public function testExplicitTemplateIdSelectsActiveTemplate(): void
    {
        $first = $this->template(DocumentType::INVOICE, true);
        $second = $this->template(DocumentType::INVOICE, true);
        $this->repository->save($first);
        $this->repository->save($second);

        $this->assertSame(
            $second,
            $this->resolver->resolve(DocumentType::INVOICE->value, $second->getId()),
        );
    }

    public function testExplicitInactiveTemplateIsRejected(): void
    {
        $active = $this->template(DocumentType::INVOICE, true);
        $inactive = $this->template(DocumentType::INVOICE, false);
        $this->repository->save($active);
        $this->repository->save($inactive);

        try {
            $this->resolver->resolve(DocumentType::INVOICE->value, $inactive->getId());
            $this->fail('Expected DocumentTemplateNotSelectableException.');
        } catch (DocumentTemplateNotSelectableException $exception) {
            $this->assertSame('document_template_not_selectable', $exception->errorCode());
            $this->assertSame([$active], $exception->availableTemplates());
        }
    }

    public function testExplicitTemplateOfAnotherTypeIsRejected(): void
    {
        $contract = $this->template(DocumentType::CONTRACT, true);
        $this->repository->save($contract);

        $this->expectException(DocumentTemplateNotSelectableException::class);

        $this->resolver->resolve(DocumentType::INVOICE->value, $contract->getId());
    }

    private function template(DocumentType $type, bool $isActive): DocumentTemplate
    {
        return new DocumentTemplate(
            'Бланк ' . $type->value,
            $type,
            $type->value . '.docx',
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            100,
            $type->value . '/2026/11/template.docx',
            'admin@finik.local',
            $isActive,
        );
    }
}

final class ResolverDocumentTemplateRepository implements DocumentTemplateRepositoryInterface
{
    /** @var array<int, DocumentTemplate> */
    private array $templates = [];

    private int $nextId = 1;

    public function findById(int $id): ?DocumentTemplate
    {
        return $this->templates[$id] ?? null;
    }

    public function findActiveByType(string $documentType): ?DocumentTemplate
    {
        foreach ($this->templates as $template) {
            if ($template->getDocumentType()->value === $documentType && $template->isActive()) {
                return $template;
            }
        }

        return null;
    }

    public function findByType(string $documentType): array
    {
        return array_values(array_filter(
            $this->templates,
            static fn (DocumentTemplate $template): bool => $template->getDocumentType()->value === $documentType,
        ));
    }

    public function findPage(
        PaginationParams $params,
        ?string $documentType = null,
        ?bool $isActive = null,
    ): PaginatedResult {
        $items = array_values(array_filter(
            $this->templates,
            static function (DocumentTemplate $template) use ($documentType, $isActive): bool {
                if ($documentType !== null && $template->getDocumentType()->value !== $documentType) {
                    return false;
                }

                return $isActive === null || $template->isActive() === $isActive;
            },
        ));
        $total = count($items);
        $pages = (int) ceil($total / $params->perPage);

        return new PaginatedResult(
            array_slice($items, 0, $params->perPage),
            $total,
            min($params->page, max(1, $pages)),
            $params->perPage,
        );
    }

    public function findAll(): array
    {
        return array_values($this->templates);
    }

    public function deactivateOthers(string $documentType, ?int $exceptId = null): array
    {
        return [];
    }

    public function save(DocumentTemplate $template): void
    {
        if ($template->getId() === null) {
            $property = new ReflectionProperty($template, 'id');
            $property->setValue($template, $this->nextId++);
        }

        $this->templates[(int) $template->getId()] = $template;
    }

    public function delete(DocumentTemplate $template): void
    {
        unset($this->templates[(int) $template->getId()]);
    }
}
