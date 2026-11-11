<?php

declare(strict_types=1);

namespace App\Module\Deal\Domain\Service;

use DateTimeImmutable;

interface DealAutomationServiceInterface
{
    /**
     * Реакция на регистрацию оплаты счёта: при полной оплате всех счетов
     * сделки и настроенной `auto_won_stage_id` сделка переводится в успех.
     */
    public function onInvoicePaymentRegistered(
        int $invoiceId,
        ?int $dealId,
        bool $fullyPaid,
        ?int $actorId = null,
    ): void;

    /**
     * Read-only предпросмотр сделок, которые были бы переведены в auto-lost.
     *
     * @return list<array{
     *     dealId: int,
     *     title: string,
     *     invoiceId: int,
     *     invoiceNumber: string,
     *     daysOverdue: int,
     *     remainingAmount: int,
     *     currency: string
     * }>
     */
    public function previewOverdueInvoices(
        DateTimeImmutable $asOf,
        int $days,
        ?int $pipelineId = null,
    ): array;

    /**
     * Переводит просроченные открытые сделки в auto-lost.
     *
     * @return int Количество переведённых сделок
     */
    public function scanOverdueInvoices(DateTimeImmutable $asOf): int;
}
