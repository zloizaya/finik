<?php

declare(strict_types=1);

namespace Tests\Unit\DocumentTemplate;

use App\Module\DocumentTemplate\Application\Service\DocumentTemplateService;
use App\Module\DocumentTemplate\Application\Service\DocumentTemplateServiceInterface;
use App\Module\DocumentTemplate\Domain\Entity\DocumentTemplate;
use App\Module\DocumentTemplate\Domain\Enum\DocumentType;
use App\Module\DocumentTemplate\Domain\Exception\DocumentTemplateNotFoundException;
use App\Module\DocumentTemplate\Domain\Exception\DocumentTemplateTooLargeException;
use App\Module\DocumentTemplate\Domain\Exception\DocumentTemplateUnknownPlaceholderException;
use App\Module\DocumentTemplate\Domain\Exception\DocumentTemplateUnsupportedTypeException;
use App\Module\DocumentTemplate\Domain\Repository\DocumentTemplateRepositoryInterface;
use App\Module\DocumentTemplate\Domain\Service\DocumentTemplateResolver;
use App\Module\DocumentTemplate\Domain\Service\PlaceholderCatalogInterface;
use App\Module\DocumentTemplate\Domain\Service\TemplateStorageInterface;
use App\Module\DocumentTemplate\Domain\ValueObject\PlaceholderDefinition;
use App\Module\DocumentTemplate\Domain\ValueObject\TemplateUpload;
use App\Module\DocumentTemplate\Infrastructure\Html\HtmlTemplateInspector;
use App\Module\DocumentTemplate\Infrastructure\Html\HtmlTemplateRenderer;
use App\Module\DocumentTemplate\Infrastructure\Html\HtmlTemplateSanitizer;
use App\Module\DocumentTemplate\Infrastructure\Office\OfficeTemplateInspector;
use App\Module\DocumentTemplate\Infrastructure\Office\OfficeTemplateRenderer;
use App\Module\DocumentTemplate\Infrastructure\Office\OfficeXmlPlaceholderReplacer;
use App\Module\DocumentTemplate\Infrastructure\TemplateInspector;
use App\Module\DocumentTemplate\Infrastructure\TemplateRenderer;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use Codeception\Test\Unit;
use ReflectionProperty;
use ZipArchive;

use function array_filter;
use function array_keys;
use function array_map;
use function array_slice;
use function array_values;
use function ceil;
use function count;
use function date;
use function implode;
use function max;
use function min;
use function file_get_contents;
use function str_repeat;
use function sys_get_temp_dir;
use function tempnam;
use function unlink;

/**
 * Сценарии управления шаблонами на подделках: БД и файловая система не нужны,
 * проверяются инварианты сервиса (активен ровно один на тип, файл и карточка
 * живут вместе, предупреждения о неизвестных плейсхолдерах).
 */
final class DocumentTemplateServiceTest extends Unit
{
    private DocumentTemplateService $service;

    private InMemoryDocumentTemplateRepository $repository;

    private InMemoryTemplateStorage $storage;

    protected function _before(): void
    {
        $this->repository = new InMemoryDocumentTemplateRepository();
        $this->storage = new InMemoryTemplateStorage();

        $this->service = new DocumentTemplateService(
            $this->repository,
            $this->storage,
            new OfficeTemplateInspector(new OfficeXmlPlaceholderReplacer()),
            new FakePlaceholderCatalog(),
            new OfficeTemplateRenderer(new OfficeXmlPlaceholderReplacer()),
            new DocumentTemplateResolver($this->repository),
        );
    }

