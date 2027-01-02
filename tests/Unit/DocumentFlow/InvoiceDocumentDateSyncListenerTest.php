<?php

declare(strict_types=1);

namespace App\Tests\Unit\DocumentFlow;

use App\Module\DocumentFlow\Application\Listener\InvoiceDocumentDateSyncListener;
use App\Module\DocumentFlow\Domain\Entity\Document;
use App\Module\DocumentFlow\Domain\Enum\DocumentKind;
use App\Module\DocumentFlow\Domain\Enum\DocumentStatus;
use App\Module\DocumentFlow\Domain\Repository\DocumentRepositoryInterface;
use App\Shared\Event\BusinessEvent;
use App\Shared\Event\InvoiceEvent;
use Codeception\Test\Unit;
use DateTimeImmutable;
use ReflectionProperty;

final class InvoiceDocumentDateSyncListenerTest extends Unit
{
    public function testSyncsAllLinkedDocumentKindsAndPreservesOtherFields(): void
    {
        $documents = [];
        $expectedSavedIds = [];
        $id = 100;
        foreach (DocumentKind::cases() as $kind) {
            $document = $this->document(
                $id,
                $kind,
                '2026-12-31',
                'DOC-' . $kind->value,
                'Документ по счёту 132',
                DocumentStatus::Signed,
                ['director' => 'Иванов'],
                ['source' => 'invoice', 'comment' => 'без изменений'],
            );
            $documents[] = $document;
            $expectedSavedIds[] = $id;
            $id++;
        }

        $alreadySynced = $this->document(200, DocumentKind::Upd, '2027-01-01', 'UPD-CURRENT', 'Актуальный');
        $documents[] = $alreadySynced;
        $deleted = $this->document(201, DocumentKind::Act, '2026-12-31', 'ACT-DELETED', 'Удалённый');
        $deleted->markDeleted();
        $documents[] = $deleted;

        $repository = $this->createMock(DocumentRepositoryInterface::class);
        $repository->expects($this->once())
            ->method('findByInvoiceId')
            ->with(5)
            ->willReturn($documents);
        $savedIds = [];
        $repository->expects($this->exactly(count($expectedSavedIds)))
            ->method('save')
            ->willReturnCallback(static function (Document $document) use (&$savedIds): void {
                $savedIds[] = $document->getId();
            });

        $listener = new InvoiceDocumentDateSyncListener($repository);
        $listener(new BusinessEvent(InvoiceEvent::UPDATED, [
            'invoiceId' => 5,
            'issuedAt' => '2027-01-01',
            'previousIssuedAt' => '2026-12-31',
        ]));

        $this->assertSame($expectedSavedIds, $savedIds);
        foreach (array_slice($documents, 0, count($expectedSavedIds)) as $index => $document) {
            $kind = DocumentKind::cases()[$index];
            $this->assertSame('2027-01-01', $document->getIssuedAt()->format('Y-m-d'));
            $this->assertSame('DOC-' . $kind->value, $document->getNumber());
            $this->assertSame('Документ по счёту 132', $document->getTitle());
            $this->assertSame(DocumentStatus::Signed, $document->getStatus());
            $this->assertSame(['director' => 'Иванов'], $document->getSignatures());
            $this->assertSame(
                ['source' => 'invoice', 'comment' => 'без изменений'],
                $document->getExtra(),
            );
            $this->assertSame(5, $document->getInvoiceId());
            $this->assertSame('invoice', $document->getSourceEntityType());
            $this->assertSame(5, $document->getSourceEntityId());
            $this->assertNotNull($document->getUpdatedAt());
        }

        $this->assertSame('2027-01-01', $alreadySynced->getIssuedAt()->format('Y-m-d'));
        $this->assertNull($alreadySynced->getUpdatedAt());
        $this->assertSame('2026-12-31', $deleted->getIssuedAt()->format('Y-m-d'));
        $this->assertNull($deleted->getUpdatedAt());
    }

    public function testIgnoresOtherEventsAndInvalidDates(): void
    {
        $repository = $this->createMock(DocumentRepositoryInterface::class);
        $repository->expects($this->never())->method('findByInvoiceId');
        $repository->expects($this->never())->method('save');

        $listener = new InvoiceDocumentDateSyncListener($repository);
        $listener(new BusinessEvent(InvoiceEvent::CREATED, ['invoiceId' => 5]));
        $listener(new BusinessEvent(InvoiceEvent::UPDATED, ['invoiceId' => 5, 'issuedAt' => '31.12.2026']));
        $listener(new BusinessEvent(InvoiceEvent::UPDATED, ['invoiceId' => 5, 'issuedAt' => '2027-02-31']));
        $listener(new BusinessEvent(InvoiceEvent::UPDATED, ['issuedAt' => '2027-01-01']));
    }

    /**
     * @param array<string, string>|null $signatures
     * @param array<string, mixed>|null $extra
     */
    private function document(
        int $id,
        DocumentKind $kind,
        string $issuedAt,
        string $number,
        string $title,
        DocumentStatus $status = DocumentStatus::Draft,
        ?array $signatures = null,
        ?array $extra = null,
    ): Document {
        $document = new Document(
            number: $number,
            kind: $kind,
            issuedAt: new DateTimeImmutable($issuedAt),
            counterpartyId: 7,
            invoiceId: 5,
            amount: 125_00,
            currency: 'RUB',
            title: $title,
            extra: $extra,
            signatures: $signatures,
            sourceEntityType: 'invoice',
            sourceEntityId: 5,
            status: $status,
        );
        (new ReflectionProperty(Document::class, 'id'))->setValue($document, $id);

        return $document;
    }
}
