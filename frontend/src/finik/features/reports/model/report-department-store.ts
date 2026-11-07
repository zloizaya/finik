'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { create } from 'zustand';
import { persist } from 'zustand/middleware';

interface ReportDepartmentState {
  /** Выбранное подразделение для отчётов (null = все). */
  departmentId: number | null;
  setDepartmentId: (departmentId: number | null) => void;
}

export const useReportDepartmentStore = create<ReportDepartmentState>()(
  persist(
    (set) => ({
      departmentId: null,
      setDepartmentId: (departmentId) => set({ departmentId }),
    }),
    { name: 'finik.report.department' },
  ),
);
