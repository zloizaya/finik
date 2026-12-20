'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useEffect, useMemo, useState, type ReactNode } from 'react';
import { Button, Popover, Select, TextInput, Tooltip } from '@gravity-ui/uikit';
import {
  Calendar,
  Check,
  CircleInfo,
  Clock,
  Pencil,
  TriangleExclamation,
  Xmark,
} from '@gravity-ui/icons';
import { ApiError } from '../../../shared/api/http-client';
import { formatDateRu } from '../../../shared/lib/date';
import { PERMISSIONS, usePermission } from '../../../shared/lib/permissions';
import { notifyError, notifySuccess } from '../../../shared/lib/toasts';
import {
  useBulkUpdatePayrollCalendarMutation,
  usePayrollCalendarQuery,
  useResetPayrollCalendarMutation,
  useUpdatePayrollCalendarMutation,
} from '../api/payroll-api';
import {
  CALENDAR_DAY_TYPE_DEFAULT_HOURS,
  CALENDAR_DAY_TYPE_LABEL,
  isWorkingDayType,
  type ProductionCalendarBulkAction,
  type ProductionCalendarDay,
  type ProductionCalendarDayType,
} from '../../../entities/payroll';
import { ConfirmDialog, ErrorState } from '../../../shared/ui';
import { TableSkeleton } from '../../../shared/ui/data-table';
import {
  PayrollBadge,
  PayrollDisabledHint,
  PayrollEmptyState,
  PayrollField,
  PayrollNotice,
  SummaryLine,
} from './payroll-ui';
import styles from './payroll-ui.module.css';

const VIEW_STORAGE_KEY = 'payroll.calendar.view';
const YEAR_STORAGE_KEY = 'payroll.calendar.year';
const MONTH_STORAGE_KEY = 'payroll.calendar.month';

const WEEKDAYS = ['Пн', 'Вт', 'Ср', 'Чт', 'Пт', 'Сб', 'Вс'];

const BULK_ACTIONS: Array<{
  action: ProductionCalendarBulkAction;
  dayType: ProductionCalendarDayType;
  label: string;
}> = [
  { action: 'make_working', dayType: 'working', label: 'Сделать рабочим' },
  { action: 'make_weekend', dayType: 'weekend', label: 'Сделать выходным' },
  { action: 'make_holiday', dayType: 'holiday', label: 'Сделать праздничным' },
  { action: 'make_shortened', dayType: 'shortened', label: 'Сделать сокращённым' },
];

type CalendarView = 'month' | 'year';

type CalendarConfirm =
  | { kind: 'bulk'; action: ProductionCalendarBulkAction; dayType: ProductionCalendarDayType; label: string; count: number }
  | { kind: 'reset'; dates: string[] | null; count: number }
  | { kind: 'discard' }
  | { kind: 'fillFromBase'; count: number };

function pad(value: number): string {
  return String(value).padStart(2, '0');
}

function ymd(year: number, monthIndex: number, day: number): string {
  return `${year}-${pad(monthIndex + 1)}-${pad(day)}`;
}

function daysInMonth(year: number, monthIndex: number): number {
  return new Date(year, monthIndex + 1, 0).getDate();
}

function daysInYear(year: number): number {
  return (year % 4 === 0 && year % 100 !== 0) || year % 400 === 0 ? 366 : 365;
}

function monthName(year: number, monthIndex: number): string {
  const raw = new Intl.DateTimeFormat('ru-RU', { month: 'long' }).format(new Date(year, monthIndex, 1));
  return raw.charAt(0).toUpperCase() + raw.slice(1);
}

function readStorage(key: string): string | null {
  if (typeof window === 'undefined') return null;
  try {
    return window.localStorage.getItem(key);
  } catch {
    return null;
  }
}

function writeStorage(key: string, value: string): void {
  if (typeof window === 'undefined') return;
  try {
    window.localStorage.setItem(key, value);
  } catch {
    // localStorage can be unavailable in private mode — preference is optional.
  }
}

function formatHours(value: number): string {
  return `${new Intl.NumberFormat('ru-RU', { maximumFractionDigits: 2 }).format(value)} ч`;
}

function meaningfulNote(day: Pick<ProductionCalendarDay, 'note' | 'dayType'>): string | null {
  if (!day.note) return null;
  const note = day.note.trim();
  if (note === '') return null;
  const lower = note.toLowerCase();
  if (lower === 'выходной' || lower === 'выходной день' || lower === CALENDAR_DAY_TYPE_LABEL[day.dayType].toLowerCase()) {
    return null;
  }
  return note;
}

