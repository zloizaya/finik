'use client';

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

import { Select } from '@gravity-ui/uikit';
import { useAllLegalEntitiesQuery } from '../api/legal-entity-api';
import { useLegalEntityScopeStore } from '../model/legal-entity-scope-store';

/**
 * Глобальный фильтр «одно окно»: выбранное юрлицо передаётся в отчёты и
 * списки всех разделов (см. useLegalEntityScopeStore). Показывается в
 * навигационной панели всем, у кого есть право на просмотр юрлиц.
 */
export function LegalEntityScopeSelect() {
  const legalEntityId = useLegalEntityScopeStore((s) => s.legalEntityId);
  const setLegalEntityId = useLegalEntityScopeStore((s) => s.setLegalEntityId);
  const entitiesQuery = useAllLegalEntitiesQuery();

  const options = [
    { value: 'all', content: 'Все юрлица' },
    ...(entitiesQuery.data ?? []).map((entity) => ({
      value: String(entity.id),
      content: entity.name,
    })),
  ];

  return (
    <Select
      size="s"
      value={legalEntityId === null ? ['all'] : [String(legalEntityId)]}
      options={options}
      onUpdate={(value) => {
        const next = value[0] ?? 'all';
        setLegalEntityId(next === 'all' ? null : Number(next));
      }}
      qa="legal-entity-scope-select"
    />
  );
}