    public function testCreateStoresFileAndCard(): void
    {
        $result = $this->service->createTemplate($this->upload('Бланк счёта', DocumentType::INVOICE));

        $template = $result->template;

        $this->assertSame('Бланк счёта', $template->getName());
        $this->assertSame(DocumentType::INVOICE, $template->getDocumentType());
        $this->assertSame(OfficeTemplateRenderer::MIME_DOCX, $template->getMimeType());
        $this->assertNotNull($template->getId());
        $this->assertFalse($template->isActive());
        $this->assertTrue($this->storage->exists($template->getStoragePath()));
        // Технический путь не содержит имени файла пользователя.
        $this->assertStringStartsWith('invoice/' . date('Y/m') . '/', $template->getStoragePath());
        $this->assertStringEndsWith('.docx', $template->getStoragePath());
    }

    public function testCreateReportsUnknownPlaceholders(): void
    {
        $result = $this->service->createTemplate($this->upload('Опечатка', DocumentType::INVOICE, ['document.numbr']));

        $this->assertSame(['document.numbr'], $result->unknownPlaceholders);
        $this->assertFalse($result->withoutPlaceholders);
    }

    public function testCreateWithoutPlaceholdersIsReported(): void
    {
        $result = $this->service->createTemplate($this->upload('Голый бланк', DocumentType::INVOICE, []));

        $this->assertTrue($result->withoutPlaceholders);
        $this->assertSame([], $result->unknownPlaceholders);
    }

    public function testUnknownPlaceholdersHelper(): void
    {
        $upload = $this->upload('Проверка', DocumentType::INVOICE, ['document.number', 'no.such']);

        $this->assertSame(['no.such'], $this->service->unknownPlaceholders(
            DocumentType::INVOICE,
            $upload->contents,
            $upload->fileName,
        ));
    }

    public function testOnlyOneActiveTemplatePerType(): void
    {
        $first = $this->service->createTemplate($this->upload('Первый', DocumentType::INVOICE, [], true));
        $second = $this->service->createTemplate($this->upload('Второй', DocumentType::INVOICE, [], true));

        $this->assertFalse($this->service->getTemplate($first->template->getId())->isActive());
        $this->assertTrue($this->service->getTemplate($second->template->getId())->isActive());

        // Шаблоны других типов не затрагиваются.
        $act = $this->service->createTemplate($this->upload('Акт', DocumentType::ACT, [], true));
        $this->assertTrue($this->service->getTemplate($act->template->getId())->isActive());
        $this->assertTrue($this->service->getTemplate($second->template->getId())->isActive());
    }

    public function testActivateAndDeactivate(): void
    {
        $first = $this->service->createTemplate($this->upload('Первый', DocumentType::INVOICE));
        $second = $this->service->createTemplate($this->upload('Второй', DocumentType::INVOICE));

        $this->service->activateTemplate($first->template->getId());
        $this->service->activateTemplate($second->template->getId());

        $this->assertFalse($this->service->getTemplate($first->template->getId())->isActive());
        $this->assertTrue($this->service->getTemplate($second->template->getId())->isActive());

        $this->assertFalse($this->service->deactivateTemplate($second->template->getId())->isActive());
        $this->assertNull($this->repository->findActiveByType('invoice'));
    }

    public function testChangeDocumentTypeDeactivatesTemplate(): void
    {
        $created = $this->service->createTemplate($this->upload('Договор', DocumentType::CONTRACT, [], true));

        $changed = $this->service->changeDocumentType($created->template->getId(), DocumentType::INVOICE);

        $this->assertSame(DocumentType::INVOICE, $changed->getDocumentType());
        // Решение «печатать по этому шаблону счета» принимается отдельным действием.
        $this->assertFalse($changed->isActive());
    }

    public function testRenameKeepsFile(): void
    {
        $created = $this->service->createTemplate($this->upload('Старое имя', DocumentType::INVOICE));
        $path = $created->template->getStoragePath();

        $renamed = $this->service->renameTemplate($created->template->getId(), 'Новое имя');

        $this->assertSame('Новое имя', $renamed->getName());
        $this->assertSame($path, $renamed->getStoragePath());
        $this->assertTrue($this->storage->exists($path));
    }

