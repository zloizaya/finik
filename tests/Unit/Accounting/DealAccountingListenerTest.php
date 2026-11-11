<?php

declare(strict_types=1);

namespace App\Tests\Unit\Accounting;

use App\Module\Accounting\Application\Listener\DealAccountingListener;
use App\Module\Accounting\Domain\Enum\AccountingEventType;
use App\Module\Accounting\Domain\Service\PostingServiceInterface;
use App\Shared\Event\BusinessEvent;
use App\Shared\Event\DealEvent;
use Codeception\Test\Unit;
use Psr\Log\NullLogger;

final class DealAccountingListenerTest extends Unit
{
    public function testDealWonPostsByRule(): void
    {
        $posting = $this->createMock(PostingServiceInterface::class);
        $posting->expects($this->once())
            ->method('postForEvent')
            ->with(
                AccountingEventType::DealWon,
                'deal',
                12,
                $this->callback(static fn(array $context): bool => $context['amount'] === 500_00
                    && $context['currency'] === 'RUB'
                    && $context['dealId'] === 12),
            )
            ->willReturn(null);

        $listener = new DealAccountingListener($posting, new NullLogger());
        $listener(new BusinessEvent(DealEvent::WON, [
            'dealId' => 12,
            'title' => 'Крупная сделка',
            'amount' => 500_00,
            'currency' => 'RUB',
        ]));
    }

    public function testDealLostPostsByRule(): void
    {
        $posting = $this->createMock(PostingServiceInterface::class);
        $posting->expects($this->once())
            ->method('postForEvent')
            ->with(
                AccountingEventType::DealLost,
                'deal',
                13,
                $this->callback(static fn(array $context): bool => $context['amount'] === 10_00),
            )
            ->willReturn(null);

        $listener = new DealAccountingListener($posting, new NullLogger());
        $listener(new BusinessEvent(DealEvent::LOST, [
            'dealId' => 13,
            'amount' => 10_00,
            'currency' => 'RUB',
        ]));
    }

    public function testZeroAmountIsIgnored(): void
    {
        $posting = $this->createMock(PostingServiceInterface::class);
        $posting->expects($this->never())->method('postForEvent');

        $listener = new DealAccountingListener($posting, new NullLogger());
        $listener(new BusinessEvent(DealEvent::WON, [
            'dealId' => 12,
            'amount' => 0,
            'currency' => 'RUB',
        ]));
    }
}
