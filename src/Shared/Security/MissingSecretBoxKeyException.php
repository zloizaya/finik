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

namespace App\Shared\Security;

use RuntimeException;

/**
 * Мастер-ключ шифрования секретов не сконфигурирован.
 *
 * Инфраструктурная ошибка (500): сообщение не должно утекать клиенту.
 */
final class MissingSecretBoxKeyException extends RuntimeException
{
    public static function forKeyName(string $keyName): self
    {
        return new self(sprintf(
            'No master key configured. Run `yii bank:credentials:generate-key` and set %s in the environment.',
            $keyName,
        ));
    }
}