function dayIcon(type: ProductionCalendarDayType, size = 14): ReactNode {
  if (type === 'working') return <Check width={size} height={size} aria-hidden />;
  if (type === 'shortened') return <Clock width={size} height={size} aria-hidden />;
  if (type === 'holiday') return <TriangleExclamation width={size} height={size} aria-hidden />;
  return <Xmark width={size} height={size} aria-hidden />;
}

function calendarErrorMessage(error: unknown): string {
  if (error instanceof ApiError && error.details['code'] === 'calendar_base_missing') {
    return 'Эталонная база календаря для выбранного года не настроена. Заполните календарь вручную и сохраните.';
  }
  return error instanceof Error ? error.message : 'Не удалось выполнить операцию. Повторите попытку.';
}

function normalizeDraftDay(day: ProductionCalendarDay): ProductionCalendarDay {
  return {
    ...day,
    isWorking: isWorkingDayType(day.dayType),
  };
}

function summarize(days: ProductionCalendarDay[]) {
  let working = 0;
  let weekend = 0;
  let holiday = 0;
  let shortened = 0;
  let hours = 0;
  for (const day of days) {
    if (isWorkingDayType(day.dayType)) working += 1;
    if (day.dayType === 'weekend') weekend += 1;
    if (day.dayType === 'holiday') holiday += 1;
    if (day.dayType === 'shortened') shortened += 1;
    hours += day.hours;
  }
  return {
    total: days.length,
    working,
    weekend,
    holiday,
    shortened,
    hours: Math.round(hours * 100) / 100,
  };
}

function CalendarDayEditor({
  day,
  onApply,
  onClose,
}: {
  day: ProductionCalendarDay;
  onApply: (next: ProductionCalendarDay) => void;
  onClose: () => void;
}) {
  const [dayType, setDayType] = useState<ProductionCalendarDayType>(day.dayType);
  const [hours, setHours] = useState(String(day.hours));
  const [note, setNote] = useState(day.note ?? '');
  const [error, setError] = useState<string | null>(null);

  const apply = (): void => {
    const normalized = hours.trim().replace(',', '.');
    const parsedHours = Number(normalized);
    if (normalized === '' || !Number.isFinite(parsedHours) || parsedHours < 0 || parsedHours > 24) {
      setError('Часы должны быть числом от 0 до 24');
      return;
    }
    setError(null);
    onApply(
      normalizeDraftDay({
        ...day,
        dayType,
        hours: Math.round(parsedHours * 100) / 100,
        note: note.trim() === '' ? null : note.trim(),
      }),
    );
    onClose();
  };

  return (
    <div className={styles.dayEditor} role="dialog" aria-label={`Редактирование дня ${formatDateRu(day.date)}`}>
      <span className={styles.strong}>{formatDateRu(day.date)}</span>
      <PayrollField label="Тип дня" htmlFor={`calendar-day-type-${day.date}`}>
        <Select
          id={`calendar-day-type-${day.date}`}
          width="max"
          value={[dayType]}
          options={(Object.keys(CALENDAR_DAY_TYPE_LABEL) as ProductionCalendarDayType[]).map((type) => ({
            value: type,
            content: CALENDAR_DAY_TYPE_LABEL[type],
          }))}
          onUpdate={(next) => setDayType((next[0] ?? 'working') as ProductionCalendarDayType)}
          qa="payroll-calendar-day-type"
        />
      </PayrollField>
      <PayrollField
        label="Часы"
        htmlFor={`calendar-day-hours-${day.date}`}
        hint="От 0 до 24; норматив: рабочий — 8, сокращённый — 7, выходной/праздничный — 0"
        error={error}
      >
        <TextInput
          id={`calendar-day-hours-${day.date}`}
          value={hours}
          onUpdate={setHours}
          controlProps={{ inputMode: 'decimal' }}
          qa="payroll-calendar-day-hours"
        />
      </PayrollField>
      <PayrollField label="Примечание" htmlFor={`calendar-day-note-${day.date}`} hint="Необязательно, до 255 символов">
        <TextInput
          id={`calendar-day-note-${day.date}`}
          value={note}
          onUpdate={setNote}
          controlProps={{ maxLength: 255 }}
          qa="payroll-calendar-day-note"
        />
      </PayrollField>
      <div className={styles.cardActions}>
        <Button view="action" size="s" onClick={apply} qa="payroll-calendar-day-apply">
          Применить
        </Button>
        <Button view="flat" size="s" onClick={onClose}>
          Закрыть
        </Button>
      </div>
    </div>
  );
}

