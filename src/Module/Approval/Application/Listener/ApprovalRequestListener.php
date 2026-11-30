<?php

declare(strict_types=1);

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Affero General Public License as published
 * by the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU Affero General Public License for more details.
 *
 * You should have received a copy of the GNU Affero General Public License
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 */

namespace App\Module\Approval\Application\Listener;

use App\Module\Approval\Application\Service\ApprovalServiceInterface;
use App\Shared\Event\BusinessEvent;
use App\Shared\Event\InvoiceEvent;
use App\Shared\Event\TransactionEvent;

/**
 * Реакция модуля Approval на создание операций и счетов: если для типа сущности
 * есть активное правило, а сумма превышает его порог, автоматически заводится
 * заявка на согласование (статус `pending`).
 *
 * Связь идёт через событие, а не прямой вызов из TransactionService/InvoiceService:
 * иначе возник бы цикл сервисов — Invoice уже создаёт операции оплаты через
 * контракт Transaction. Подписка — `config/common/events/approval.php`.
 *
 * Переводы не согласуются: они не меняют совокупный остаток, и их сумма не
 * является экономическим событием. Решение по заявке принимает роль, указанная
 * в правиле (`ApprovalRule::getRole()`).
 */
#[\App\Shared\Module\RequiresModule('approval')]
final class ApprovalRequestListener
{
    /** Типы сущностей, для которых правила согласования применяются. */
    private const HANDLED_EVENTS = [
        TransactionEvent::CREATED => 'transaction',
        InvoiceEvent::CREATED => 'invoice',
    ];

    public function __construct(
        private readonly ApprovalServiceInterface $approvals,
    ) {
    }

    public function __invoke(BusinessEvent $event): void
    {
        $entityType = self::HANDLED_EVENTS[$event->getName()] ?? null;
        if ($entityType === null) {
            return;
        }

        $entityId = $event->getInt('transactionId') ?? $event->getInt('invoiceId');
        $amount = $event->getInt('amount');
        if ($entityId === null || $amount === null) {
            return;
        }

        $this->approvals->createRequest($entityType, $entityId, $amount);
    }
}