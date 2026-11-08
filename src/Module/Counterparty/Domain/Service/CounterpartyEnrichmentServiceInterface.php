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

namespace App\Module\Counterparty\Domain\Service;

/**
 * Обогащение контрагента данными DaData.
 */
interface CounterpartyEnrichmentServiceInterface
{
    /**
     * @return array{enriched: bool, reason?: string, changes: list<array{field: string, from: mixed, to: mixed}>}
     */
    public function enrich(int $id, bool $force = false): array;

    /**
     * Массовое обогащение. В preview-режиме (apply=false) данные не сохраняются.
     *
     * @param array{ids?: list<int>, filter?: string, apply?: bool, force?: bool, limit?: int} $options
     *
     * @return array{applied: int, skipped: int, errors: list<array{id: int, message: string}>, candidates: list<array<string, mixed>>}
     */
    public function enrichBulk(array $options = []): array;
}
