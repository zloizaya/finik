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

const EMPLOYEE_COLUMN_WIDTH = 240;
const DAY_COLUMN_MIN_WIDTH = {
  month: 44,
  week: 96,
} as const;

/** Контрастный цвет текста для пользовательского цвета типа отсутствия. */
function readableTextColor(hex: string): string {
  const normalized = hex.replace('#', '');
  if (!/^[0-9a-f]{6}$/i.test(normalized)) {
    return 'var(--g-color-text-light-primary)';
  }

  const channel = (offset: number): number =>
    Number.parseInt(normalized.slice(offset, offset + 2), 16) / 255;
  const linear = (value: number): number =>
    value <= 0.03928 ? value / 12.92 : ((value + 0.055) / 1.055) ** 2.4;
  const luminance =
    0.2126 * linear(channel(0)) +
    0.7152 * linear(channel(2)) +
    0.0722 * linear(channel(4));
  const contrastWithWhite = 1.05 / (luminance + 0.05);
  const contrastWithBlack = (luminance + 0.05) / 0.05;

  return contrastWithWhite >= contrastWithBlack
    ? 'var(--g-color-text-light-primary)'
    : 'var(--g-color-text-primary)';
}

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
  const dayColumnMinWidth = DAY_COLUMN_MIN_WIDTH[view];
  const tableMinWidth = EMPLOYEE_COLUMN_WIDTH + days.length * dayColumnMinWidth;

  return (
    <div
      className={styles.calendarScroll}
      role="region"
      aria-label="Календарь отсутствий, прокручиваемая область"
      tabIndex={0}
    >
      <table
        className={`${styles.calendarTable} ${view === 'week' ? styles.weekView : styles.monthView}`}
        style={{ minWidth: tableMinWidth }}
        aria-label={view === 'month' ? 'Календарь отсутствий на месяц' : 'Календарь отсутствий на неделю'}
        data-qa="absence-calendar"
      >
        <colgroup>
          <col className={styles.employeeCol} />
          <col className={styles.dayCol} span={days.length} />
        </colgroup>
        <thead>
          <tr>
            <th scope="col" className={`${styles.employeeHeader} ${styles.stickyCorner}`}>
              Сотрудник
            </th>
            {days.map((date) => (
              <th
                key={date}
                scope="col"
                className={`${styles.dayHeader} ${isWeekend(date) ? styles.weekend : ''} ${date === today ? styles.today : ''}`}
              >
                <span className={styles.weekday}>{weekdayShort(date)}</span>
                <span className={styles.dayNumber}>{dayNumber(date)}</span>
              </th>
            ))}
          </tr>
        </thead>
        <tbody>
          {employees.map((employee) => (
            <tr key={employee.employeeId}>
              <th
                scope="row"
                className={styles.employeeCell}
                title={employee.fullName}
              >
                <Text variant="body-2" ellipsis className={styles.employeeName}>
                  {employee.fullName}
                </Text>
              </th>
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
                      <td key={date} className={cellClass}>
                        <div
                          className={styles.filteredCell}
                          title="Отсутствие скрыто фильтром типа"
                          aria-label={`${employee.fullName}: отсутствие скрыто фильтром, ${date}`}
                          data-qa={`absence-filtered-${employee.employeeId}-${date}`}
                        >
                          <span className={styles.filteredDot} aria-hidden />
                        </div>
                      </td>
                    );
                  }

                  return (
                    <td key={date} className={cellClass}>
                      {canCreate ? (
                        <button
                          type="button"
                          className={`${styles.dayButton} ${styles.emptyCell}`}
                          onClick={() => onCreate(employee.employeeId, date)}
                          aria-label={`Добавить отсутствие: ${employee.fullName}, ${date}`}
                          data-qa={`absence-add-${employee.employeeId}-${date}`}
                        />
                      ) : (
                        <div className={styles.dayButton} aria-hidden />
                      )}
                    </td>
                  );
                }

                return (
                  <td key={date} className={cellClass}>
                    <button
                      type="button"
                      className={`${styles.dayButton} ${styles.absenceCell} ${continuesLeft ? styles.continuesLeft : ''} ${continuesRight ? styles.continuesRight : ''}`}
                      onClick={() => onEdit(day.absenceId)}
                      style={{ color: readableTextColor(day.color) }}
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
                  </td>
                );
              })}
            </tr>
          ))}
        </tbody>
      </table>
    </div>
  );
}
