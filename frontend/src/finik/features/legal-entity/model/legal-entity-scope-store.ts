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

import { create } from 'zustand';
import { persist } from 'zustand/middleware';

interface LegalEntityScopeState {
  /** Выбранное юрлицо для глобального фильтра «одно окно» (null = все). */
  legalEntityId: number | null;
  /** Название выбранного юрлица — чтобы шапка не зависела от загрузки списка. */
  legalEntityName: string | null;
  selectLegalEntity: (entity: { id: number; name: string } | null) => void;
  reset: () => void;
}

/**
 * Глобальный фильтр групповой компании: выбранное юрлицо передаётся в
 * отчёты и списки всех разделов («одно окно»). В persist лежит только
 * пара {id, name}, без полного справочника; название при необходимости
 * догружается по id через карточку юрлица.
 */
export const useLegalEntityScopeStore = create<LegalEntityScopeState>()(
  persist(
    (set) => ({
      legalEntityId: null,
      legalEntityName: null,
      selectLegalEntity: (entity) =>
        set({
          legalEntityId: entity?.id ?? null,
          legalEntityName: entity?.name ?? null,
        }),
      reset: () => set({ legalEntityId: null, legalEntityName: null }),
    }),
    {
      name: 'finik.legal-entity-scope',
      partialize: (state) => ({
        legalEntityId: state.legalEntityId,
        legalEntityName: state.legalEntityName,
      }),
    },
  ),
);

/** Удобное чтение глобального выбора для хуков-запросов. */
export function legalEntityScopeParams(): { legalEntityId?: number } {
  const { legalEntityId } = useLegalEntityScopeStore.getState();
  return legalEntityId === null ? {} : { legalEntityId };
}