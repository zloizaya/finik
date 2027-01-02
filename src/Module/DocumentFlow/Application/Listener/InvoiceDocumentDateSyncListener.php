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

namespace App\Module\DocumentFlow\Application\Listener;

use App\Module\DocumentFlow\Domain\Repository\DocumentRepositoryInterface;
use App\Shared\Event\BusinessEvent;
use App\Shared\Event\InvoiceEvent;
use App\Shared\Module\RequiresModule;
use DateTimeImmutable;

/**
 * Синхронизирует дату сформированных по счёту документов с датой счёта.
 *
 * Событие `invoice.updated` публикуется в транзакции обновления счёта, поэтому
 * сбой синхронизации откатывает и изменение счёта — связанные документы не
 * остаются с устаревшей датой. Номер, заголовок, подписи и остальные поля
 * документов не меняются: синхронизируется только `issued_at`.
 */
#[RequiresModule('document')]
final readonly class InvoiceDocumentDateSyncListener
{
    public function __construct(private DocumentRepositoryInterface $documents)
    {
    }

    public function __invoke(BusinessEvent $event): void
    {
        if ($event->getName() !== InvoiceEvent::UPDATED) {
            return;
        }

        $invoiceId = $event->getInt('invoiceId');
        $rawIssuedAt = $event->getString('issuedAt');
        if ($invoiceId === null || $invoiceId < 1 || $rawIssuedAt === null || $rawIssuedAt === '') {
            return;
        }

        $issuedAt = DateTimeImmutable::createFromFormat('!Y-m-d', $rawIssuedAt);
        if ($issuedAt === false || $issuedAt->format('Y-m-d') !== $rawIssuedAt) {
            return;
        }

        foreach ($this->documents->findByInvoiceId($invoiceId) as $document) {
            if ($document->isDeleted()) {
                continue;
            }
            if ($document->getIssuedAt()->format('Y-m-d') === $rawIssuedAt) {
                continue;
            }

            $document->changeIssuedAt($issuedAt);
            $document->touch();
            $this->documents->save($document);
        }
    }
}
