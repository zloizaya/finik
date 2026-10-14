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

namespace App\Module\Assistant\Domain\Exception;

use RuntimeException;
use Yiisoft\ErrorHandler\Exception\UserException;

/**
 * Вопрос не распознан: ни одно намерение не совпало с текстом.
 * Ответ содержит подсказку — примеры вопросов, которые ассистент понимает.
 */
#[UserException]
final class AssistantIntentNotRecognizedException extends RuntimeException
{
    public static function create(): self
    {
        return new self(
            'Не понял вопрос. Доступные интенты: spend_by_category, receivables, forecast, '
            . 'top_counterparties, anomalies, balances. Спросите, например: '
            . '«сколько потратили в этом месяце», «сколько потратили на аренду за январь», '
            . '«сколько нам должны», '
            . '«прогноз кассовых разрывов», «остатки на кошельках», '
            . '«топ контрагентов по обороту», «аномалии в расходах».',
        );
    }
}
