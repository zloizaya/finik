<?php

declare(strict_types=1);

namespace App\Tests\Unit\Deal;

use App\Module\Auth\Domain\Repository\UserRepositoryInterface;
use App\Module\Contract\Domain\Repository\ContractRepositoryInterface;
use App\Module\Counterparty\Domain\Repository\CounterpartyRepositoryInterface;
use App\Module\Currency\Domain\Service\CurrencyServiceInterface;
use App\Module\Deal\Application\Service\DealDocumentService;
use App\Module\Deal\Domain\Exception\DealValidationException;
use App\Module\DocumentFlow\Domain\Entity\Document;
use App\Module\DocumentFlow\Domain\Enum\DocumentKind;
use App\Module\DocumentFlow\Domain\Service\DocumentServiceInterface;
use App\Module\DocumentTemplate\Application\Service\DocumentTemplateServiceInterface;
use App\Module\DocumentTemplate\Domain\Entity\DocumentTemplate;
use App\Module\DocumentTemplate\Domain\Enum\DocumentType;
use App\Module\DocumentTemplate\Domain\Exception\DocumentTemplateUnknownPlaceholderException;
use App\Module\DocumentTemplate\Domain\ValueObject\RenderedDocument;
use App\Module\DocumentTemplate\Infrastructure\Office\OfficeTemplateRenderer;
use App\Module\LegalEntity\Domain\Repository\LegalEntityRepositoryInterface;
use App\Module\Project\Domain\Repository\ProjectRepositoryInterface;
use App\Tests\Unit\Deal\Support\DealServiceFixture;
use Codeception\Test\Unit;
use DateTimeImmutable;
use ReflectionProperty;

final class DealDocumentServiceTest extends Unit
{
    use DealServiceFixture;

    private const DOCX = OfficeTemplateRenderer::MIME_DOCX;
    private const XLSX = OfficeTemplateRenderer::MIME_XLSX;

    protected function _before(): void
    {
        $this->setUpDealService();
    }

    public function testGenerateCreatesDocumentLinkedToDealAndTemplate(): void
    {
        $deal = $this->createDeal('Договор с клиентом', (int) $this->openStage->getId(), [
            'amount' => 125_000,
            'currency' => 'RUB',
        ]);
        $dealId = (int) $deal->getId();
        $template = $this->template(5, self::DOCX, 'Договор');
        $document = $this->document(77, 'CONTRACT-77', $dealId, 'CONTRACT-77', DocumentKind::Contract, [
            'template_id' => 5,
            'template_name' => 'Договор',
        ]);

        $templates = $this->createMock(DocumentTemplateServiceInterface::class);
        $templates->method('getTemplate')->with(5)->willReturn($template);

        $captured = null;
        $documents = $this->createMock(DocumentServiceInterface::class);
        $documents->method('create')->willReturnCallback(
            function (array $data, ?int $actorId) use (&$captured, $document): Document {
                $captured = ['data' => $data, 'actorId' => $actorId];

                return $document;
            },
        );

        $result = $this->service($documents, $templates)->generate($dealId, 'contract', 5, 42);

        $this->assertSame($document, $result);
        $this->assertIsArray($captured);
        $this->assertSame(42, $captured['actorId']);
        $this->assertSame('deal', $captured['data']['source_entity_type']);
        $this->assertSame($dealId, $captured['data']['source_entity_id']);
        $this->assertSame('contract', $captured['data']['kind']);
        $this->assertSame(125_000, $captured['data']['amount']);
        $this->assertSame('RUB', $captured['data']['currency']);
        $this->assertSame(
            ['template_id' => 5, 'template_name' => 'Договор'],
            $captured['data']['extra'],
        );
    }

    public function testGenerateRejectsNonDocxTemplate(): void
    {
        $deal = $this->createDeal('Сделка', (int) $this->openStage->getId());
        $template = $this->template(5, self::XLSX, 'Таблица');
        $templates = $this->createMock(DocumentTemplateServiceInterface::class);
        $templates->method('getTemplate')->willReturn($template);

        $documents = $this->createMock(DocumentServiceInterface::class);

        $this->expectException(DealValidationException::class);

        $this->service($documents, $templates)->generate((int) $deal->getId(), 'contract', 5);
    }

