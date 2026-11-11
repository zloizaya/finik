<?php

declare(strict_types=1);

namespace App\Module\Deal\Application\Service;

use App\Module\Audit\Domain\Enum\AuditAction;
use App\Module\Audit\Domain\Service\AuditServiceInterface;
use App\Module\Deal\Domain\Entity\Deal;
use App\Module\Deal\Domain\Enum\DealStatus;
use App\Module\Deal\Domain\Repository\DealPipelineRepositoryInterface;
use App\Module\Deal\Domain\Repository\DealRepositoryInterface;
use App\Module\Deal\Domain\Service\DealAutomationServiceInterface;
use App\Module\Deal\Domain\Service\DealServiceInterface;
use App\Module\Invoice\Domain\Entity\Invoice;
use App\Module\Invoice\Domain\Repository\InvoiceRepositoryInterface;
use App\Module\Settings\Domain\Enum\SettingKey;
use App\Module\Settings\Domain\Service\SettingsServiceInterface;
use DateTimeImmutable;
use Psr\Log\LoggerInterface;
use Throwable;

use function max;
use function sprintf;

/**
 * Автоматизация стадии сделки по оплате счетов.
 *
 * ### Авто-успех
 *
 * Платёж по счёту — единственный триггер: если сделка открыта, в воронке
 * задана `auto_won_stage_id` и ВСЕ счета сделки (не удалённые) полностью
 * оплачены, сделка переводится в успех с причиной `payment_received`.
 * Частичная оплата или хотя бы один неоплаченный счёт оставляют сделку
 * в работе. Повторный вызов для уже выигранной сделки ничего не делает.
 *
 * ### Авто-провал
 *
 * Ежедневный скан (`deal:automation-scan`) переводит открытые сделки в
 * `auto_lost_stage_id`, если есть неоплаченный счёт, срок которого истёк
 * более чем `crm.auto_lose_overdue_days` дней назад (по умолчанию 7).
 * Предпросмотр (`previewOverdueInvoices`) считает тот же набор, но ничего
 * не записывает.
 *
 * ### Feature flag
 *
 * Пока `crm.auto_close.enabled` выключен, автоматизация не меняет данные:
 * ни слушатель оплаты, ни скан. Предпросмотр остаётся доступным — он нужен
 * для настройки воронки до включения флага.
 *
 * ### Ошибки
 *
 * Ошибка автоматизации не должна откатывать уже зафиксированный платёж:
 * слушатель события ловит исключения и пишет audit/log. Скан ловит ошибки
 * по каждой сделке, чтобы одна проблемная запись не останавливала остальные.
 */
final class DealAutomationService implements DealAutomationServiceInterface
{
    public const REASON_PAYMENT_RECEIVED = 'payment_received';
    public const REASON_INVOICE_OVERDUE = 'invoice_overdue';

    private const ENTITY_TYPE = 'deal';

    public function __construct(
        private readonly DealRepositoryInterface $deals,
        private readonly DealPipelineRepositoryInterface $pipelines,
        private readonly InvoiceRepositoryInterface $invoices,
        private readonly DealServiceInterface $dealService,
        private readonly SettingsServiceInterface $settings,
        private readonly AuditServiceInterface $auditService,
        private readonly LoggerInterface $logger,
        private readonly bool $autoCloseEnabled = true,
    ) {
    }

    public function onInvoicePaymentRegistered(
        int $invoiceId,
        ?int $dealId,
        bool $fullyPaid,
        ?int $actorId = null,
    ): void {
        if (!$this->autoCloseEnabled || $dealId === null || !$fullyPaid) {
            return;
        }

        $deal = $this->deals->findById($dealId);

        if ($deal === null || $deal->getStatus() !== DealStatus::Open || $deal->isAutomationPaused()) {
            return;
        }

        $pipeline = $this->pipelines->findById($deal->getPipelineId());
        $targetStageId = $pipeline?->getAutoWonStageId();

        if ($targetStageId === null || $deal->getStageId() === $targetStageId) {
            return;
        }

        $dealInvoices = $this->dealInvoices($dealId);

        if ($dealInvoices === [] || !$this->allInvoicesPaid($dealInvoices)) {
            return;
        }

        $previousStageId = $deal->getStageId();
        $moved = $this->dealService->moveToStage(
            $dealId,
            $targetStageId,
            self::REASON_PAYMENT_RECEIVED,
            $actorId,
        );

        // Если стадия не изменилась (параллельный процесс уже перевёл сделку),
        // повторный audit не пишем — идемпотентность важнее.
        if ($moved->getStageId() === $previousStageId) {
            return;
        }

        $this->auditAutomation(
            $dealId,
            'deal.auto_won',
            self::REASON_PAYMENT_RECEIVED,
            $targetStageId,
            $actorId,
            ['invoiceId' => $invoiceId],
        );
    }

