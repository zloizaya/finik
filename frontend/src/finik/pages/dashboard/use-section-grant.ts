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

import { useAuthStore, type SectionKey } from '../../features/auth/model/auth-store';

/**
 * Грант секции: `undefined` — ещё идут пробы RBAC, `false` — доступа нет.
 * Запросы виджетов запускаются только при `true`, иначе глобальный обработчик
 * 403 уводил бы со страницы при каждом входе в приложение.
 */
export function useSectionGrant(section: SectionKey): boolean {
  return useAuthStore((s) => s.grants[section]) === true;
}