    public function testReplaceFileRemovesPreviousOne(): void
    {
        $created = $this->service->createTemplate($this->upload('Бланк', DocumentType::INVOICE));
        $previousPath = $created->template->getStoragePath();

        $replaced = $this->service->replaceTemplateFile(
            $created->template->getId(),
            $this->upload('Бланк v2', DocumentType::INVOICE, ['document.number']),
        );

        $this->assertNotSame($previousPath, $replaced->template->getStoragePath());
        // Прежняя версия удалена, новая лежит.
        $this->assertFalse($this->storage->exists($previousPath));
        $this->assertTrue($this->storage->exists($replaced->template->getStoragePath()));
        $this->assertSame('Бланк v2', $replaced->template->getName());
    }

    public function testReplaceFileWithExplicitActivation(): void
    {
        $first = $this->service->createTemplate($this->upload('Первый', DocumentType::INVOICE, [], true));
        $second = $this->service->createTemplate($this->upload('Второй', DocumentType::INVOICE));

        $this->service->replaceTemplateFile($second->template->getId(), $this->upload('Второй v2', DocumentType::INVOICE), true);

        $this->assertFalse($this->service->getTemplate($first->template->getId())->isActive());
        $this->assertTrue($this->service->getTemplate($second->template->getId())->isActive());
    }

    public function testDeleteRemovesFile(): void
    {
        $created = $this->service->createTemplate($this->upload('Лишний', DocumentType::INVOICE));
        $path = $created->template->getStoragePath();

        $this->service->deleteTemplate($created->template->getId());

        $this->assertFalse($this->storage->exists($path));
        $this->assertCount(0, $this->repository->findAll());
    }

    public function testDownloadReturnsContents(): void
    {
        $upload = $this->upload('Бланк', DocumentType::INVOICE);
        $created = $this->service->createTemplate($upload);

        $this->assertSame($upload->contents, $this->service->downloadTemplate($created->template->getId()));
    }

    public function testRenderDocxReturnsRenderedDocument(): void
    {
        $created = $this->service->createTemplate($this->upload('Бланк', DocumentType::INVOICE, ['document.number']));

        $rendered = $this->service->renderDocx(
            $created->template->getId(),
            ['document.number' => 'INV-2026-1'],
        );

        $this->assertSame(OfficeTemplateRenderer::MIME_DOCX, $rendered->mimeType);
        $this->assertSame('blank.docx', $rendered->fileName);
        $this->assertStringContainsString('INV-2026-1', $this->docxPart($rendered->contents));
    }

    public function testRenderDocxUsesExplicitFileName(): void
    {
        $created = $this->service->createTemplate($this->upload('Бланк', DocumentType::INVOICE, ['document.number']));

        $rendered = $this->service->renderDocx(
            $created->template->getId(),
            ['document.number' => 'INV-1'],
            'act-1',
        );

        $this->assertSame('act-1.docx', $rendered->fileName);
    }

    public function testRenderDocxRejectsUnknownPlaceholders(): void
    {
        $created = $this->service->createTemplate(
            $this->upload('Опечатка', DocumentType::INVOICE, ['document.number', 'unknown.key']),
        );

        try {
            $this->service->renderDocx($created->template->getId(), ['document.number' => 'INV-1']);
            $this->fail('Ожидалось исключение о неизвестном плейсхолдере.');
        } catch (DocumentTemplateUnknownPlaceholderException $exception) {
            $this->assertSame(['unknown.key'], $exception->getKeys());
        }
    }

    public function testMissingTemplateRaisesNotFound(): void
    {
        $this->expectException(DocumentTemplateNotFoundException::class);

        $this->service->getTemplate(404);
    }