    public function previewOverdueInvoices(
        DateTimeImmutable $asOf,
        int $days,
        ?int $pipelineId = null,
    ): array {
        $days = max(0, $days);
        $result = [];

        foreach ($this->deals->findOpenForAutomation($pipelineId) as $deal) {
            if ($deal->getStatus() !== DealStatus::Open || $deal->isAutomationPaused()) {
                continue;
            }

            $pipeline = $this->pipelines->findById($deal->getPipelineId());

            if ($pipeline === null || $pipeline->getAutoLostStageId() === null) {
                continue;
            }

            foreach ($this->overdueInvoices($deal, $asOf, $days) as $invoice) {
                $result[] = [
                    'dealId' => (int) $deal->getId(),
                    'title' => $deal->getTitle(),
                    'invoiceId' => (int) $invoice->getId(),
                    'invoiceNumber' => $invoice->getNumber(),
                    'daysOverdue' => $this->daysOverdue($invoice, $asOf),
                    'remainingAmount' => $invoice->getOutstanding(),
                    'currency' => $invoice->getCurrency(),
                ];
            }
        }

        return $result;
    }

    public function scanOverdueInvoices(DateTimeImmutable $asOf): int
    {
        if (!$this->autoCloseEnabled) {
            return 0;
        }

        $days = $this->overdueDays();
        $moved = 0;

        foreach ($this->deals->findOpenForAutomation() as $deal) {
            try {
                if ($deal->getStatus() !== DealStatus::Open || $deal->isAutomationPaused()) {
                    continue;
                }

                $pipeline = $this->pipelines->findById($deal->getPipelineId());
                $targetStageId = $pipeline?->getAutoLostStageId();

                if ($targetStageId === null) {
                    continue;
                }

                $overdue = $this->overdueInvoices($deal, $asOf, $days);

                if ($overdue === []) {
                    continue;
                }

                $dealId = (int) $deal->getId();
                $previousStageId = $deal->getStageId();
                $movedDeal = $this->dealService->moveToStage(
                    $dealId,
                    $targetStageId,
                    self::REASON_INVOICE_OVERDUE,
                );

                if ($movedDeal->getStageId() === $previousStageId) {
                    continue;
                }

                ++$moved;
                $firstInvoice = $overdue[0];

                $this->auditAutomation(
                    $dealId,
                    'deal.auto_lost',
                    self::REASON_INVOICE_OVERDUE,
                    $targetStageId,
                    null,
                    [
                        'invoiceId' => $firstInvoice->getId(),
                        'invoiceNumber' => $firstInvoice->getNumber(),
                        'daysOverdue' => $this->daysOverdue($firstInvoice, $asOf),
                        'remainingAmount' => $firstInvoice->getOutstanding(),
                    ],
                );
            } catch (Throwable $exception) {
                $this->logger->error('Failed to auto-lose deal by overdue invoice.', [
                    'dealId' => $deal->getId(),
                    'exception' => $exception,
                ]);
            }
        }

        return $moved;
    }

    /**
     * @return list<Invoice>
     */
    private function dealInvoices(int $dealId): array
    {
        $invoices = [];

        foreach ($this->invoices->findByDealId($dealId) as $invoice) {
            if (!$invoice->isDeleted()) {
                $invoices[] = $invoice;
            }
        }

        return $invoices;
    }

    /**
     * @param list<Invoice> $invoices
     */
    private function allInvoicesPaid(array $invoices): bool
    {
        if ($invoices === []) {
            return false;
        }

        foreach ($invoices as $invoice) {
            if ($invoice->getOutstanding() !== 0) {
                return false;
            }
        }

        return true;
    }

    /**
     * @return list<Invoice>
     */
    private function overdueInvoices(Deal $deal, DateTimeImmutable $asOf, int $days): array
    {
        $dealId = $deal->getId();

        if ($dealId === null) {
            return [];
        }

        $result = [];

        foreach ($this->invoices->findByDealId($dealId) as $invoice) {
            if ($invoice->isDeleted() || $invoice->isSettled()) {
                continue;
            }

            $dueAt = $invoice->getDueAt();

            if ($dueAt === null || $invoice->getOutstanding() <= 0) {
                continue;
            }

            if ($dueAt->modify(sprintf('+%d days', $days)) < $asOf) {
                $result[] = $invoice;
            }
        }

        return $result;
    }

    private function daysOverdue(Invoice $invoice, DateTimeImmutable $asOf): int
    {
        $dueAt = $invoice->getDueAt();

        return $dueAt === null ? 0 : (int) $dueAt->diff($asOf)->days;
    }

    private function overdueDays(): int
    {
        $days = (int) $this->settings->get(SettingKey::CrmAutoLoseOverdueDays->value);

        return $days > 0 ? $days : SettingKey::DEFAULT_CRM_AUTO_LOSE_OVERDUE_DAYS;
    }

    /**
     * @param array<string, mixed> $extra
     */
    private function auditAutomation(
        int $dealId,
        string $event,
        string $reason,
        int $stageId,
        ?int $actorId,
        array $extra = [],
    ): void {
        $this->auditService->log(
            self::ENTITY_TYPE,
            (string) $dealId,
            AuditAction::Update,
            $actorId,
            [
                'event' => $event,
                'reason' => $reason,
                'stageId' => $stageId,
            ] + $extra,
        );
    }
}
