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

import { useLegalEntityQuery } from '../api/legal-entity-api';
import { useLegalEntityScopeStore } from '../model/legal-entity-scope-store';
import { LegalEntitySelect } from './legal-entity-select';

/**
 * Глобальный фильтр «одно окно»: выбранное юрлицо передаётся в отчёты и
 * списки всех разделов (см. useLegalEntityScopeStore). Показывается в
 * навигационной панели всем, у кого есть право на просмотр юрлиц.
 *
 * В persist лежит только {id, name}; если названия нет или оно устарело,
 * карточка догружается существующим GET /legal-entities/{id}.
 */
export function LegalEntityScopeSelect() {
  const legalEntityId = useLegalEntityScopeStore((s) => s.legalEntityId);
  const legalEntityName = useLegalEntityScopeStore((s) => s.legalEntityName);
  const selectLegalEntity = useLegalEntityScopeStore((s) => s.selectLegalEntity);
  const detailQuery = useLegalEntityQuery(legalEntityId);

  return (
    <LegalEntitySelect
      size="s"
      width="auto"
      ariaLabel="Юридическое лицо"
      value={legalEntityId}
      selectedName={detailQuery.data?.name ?? legalEntityName}
      emptyLabel="Все юрлица"
      filterPlaceholder="Поиск юрлица по названию или ИНН"
      onChange={(id, name) => {
        selectLegalEntity(id === null ? null : { id, name: name ?? `Юрлицо #${id}` });
      }}
      qa="legal-entity-scope-select"
    />
  );
}