    public function testCreateHtmlTemplateStoresHtmlMimeAndReportsKeys(): void
    {
        $service = $this->htmlService();
        $upload = new TemplateUpload(
            'HTML счёт',
            DocumentType::INVOICE,
            'invoice.html',
            '<!doctype html><html><body>{{document.number}} {{#forPDF}}{{unknown.key}}{{/forPDF}}</body></html>',
            '1',
        );

        $result = $service->createTemplate($upload);

        $this->assertSame('text/html', $result->template->getMimeType());
        $this->assertStringEndsWith('.html', $result->template->getStoragePath());
        $this->assertSame(['unknown.key'], $result->unknownPlaceholders);
        $this->assertTrue($this->storage->exists($result->template->getStoragePath()));
    }

    public function testHtmlUploadWithUnsafeMarkupRejected(): void
    {
        $service = $this->htmlService();

        $this->expectException(\App\Module\DocumentTemplate\Domain\Exception\DocumentTemplateInvalidDocumentException::class);

        $service->createTemplate(new TemplateUpload(
            'HTML',
            DocumentType::INVOICE,
            'bad.html',
            '<html><body><script>alert(1)</script></body></html>',
            '1',
        ));
    }

    private function htmlService(): DocumentTemplateService
    {
        $sanitizer = new HtmlTemplateSanitizer();
        $inspector = new TemplateInspector(
            new OfficeTemplateInspector(new OfficeXmlPlaceholderReplacer()),
            new HtmlTemplateInspector($sanitizer),
        );
        $renderer = new TemplateRenderer(
            new OfficeTemplateRenderer(new OfficeXmlPlaceholderReplacer()),
            new HtmlTemplateRenderer($sanitizer),
        );

        return new DocumentTemplateService(
            $this->repository,
            $this->storage,
            $inspector,
            new FakePlaceholderCatalog(),
            $renderer,
            new DocumentTemplateResolver($this->repository),
        );
    }

    public function testNonOfficeUploadRejected(): void
    {
        $this->expectException(DocumentTemplateUnsupportedTypeException::class);

        $this->service->createTemplate(new TemplateUpload(
            'Бланк',
            DocumentType::INVOICE,
            'blank.docx',
            'Это не Office-документ.',
            '1',
        ));
    }

    public function testTooLargeUploadRejected(): void
    {
        $this->expectException(DocumentTemplateTooLargeException::class);

        $this->service->createTemplate(new TemplateUpload(
            'Бланк',
            DocumentType::INVOICE,
            'blank.docx',
            str_repeat('x', DocumentTemplateServiceInterface::MAX_FILE_SIZE + 1),
            '1',
        ));
    }

    public function testListTemplatesFilteredByTypeAndFlag(): void
    {
        $this->service->createTemplate($this->upload('Счёт', DocumentType::INVOICE, [], true));
        $this->service->createTemplate($this->upload('Счёт 2', DocumentType::INVOICE));
        $this->service->createTemplate($this->upload('Акт', DocumentType::ACT));

        $this->assertCount(2, $this->service->listTemplates(PaginationParams::fromQuery([]), 'invoice')->getItems());
        $this->assertCount(1, $this->service->listTemplates(PaginationParams::fromQuery([]), 'act')->getItems());
        $this->assertCount(1, $this->service->listTemplates(PaginationParams::fromQuery([]), null, true)->getItems());
        $this->assertCount(3, $this->service->listTemplates(PaginationParams::fromQuery([]))->getItems());
    }

    public function testPlaceholdersForAllTypes(): void
    {
        $all = $this->service->placeholders();

        $this->assertSame(
            DocumentType::values(),
            array_keys($all),
        );
        $this->assertNotEmpty($all['invoice']);
        $this->assertArrayHasKey('key', $all['invoice'][0]);
        $this->assertArrayHasKey('example', $all['invoice'][0]);
    }

    public function testPlaceholdersForSingleType(): void
    {
        $this->assertSame(['contract'], array_keys($this->service->placeholders(DocumentType::CONTRACT)));
    }

