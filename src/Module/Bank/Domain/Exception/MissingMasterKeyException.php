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

namespace App\Module\Bank\Domain\Exception;

use RuntimeException;

/**
 * Мастер-ключ шифрования банковских учётных данных не сконфигурирован.
 *
 * Инфраструктурная ошибка (500): сообщение не должно утекать клиенту.
 * Инжектор банковских сервисов не должен сконфигурирован при отсутствии ключа.
 */
final class MissingMasterKeyException extends RuntimeException
{
    public static function create(): self
    {
        return new self(
            'No master key configured. Run `yii bank:credentials:generate-key` and set '
            . 'BANK_CREDENTIALS_MASTER_KEY in the environment.',
        );
    }
}