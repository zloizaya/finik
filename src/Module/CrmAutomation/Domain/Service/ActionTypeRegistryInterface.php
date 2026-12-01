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

namespace App\Module\CrmAutomation\Domain\Service;

use App\Module\CrmAutomation\Domain\ValueObject\ActionTypeDefinition;

/**
 * Кодовый реестр типов действий автоматизации.
 *
 * Источник истины — код: синхронизация upsert-ит строки справочника
 * `crm_automation_action_type`. Новый тип действия добавляется в реестр,
 * после чего появляется в API и конструкторе без миграции и релиза фронтенда.
 */
interface ActionTypeRegistryInterface
{
    /**
     * @return list<ActionTypeDefinition>
     */
    public function all(): array;

    public function get(string $code): ?ActionTypeDefinition;

    /**
     * @return list<string>
     */
    public function codes(): array;
}
