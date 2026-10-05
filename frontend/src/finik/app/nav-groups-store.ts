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

import { create } from 'zustand';
import { readCollapsedNavGroups, writeCollapsedNavGroups } from './nav-config';

interface NavGroupsState {
  /** Group id → collapsed by the user. Groups are expanded by default. */
  collapsed: Record<string, boolean>;
  toggle: (groupId: string) => void;
  expand: (groupId: string) => void;
}

function withPersisted(collapsed: Record<string, boolean>): { collapsed: Record<string, boolean> } {
  writeCollapsedNavGroups(collapsed);
  return { collapsed };
}

export const useNavGroupsStore = create<NavGroupsState>((set) => ({
  collapsed: readCollapsedNavGroups(),
  toggle: (groupId) =>
    set((state) => withPersisted({ ...state.collapsed, [groupId]: !state.collapsed[groupId] })),
  expand: (groupId) =>
    set((state) =>
      state.collapsed[groupId] ? withPersisted({ ...state.collapsed, [groupId]: false }) : state,
    ),
}));
