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

namespace App\Module\Settings\Domain\Service;

use App\Module\Settings\Domain\Exception\DatabasePurgeException;

/**
 * Полная очистка базы данных с сохранением первого администратора.
 */
interface DatabasePurgeServiceInterface
{
    /**
     * Фраза, которую пользователь должен ввести для подтверждения очистки.
     */
    public const CONFIRMATION_PHRASE = 'УДАЛИТЬ ВСЕ ДАННЫЕ';

    /**
     * Удаляет все бизнес-данные, всех пользователей кроме первого администратора
     * и все RBAC-назначения кроме назначения этого администратора.
     *
     * @throws DatabasePurgeException Если подтверждение неверно или администратор не найден.
     */
    public function purge(string $confirmation): DatabasePurgeResult;
}
