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

namespace App\Module\PaymentExecution\Domain\Service;

interface BankWebhookSecretServiceInterface
{
    /**
     * Генерирует (или задаёт) секрет webhook'а банка и сохраняет его
     * зашифрованным в настройке `bank.webhook_secret.{provider}`.
     *
     * @return string секрет в открытом виде — показать администратору один раз
     */
    public function generate(string $provider, ?string $secret = null): string;

    /**
     * Текущий секрет в открытом виде (для отладки), `null` — не задан.
     */
    public function reveal(string $provider): ?string;

    /**
     * Удаляет сохранённый секрет.
     */
    public function clear(string $provider): void;
}
