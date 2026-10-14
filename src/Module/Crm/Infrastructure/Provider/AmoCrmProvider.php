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

namespace App\Module\Crm\Infrastructure\Provider;

use App\Module\Crm\Domain\Enum\CrmEventType;
use App\Module\Crm\Domain\Enum\CrmProvider;
use App\Module\Crm\Domain\Exception\CrmInvalidWebhookException;
use App\Module\Crm\Domain\ValueObject\CrmWebhookEvent;

/**
 * Драйвер amoCRM.
 *
 * Ожидает канонический payload (см. AbstractCrmProvider). Направление сделки
 * определяется по полю `event` (алиасы `type`/`webhook_type`); для `deal_won`
 * сумма обязательна.
 */
final class AmoCrmProvider extends AbstractCrmProvider
{
    public function getCode(): string
    {
        return CrmProvider::AMO_CRM->value;
    }

    public function getDisplayName(): string
    {
        return CrmProvider::AMO_CRM->label();
    }

    public function getSetupInstructions(): string
    {
        return 'amoCRM → Настройки → Интеграции → Webhooks: укажите URL Finik и отметьте события сделки.';
    }

    public function normalizeWebhook(array $payload): CrmWebhookEvent
    {
        $rawType = $this->firstString($payload, ['event', 'type', 'webhook_type']);
        if ($rawType === null) {
            throw CrmInvalidWebhookException::forMissingField('event');
        }

        $type = $this->resolveEventType($rawType);

        $externalId = $this->firstString($payload, ['deal.id', 'dealId', 'deal_id', 'id']);
        if ($externalId === null) {
            throw CrmInvalidWebhookException::forMissingField('deal.id');
        }

        $amount = $this->parseAmount($this->firstValue($payload, ['deal.amount', 'amount', 'price']));

        if ($type === CrmEventType::DEAL_WON && ($amount === null || $amount <= 0)) {
            throw CrmInvalidWebhookException::forAmount();
        }

        return new CrmWebhookEvent(
            provider: CrmProvider::AMO_CRM,
            type: $type,
            externalId: $externalId,
            amount: $amount,
            currency: $this->parseCurrency($this->firstValue($payload, ['deal.currency', 'currency'])),
            counterpartyName: $this->firstString($payload, ['counterparty.name', 'contact.name', 'company.name']),
            counterpartyEmail: $this->firstString($payload, ['counterparty.email', 'contact.email', 'company.email']),
            counterpartyPhone: $this->firstString($payload, ['counterparty.phone', 'contact.phone', 'company.phone']),
            counterpartyInn: $this->firstString($payload, ['counterparty.inn', 'contact.inn', 'company.inn']),
            dealName: $this->firstString($payload, ['deal.name', 'name']),
            closesAt: $this->parseDate($this->firstValue($payload, ['deal.closes_at', 'closes_at', 'close_date'])),
            rawPayload: $payload,
        );
    }
}
