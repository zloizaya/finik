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

namespace App\Shared\Amo\Domain\Service;

use App\Shared\Amo\Domain\Enum\AmoImportEntityType;
use App\Shared\Amo\Domain\ValueObject\AmoPage;

/**
 * Read-only API amoCRM для extract-фазы. Ни один метод не меняет данные.
 */
interface AmoReadApiInterface
{
    public function fetchPage(AmoImportEntityType $type, int $page, int $limit): AmoPage;

    /**
     * Звонки в SDK не имеют метода get(), поэтому используем read-only
     * запрос к `/api/v4/calls` через SDK-клиент.
     */
    public function fetchCalls(int $page, int $limit): AmoPage;

    /**
     * Беседы amoCRM (talks). История сообщений забирается отдельным запросом.
     */
    public function fetchTalks(int $page, int $limit): AmoPage;

    /**
     * История сообщений беседы. Требует scope «External chat history».
     */
    public function fetchTalkMessages(
        int $talkId,
        int $page,
        int $limit,
        ?int $fromTimestamp = null,
        ?int $toTimestamp = null,
    ): AmoPage;

    public function fetchCatalogElements(int $catalogId, int $page, int $limit): AmoPage;

    /**
     * Entity Links API (`/api/v4/{type}/{id}/links`). Для сделок здесь лежат
     * привязки к контактам, если они не были запрошены через `with=contacts`.
     *
     * @return list<array<string, mixed>>
     */
    public function fetchEntityLinks(string $entityType, int $entityId): array;

    /**
     * Справочники (пользователи, воронки, поля, теги) забираются целиком.
     *
     * @return list<array<string, mixed>>
     */
    public function fetchReference(AmoImportEntityType $type): array;

    /**
     * Примечания конкретной сущности amoCRM (leads|contacts|companies).
     *
     * @return list<array<string, mixed>>
     */
    public function fetchNotes(string $entityType, int $parentId): array;
}
