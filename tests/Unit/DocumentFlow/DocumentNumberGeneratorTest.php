<?php

declare(strict_types=1);

namespace Tests\Unit\DocumentFlow;

use App\Module\DocumentFlow\Application\Service\DocumentNumberGenerator;
use App\Module\DocumentFlow\Domain\Enum\DocumentKind;
use App\Module\DocumentFlow\Domain\Repository\DocumentRepositoryInterface;
use App\Module\DocumentNumbering\Domain\Service\DocumentNumberingServiceInterface;
use Codeception\Test\Unit;
use DateTimeImmutable;

final class DocumentNumberGeneratorTest extends Unit
{
    public function testContinuesSequenceAfterDeletedDocuments(): void
    {
        $repository = $this->createMock(DocumentRepositoryInterface::class);
        $repository->expects($this->once())
            ->method('findMaxNumberSequence')
            ->with('upd', 'UPD', 2026)
            ->willReturn(4);
        $numbering = $this->createMock(DocumentNumberingServiceInterface::class);
        $numbering->method('isEnabled')->with('upd')->willReturn(false);
        $generator = new DocumentNumberGenerator($repository, $numbering);

        $this->assertSame(
            'UPD-2026-0005',
            $generator->generate(DocumentKind::Upd, new DateTimeImmutable('2026-05-01')),
        );
    }

    public function testUsesSeparatePrefixPerKind(): void
    {
        $repository = $this->createMock(DocumentRepositoryInterface::class);
        $repository->expects($this->exactly(2))
            ->method('findMaxNumberSequence')
            ->willReturnCallback(static function (string $kind, string $prefix, int $year): int {
                return match ($kind) {
                    'torg12' => 9,
                    default => 0,
                };
            });
        $numbering = $this->createMock(DocumentNumberingServiceInterface::class);
        $numbering->method('isEnabled')->willReturn(false);
        $generator = new DocumentNumberGenerator($repository, $numbering);

        $this->assertSame(
            'TORG12-2026-0010',
            $generator->generate(DocumentKind::Torg12, new DateTimeImmutable('2026-05-01')),
        );
        $this->assertSame(
            'TTN-2026-0001',
            $generator->generate(DocumentKind::Ttn, new DateTimeImmutable('2026-05-01')),
        );
    }

    public function testYearChangeStartsSeparateSequence(): void
    {
        $repository = $this->createMock(DocumentRepositoryInterface::class);
        $repository->expects($this->exactly(2))
            ->method('findMaxNumberSequence')
            ->willReturnCallback(static function (string $kind, string $prefix, int $year): int {
                return $year === 2025 ? 41 : 0;
            });
        $numbering = $this->createMock(DocumentNumberingServiceInterface::class);
        $numbering->method('isEnabled')->willReturn(false);
        $generator = new DocumentNumberGenerator($repository, $numbering);

        $this->assertSame(
            'UPD-2025-0042',
            $generator->generate(DocumentKind::Upd, new DateTimeImmutable('2025-12-31')),
        );
        $this->assertSame(
            'UPD-2026-0001',
            $generator->generate(DocumentKind::Upd, new DateTimeImmutable('2026-01-01')),
        );
    }

    public function testInvoiceIgnoresInvoiceNumberingCounter(): void
    {
        $repository = $this->createMock(DocumentRepositoryInterface::class);
        $repository->expects($this->once())
            ->method('findMaxNumberSequence')
            ->with('invoice', 'INV', 2026)
            ->willReturn(0);
        $numbering = $this->createMock(DocumentNumberingServiceInterface::class);
        $numbering->expects($this->never())->method('isEnabled');
        $numbering->expects($this->never())->method('generate');
        $generator = new DocumentNumberGenerator($repository, $numbering);

        $this->assertSame(
            'INV-2026-0001',
            $generator->generate(DocumentKind::Invoice, new DateTimeImmutable('2026-05-01')),
        );
        $this->assertFalse($generator->isCustomEnabled(DocumentKind::Invoice));
    }

    public function testOtherKindsUseCustomNumberingWhenEnabled(): void
    {
        $date = new DateTimeImmutable('2026-05-01');
        $repository = $this->createMock(DocumentRepositoryInterface::class);
        $repository->expects($this->never())->method('findMaxNumberSequence');
        $numbering = $this->createMock(DocumentNumberingServiceInterface::class);
        $numbering->expects($this->any())->method('isEnabled')->with('act')->willReturn(true);
        $numbering->expects($this->once())->method('generate')->with('act', $date)->willReturn('ACT-2026-0007');
        $generator = new DocumentNumberGenerator($repository, $numbering);

        $this->assertSame('ACT-2026-0007', $generator->generate(DocumentKind::Act, $date));
        $this->assertTrue($generator->isCustomEnabled(DocumentKind::Act));
    }
}
