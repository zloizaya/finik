<?php

declare(strict_types=1);

namespace App\Tests\Unit\DocumentFlow;

use App\Module\DocumentFlow\Application\Service\DocumentCompletenessChecker;
use App\Module\DocumentFlow\Domain\Entity\Document;
use App\Module\DocumentFlow\Domain\Entity\DocumentRequirement;
use App\Module\DocumentFlow\Domain\Enum\DocumentKind;
use App\Module\DocumentFlow\Domain\Repository\DocumentRequirementRepositoryInterface;
use App\Module\DocumentFlow\Domain\Service\DocumentAttachmentGuardInterface;
use Codeception\Test\Unit;
use DateTimeImmutable;
use ReflectionProperty;

final class DocumentCompletenessCheckerTest extends Unit
{
    public function testReportsMissingAmountAttachmentsAndSignatures(): void
    {
        $requirements = $this->createMock(DocumentRequirementRepositoryInterface::class);
        $requirements->method('findByKind')->willReturn([
            new DocumentRequirement('upd', 'number', 'Номер'),
            new DocumentRequirement('upd', 'amount', 'Сумма'),
            new DocumentRequirement('upd', 'attachments', 'Вложения'),
            new DocumentRequirement('upd', 'signatures', 'Подписи'),
        ]);
        $guard = $this->createMock(DocumentAttachmentGuardInterface::class);
        $guard->method('hasAttachments')->willReturn(false);

        $document = new Document('UPD-1', DocumentKind::Upd, new DateTimeImmutable('2026-01-01'));
        (new ReflectionProperty(Document::class, 'id'))->setValue($document, 1);

        $result = (new DocumentCompletenessChecker($requirements, $guard))->check($document);

        $this->assertFalse($result['complete']);
        $this->assertSame(['amount', 'attachments', 'signatures'], $result['missing']);
    }

    public function testCompleteWhenAllRequiredFieldsPresent(): void
    {
        $requirements = $this->createMock(DocumentRequirementRepositoryInterface::class);
        $requirements->method('findByKind')->willReturn([
            new DocumentRequirement('upd', 'number', 'Номер'),
            new DocumentRequirement('upd', 'amount', 'Сумма'),
        ]);
        $guard = $this->createMock(DocumentAttachmentGuardInterface::class);

        $document = new Document('UPD-1', DocumentKind::Upd, new DateTimeImmutable('2026-01-01'), amount: 100);

        $result = (new DocumentCompletenessChecker($requirements, $guard))->check($document);

        $this->assertTrue($result['complete']);
        $this->assertSame([], $result['missing']);
    }
}
