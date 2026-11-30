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

namespace App\Module\Invoice\Application\Listener;

use App\Module\Invoice\Domain\Service\InvoiceServiceInterface;
use App\Shared\Event\BusinessEvent;
use App\Shared\Event\TransactionEvent;

/**
 * Реакция модуля Invoice на удаление операции: платёж, созданный этой
 * операцией, отвязывается от счёта, оплаченная сумма и статус
 * пересчитываются.
 *
 * Связь идёт через событие (а не прямую зависимость Transaction → Invoice),
 * чтобы не возникло цикла сервисов: Invoice и так создаёт операции оплаты
 * через контракт модуля Transaction.
 */
#[\App\Shared\Module\RequiresModule('invoice')]
final class InvoicePaymentListener
{
    public function __construct(
        private readonly InvoiceServiceInterface $invoices,
    ) {
    }

    public function __invoke(BusinessEvent $event): void
    {
        if ($event->getName() !== TransactionEvent::DELETED) {
            return;
        }

        $transactionId = $event->getInt('transactionId');
        if ($transactionId !== null) {
            $this->invoices->detachPaymentsByTransaction($transactionId);
        }
    }
}
