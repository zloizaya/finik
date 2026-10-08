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

namespace App\Module\LegalEntity\Domain\Service;

use App\Module\LegalEntity\Domain\Entity\UserLegalEntityAccess;

/**
 * Объектные ограничения RBAC для ресурса «юрлицо».
 *
 * Семантика «ограничение сверху» (как у walletIds/budgetIds у роли):
 * у пользователя НЕТ строк доступа → полный доступ ко всем юрлицам;
 * строки есть → только перечисленные id. admin всегда имеет полный доступ
 * (специальный случай в RbacService::getAllowedResourceIds).
 */
interface LegalEntityAccessServiceInterface
{
    public const RESOURCE_TYPE = 'legal-entity';

    /**
     * Id доступных юрлиц или null (полный доступ).
     *
     * @return list<int>|null
     */
    public function accessibleIds(string $userId): ?array;

    /**
     * Строки доступа к юрлицу, стабильный порядок по id.
     *
     * @return list<UserLegalEntityAccess>
     */
    public function listAccess(int $legalEntityId): array;

    /**
     * Выдать доступ (пользователь и юрлицо обязаны существовать, иначе 404).
     */
    public function grant(int $legalEntityId, int $userId): UserLegalEntityAccess;

    /**
     * Отозвать доступ (строки нет → 404).
     */
    public function revoke(int $legalEntityId, int $userId): void;
}
