<?php

declare(strict_types=1);

namespace App\Module\Accounting\Application\Listener;

use App\Module\Accounting\Domain\Enum\AccountingEventType;
use App\Module\Accounting\Domain\Service\PostingServiceInterface;
use App\Shared\Event\BusinessEvent;
use App\Shared\Event\DealEvent;
use DateTimeImmutable;
use Psr\Log\LoggerInterface;
use Throwable;

use function mb_substr;

/**
 * Автоматические проводки по сделкам.
 *
 * `deal.won`/`deal.lost` проводятся только при включённом правиле
 * (по умолчанию оба выключены, чтобы не дублировать выручку по счёту).
 * Если правило неактивно — `postForEvent()` вернёт `null`, никаких записей
 * не создаётся.
 */
#[\App\Shared\Module\RequiresModule('accounting')]
final class DealAccountingListener
{
    private const HANDLED_EVENTS = [
        DealEvent::WON => AccountingEventType::DealWon,
        DealEvent::LOST => AccountingEventType::DealLost,
    ];

    public function __construct(
        private readonly PostingServiceInterface $postingService,
        private readonly LoggerInterface $logger,
    ) {}

    public function __invoke(BusinessEvent $event): void
    {
        $eventType = self::HANDLED_EVENTS[$event->getName()] ?? null;
        if ($eventType === null) {
            return;
        }

        $dealId = $event->getInt('dealId');
        $amount = $event->getInt('amount');
        if ($dealId === null || $amount === null || $amount <= 0) {
            return;
        }

        try {
            $this->postingService->postForEvent(
                $eventType,
                'deal',
                $dealId,
                [
                    'amount' => $amount,
                    'currency' => $event->getString('currency') ?? 'RUB',
                    'description' => $this->description($eventType, $event->getString('title')),
                    'entryDate' => new DateTimeImmutable('today'),
                    'dealId' => $dealId,
                ],
            );
        } catch (Throwable $exception) {
            $this->logger->error('Failed to create accounting entry for deal event.', [
                'event' => $event->getName(),
                'context' => $event->getContext(),
                'exception' => $exception,
            ]);
        }
    }

    private function description(AccountingEventType $eventType, ?string $title): string
    {
        $prefix = $eventType === AccountingEventType::DealWon
            ? 'Выигранная сделка'
            : 'Проигранная сделка';

        $description = $title === null || $title === '' ? $prefix : $prefix . ': ' . $title;

        return mb_substr($description, 0, 255);
    }
}
