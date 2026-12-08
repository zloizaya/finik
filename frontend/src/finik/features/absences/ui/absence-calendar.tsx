/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

'use client';

import { useMemo } from 'react';
import { Text } from '@gravity-ui/uikit';
import type { AbsenceCalendar } from '../../../entities/absence';
import {
  buildCalendarDayIndex,
  calendarDayKey,
  dayNumber,
  isWeekend,
  nextDate,
  previousDate,
  rangeDays,
  todayApiDate,
  weekdayShort,
} from '../model/absence-calendar';
import styles from './absences.module.css';

export interface AbsenceCalendarProps {
  calendar: AbsenceCalendar;
  from: string;
  to: string;
  view: 'month' | 'week';
  typeId: number | null;
  employeeId: number | null;
  typeNames: Record<number, string>;
  canCreate: boolean;
  onCreate: (employeeId: number, date: string) => void;
  onEdit: (absenceId: number) => void;
}

/** Матрица «сотрудники × дни» для месячного и недельного видов. */
export function AbsenceCalendarView({
  calendar,
  from,
  to,
  view,
  typeId,
  employeeId,
  typeNames,
  canCreate,
  onCreate,
  onEdit,
}: AbsenceCalendarProps) {
  const days = useMemo(() => rangeDays(from, to), [from, to]);
  const employees = useMemo(
    () => calendar.employees.filter((employee) => employeeId === null || employee.employeeId === employeeId),
    [calendar.employees, employeeId],
  );
  const index = useMemo(() => buildCalendarDayIndex(calendar.days), [calendar.days]);
  const today = todayApiDate();

  const columns = `minmax(160px, 220px) repeat(${days.length}, minmax(${view === 'month' ? '44px' : '96px'}, 1fr))`;

  return (
    <div className={styles.calendarScroll}>
      <div
        className={styles.calendarGrid}
        style={{ gridTemplateColumns: columns }}
        role="grid"
        aria-label={view === 'month' ? 'Календарь отсутствий на месяц' : 'Календарь отсутствий на неделю'}
        data-qa="absence-calendar"
      >
        <div className={styles.employeeHeader} role="columnheader">
          Сотрудник
        </div>
        {days.map((date) => (
          <div
            key={date}
            className={`${styles.dayHeader} ${isWeekend(date) ? styles.weekend : ''} ${date === today ? styles.today : ''}`}
            role="columnheader"
          >
            <span className={styles.weekday}>{weekdayShort(date)}</span>
            <span className={styles.dayNumber}>{dayNumber(date)}</span>
          </div>
        ))}

        {employees.map((employee) => (
          <div key={employee.employeeId} className={styles.calendarRow} role="row" style={{ display: 'contents' }}>
            <div className={styles.employeeCell} role="rowheader">
              <Text variant="body-2" ellipsis title={employee.fullName}>
                {employee.fullName}
              </Text>
            </div>
            {days.map((date) => {
              const day = index.get(calendarDayKey(employee.employeeId, date));
              const visible = day !== undefined && (typeId === null || day.typeId === typeId);
              const previous = index.get(calendarDayKey(employee.employeeId, previousDate(date)));
              const next = index.get(calendarDayKey(employee.employeeId, nextDate(date)));
              const continuesLeft = visible && previous?.absenceId === day.absenceId;
              const continuesRight = visible && next?.absenceId === day.absenceId;
              const typeName = day ? (typeNames[day.typeId] ?? 'Отсутствие') : '';
              const cellClass = [
                styles.dayCell,
                isWeekend(date) ? styles.weekend : '',
                date === today ? styles.today : '',
              ].join(' ');

              if (!visible) {
                if (day !== undefined) {
                  return (
                    <div
                      key={date}
                      className={`${cellClass} ${styles.filteredCell}`}
                      title="Отсутствие скрыто фильтром типа"
                      aria-label={`${employee.fullName}: отсутствие скрыто фильтром, ${date}`}
                      data-qa={`absence-filtered-${employee.employeeId}-${date}`}
                    >
                      <span className={styles.filteredDot} aria-hidden />
                    </div>
                  );
                }

                return canCreate ? (
                  <button
                    key={date}
                    type="button"
                    className={`${cellClass} ${styles.emptyCell}`}
                    onClick={() => onCreate(employee.employeeId, date)}
                    aria-label={`Добавить отсутствие: ${employee.fullName}, ${date}`}
                    data-qa={`absence-add-${employee.employeeId}-${date}`}
                  />
                ) : (
                  <div key={date} className={`${cellClass} ${styles.emptyCell}`} aria-hidden />
                );
              }

              return (
                <button
                  key={date}
                  type="button"
                  className={`${cellClass} ${styles.absenceCell} ${continuesLeft ? styles.continuesLeft : ''} ${continuesRight ? styles.continuesRight : ''}`}
                  onClick={() => onEdit(day.absenceId)}
                  title={`${employee.fullName}: ${typeName}, ${day.date}`}
                  aria-label={`${employee.fullName}: ${typeName}, ${date}`}
                  data-qa={`absence-block-${day.absenceId}-${date}`}
                >
                  <span className={styles.absenceBlock} style={{ backgroundColor: day.color }} aria-hidden />
                  {!continuesLeft ? (
                    <span className={styles.absenceLabel} title={typeName}>
                      {typeName}
                    </span>
                  ) : null}
                </button>
              );
            })}
          </div>
        ))}
      </div>
    </div>
  );
}
