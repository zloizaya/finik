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

namespace App\Module\CrmBitrix24\Infrastructure\Provider;

use App\Module\Crm\Domain\Enum\CrmEventType;
use App\Module\Crm\Domain\Enum\CrmProvider;
use App\Module\Crm\Domain\Exception\CrmInvalidWebhookException;
use App\Module\Crm\Domain\ValueObject\CrmWebhookEvent;
use App\Module\Crm\Infrastructure\Provider\AbstractCrmProvider;

use function strtoupper;

/**
 * Драйвер Битрикс24.
 *
 * Реальный формат: `event=ONCRMDEALUPDATE`, поля сделки — в `data.FIELDS`
 * (`ID`, `STATUS_ID`, `OPPORTUNITY`, `CURRENCY_ID`, `CLOSEDATE`, `TITLE`).
 * Тип события определяется по `STATUS_ID` (`WON` / `LOSE` / иначе смена стадии).
 */
final class Bitrix24Provider extends AbstractCrmProvider
{
    public function getCode(): string
    {
        return CrmProvider::BITRIX24->value;
    }

    public function getDisplayName(): string
    {
        return CrmProvider::BITRIX24->label();
    }

    public function getSetupInstructions(): string
    {
        return 'Битрикс24 → Автоматизация → Роботы → Вебхук: укажите URL Finik и событие «Сделка изменена».';
    }

    public function normalizeWebhook(array $payload): CrmWebhookEvent
    {
        $statusId = $this->firstString($payload, ['data.FIELDS.STATUS_ID', 'STATUS_ID']);
        $type = $this->resolveStatus($statusId);

        $externalId = $this->firstString($payload, ['data.FIELDS.ID', 'ID', 'deal.id', 'dealId']);
        if ($externalId === null) {
            throw CrmInvalidWebhookException::forMissingField('data.FIELDS.ID');
        }

        $amount = $this->parseAmount($this->firstValue($payload, [
            'data.FIELDS.OPPORTUNITY',
            'OPPORTUNITY',
            'deal.amount',
        ]));

        if ($type === CrmEventType::DEAL_WON && ($amount === null || $amount <= 0)) {
            throw CrmInvalidWebhookException::forAmount();
        }

        return new CrmWebhookEvent(
            provider: CrmProvider::BITRIX24,
            type: $type,
            externalId: $externalId,
            amount: $amount,
            currency: $this->parseCurrency($this->firstValue($payload, [
                'data.FIELDS.CURRENCY_ID',
                'CURRENCY_ID',
                'deal.currency',
            ])),
            counterpartyName: $this->firstString($payload, [
                'data.FIELDS.COMPANY_TITLE',
                'COMPANY_TITLE',
                'counterparty.name',
            ]),
            counterpartyEmail: $this->firstString($payload, ['data.FIELDS.EMAIL', 'EMAIL', 'counterparty.email']),
            counterpartyPhone: $this->firstString($payload, ['data.FIELDS.PHONE', 'PHONE', 'counterparty.phone']),
            counterpartyInn: $this->firstString($payload, ['data.FIELDS.UF_CRM_INN', 'UF_CRM_INN', 'counterparty.inn']),
            dealName: $this->firstString($payload, ['data.FIELDS.TITLE', 'TITLE', 'deal.name']),
            closesAt: $this->parseDate($this->firstValue($payload, [
                'data.FIELDS.CLOSEDATE',
                'CLOSEDATE',
                'deal.closes_at',
            ])),
            rawPayload: $payload,
        );
    }

    private function resolveStatus(?string $statusId): CrmEventType
    {
        return match ($statusId !== null ? strtoupper($statusId) : '') {
            'WON' => CrmEventType::DEAL_WON,
            'LOSE', 'LOST', 'REFUSE' => CrmEventType::DEAL_LOST,
            default => CrmEventType::DEAL_STAGE_CHANGED,
        };
    }
}
