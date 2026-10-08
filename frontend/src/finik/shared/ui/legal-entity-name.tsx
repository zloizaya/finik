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
 */
export function LegalEntityName({ legalEntityId }: { legalEntityId: number | null }) {
  const nameMap = useLegalEntityNameMap();
  if (legalEntityId === null) {
    return <Text color="secondary">—</Text>;
  }
  const name = nameMap.get(legalEntityId);
  return name ? <Text>{name}</Text> : <Text color="secondary">—</Text>;
}