/** Производственный календарь: месяц/год, сводка, выбор дней и пакетные действия. */
export function PayrollCalendarPanel() {
  const now = new Date();
  const currentYear = now.getFullYear();
  const currentMonth = now.getMonth();
  const canUpdate = usePermission(PERMISSIONS.payrollCalendarUpdate);
  const [view, setView] = useState<CalendarView>(() => {
    const stored = readStorage(VIEW_STORAGE_KEY);
    return stored === 'year' ? 'year' : 'month';
  });
  const [year, setYear] = useState<number>(() => {
    const stored = Number(readStorage(YEAR_STORAGE_KEY));
    return Number.isInteger(stored) && stored >= 1900 && stored <= 2200 ? stored : currentYear;
  });
  const [month, setMonth] = useState<number>(() => {
    const stored = Number(readStorage(MONTH_STORAGE_KEY));
    return Number.isInteger(stored) && stored >= 0 && stored <= 11 ? stored : currentMonth;
  });
  const [editMode, setEditMode] = useState(false);
  const [draft, setDraft] = useState<Record<string, ProductionCalendarDay>>({});
  const [selected, setSelected] = useState<Set<string>>(new Set());
  const [dirty, setDirty] = useState(false);
  const [confirm, setConfirm] = useState<CalendarConfirm | null>(null);
  const [bulkNote, setBulkNote] = useState('');
  const [openDay, setOpenDay] = useState<string | null>(null);
  const [expandedMonths, setExpandedMonths] = useState<Set<number>>(new Set());
  const [operationError, setOperationError] = useState<string | null>(null);

  useEffect(() => {
    writeStorage(VIEW_STORAGE_KEY, view);
  }, [view]);
  useEffect(() => {
    writeStorage(YEAR_STORAGE_KEY, String(year));
  }, [year]);
  useEffect(() => {
    writeStorage(MONTH_STORAGE_KEY, String(month));
  }, [month]);

  const query = usePayrollCalendarQuery(year);
  const updateMutation = useUpdatePayrollCalendarMutation();
  const bulkMutation = useBulkUpdatePayrollCalendarMutation();
  const resetMutation = useResetPayrollCalendarMutation();

  const sourceDays = useMemo(() => query.data?.days ?? [], [query.data?.days]);
  const displayDays = useMemo(() => {
    const list = editMode ? Object.values(draft) : sourceDays;
    return [...list].sort((left, right) => left.date.localeCompare(right.date));
  }, [draft, editMode, sourceDays]);

  const yearDays = useMemo(() => {
    if (editMode) {
      // В годовом представлении показываем все дни черновика; при пустом
      // черновике — дни из ответа API.
      const list = Object.values(draft);
      return [...list].sort((left, right) => left.date.localeCompare(right.date));
    }
    return sourceDays;
  }, [draft, editMode, sourceDays]);

  const monthDays = useMemo(
    () => displayDays.filter((day) => day.date.startsWith(`${year}-${pad(month + 1)}-`)),
    [displayDays, month, year],
  );

  const summary = useMemo(() => summarize(editMode ? Object.values(draft) : sourceDays), [draft, editMode, sourceDays]);

  const yearOptions = useMemo(() => {
    const values = new Set<number>();
    for (let offset = -3; offset <= 5; offset += 1) values.add(currentYear + offset);
    values.add(year);
    return [...values]
      .sort((left, right) => left - right)
      .map((value) => ({ value: String(value), content: String(value) }));
  }, [currentYear, year]);

  const monthOptions = useMemo(
    () => Array.from({ length: 12 }, (_, index) => ({ value: String(index), content: monthName(year, index) })),
    [year],
  );

  const enterEditMode = (): void => {
    if (!canUpdate) return;
    const map: Record<string, ProductionCalendarDay> = {};
    for (const day of sourceDays) map[day.date] = normalizeDraftDay({ ...day });
    setDraft(map);
    setSelected(new Set());
    setDirty(false);
    setBulkNote('');
    setOperationError(null);
    setEditMode(true);
  };

  const exitEditMode = (): void => {
    setEditMode(false);
    setDraft({});
    setSelected(new Set());
    setDirty(false);
    setOpenDay(null);
    setBulkNote('');
    setOperationError(null);
  };

  const requestCancelEdit = (): void => {
    if (dirty) {
      setConfirm({ kind: 'discard' });
      return;
    }
    exitEditMode();
  };

  const saveDraft = async (): Promise<void> => {
    setOperationError(null);
    const days = Object.values(draft)
      .sort((left, right) => left.date.localeCompare(right.date))
      .map((day) => ({
        date: day.date,
        dayType: day.dayType,
        hours: day.hours,
        isWorking: isWorkingDayType(day.dayType),
        note: day.note,
      }));
    if (days.length === 0) {
      setOperationError('Календарь пуст — сначала заполните дни или сбросьте год к эталонной базе.');
      return;
    }
    try {
      await updateMutation.mutateAsync({ year, days });
      notifySuccess('Календарь сохранён', `${year} год · дней: ${days.length}`);
      exitEditMode();
    } catch (error) {
      setOperationError(calendarErrorMessage(error));
      notifyError('Не удалось сохранить календарь', calendarErrorMessage(error));
    }
  };

  const toggleDay = (date: string): void => {
    setSelected((previous) => {
      const next = new Set(previous);
      if (next.has(date)) next.delete(date);
      else next.add(date);
      return next;
    });
  };

  const selectMonth = (): void => {
    const dates = Object.keys(draft).filter((date) => date.startsWith(`${year}-${pad(month + 1)}-`));
    setSelected(new Set(dates));
  };

  const selectAllYear = (): void => {
    setSelected(new Set(Object.keys(draft)));
  };

  const clearSelection = (): void => setSelected(new Set());

  const requestBulk = (entry: (typeof BULK_ACTIONS)[number]): void => {
    if (selected.size === 0) {
      setOperationError('Выберите дни для изменения: нажмите на день или выберите месяц/год.');
      return;
    }
    setOperationError(null);
    setConfirm({
      kind: 'bulk',
      action: entry.action,
      dayType: entry.dayType,
      label: entry.label,
      count: selected.size,
    });
  };

  const applyBulkToDraft = (dayType: ProductionCalendarDayType): void => {
    const noteValue = bulkNote.trim() === '' ? null : bulkNote.trim();
    setDraft((previous) => {
      const next = { ...previous };
      for (const date of selected) {
        const existing = next[date];
        if (!existing) continue;
        next[date] = normalizeDraftDay({
          ...existing,
          dayType,
          hours: CALENDAR_DAY_TYPE_DEFAULT_HOURS[dayType],
          note: noteValue ?? existing.note,
        });
      }
      return next;
    });
    setDirty(true);
    setSelected(new Set());
    setBulkNote('');
  };

  const applyDayEdit = (nextDay: ProductionCalendarDay): void => {
    setDraft((previous) => ({ ...previous, [nextDay.date]: normalizeDraftDay(nextDay) }));
    setDirty(true);
  };

  const requestReset = (dates: string[] | null): void => {
    setOperationError(null);
    setConfirm({
      kind: 'reset',
      dates,
      count: dates === null ? daysInYear(year) : dates.length,
    });
  };

  const runReset = async (dates: string[] | null): Promise<void> => {
    setOperationError(null);
    try {
      const result = await resetMutation.mutateAsync({ year, dates });
      notifySuccess(
        'Календарь сброшен к эталонной базе',
        `${year} год · дней: ${result.affectedCount}`,
      );
      if (editMode) {
        if (dates === null) {
          const nextDraft: Record<string, ProductionCalendarDay> = {};
          for (const day of result.days) nextDraft[day.date] = normalizeDraftDay({ ...day });
          setDraft(nextDraft);
          setSelected(new Set());
          setDirty(false);
        } else {
          const resultMap = new Map(result.days.map((day) => [day.date, day]));
          setDraft((previous) => {
            const next = { ...previous };
            for (const date of dates) {
              const updated = resultMap.get(date);
              if (updated) next[date] = normalizeDraftDay({ ...updated });
            }
            return next;
          });
        }
      }
      setConfirm(null);
    } catch (error) {
      const message = calendarErrorMessage(error);
      setOperationError(message);
      setConfirm(null);
      notifyError('Не удалось сбросить календарь', message);
    }
  };

  const confirmDialog = confirm ? (
    <ConfirmDialog
      open
      title={
        confirm.kind === 'bulk'
          ? 'Изменить выбранные дни?'
          : confirm.kind === 'reset'
            ? 'Сбросить к эталонной базе?'
            : confirm.kind === 'discard'
              ? 'Отменить изменения?'
              : 'Заполнить год по эталонной базе?'
      }
      message={
        confirm.kind === 'bulk'
          ? `Будет изменено дней: ${confirm.count}. Действие: «${confirm.label}». Часы будут приведены к нормативу (рабочий — 8, сокращённый — 7, выходной/праздничный — 0).`
          : confirm.kind === 'reset'
            ? confirm.dates === null
              ? `Весь год будет заменён эталонной базой (дней: ${confirm.count}). Несохранённые изменения будут потеряны.`
              : `Будет восстановлено дней: ${confirm.count}. Выбранные даты вернутся к эталонной базе; остальные дни не изменятся.`
            : confirm.kind === 'discard'
              ? 'Несохранённые изменения календаря будут потеряны.'
              : `Весь год будет заполнен по эталонной базе (дней: ${confirm.count}).`
      }
      confirmLabel={
        confirm.kind === 'bulk'
          ? 'Применить'
          : confirm.kind === 'reset'
            ? 'Сбросить'
            : confirm.kind === 'discard'
              ? 'Отменить изменения'
              : 'Заполнить'
      }
      danger={confirm.kind === 'discard' || confirm.kind === 'reset'}
      loading={resetMutation.isPending}
      onClose={() => setConfirm(null)}
      onConfirm={() => {
        if (confirm.kind === 'bulk') {
          applyBulkToDraft(confirm.dayType);
          setConfirm(null);
        } else if (confirm.kind === 'reset') {
          void runReset(confirm.dates);
        } else if (confirm.kind === 'discard') {
          setConfirm(null);
          exitEditMode();
        } else if (confirm.kind === 'fillFromBase') {
          void runReset(null);
        }
      }}
    />
  ) : null;

  const dayCellContent = (day: ProductionCalendarDay): ReactNode => {
    const note = meaningfulNote(day);
    return (
      <>
        <span className={styles.dayNumber}>{Number(day.date.slice(8, 10))}</span>
        <span className={styles.dayMeta}>
          <span className={styles.dayTypeLine}>
            {dayIcon(day.dayType, 12)}
            {CALENDAR_DAY_TYPE_LABEL[day.dayType]}
          </span>
          <span className={styles.dayHours}>{formatHours(day.hours)}</span>
          {note ? (
            <span className={styles.dayNote} title={note}>
              {note}
            </span>
          ) : null}
        </span>
      </>
    );
  };

  const dayWrapperClass = (day: ProductionCalendarDay): string => {
    const classes = [styles.calendarCell, styles[`day${day.dayType[0].toUpperCase()}${day.dayType.slice(1)}`]];
    if (selected.has(day.date)) classes.push(styles.daySelected);
    if (editMode) classes.push(styles.dayEditing);
    if (updateMutation.isPending || resetMutation.isPending) classes.push(styles.dayBusy);
    return classes.join(' ');
  };

  const renderMonthGrid = (): ReactNode => {
    if (monthDays.length === 0) {
      return (
        <PayrollEmptyState
          title="Календарь на этот месяц не заполнен"
          description="Заполните год по эталонной базе или отредактируйте календарь."
          action={
            canUpdate ? (
              <Button
                view="action"
                onClick={() => setConfirm({ kind: 'fillFromBase', count: daysInYear(year) })}
                qa="payroll-calendar-fill-base"
              >
                Заполнить по базе
              </Button>
            ) : undefined
          }
        />
      );
    }

    const firstDay = new Date(year, month, 1).getDay();
    const leadingEmpty = (firstDay + 6) % 7;
    const byDate = new Map(monthDays.map((day) => [day.date, day]));
    const totalCells = leadingEmpty + daysInMonth(year, month);

    return (
      <>
        <div className={`${styles.calendarDesktop} ${styles.stack}`}>
          <div className={styles.calendarGrid} role="grid" aria-label={`Календарь на ${monthName(year, month)} ${year}`}>
            {WEEKDAYS.map((weekday) => (
              <div key={weekday} className={styles.weekday} role="columnheader">
                {weekday}
              </div>
            ))}
            {Array.from({ length: totalCells }, (_, index) => {
              if (index < leadingEmpty) {
                return <div key={`empty-${index}`} className={styles.calendarCellEmpty} aria-hidden />;
              }
              const dayNumber = index - leadingEmpty + 1;
              const date = ymd(year, month, dayNumber);
              const day = byDate.get(date);
              if (!day) {
                return (
                  <div key={date} className={`${styles.calendarCell} ${styles.calendarCellEmpty}`}>
                    <span className={styles.dayNumber}>{dayNumber}</span>
                  </div>
                );
              }
              return (
                <div key={date} className={dayWrapperClass(day)} data-qa={`payroll-calendar-day-${date}`}>
                  {editMode ? (
                    <>
                      <button
                        type="button"
                        className={styles.daySelectButton}
                        aria-pressed={selected.has(date)}
                        aria-label={`${formatDateRu(date)}, ${CALENDAR_DAY_TYPE_LABEL[day.dayType]}, ${formatHours(day.hours)}`}
                        onClick={() => toggleDay(date)}
                      >
                        {dayCellContent(day)}
                      </button>
                      <Popover
                        open={openDay === date}
                        onOpenChange={(open) => setOpenDay(open ? date : null)}
                        trigger="click"
                        placement="bottom"
                        content={
                          <CalendarDayEditor
                            day={day}
                            onApply={applyDayEdit}
                            onClose={() => setOpenDay(null)}
                          />
                        }
                      >
                        <Button
                          view="flat"
                          size="s"
                          className={styles.dayEditButton}
                          aria-label={`Изменить день ${formatDateRu(date)}`}
                          qa={`payroll-calendar-edit-day-${date}`}
                        >
                          <Pencil width={14} height={14} aria-hidden />
                        </Button>
                      </Popover>
                    </>
                  ) : (
                    <div className={styles.daySelectButton} aria-label={`${formatDateRu(date)}, ${CALENDAR_DAY_TYPE_LABEL[day.dayType]}, ${formatHours(day.hours)}`}>
                      {dayCellContent(day)}
                    </div>
                  )}
                </div>
              );
            })}
          </div>
        </div>

        <div className={styles.mobileCalendarList}>
          {monthDays.map((day) => (
            <div key={day.date} className={dayWrapperClass(day)} data-qa={`payroll-calendar-mobile-day-${day.date}`}>
              <div className={styles.cardHeader}>
                <div className={styles.strong}>{formatDateRu(day.date)}</div>
                <PayrollBadge
                  tone={
                    day.dayType === 'holiday'
                      ? 'danger'
                      : day.dayType === 'shortened'
                        ? 'warning'
                        : day.dayType === 'weekend'
                          ? 'neutral'
                          : 'success'
                  }
                  icon={dayIcon(day.dayType, 12)}
                >
                  {CALENDAR_DAY_TYPE_LABEL[day.dayType]}
                </PayrollBadge>
              </div>
              <div className={styles.meta}>
                <span>{formatHours(day.hours)}</span>
                {meaningfulNote(day) ? <span>{meaningfulNote(day)}</span> : null}
              </div>
              {editMode ? (
                <div className={styles.cardActions}>
                  <Button
                    size="s"
                    view={selected.has(day.date) ? 'action' : 'outlined'}
                    onClick={() => toggleDay(day.date)}
                  >
                    {selected.has(day.date) ? 'Выбран' : 'Выбрать'}
                  </Button>
                  <Popover
                    open={openDay === day.date}
                    onOpenChange={(open) => setOpenDay(open ? day.date : null)}
                    trigger="click"
                    placement="bottom"
                    content={
                      <CalendarDayEditor
                        day={day}
                        onApply={applyDayEdit}
                        onClose={() => setOpenDay(null)}
                      />
                    }
                  >
                    <Button size="s" view="outlined" aria-label={`Изменить день ${formatDateRu(day.date)}`}>
                      <Pencil width={14} height={14} aria-hidden /> Изменить
                    </Button>
                  </Popover>
                </div>
              ) : null}
            </div>
          ))}
        </div>
      </>
    );
  };

  const renderYearView = (): ReactNode => (
    <div className={styles.yearGrid} data-qa="payroll-calendar-year-grid">
      {Array.from({ length: 12 }, (_, monthIndex) => {
        const prefix = `${year}-${pad(monthIndex + 1)}-`;
        const days = yearDays.filter((day) => day.date.startsWith(prefix));
        const stats = summarize(days);
        const expanded = expandedMonths.has(monthIndex);
        const specialDays = days.filter(
          (day) => day.dayType !== 'working' || meaningfulNote(day) !== null,
        );
        return (
          <div key={monthIndex} className={styles.yearMonth} data-qa={`payroll-calendar-month-${monthIndex + 1}`}>
            <button
              type="button"
              className={styles.yearMonthTitle}
              style={{ border: 0, background: 'transparent', padding: 0, cursor: 'pointer', font: 'inherit' }}
              aria-expanded={expanded}
              onClick={() =>
                setExpandedMonths((previous) => {
                  const next = new Set(previous);
                  if (next.has(monthIndex)) next.delete(monthIndex);
                  else next.add(monthIndex);
                  return next;
                })
              }
            >
              <span>{monthName(year, monthIndex)}</span>
              <span className={styles.muted}>{expanded ? 'Свернуть' : 'Показать даты'}</span>
            </button>
            {days.length === 0 ? (
              <span className={styles.hint}>Нет данных за месяц</span>
            ) : (
              <div className={styles.yearMonthStats}>
                <span>
                  Рабочих: <b>{stats.working}</b>
                </span>
                <span>
                  Выходных: <b>{stats.weekend}</b>
                </span>
                <span>
                  Праздничных: <b>{stats.holiday}</b>
                </span>
                <span>
                  Часов: <b>{formatHours(stats.hours)}</b>
                </span>
              </div>
            )}
            {expanded ? (
              <div className={styles.yearMonthDates} data-qa={`payroll-calendar-month-dates-${monthIndex + 1}`}>
                {specialDays.length === 0 ? (
                  <span className={styles.hint}>Все дни рабочие по 8 часов</span>
                ) : (
                  specialDays.map((day) => (
                    <span
                      key={day.date}
                      className={`${styles.dateChip} ${
                        day.dayType === 'holiday'
                          ? styles.dateChipHoliday
                          : day.dayType === 'shortened'
                            ? styles.dateChipShortened
                            : styles.dateChipWorking
                      }`}
                      title={`${CALENDAR_DAY_TYPE_LABEL[day.dayType]}${meaningfulNote(day) ? ` · ${meaningfulNote(day)}` : ''}`}
                    >
                      {Number(day.date.slice(8, 10))} {dayIcon(day.dayType, 10)}
                    </span>
                  ))
                )}
              </div>
            ) : null}
            <div className={styles.cardActions}>
              {editMode ? (
                <Button
                  size="s"
                  view="outlined"
                  onClick={() => {
                    const dates = Object.keys(draft).filter((date) => date.startsWith(prefix));
                    setSelected(new Set(dates));
                  }}
                  disabled={days.length === 0}
                >
                  Выбрать месяц
                </Button>
              ) : null}
              <Button
                size="s"
                view="flat"
                onClick={() => {
                  setMonth(monthIndex);
                  setView('month');
                }}
              >
                Открыть месяц
              </Button>
            </div>
          </div>
        );
      })}
    </div>
  );

  return (
    <div className={styles.panel} data-qa="payroll-calendar-panel">
      <div className={styles.toolbar}>
        <div className={styles.segmented} role="group" aria-label="Вид календаря">
          <button
            type="button"
            className={`${styles.segment} ${view === 'month' ? styles.segmentActive : ''}`}
            aria-pressed={view === 'month'}
            onClick={() => setView('month')}
            data-qa="payroll-calendar-view-month"
          >
            Месяц
          </button>
          <button
            type="button"
            className={`${styles.segment} ${view === 'year' ? styles.segmentActive : ''}`}
            aria-pressed={view === 'year'}
            onClick={() => setView('year')}
            data-qa="payroll-calendar-view-year"
          >
            Год
          </button>
        </div>

        <Select
          label="Год"
          width={120}
          value={[String(year)]}
          options={yearOptions}
          onUpdate={(value) => setYear(Number(value[0] ?? currentYear))}
          qa="payroll-calendar-year"
        />

        {view === 'month' ? (
          <div className={styles.toolbarGroup}>
            <Button
              view="flat"
              size="m"
              onClick={() => {
                const previous = new Date(year, month - 1, 1);
                setYear(previous.getFullYear());
                setMonth(previous.getMonth());
              }}
              aria-label="Предыдущий месяц"
            >
              ←
            </Button>
            <Select
              label="Месяц"
              width={180}
              value={[String(month)]}
              options={monthOptions}
              onUpdate={(value) => setMonth(Number(value[0] ?? currentMonth))}
              qa="payroll-calendar-month"
            />
            <Button
              view="flat"
              size="m"
              onClick={() => {
                const next = new Date(year, month + 1, 1);
                setYear(next.getFullYear());
                setMonth(next.getMonth());
              }}
              aria-label="Следующий месяц"
            >
              →
            </Button>
          </div>
        ) : null}

        <span className={styles.spacer} />

        {!editMode ? (
          <PayrollDisabledHint
            disabled={!canUpdate}
            reason="Недостаточно прав: редактирование календаря доступно администратору"
          >
            <Button
              view="action"
              onClick={enterEditMode}
              disabled={!canUpdate}
              qa="payroll-calendar-edit"
            >
              <Button.Icon>
                <Pencil width={16} height={16} aria-hidden />
              </Button.Icon>
              Редактировать календарь
            </Button>
          </PayrollDisabledHint>
        ) : (
          <div className={styles.cardActions}>
            <Button
              view="action"
              loading={updateMutation.isPending}
              onClick={() => void saveDraft()}
              qa="payroll-calendar-save"
            >
              Сохранить
            </Button>
            <Button view="outlined" onClick={requestCancelEdit} qa="payroll-calendar-cancel">
              Отменить
            </Button>
          </div>
        )}
      </div>

      {query.isLoading ? (
        <TableSkeleton rows={6} columns={7} label="Загрузка производственного календаря" />
      ) : query.isError ? (
        <ErrorState
          message="Не удалось загрузить производственный календарь. Проверьте соединение и повторите попытку."
          onRetry={() => void query.refetch()}
        />
      ) : (
        <>
          {sourceDays.length > 0 ? (
            <SummaryLine
              items={[
                { label: 'Дней', value: summary.total },
                { label: 'Рабочих', value: summary.working },
                { label: 'Выходных', value: summary.weekend },
                { label: 'Праздничных', value: summary.holiday },
                { label: 'Сокращённых', value: summary.shortened },
                { label: 'Часов', value: formatHours(summary.hours) },
              ]}
            />
          ) : null}

          <div className={styles.calendarLegend} aria-label="Обозначения календаря">
            {(
              [
                ['working', styles.dayWorking],
                ['weekend', styles.dayWeekend],
                ['holiday', styles.dayHoliday],
                ['shortened', styles.dayShortened],
              ] as Array<[ProductionCalendarDayType, string]>
            ).map(([type, toneClass]) => (
              <span key={type} className={styles.legendItem}>
                <span className={`${styles.legendSwatch} ${toneClass}`}>{dayIcon(type, 12)}</span>
                <span>
                  {CALENDAR_DAY_TYPE_LABEL[type]}
                  {type === 'working' ? ' · 8 ч' : type === 'shortened' ? ' · 7 ч' : ' · 0 ч'}
                </span>
              </span>
            ))}
          </div>

          {editMode ? (
            <div className={styles.card} data-qa="payroll-calendar-edit-toolbar">
              <div className={styles.toolbar}>
                <span className={styles.strong}>Выбрано дней: {selected.size}</span>
                {view === 'month' ? (
                  <Button view="outlined" size="s" onClick={selectMonth} qa="payroll-calendar-select-month">
                    Выбрать месяц
                  </Button>
                ) : null}
                <Button view="outlined" size="s" onClick={selectAllYear} qa="payroll-calendar-select-year">
                  Выбрать весь год
                </Button>
                <Button
                  view="flat"
                  size="s"
                  onClick={clearSelection}
                  disabled={selected.size === 0}
                  qa="payroll-calendar-clear-selection"
                >
                  Снять выделение
                </Button>
                <span className={styles.spacer} />
                <TextInput
                  label="Примечание для выбранных дней"
                  value={bulkNote}
                  onUpdate={setBulkNote}
                  placeholder="Необязательно"
                  qa="payroll-calendar-bulk-note"
                />
              </div>
              <div className={styles.toolbar}>
                {BULK_ACTIONS.map((entry) => (
                  <Button
                    key={entry.action}
                    size="s"
                    view="outlined"
                    onClick={() => requestBulk(entry)}
                    disabled={selected.size === 0}
                    qa={`payroll-calendar-bulk-${entry.action}`}
                  >
                    {entry.label}
                  </Button>
                ))}
                <Button
                  size="s"
                  view="outlined-danger"
                  onClick={() => requestReset(selected.size > 0 ? [...selected] : null)}
                  qa="payroll-calendar-reset-base"
                >
                  Сбросить к базе
                </Button>
                {updateMutation.isPending || resetMutation.isPending || bulkMutation.isPending ? (
                  <span className={styles.hint}>Сохранение…</span>
                ) : null}
              </div>
              {dirty ? (
                <PayrollNotice tone="warning" title="Есть несохранённые изменения">
                  Нажмите «Сохранить», чтобы записать изменения в календарь.
                </PayrollNotice>
              ) : null}
            </div>
          ) : null}

          {operationError ? (
            <PayrollNotice tone="danger" role="alert">
              {operationError}
            </PayrollNotice>
          ) : null}

          {view === 'year' ? renderYearView() : renderMonthGrid()}

          {editMode && sourceDays.length === 0 && query.data ? (
            <PayrollNotice tone="info">
              Календарь года пуст. Нажмите «Сбросить к базе», чтобы заполнить его эталонными днями, или сохраните
              календарь после заполнения.
            </PayrollNotice>
          ) : null}
        </>
      )}

      {confirmDialog}
    </div>
  );
}

export function CalendarInfoIcon() {
  return (
    <Tooltip content="Производственный календарь влияет на расчёт оклада и пособий">
      <span tabIndex={0} aria-label="Справка о календаре">
        <CircleInfo width={16} height={16} aria-hidden />
      </span>
    </Tooltip>
  );
}

export { Calendar };
