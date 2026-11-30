<?php

declare(strict_types=1);

namespace App\Module\Deal\Application\Listener;

use App\Module\Audit\Domain\Enum\AuditAction;
use App\Module\Audit\Domain\Service\AuditServiceInterface;
use App\Module\Deal\Domain\Service\DealAutomationServiceInterface;
use App\Shared\Event\BusinessEvent;
use App\Shared\Event\InvoiceEvent;
use Psr\Log\LoggerInterface;
use Throwable;

use function mb_substr;

/**
 * Реакция Deal на оплату счёта: авто-успех сделки.
 *
 * Платёж уже зафиксирован и commit прошёл, поэтому исключение автоматизации
 * не должно ломать ответ API. Ошибка попадает в audit и лог, а сама оплата
 * остаётся в силе.
 */
#[\App\Shared\Module\RequiresModule('deal')]
final class DealPaymentListener
{
    public function __construct(
        private readonly DealAutomationServiceInterface $automation,
        private readonly AuditServiceInterface $auditService,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function __invoke(BusinessEvent $event): void
    {
        if ($event->getName() !== InvoiceEvent::PAYMENT_REGISTERED) {
            return;
        }

        $invoiceId = $event->getInt('invoiceId');
        $dealId = $event->getInt('dealId');

        if ($invoiceId === null || $dealId === null || $invoiceId < 1 || $dealId < 1 || $event->get('fullyPaid') !== true) {
            return;
        }

        try {
            $this->automation->onInvoicePaymentRegistered($invoiceId, $dealId, true);
        } catch (Throwable $exception) {
            $this->logger->error('Failed to auto-win deal after invoice payment.', [
                'dealId' => $dealId,
                'invoiceId' => $invoiceId,
                'exception' => $exception,
            ]);

            try {
                $this->auditService->log(
                    'deal',
                    (string) $dealId,
                    AuditAction::Update,
                    null,
                    [
                        'event' => 'deal.auto_won_failed',
                        'reason' => 'payment_received',
                        'invoiceId' => $invoiceId,
                        'error' => mb_substr($exception->getMessage(), 0, 500),
                    ],
                );
            } catch (Throwable $auditException) {
                $this->logger->error('Failed to audit deal auto-win error.', [
                    'dealId' => $dealId,
                    'exception' => $auditException,
                ]);
            }
        }
    }
}
