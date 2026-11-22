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

import { Text } from '@gravity-ui/uikit';
import { useLegalEntityNameMap } from '../../features/legal-entity/api/legal-entity-api';

/**
 * Название юрлица по id (группа компаний). Используется колонкой «Юрлицо» в таблицах
 * кошельков/контрагентов/договоров/счетов. При отсутствии привязки — «—».
 *
 * Если таблица уже загрузила batch-карту имён, передавайте `name` — компонент
 * не будет делать отдельный запрос на каждую строку.
 */
export function LegalEntityName({
  legalEntityId,
  name,
}: {
  legalEntityId: number | null;
  name?: string | null;
}) {
  if (legalEntityId === null) {
    return <Text color="secondary">—</Text>;
  }
  if (name !== undefined && name !== null && name !== '') {
    return <Text>{name}</Text>;
  }
  return <LegalEntityNameFallback legalEntityId={legalEntityId} />;
}

/** Резервный путь для одиночных карточек, где карта имён не собиралась. */
function LegalEntityNameFallback({ legalEntityId }: { legalEntityId: number }) {
  const nameMap = useLegalEntityNameMap([legalEntityId]);
  const name = nameMap.get(legalEntityId);
  return name ? <Text>{name}</Text> : <Text color="secondary">—</Text>;
}
