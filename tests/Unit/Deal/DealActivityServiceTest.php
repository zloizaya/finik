<?php

declare(strict_types=1);

namespace App\Tests\Unit\Deal;

use App\Module\Accounting\Domain\Entity\AccountingEntry;
use App\Module\Accounting\Domain\Enum\AccountingEventType;
use App\Module\Accounting\Domain\Repository\AccountingEntryRepositoryInterface;
use App\Module\Audit\Domain\Service\AuditServiceInterface;
use App\Module\Deal\Application\Service\DealActivityService;
use App\Module\Deal\Domain\Repository\DealCommentRepositoryInterface;
use App\Module\DocumentFlow\Domain\Service\DocumentServiceInterface;
use App\Module\Invoice\Domain\Repository\InvoiceRepositoryInterface;
use App\Module\Task\Domain\Repository\TaskRepositoryInterface;
use App\Tests\Unit\Deal\Support\DealServiceFixture;
use Codeception\Test\Unit;
use DateTimeImmutable;

final class DealActivityServiceTest extends Unit
{
    use DealServiceFixture;

    protected function _before(): void
    {
        $this->setUpDealService();
    }

    public function testFeedIncludesPostingsAndCounts(): void
    {
        $deal = $this->createDeal('Сделка с проводками', (int) $this->openStage->getId());
        $dealId = (int) $deal->getId();

        $posting = new AccountingEntry(
            new DateTimeImmutable('2026-11-10'),
            'Выручка по сделке',
            AccountingEventType::DealWon,
            'deal',
            $dealId,
            $dealId,
        );

        $tasks = $this->createMock(TaskRepositoryInterface::class);
        $tasks->method('findByEntity')->with('deal', $dealId)->willReturn([]);

        $documents = $this->createMock(DocumentServiceInterface::class);
        $documents->method('findBySource')->with('deal', $dealId)->willReturn([]);

        $invoices = $this->createMock(InvoiceRepositoryInterface::class);
        $invoices->method('findByDealId')->with($dealId)->willReturn([]);

        $comments = $this->createMock(DealCommentRepositoryInterface::class);
        $comments->method('findByDeal')->with($dealId)->willReturn([]);

        $postings = $this->createMock(AccountingEntryRepositoryInterface::class);
        $postings->method('findByDeal')->with($dealId)->willReturn([$posting]);

        $service = new DealActivityService(
            $this->deals,
            $comments,
            $tasks,
            $documents,
            $invoices,
            $this->createMock(AuditServiceInterface::class),
            $postings,
        );

        $feed = $service->getFeed($dealId);

        $this->assertSame([$posting], $feed['postings']);
        $this->assertSame(1, $feed['counts']['postings']);
        $this->assertSame(0, $feed['counts']['tasks']);
        $this->assertSame(0, $feed['counts']['documents']);
        $this->assertSame(0, $feed['counts']['invoices']);
        $this->assertSame(0, $feed['counts']['comments']);
    }
}
