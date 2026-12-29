<?php

declare(strict_types=1);

namespace Tests\Unit\DocumentTemplate;

use App\Module\DocumentTemplate\Application\Service\DefaultDocumentTemplateInstaller;
use App\Module\DocumentTemplate\Domain\Entity\DocumentTemplate;
use App\Module\DocumentTemplate\Domain\Enum\DocumentType;
use App\Module\DocumentTemplate\Domain\Repository\DocumentTemplateRepositoryInterface;
use App\Module\DocumentTemplate\Domain\Service\BuiltinTemplateRegistry;
use App\Module\DocumentTemplate\Infrastructure\Storage\LocalTemplateStorage;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use Codeception\Test\Unit;
use ReflectionProperty;

use function array_filter;
use function array_slice;
use function array_values;
use function ceil;
use function count;
use function min;
use function sys_get_temp_dir;
use function uniqid;

final class DefaultDocumentTemplateInstallerTest extends Unit
{
    private InstallerInMemoryRepository $repository;

    private LocalTemplateStorage $storage;

    private DefaultDocumentTemplateInstaller $installer;

    protected function _before(): void
    {
        $this->repository = new InstallerInMemoryRepository();
        $this->storage = new LocalTemplateStorage(sys_get_temp_dir() . '/finik-installer-test-' . uniqid('', true));
        $this->installer = new DefaultDocumentTemplateInstaller($this->repository, $this->storage);
    }

    public function testInstallsActiveBuiltinTemplatesAndDeactivatesUserTemplates(): void
    {
        $userInvoice = new DocumentTemplate(
            'Пользовательский счёт',
            DocumentType::INVOICE,
            'user.docx',
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            100,
            'invoice/2026/01/user.docx',
            'admin',
            true,
        );
        $userAct = new DocumentTemplate(
            'Пользовательский акт',
            DocumentType::ACT,
            'user-act.docx',
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            100,
            'act/2026/01/user-act.docx',
            'admin',
            true,
        );
        $this->repository->save($userInvoice);
        $this->repository->save($userAct);

        $results = $this->installer->install();

        $this->assertCount(2, $results);
        $this->assertTrue($results[0]['created']);
        $this->assertTrue($results[1]['created']);

        $all = $this->repository->findAll();
        $this->assertCount(4, $all);
        $this->assertFalse($this->repository->findById($userInvoice->getId())->isActive());
        $this->assertFalse($this->repository->findById($userAct->getId())->isActive());
        $this->assertNotNull($this->repository->findById($userInvoice->getId()));
        $this->assertNotNull($this->repository->findById($userAct->getId()));

        $invoice = $this->repository->findActiveByType('invoice');
        $act = $this->repository->findActiveByType('act');
        $this->assertNotNull($invoice);
        $this->assertNotNull($act);
        $this->assertSame(BuiltinTemplateRegistry::INVOICE_PATH, $invoice->getStoragePath());
        $this->assertSame(BuiltinTemplateRegistry::ACT_PATH, $act->getStoragePath());
        $this->assertSame('text/html', $invoice->getMimeType());
        $this->assertTrue($this->storage->exists(BuiltinTemplateRegistry::INVOICE_PATH));
        $this->assertStringContainsString('{{invoice.qr_code}}', $this->storage->read(BuiltinTemplateRegistry::INVOICE_PATH));
    }

    public function testRepeatedInstallIsIdempotent(): void
    {
        $first = $this->installer->install();
        $second = $this->installer->install();

        $this->assertTrue($first[0]['created']);
        $this->assertFalse($second[0]['created']);
        $this->assertFalse($second[1]['created']);
        $this->assertCount(2, $this->repository->findAll());
        $this->assertCount(1, array_filter(
            $this->repository->findAll(),
            static fn(DocumentTemplate $t): bool => $t->getDocumentType() === DocumentType::INVOICE && $t->isActive(),
        ));
    }

    public function testBuiltinReadWorksAndDeleteDoesNotRemoveResource(): void
    {
        $contents = $this->storage->read(BuiltinTemplateRegistry::INVOICE_PATH);
        $this->assertStringContainsString('<!DOCTYPE html>', $contents);

        $this->storage->delete(BuiltinTemplateRegistry::INVOICE_PATH);
        $this->assertTrue($this->storage->exists(BuiltinTemplateRegistry::INVOICE_PATH));
    }
}

final class InstallerInMemoryRepository implements DocumentTemplateRepositoryInterface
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
            static fn(DocumentTemplate $t): bool => $t->getDocumentType()->value === $documentType,
        ));
    }

    public function findPage(
        PaginationParams $params,
        ?string $documentType = null,
        ?bool $isActive = null,
    ): PaginatedResult {
        $items = array_values(array_filter(
            $this->findAll(),
            static function (DocumentTemplate $template) use ($documentType, $isActive): bool {
                if ($documentType !== null && $template->getDocumentType()->value !== $documentType) {
                    return false;
                }

                return $isActive === null || $template->isActive() === $isActive;
            },
        ));

        $total = count($items);
        $pages = (int) ceil($total / $params->perPage);
        $page = min($params->page, max(1, $pages));

        return new PaginatedResult(
            array_slice($items, ($page - 1) * $params->perPage, $params->perPage),
            $total,
            $page,
            $params->perPage,
        );
    }

    public function findAll(): array
    {
        return array_values($this->templates);
    }

    public function deactivateOthers(string $documentType, ?int $exceptId = null): array
    {
        $changed = [];
        foreach ($this->templates as $id => $template) {
            if ($id === $exceptId || $template->getDocumentType()->value !== $documentType) {
                continue;
            }
            if ($template->isActive()) {
                $template->deactivate();
                $changed[] = $template;
            }
        }

        return $changed;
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
