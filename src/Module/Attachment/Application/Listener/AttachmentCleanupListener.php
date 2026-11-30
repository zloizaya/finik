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

namespace App\Module\Attachment\Application\Listener;

use App\Module\Attachment\Domain\Service\AttachmentServiceInterface;
use App\Shared\Event\BusinessEvent;
use App\Shared\Event\ContractEvent;
use App\Shared\Event\ContactEvent;
use App\Shared\Event\CounterpartyEvent;
use App\Shared\Event\DocumentEvent;
use App\Shared\Event\InvoiceEvent;
use App\Shared\Event\TransactionEvent;
use App\Shared\Event\VatInvoiceEvent;

/**
 * Каскадное удаление вложений: удалён владелец — удаляются его записи в
 * `attachments` и файлы в хранилище. Прямой зависимости модулей-владельцев на
 * Attachment нет: очистка идёт через слушание их `DELETED`-событий (иначе
 * была бы DI-цикла Invoice/CycleAttachments→TargetResolver→репозитории
 * всех модулей). Удаление не рекурсивное — только прямой владелец.
 */
#[\App\Shared\Module\RequiresModule('attachment')]
final class AttachmentCleanupListener
{
    /** @var array<string, array{type: string, key: string}> */
    private const MAP = [
        TransactionEvent::DELETED => ['type' => 'transaction', 'key' => 'transactionId'],
        InvoiceEvent::DELETED => ['type' => 'invoice', 'key' => 'invoiceId'],
        ContractEvent::DELETED => ['type' => 'contract', 'key' => 'contractId'],
        CounterpartyEvent::DELETED => ['type' => 'counterparty', 'key' => 'counterpartyId'],
        ContactEvent::DELETED => ['type' => 'contact', 'key' => 'contactId'],
        VatInvoiceEvent::DELETED => ['type' => 'vat-invoice', 'key' => 'vatInvoiceId'],
        DocumentEvent::DELETED => ['type' => 'document', 'key' => 'documentId'],
    ];

    public function __construct(
        private readonly AttachmentServiceInterface $attachments,
    ) {
    }

    public function __invoke(BusinessEvent $event): void
    {
        $map = self::MAP[$event->getName()] ?? null;

        if ($map === null) {
            return;
        }

        $entityId = $event->getInt($map['key']);

        if ($entityId === null) {
            return;
        }

        $this->attachments->deleteByEntity($map['type'], (string) $entityId);
    }
}
