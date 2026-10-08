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

namespace App\Api\Shared;

use Psr\Http\Message\ServerRequestInterface;

use function is_array;
use function is_numeric;

/**
 * Эффективный фильтр юрлица для отчётов и списков (Этап N4).
 *
 * - `null` — полный доступ, фильтр не применяется;
 * - `int` — явно выбранный через `?legalEntityId=` (проверен AccessControlMiddleware);
 * - `list<int>` — restricted-пользователь без явного выбора: только доступные юрлица
 *   (строки с `NULL legal_entity_id` ему не видны).
 */
final class LegalEntityScope
{
    /**
     * @return int|list<int>|null
     */
    public static function effective(ServerRequestInterface $request): int|array|null
    {
        $explicit = $request->getQueryParams()['legalEntityId'] ?? null;
        $explicitId = $explicit !== null && $explicit !== '' && is_numeric($explicit)
            ? (int) $explicit
            : null;

        $allowed = $request->getAttribute('allowedLegalEntityIds');
        if (!is_array($allowed)) {
            // Полный доступ: без явного фильтра — всё, с фильтром — только он.
            return $explicitId;
        }

        /** @var list<int> $allowed */
        if ($explicitId !== null) {
            return $explicitId;
        }

        return $allowed;
    }

    /**
     * То же, что {@see effective()}, но всегда в виде списка — для SQL `IN (...)`.
     *
     * @return list<int>|null
     */
    public static function effectiveList(ServerRequestInterface $request): ?array
    {
        $scope = self::effective($request);

        if ($scope === null) {
            return null;
        }

        return is_array($scope) ? $scope : [$scope];
    }
}
