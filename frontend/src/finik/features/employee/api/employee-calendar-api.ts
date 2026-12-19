/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useQuery } from '@tanstack/react-query';
import { apiRequest } from '../../../shared/api/http-client';
import { qk } from '../../../shared/api/query-keys';
import {
  employeeCalendarEventFromApi,
  type EmployeeCalendarEvent,
  type EmployeeCalendarEventType,
  type EmployeeCalendarResponse,
} from '../../../entities/employee-calendar';

/**
 * GET /employees/calendar?from=&to=&types=
 * Без `types` API возвращает все типы событий.
 */
export function useEmployeeCalendarQuery(
  from: string,
  to: string,
  types?: readonly EmployeeCalendarEventType[],
  enabled = true,
) {
  const typesParam = types && types.length > 0 ? types.join(',') : undefined;

  return useQuery({
    queryKey: qk.employeeCalendar(from, to, typesParam ?? ''),
    enabled: enabled && from !== '' && to !== '' && from <= to,
    queryFn: async () => {
      const raw = await apiRequest<EmployeeCalendarResponse>('/employees/calendar', {
        params: { from, to, types: typesParam },
      });
      const events: EmployeeCalendarEvent[] = (raw.events ?? []).map(employeeCalendarEventFromApi);
      return events;
    },
  });
}
