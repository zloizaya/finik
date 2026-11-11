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
  setLegalEntityId: (legalEntityId: number | null) => void;
  reset: () => void;
}

/**
 * Глобальный фильтр групповой компании: выбранное юрлицо передаётся в
 * отчёты и списки всех разделов («одно окно»). Хранится в памяти сессии —
 * сброс к «всем» происходит при выходе из системы.
 */
export const useLegalEntityScopeStore = create<LegalEntityScopeState>()(
  persist(
    (set) => ({
      legalEntityId: null,
      setLegalEntityId: (legalEntityId) => set({ legalEntityId }),
      reset: () => set({ legalEntityId: null }),
    }),
    {
      name: 'finik.legal-entity-scope',
      partialize: (state) => ({ legalEntityId: state.legalEntityId }),
    },
  ),
);

/** Удобное чтение глобального выбора для хуков-запросов. */
export function legalEntityScopeParams(): { legalEntityId?: number } {
  const { legalEntityId } = useLegalEntityScopeStore.getState();
  return legalEntityId === null ? {} : { legalEntityId };
}