<?php

declare(strict_types=1);

namespace App\Tests\Unit\DocumentFlow;

use App\Module\DocumentFlow\Application\Service\DocumentNumberGenerator;
use App\Module\DocumentFlow\Domain\Enum\DocumentKind;
use App\Module\DocumentFlow\Domain\Repository\DocumentRepositoryInterface;
use Codeception\Test\Unit;

final class DocumentNumberGeneratorTest extends Unit
{
    public function testContinuesSequenceAfterDeletedDocuments(): void
    {
        $repository = $this->createMock(DocumentRepositoryInterface::class);
        $repository->method('findMaxNumberSequence')->with('upd', 'UPD', 2026)->willReturn(4);

        $generator = new DocumentNumberGenerator($repository);
        $this->assertSame('UPD-2026-0005', $generator->generate(DocumentKind::Upd, 2026));
    }

    public function testUsesSeparatePrefixPerKind(): void
    {
        $repository = $this->createMock(DocumentRepositoryInterface::class);
        $repository->method('findMaxNumberSequence')->willReturnCallback(
            static fn (string $kind, string $prefix): int => $kind === 'torg12' ? 9 : 0,
        );

        $generator = new DocumentNumberGenerator($repository);
        $this->assertSame('TORG12-2026-0010', $generator->generate(DocumentKind::Torg12, 2026));
        $this->assertSame('TTN-2026-0001', $generator->generate(DocumentKind::Ttn, 2026));
    }

    public function testYearChangeStartsSeparateSequence(): void
    {
        $repository = $this->createMock(DocumentRepositoryInterface::class);
        $repository->method('findMaxNumberSequence')->willReturnCallback(
            static fn (string $kind, string $prefix, int $year): int => $year === 2025 ? 41 : 0,
        );

        $generator = new DocumentNumberGenerator($repository);
        $this->assertSame('UPD-2025-0042', $generator->generate(DocumentKind::Upd, 2025));
        $this->assertSame('UPD-2026-0001', $generator->generate(DocumentKind::Upd, 2026));
    }
}
