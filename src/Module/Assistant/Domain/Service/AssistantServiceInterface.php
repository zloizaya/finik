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

namespace App\Module\Assistant\Domain\Service;

use App\Module\Assistant\Domain\ValueObject\AssistantAnswer;

/**
 * Ассистент-навигатор: детерминированный разбор вопроса (без LLM)
 * и ответ на основе существующих сервисов отчётов/кошельков.
 */
interface AssistantServiceInterface
{
    /**
     * @param list<int>|null $allowedWalletIds Область видимости кошельков из RBAC
     *                                         (null — полный доступ); ограничивает
     *                                         остатки и топ контрагентов
     * @param list<int>|null $legalEntityFilter Допустимые юрлица (null — все);
     *                                         прокидывается в отчёты
     *
     * @throws \App\Module\Assistant\Domain\Exception\AssistantIntentNotRecognizedException Вопрос не распознан
     */
    public function ask(
        string $question,
        ?array $allowedWalletIds = null,
        ?array $legalEntityFilter = null,
    ): AssistantAnswer;
}
