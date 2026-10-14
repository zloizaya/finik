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

namespace App\Module\Crm\Domain\Service;

use App\Module\Crm\Domain\ValueObject\CrmWebhookEvent;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Драйвер CRM-системы: нормализует «сырой» webhook и проверяет подпись.
 *
 * Код провайдера совпадает с сегментом `{provider}` в URL webhook'а и
 * регистрируется в CrmProviderRegistry.
 */
interface CrmProviderInterface
{
    public function getCode(): string;

    public function getDisplayName(): string;

    /**
     * Инструкция по настройке webhook'а в CRM (для UI).
     */
    public function getSetupInstructions(): string;

    /**
     * Проверяет подпись запроса.
     *
     * Возвращает true, если заголовок отсутствует (CRM может не подписывать
     * запросы), иначе — совпадает ли HMAC-SHA256 тела с секретом.
     */
    public function verifySignature(ServerRequestInterface $request, string $rawBody, string $secret): bool;

    /**
     * @param array<string, mixed> $payload разобранное тело webhook'а
     *
     * @throws \App\Module\Crm\Domain\Exception\CrmInvalidWebhookException
     */
    public function normalizeWebhook(array $payload): CrmWebhookEvent;
}
