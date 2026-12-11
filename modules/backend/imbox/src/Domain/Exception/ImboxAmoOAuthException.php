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

namespace App\Module\Imbox\Domain\Exception;

use function implode;
use function trim;

/**
 * Ошибки OAuth-авторизации Imbox в amoCRM.
 *
 * Сообщения безопасны для администратора: токены и client_secret в них не
 * попадают. `error_data` содержит машинный код и путь повторной авторизации.
 */
final class ImboxAmoOAuthException extends ImboxException
{
    public const REAUTH_PATH = '/imbox/amocrm/oauth/start';

    /**
     * @param list<string> $missing
     */
    public static function notConfigured(array $missing): self
    {
        $suffix = $missing === [] ? '' : ' Не заданы: ' . implode(', ', $missing) . '.';

        return (new self(
            'OAuth-доступ к amoCRM для чатов не настроен. '
            . 'Заполните OAuth Client ID и Client Secret в «Настройки → CRM → Подключение amoCRM».'
            . $suffix,
        ))
            ->withStatus(422)
            ->withErrorData([
                'code' => 'amocrm_oauth_not_configured',
                'missing' => $missing,
                'reauthUrl' => self::REAUTH_PATH,
            ]);
    }

    public static function required(string $reason = ''): self
    {
        $message = 'Для доступа к чатам amoCRM нужна повторная OAuth-авторизация.';
        if (trim($reason) !== '') {
            $message .= ' ' . $reason;
        }

        return (new self($message))
            ->withStatus(403)
            ->withErrorData([
                'code' => 'amocrm_oauth_required',
                'scope' => 'external_chat_history',
                'reauthUrl' => self::REAUTH_PATH,
            ]);
    }

    public static function scopeMissing(): self
    {
        return (new self(
            'OAuth-токен amoCRM не содержит scope external_chat_history. '
            . 'Авторизуйте интеграцию заново и разрешите доступ к истории чатов.',
        ))
            ->withStatus(403)
            ->withErrorData([
                'code' => 'amocrm_scope_missing',
                'scope' => 'external_chat_history',
                'reauthUrl' => self::REAUTH_PATH,
            ]);
    }

    public static function tariffUnavailable(): self
    {
        return (new self(
            'Тариф amoCRM не включает доступ к истории внешних чатов (external_chat_history). '
            . 'Проверьте тариф и настройки интеграции amoCRM.',
        ))
            ->withStatus(422)
            ->withErrorData([
                'code' => 'amocrm_tariff_scope_unavailable',
                'scope' => 'external_chat_history',
            ]);
    }

    public static function invalidState(): self
    {
        return (new self(
            'OAuth state amoCRM недействителен или истёк. Запустите авторизацию заново.',
        ))
            ->withStatus(422)
            ->withErrorData([
                'code' => 'amocrm_oauth_invalid_state',
                'reauthUrl' => self::REAUTH_PATH,
            ]);
    }

    public static function callbackFailed(string $reason): self
    {
        return (new self('Не удалось завершить OAuth-авторизацию amoCRM. ' . $reason))
            ->withStatus(422)
            ->withErrorData([
                'code' => 'amocrm_oauth_callback_failed',
                'reauthUrl' => self::REAUTH_PATH,
            ]);
    }

    public static function unavailable(string $reason = ''): self
    {
        $message = 'amoCRM OAuth временно недоступен. Повторите попытку позже.';
        if (trim($reason) !== '') {
            $message .= ' ' . $reason;
        }

        return (new self($message))
            ->withStatus(502)
            ->withErrorData(['code' => 'amocrm_oauth_unavailable']);
    }
}
