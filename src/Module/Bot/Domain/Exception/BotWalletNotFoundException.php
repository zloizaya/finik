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

namespace App\Module\Bot\Domain\Exception;

use RuntimeException;
use Yiisoft\ErrorHandler\Exception\UserException;

/**
 * Отдельный кошелёк не найден по имени из сообщения («/кошелёк Сбер»).
 */
#[UserException]
final class BotWalletNotFoundException extends RuntimeException
{
    public static function forName(string $name): self
    {
        return new self(sprintf('Кошелёк «%s» не найден.', $name));
    }

    public static function withoutDefault(): self
    {
        return new self(
            'Не задан кошелёк по умолчанию. Укажите его в настройках бота или добавьте «/кошелёк <название>» '
            . 'к сообщению.',
        );
    }
}