    public function testDownloadDocxRendersTemplateWithDealValues(): void
    {
        $deal = $this->createDeal('Сделка на рендер', (int) $this->openStage->getId(), [
            'amount' => 250_000,
            'currency' => 'RUB',
        ]);
        $dealId = (int) $deal->getId();
        $template = $this->template(5, self::DOCX, 'Договор');
        $document = $this->document(77, 'CONTRACT-77', $dealId, 'CONTRACT-77', DocumentKind::Contract, [
            'template_id' => 5,
            'template_name' => 'Договор',
        ]);

        $templates = $this->createMock(DocumentTemplateServiceInterface::class);
        $templates->method('getTemplate')->willReturn($template);

        $captured = null;
        $templates->method('renderDocx')->willReturnCallback(
            function (int $templateId, array $values, ?string $fileName = null) use (&$captured): RenderedDocument {
                $captured = [
                    'templateId' => $templateId,
                    'values' => $values,
                    'fileName' => $fileName,
                ];

                return new RenderedDocument('DOCX-BYTES', self::DOCX, 'CONTRACT-77.docx');
            },
        );

        $documents = $this->createMock(DocumentServiceInterface::class);
        $documents->method('findBySource')->with('deal', $dealId)->willReturn([$document]);

        $rendered = $this->service($documents, $templates)->downloadDocx($dealId, 77);

        $this->assertSame('DOCX-BYTES', $rendered->contents);
        $this->assertSame(self::DOCX, $rendered->mimeType);
        $this->assertSame('CONTRACT-77.docx', $rendered->fileName);

        $this->assertIsArray($captured);
        $this->assertSame(5, $captured['templateId']);
        $this->assertSame('Сделка на рендер', $captured['values']['deal.title']);
        $this->assertSame('RUB', $captured['values']['deal.currency']);
        $this->assertSame('2' . "\u{00A0}" . '500,00' . "\u{00A0}" . '₽', $captured['values']['deal.amount']);
        $this->assertSame('250000', $captured['values']['deal.amount_minor']);
    }

    public function testDownloadRejectsDocumentOfAnotherDeal(): void
    {
        $deal = $this->createDeal('Сделка', (int) $this->openStage->getId());
        $documents = $this->createMock(DocumentServiceInterface::class);
        $documents->method('findBySource')->willReturn([]);

        $templates = $this->createMock(DocumentTemplateServiceInterface::class);

        $this->expectException(DealValidationException::class);

        $this->service($documents, $templates)->downloadDocx((int) $deal->getId(), 999);
    }

    public function testDownloadMapsUnknownPlaceholdersToValidationException(): void
    {
        $deal = $this->createDeal('Сделка', (int) $this->openStage->getId());
        $dealId = (int) $deal->getId();
        $template = $this->template(5, self::DOCX, 'Договор');
        $document = $this->document(77, 'CONTRACT-77', $dealId, 'CONTRACT-77', DocumentKind::Contract, [
            'template_id' => 5,
        ]);

        $templates = $this->createMock(DocumentTemplateServiceInterface::class);
        $templates->method('getTemplate')->willReturn($template);
        $templates->method('renderDocx')->willThrowException(
            DocumentTemplateUnknownPlaceholderException::forKeys(['unknown.key']),
        );

        $documents = $this->createMock(DocumentServiceInterface::class);
        $documents->method('findBySource')->willReturn([$document]);

        $this->expectException(DealValidationException::class);
        $this->expectExceptionMessage('unknown.key');

        $this->service($documents, $templates)->downloadDocx($dealId, 77);
    }

    private function service(
        DocumentServiceInterface $documents,
        DocumentTemplateServiceInterface $templates,
    ): DealDocumentService {
        $currencies = $this->createMock(CurrencyServiceInterface::class);
        $currencies->method('getMinorUnits')->willReturn(2);

        return new DealDocumentService(
            $this->deals,
            $documents,
            $templates,
            $this->stages,
            $this->pipelines,
            $this->types,
            $this->tags,
            $this->createMock(CounterpartyRepositoryInterface::class),
            $this->createMock(ContractRepositoryInterface::class),
            $this->createMock(ProjectRepositoryInterface::class),
            $this->createMock(UserRepositoryInterface::class),
            $this->createMock(LegalEntityRepositoryInterface::class),
            $currencies,
        );
    }

    private function template(int $id, string $mimeType, string $name): DocumentTemplate
    {
        $template = new DocumentTemplate(
            $name,
            DocumentType::CONTRACT,
            'contract.docx',
            $mimeType,
            100,
            'contract/2026/11/template.docx',
            '1',
        );

        $property = new ReflectionProperty(DocumentTemplate::class, 'id');
        $property->setValue($template, $id);

        return $template;
    }

    /**
     * @param array<string, mixed>|null $extra
     */
    private function document(
        int $id,
        string $number,
        int $dealId,
        string $title,
        DocumentKind $kind,
        ?array $extra = null,
    ): Document {
        $document = new Document(
            $number,
            $kind,
            new DateTimeImmutable('2026-11-10'),
            sourceEntityType: 'deal',
            sourceEntityId: $dealId,
            title: $title,
            extra: $extra,
        );

        $property = new ReflectionProperty(Document::class, 'id');
        $property->setValue($document, $id);

        return $document;
    }
}