    /**
     * Загрузка минимального DOCX с указанными плейсхолдерами.
     *
     * @param list<string> $keys
     */
    private function upload(string $name, DocumentType $type, array $keys = [], bool $isActive = false): TemplateUpload
    {
        $paragraph = $keys === []
            ? '<w:p><w:r><w:t>Бланк без плейсхолдеров</w:t></w:r></w:p>'
            : '<w:p><w:r><w:t>' . implode(' ', array_map(
                static fn(string $key): string => '{{' . $key . '}}',
                $keys,
            )) . '</w:t></w:r></w:p>';

        return new TemplateUpload(
            $name,
            $type,
            'blank.docx',
            $this->docx($paragraph),
            '1',
            $isActive,
        );
    }

    /** Минимальный валидный DOCX-пакет. */
    private function docx(string $body): string
    {
        $path = tempnam(sys_get_temp_dir(), 'finik-template-test-');
        $zip = new ZipArchive();
        $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0"?><Types/>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0"?><Relationships/>');
        $zip->addFromString(
            'word/document.xml',
            '<?xml version="1.0" encoding="UTF-8"?><w:document xmlns:w="w"><w:body>' . $body . '</w:body></w:document>',
        );
        $zip->close();

        $contents = file_get_contents($path);
        unlink($path);

        return (string) $contents;
    }

    /** Текст основной части DOCX из строки пакета. */
    private function docxPart(string $contents): string
    {
        $path = tempnam(sys_get_temp_dir(), 'finik-template-rendered-');
        file_put_contents($path, $contents);

        $zip = new ZipArchive();

        if ($zip->open($path) !== true) {
            $this->fail('Не удалось открыть отрендеренный DOCX.');
        }

        try {
            return (string) $zip->getFromName('word/document.xml');
        } finally {
            $zip->close();
            unlink($path);
        }
    }
}

/**
 * Репозиторий в памяти: хранит сущности в массиве, id проставляет рефлексией.
 */
final class InMemoryDocumentTemplateRepository implements DocumentTemplateRepositoryInterface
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
            ?int $departmentId = null,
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

    public function findAll(?int $departmentId = null): array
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
            $id = $this->nextId++;
            $property = new ReflectionProperty($template, 'id');
            $property->setValue($template, $id);
        }

        $this->templates[(int) $template->getId()] = $template;
    }

    public function delete(DocumentTemplate $template): void
    {
        unset($this->templates[(int) $template->getId()]);
    }
}

/** Хранилище в памяти — проверяем только вызовы сервиса, а не файловую систему. */
final class InMemoryTemplateStorage implements TemplateStorageInterface
{
    /** @var array<string, string> */
    private array $files = [];

    public function write(string $relativePath, string $contents): void
    {
        $this->files[$relativePath] = $contents;
    }

    public function read(string $relativePath): string
    {
        if (!isset($this->files[$relativePath])) {
            throw new \RuntimeException("Template file {$relativePath} not found.");
        }

        return $this->files[$relativePath];
    }

    public function delete(string $relativePath): void
    {
        unset($this->files[$relativePath]);
    }

    public function exists(string $relativePath): bool
    {
        return isset($this->files[$relativePath]);
    }

    public function count(): int
    {
        return count($this->files);
    }
}

/** Каталог-проба: два ключа счёта и один чужой, которого в справочнике нет. */
final class FakePlaceholderCatalog implements PlaceholderCatalogInterface
{
    public function definitions(DocumentType $documentType): array
    {
        return [
            new PlaceholderDefinition('document.number', 'Номер', 'Номер счёта.', 'INV-1'),
            new PlaceholderDefinition('counterparty.name', 'Контрагент', 'Название контрагента.', 'ООО'),
        ];
    }

    public function keys(DocumentType $documentType): array
    {
        return array_map(
            static fn(PlaceholderDefinition $definition): string => $definition->key,
            $this->definitions($documentType),
        );
    }
}