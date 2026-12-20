'use client';

/* eslint-disable react-hooks/set-state-in-effect -- сброс состояния редактора/фокуса синхронизируется с периодом и закрытием диалога */

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useEffect, useMemo, useRef, useState, type ReactNode } from 'react';
import { Button, Dialog, Select, TextInput, Tooltip } from '@gravity-ui/uikit';
import {
  ArrowRotateRight,
  Calendar,
  Check,
  CircleInfo,
  Clock,
  CloudArrowUpIn,
  Pencil,
  TriangleExclamation,
  Xmark,
} from '@gravity-ui/icons';
import { hashSearchParams } from '../../../app/router';
import { ApiError } from '../../../shared/api/http-client';
import { formatDateRu } from '../../../shared/lib/date';
import { PERMISSIONS, usePermission } from '../../../shared/lib/permissions';
import { notifyError, notifySuccess } from '../../../shared/lib/toasts';
import {
  useBulkUpdatePayrollCalendarMutation,
  usePayrollCalendarQuery,
  usePreviewPayrollCalendarSourceMutation,
  useResetPayrollCalendarMutation,
  useSyncPayrollCalendarSourceMutation,
  useUpdatePayrollCalendarMutation,
} from '../api/payroll-api';
import {
  CALENDAR_DAY_TYPE_DEFAULT_HOURS,
  CALENDAR_DAY_TYPE_LABEL,
  calendarSourceLabel,
  isWorkingDayType,
  type PayrollCalendar,
  type PayrollCalendarPreview,
  type ProductionCalendarBulkAction,
  type ProductionCalendarDay,
  type ProductionCalendarDayType,
} from '../../../entities/payroll';
import { ConfirmDialog, ErrorState } from '../../../shared/ui';
import { TableSkeleton } from '../../../shared/ui/data-table';
import { humanizePayrollError } from '../lib/payroll-errors';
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
const YEAR_MIN = 1900;
const YEAR_MAX = 2200;
const MAX_NOTE_LENGTH = 255;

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

const HOURS_NORM_HINT: Record<ProductionCalendarDayType, string> = {
  working: 'Норматив: 8 ч (допустимо от 1 до 24 ч)',
  shortened: 'Норматив: 7 ч (допустимо от 1 до 7 ч)',
  weekend: 'Норматив: 0 ч — нерабочий день, часы не редактируются',
  holiday: 'Норматив: 0 ч — праздничный день, часы не редактируются',
};

type CalendarView = 'month' | 'year';

type CalendarConfirm =
  | { kind: 'bulk'; action: ProductionCalendarBulkAction; dayType: ProductionCalendarDayType; label: string; count: number }
  | { kind: 'reset'; dates: string[] | null; count: number }
  | { kind: 'discard' }
  | { kind: 'fillFromBase'; count: number };

type SourceSyncModal =
  | { kind: 'forecast'; preview: PayrollCalendarPreview; force: boolean }
  | { kind: 'conflicts'; preview: PayrollCalendarPreview; force: boolean }
  | null;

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

function readStoredYear(): number | null {
  const raw = readStorage(YEAR_STORAGE_KEY);
  if (raw === null || raw === '') return null;
  const value = Number(raw);
  return Number.isInteger(value) && value >= YEAR_MIN && value <= YEAR_MAX ? value : null;
}

function readStoredMonth(): number | null {
  const raw = readStorage(MONTH_STORAGE_KEY);
  if (raw === null || raw === '') return null;
  const value = Number(raw);
  return Number.isInteger(value) && value >= 0 && value <= 11 ? value : null;
}

function readUrlPeriod(now: Date): { year: number | null; month: number | null } {
  if (typeof window === 'undefined') return { year: null, month: null };
  const params = hashSearchParams(window.location.hash);
  const yearRaw = params.get('year');
  let year: number | null = null;
  if (yearRaw !== null && /^\d{4}$/.test(yearRaw)) {
    const candidate = Number(yearRaw);
    if (Number.isInteger(candidate) && candidate >= YEAR_MIN && candidate <= YEAR_MAX) {
      year = candidate;
    }
  }
  const monthRaw = params.get('month');
  let month: number | null = null;
  if (monthRaw !== null && /^\d{1,2}$/.test(monthRaw)) {
    const candidate = Number(monthRaw);
    if (Number.isInteger(candidate) && candidate >= 1 && candidate <= 12) {
      month = candidate - 1;
    }
  }
  // keep parameter shape stable for callers that only need validation
  void now;
  return { year, month };
}

/**
 * Приоритет: URL hash (`year`, `month=1..12`) → localStorage → текущий год/месяц.
 * Для текущего года без валидного месяца всегда открывается текущий месяц,
 * даже если в localStorage остался устаревший месяц.
 */
function resolveInitialPeriod(now: Date): { year: number; month: number } {
  const currentYear = now.getFullYear();
  const currentMonth = now.getMonth();
  const url = readUrlPeriod(now);
  const storedYear = readStoredYear();

  const year = url.year ?? storedYear ?? currentYear;
  let month: number | null = url.month;

  if (month === null) {
    if (url.year !== null || storedYear !== null) {
      if (year === currentYear) {
        month = currentMonth;
      } else {
        month = readStoredMonth() ?? currentMonth;
      }
    } else {
      month = currentMonth;
    }
  }

  return { year, month };
}

function formatHours(value: number): string {
  return `${new Intl.NumberFormat('ru-RU', { maximumFractionDigits: 2 }).format(value)} ч`;
}

function formatCalendarDateTime(value: string): string {
  if (!value) return '';
  const normalized = value.includes('T') ? value.replace('T', ' ') : value;
  const [datePart = '', timePart = ''] = normalized.split(' ');
  const formattedDate = formatDateRu(datePart);
  return timePart ? `${formattedDate} ${timePart.slice(0, 5)}` : formattedDate;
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
  if (error instanceof ApiError) {
    const code = typeof error.details['code'] === 'string' ? error.details['code'] : undefined;
    if (code === 'calendar_base_missing') {
      return 'Эталонная база календаря для выбранного года не настроена. Заполните календарь вручную и сохраните.';
    }
    if (code === 'calendar_source_unavailable') {
      return humanizePayrollError(error).message;
    }
    if (error.status === 403) {
      return 'Недостаточно прав для выполнения операции. Обратитесь к администратору.';
    }
    if (error.status === 422) {
      return 'Проверьте корректность введённых данных и повторите попытку.';
    }
    if (error.status === 0) {
      return error.message;
    }
    return 'Не удалось выполнить операцию. Повторите попытку.';
  }
  return humanizePayrollError(error).message;
}

function normalizeDraftDay(day: ProductionCalendarDay): ProductionCalendarDay {
  return {
    ...day,
    isWorking: isWorkingDayType(day.dayType),
    source: day.source ?? 'base',
    isOverride: day.isOverride ?? false,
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

function normalizeHoursInput(value: number): string {
  return Number.isInteger(value) ? String(value) : String(Math.round(value * 100) / 100);
}

function validateHours(type: ProductionCalendarDayType, raw: string): string | null {
  if (type === 'weekend' || type === 'holiday') return null;
  const normalized = raw.trim().replace(',', '.');
  if (normalized === '') return 'Укажите количество часов';
  const parsed = Number(normalized);
  if (!Number.isFinite(parsed)) return 'Часы должны быть числом';
  if (type === 'working') {
    if (parsed < 1 || parsed > 24) return 'Для рабочего дня часы должны быть от 1 до 24';
    return null;
  }
  if (parsed < 1 || parsed > 7) return 'Для сокращённого дня часы должны быть от 1 до 7';
  return null;
}

function parseHoursValue(type: ProductionCalendarDayType, raw: string): number | null {
  if (type === 'weekend' || type === 'holiday') return 0;
  const normalized = raw.trim().replace(',', '.');
  if (normalized === '') return null;
  const parsed = Number(normalized);
  return Number.isFinite(parsed) ? Math.round(parsed * 100) / 100 : null;
}

function markDialogAriaModal(qa: string): void {
  if (typeof document === 'undefined') return;
  const overlay = document.querySelector(`[data-qa="${qa}"]`);
  const dialog = overlay?.querySelector('[role="dialog"]');
  if (dialog && !dialog.hasAttribute('aria-modal')) {
    dialog.setAttribute('aria-modal', 'true');
  }
}

function observeDialogAriaModal(qa: string): () => void {
  markDialogAriaModal(qa);
  if (typeof document === 'undefined' || typeof MutationObserver === 'undefined') {
    return () => undefined;
  }
  const observer = new MutationObserver(() => markDialogAriaModal(qa));
  observer.observe(document.body, { childList: true, subtree: true });
  return () => observer.disconnect();
}

function CalendarDayEditor({
  day,
  saving,
  onApply,
  onClose,
}: {
  day: ProductionCalendarDay;
  saving: boolean;
  onApply: (next: ProductionCalendarDay) => Promise<void> | void;
  onClose: () => void;
}) {
  const [dayType, setDayType] = useState<ProductionCalendarDayType>(day.dayType);
  const [hours, setHours] = useState(() => normalizeHoursInput(day.hours));
  const [note, setNote] = useState(day.note ?? '');
  const [hoursTouched, setHoursTouched] = useState(false);
  const [discardConfirm, setDiscardConfirm] = useState(false);
  const bodyRef = useRef<HTMLDivElement>(null);

  useEffect(() => observeDialogAriaModal('payroll-calendar-day-dialog'), [discardConfirm]);

  const isNonWorking = dayType === 'weekend' || dayType === 'holiday';
  const hoursError = hoursTouched ? validateHours(dayType, hours) : validateHours(dayType, hours);
  const noteError = note.length > MAX_NOTE_LENGTH ? `Не более ${MAX_NOTE_LENGTH} символов` : null;
  const parsedHours = parseHoursValue(dayType, hours);
  const valid = hoursError === null && noteError === null && parsedHours !== null;
  const trimmedNote = note.trim();
  const originalNote = (day.note ?? '').trim();
  const changed =
    dayType !== day.dayType
    || parsedHours === null
    || Math.abs(parsedHours - day.hours) > 0.0001
    || trimmedNote !== originalNote;
  const dirty = changed;
  const canApply = valid && changed && !saving;

  const handleTypeChange = (nextRaw: string): void => {
    const next = (nextRaw || 'working') as ProductionCalendarDayType;
    setDayType(next);
    setHoursTouched(false);
    if (next === 'working') {
      setHours('8');
    } else if (next === 'shortened') {
      setHours('7');
    } else {
      setHours('0');
    }
  };

  const apply = (): void => {
    if (!canApply || parsedHours === null) return;
    void onApply(
      normalizeDraftDay({
        ...day,
        dayType,
        hours: parsedHours,
        isWorking: isWorkingDayType(dayType),
        note: trimmedNote === '' ? null : trimmedNote,
        source: 'manual',
        isOverride: true,
      }),
    );
  };

  const requestClose = (): void => {
    if (saving) return;
    if (dirty) {
      setDiscardConfirm(true);
      return;
    }
    onClose();
  };

  const handleDialogClose = (): void => {
    if (discardConfirm) {
      setDiscardConfirm(false);
      return;
    }
    if (saving) return;
    if (dirty) {
      setDiscardConfirm(true);
      return;
    }
    onClose();
  };

  const dialogTitleId = 'payroll-calendar-day-dialog-title';
  const hoursId = `calendar-day-hours-${day.date}`;
  const typeId = `calendar-day-type-${day.date}`;
  const noteId = `calendar-day-note-${day.date}`;
  const hoursDescribedBy = [hoursError ? `${hoursId}-error` : null, `${hoursId}-hint`]
    .filter(Boolean)
    .join(' ');

  if (discardConfirm) {
    return (
      <Dialog
        open
        onClose={handleDialogClose}
        qa="payroll-calendar-day-dialog"
        size="s"
        maxWidth="s"
        hasCloseButton={false}
        initialFocus={bodyRef}
        aria-labelledby={dialogTitleId}
      >
        <Dialog.Header id={dialogTitleId} caption="Закрыть без сохранения?" />
        <Dialog.Body>
          <div ref={bodyRef} tabIndex={-1} className={styles.formStack}>
            <p className={styles.hint} style={{ margin: 0 }}>
              Изменения дня {formatDateRu(day.date)} не сохранены. Если закрыть окно, они будут потеряны.
            </p>
            <div className={styles.cardActions}>
              <Button
                view="action"
                size="s"
                onClick={() => setDiscardConfirm(false)}
                qa="payroll-calendar-day-continue"
              >
                Отмена
              </Button>
              <Button
                view="outlined-danger"
                size="s"
                onClick={onClose}
                qa="payroll-calendar-day-close-without-save"
              >
                Закрыть без сохранения
              </Button>
            </div>
          </div>
        </Dialog.Body>
      </Dialog>
    );
  }

  return (
    <Dialog
      open
      onClose={handleDialogClose}
      qa="payroll-calendar-day-dialog"
      size="s"
      maxWidth="s"
      hasCloseButton={false}
      initialFocus={bodyRef}
      aria-labelledby={dialogTitleId}
    >
      <Dialog.Header id={dialogTitleId} caption="Редактировать день" />
      <Dialog.Body>
        <div ref={bodyRef} tabIndex={-1} className={styles.formStack}>
          <div className={styles.strong} data-qa="payroll-calendar-day-dialog-date">
            {formatDateRu(day.date)}
          </div>

          <PayrollField label="Тип дня" htmlFor={typeId}>
            <Select
              id={typeId}
              width="max"
              value={[dayType]}
              options={(Object.keys(CALENDAR_DAY_TYPE_LABEL) as ProductionCalendarDayType[]).map((type) => ({
                value: type,
                content: CALENDAR_DAY_TYPE_LABEL[type],
              }))}
              onUpdate={(next) => handleTypeChange(next[0] ?? 'working')}
              qa="payroll-calendar-day-type"
            />
          </PayrollField>

          <div className={styles.field}>
            <label className={styles.fieldLabel} htmlFor={hoursId}>
              Часы
            </label>
            <TextInput
              id={hoursId}
              value={isNonWorking ? '0' : hours}
              onUpdate={(value) => {
                setHoursTouched(true);
                setHours(value);
              }}
              onBlur={() => setHoursTouched(true)}
              disabled={isNonWorking}
              validationState={hoursError ? 'invalid' : undefined}
              controlProps={{
                inputMode: 'decimal',
                'aria-describedby': hoursDescribedBy,
              }}
              qa="payroll-calendar-day-hours"
            />
            {hoursError ? (
              <p className={styles.fieldError} role="alert" id={`${hoursId}-error`}>
                {hoursError}
              </p>
            ) : null}
            <span className={styles.fieldHint} id={`${hoursId}-hint`}>
              {HOURS_NORM_HINT[dayType]}
            </span>
          </div>

          <div className={styles.field}>
            <label className={styles.fieldLabel} htmlFor={noteId}>
              Примечание
            </label>
            <TextInput
              id={noteId}
              value={note}
              onUpdate={setNote}
              controlProps={{ maxLength: MAX_NOTE_LENGTH, 'aria-describedby': `${noteId}-counter` }}
              qa="payroll-calendar-day-note"
            />
            <span className={styles.hint} id={`${noteId}-counter`} data-qa="payroll-calendar-day-note-counter">
              {note.length} / {MAX_NOTE_LENGTH}
            </span>
            {noteError ? (
              <p className={styles.fieldError} role="alert">
                {noteError}
              </p>
            ) : null}
          </div>

          <div className={styles.cardActions}>
            <Button
              view="action"
              size="s"
              onClick={apply}
              disabled={!canApply}
              loading={saving}
              qa="payroll-calendar-day-apply"
            >
              Применить
            </Button>
            <Button
              view="outlined"
              size="s"
              onClick={requestClose}
              disabled={saving}
              qa="payroll-calendar-day-close"
            >
              Закрыть
            </Button>
          </div>
        </div>
      </Dialog.Body>
    </Dialog>
  );
}

/** Производственный календарь: месяц/год, сводка, выбор дней и пакетные действия. */
export function PayrollCalendarPanel() {
  const now = new Date();
  const currentYear = now.getFullYear();
  const currentMonth = now.getMonth();
  const canUpdate = usePermission(PERMISSIONS.payrollCalendarUpdate);
  const canSync = usePermission(PERMISSIONS.payrollCalendarSync);
  const initialPeriod = useMemo(() => resolveInitialPeriod(new Date()), []);
  const [period, setPeriod] = useState<{ year: number; month: number }>(initialPeriod);
  const year = period.year;
  const month = period.month;
  const setYear = (next: number): void => setPeriod((previous) => ({ ...previous, year: next }));
  const setMonth = (next: number): void => setPeriod((previous) => ({ ...previous, month: next }));
  const [view, setView] = useState<CalendarView>(() => {
    const stored = readStorage(VIEW_STORAGE_KEY);
    return stored === 'year' ? 'year' : 'month';
  });
  const [editMode, setEditMode] = useState(false);
  const [draft, setDraft] = useState<Record<string, ProductionCalendarDay>>({});
  const [selected, setSelected] = useState<Set<string>>(new Set());
  const [dirty, setDirty] = useState(false);
  const [confirm, setConfirm] = useState<CalendarConfirm | null>(null);
  const [bulkNote, setBulkNote] = useState('');
  const [openDay, setOpenDay] = useState<string | null>(null);
  const lastTriggerRef = useRef<HTMLElement | null>(null);
  const [expandedMonths, setExpandedMonths] = useState<Set<number>>(new Set());
  const [operationError, setOperationError] = useState<string | null>(null);
  const [syncError, setSyncError] = useState<string | null>(null);
  const [lastSyncAttempt, setLastSyncAttempt] = useState<{ force: boolean } | null>(null);
  const [syncModal, setSyncModal] = useState<SourceSyncModal>(null);
  const [lastSync, setLastSync] = useState<PayrollCalendar | null>(null);

  useEffect(() => {
    writeStorage(VIEW_STORAGE_KEY, view);
  }, [view]);

  useEffect(() => {
    writeStorage(YEAR_STORAGE_KEY, String(year));
    writeStorage(MONTH_STORAGE_KEY, String(month));
    if (typeof window === 'undefined') return;
    const params = new URLSearchParams(hashSearchParams(window.location.hash).toString());
    params.set('tab', 'calendar');
    params.set('year', String(year));
    params.set('month', String(month + 1));
    const base = window.location.hash.split('?')[0] || '#/';
    const nextHash = `${base}?${params.toString()}`;
    if (window.location.hash !== nextHash) {
      window.history.replaceState(null, '', nextHash);
    }
  }, [year, month]);

  useEffect(() => {
    const onHashChange = (): void => {
      const url = readUrlPeriod(new Date());
      if (url.year === null && url.month === null) return;
      setPeriod((previous) => {
        const nextYear = url.year ?? previous.year;
        const nextMonth = url.month ?? (nextYear === currentYear ? currentMonth : previous.month);
        if (nextYear === previous.year && nextMonth === previous.month) return previous;
        return { year: nextYear, month: nextMonth };
      });
    };
    window.addEventListener('hashchange', onHashChange);
    return () => window.removeEventListener('hashchange', onHashChange);
  }, [currentMonth, currentYear]);

  useEffect(() => {
    setOpenDay(null);
    setLastSync(null);
  }, [year, month]);

  useEffect(() => {
    if (syncModal?.kind !== 'conflicts') return undefined;
    return observeDialogAriaModal('payroll-calendar-conflict-dialog');
  }, [syncModal]);

  useEffect(() => {
    if (openDay === null && lastTriggerRef.current) {
      lastTriggerRef.current.focus();
      lastTriggerRef.current = null;
    }
  }, [openDay]);

  const query = usePayrollCalendarQuery(year);
  const updateMutation = useUpdatePayrollCalendarMutation();
  const bulkMutation = useBulkUpdatePayrollCalendarMutation();
  const resetMutation = useResetPayrollCalendarMutation();
  const previewSourceMutation = usePreviewPayrollCalendarSourceMutation();
  const syncSourceMutation = useSyncPayrollCalendarSourceMutation();

  const activeCalendar = lastSync && lastSync.year === year ? lastSync : query.data;
  const sourceDays = useMemo(() => activeCalendar?.days ?? [], [activeCalendar?.days]);
  const displayDays = useMemo(() => {
    const list = editMode ? Object.values(draft) : sourceDays;
    return [...list].sort((left, right) => left.date.localeCompare(right.date));
  }, [draft, editMode, sourceDays]);

  const yearDays = useMemo(() => {
    if (editMode) {
      return [...Object.values(draft)].sort((left, right) => left.date.localeCompare(right.date));
    }
    return sourceDays;
  }, [draft, editMode, sourceDays]);

  const monthDays = useMemo(
    () => displayDays.filter((day) => day.date.startsWith(`${year}-${pad(month + 1)}-`)),
    [displayDays, month, year],
  );

  const summary = useMemo(() => summarize(editMode ? Object.values(draft) : sourceDays), [draft, editMode, sourceDays]);

  const sourceName = activeCalendar?.source ?? 'base';
  const isForecast = activeCalendar?.forecast === true || sourceName === 'forecast';
  const fetchedAt = activeCalendar?.fetchedAt ?? null;
  const overridesCount = useMemo(() => {
    if (editMode) return Object.values(draft).filter((day) => day.isOverride === true).length;
    if (typeof activeCalendar?.overridesCount === 'number') return activeCalendar.overridesCount;
    return sourceDays.filter((day) => day.isOverride === true).length;
  }, [activeCalendar?.overridesCount, draft, editMode, sourceDays]);

  const openDayData = useMemo(() => {
    if (openDay === null) return null;
    return draft[openDay] ?? sourceDays.find((day) => day.date === openDay) ?? null;
  }, [draft, openDay, sourceDays]);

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

  const buildDaysPayload = (source: Record<string, ProductionCalendarDay>) =>
    Object.values(source)
      .sort((left, right) => left.date.localeCompare(right.date))
      .map((day) => ({
        date: day.date,
        dayType: day.dayType,
        hours: day.hours,
        isWorking: isWorkingDayType(day.dayType),
        note: day.note,
      }));

  const saveDraft = async (): Promise<void> => {
    setOperationError(null);
    const days = buildDaysPayload(draft);
    if (days.length === 0) {
      setOperationError('Календарь пуст — сначала заполните дни или сбросьте год к эталонной базе.');
      return;
    }
    try {
      await updateMutation.mutateAsync({ year, days });
      setLastSync(null);
      notifySuccess('Календарь сохранён', `${year} год · дней: ${days.length}`);
      exitEditMode();
    } catch (error) {
      const message = calendarErrorMessage(error);
      setOperationError(message);
      notifyError('Не удалось сохранить календарь', message);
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
          source: 'manual',
          isOverride: true,
        });
      }
      return next;
    });
    setDirty(true);
    setSelected(new Set());
    setBulkNote('');
  };

  const openDayEditor = (date: string, trigger?: HTMLElement | null): void => {
    if (!canUpdate) return;
    lastTriggerRef.current = trigger ?? null;
    setOpenDay(date);
  };

  const applyDayEdit = async (nextDay: ProductionCalendarDay): Promise<void> => {
    if (!canUpdate) return;
    setOperationError(null);
    const baseDraft: Record<string, ProductionCalendarDay> = {};
    if (Object.keys(draft).length > 0) {
      for (const [date, day] of Object.entries(draft)) baseDraft[date] = normalizeDraftDay({ ...day });
    } else {
      for (const day of sourceDays) baseDraft[day.date] = normalizeDraftDay({ ...day });
    }
    const nextDraft = { ...baseDraft, [nextDay.date]: normalizeDraftDay(nextDay) };
    const days = buildDaysPayload(nextDraft);
    if (days.length === 0) {
      setOperationError('Календарь пуст — сначала заполните дни или сбросьте год к эталонной базе.');
      return;
    }
    try {
      const result = await updateMutation.mutateAsync({ year, days });
      if (result && result.days.length > 0) {
        const map: Record<string, ProductionCalendarDay> = {};
        for (const day of result.days) map[day.date] = normalizeDraftDay({ ...day });
        map[nextDay.date] = normalizeDraftDay(nextDay);
        setDraft(map);
      } else {
        setDraft(nextDraft);
      }
      setDirty(false);
      setOpenDay(null);
      notifySuccess(
        'День календаря сохранён',
        `${formatDateRu(nextDay.date)} · ${CALENDAR_DAY_TYPE_LABEL[nextDay.dayType]}, ${formatHours(nextDay.hours)}`,
      );
    } catch (error) {
      const message = calendarErrorMessage(error);
      setOperationError(message);
      notifyError('Не удалось сохранить день', message);
    }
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
      setLastSync(null);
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

  const performSync = async (
    preview: PayrollCalendarPreview,
    force: boolean,
    overwriteOverrides: boolean,
  ): Promise<void> => {
    setSyncError(null);
    try {
      const result = await syncSourceMutation.mutateAsync({ year, force, overwriteOverrides });
      setLastSync(result);
      setSyncModal(null);
      if (editMode) exitEditMode();
      const sourceLabel = calendarSourceLabel(result.source ?? preview.source, result.forecast ?? preview.forecast);
      const skipped = result.skippedOverrides > 0 ? ` · сохранено ручных правок: ${result.skippedOverrides}` : '';
      notifySuccess(
        'Производственный календарь загружен',
        `Источник: ${sourceLabel} · обновлено дней: ${result.updated}${skipped}`,
      );
    } catch (error) {
      const message = calendarErrorMessage(error);
      setSyncModal(null);
      setSyncError(message);
      notifyError('Не удалось загрузить производственный календарь', message);
    }
  };

  const startSourceSync = async (force: boolean): Promise<void> => {
    if (!canSync || previewSourceMutation.isPending || syncSourceMutation.isPending) return;
    setSyncError(null);
    setSyncModal(null);
    setLastSyncAttempt({ force });
    try {
      const preview = await previewSourceMutation.mutateAsync({ year, force });
      if (preview.forecast) {
        setSyncModal({ kind: 'forecast', preview, force });
        return;
      }
      if (preview.conflictsCount > 0) {
        setSyncModal({ kind: 'conflicts', preview, force });
        return;
      }
      await performSync(preview, force, false);
    } catch (error) {
      const message = calendarErrorMessage(error);
      setSyncError(message);
      notifyError('Не удалось загрузить производственный календарь', message);
    }
  };

  const confirmForecastSync = (): void => {
    if (!syncModal || syncModal.kind !== 'forecast') return;
    const current = syncModal;
    setSyncModal(null);
    if (current.preview.conflictsCount > 0) {
      setSyncModal({ kind: 'conflicts', preview: current.preview, force: current.force });
      return;
    }
    void performSync(current.preview, current.force, false);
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

  const syncBusy = previewSourceMutation.isPending || syncSourceMutation.isPending;

  const forecastModal = syncModal?.kind === 'forecast' ? (
    <ConfirmDialog
      open
      title="Загрузить прогнозный календарь?"
      message={
        <div className={styles.formStack}>
          <PayrollNotice tone="warning">
            {syncModal.preview.warnings[0]
              ?? `Официальный календарь на ${year} год ещё не опубликован — будет сформирован прогноз по ТК РФ без переносов выходных.`}
          </PayrollNotice>
          <span className={styles.hint}>
            Источник: {calendarSourceLabel(syncModal.preview.source, true)}. Вы сможете отредактировать дни вручную после загрузки.
          </span>
        </div>
      }
      confirmLabel="Продолжить"
      cancelLabel="Отмена"
      loading={syncSourceMutation.isPending}
      onClose={() => setSyncModal(null)}
      onConfirm={confirmForecastSync}
    />
  ) : null;

  const conflictModal = syncModal?.kind === 'conflicts' ? (
    <Dialog
      open
      onClose={() => setSyncModal(null)}
      qa="payroll-calendar-conflict-dialog"
      size="m"
      maxWidth="m"
      aria-labelledby="payroll-calendar-conflict-title"
    >
      <Dialog.Header id="payroll-calendar-conflict-title" caption="Обнаружены ручные правки" />
      <Dialog.Body>
        <div className={styles.formStack}>
          <p className={styles.hint} style={{ margin: 0 }}>
            В календаре есть ручные правки, которые отличаются от данных источника{' '}
            {calendarSourceLabel(syncModal.preview.source, syncModal.preview.forecast)}:{' '}
            {syncModal.preview.conflictsCount} дн.
            {syncModal.preview.conflictingDates.length > 0
              ? ` (${syncModal.preview.conflictingDates.slice(0, 8).map((date) => formatDateRu(date)).join(', ')}${syncModal.preview.conflictingDates.length > 8 ? '…' : ''})`
              : ''}
            . Выберите, что сделать с ручными правками.
          </p>
          <div className={styles.cardActions}>
            <Button
              view="action"
              onClick={() => void performSync(syncModal.preview, syncModal.force, false)}
              loading={syncSourceMutation.isPending}
              qa="payroll-calendar-conflict-keep"
            >
              Сохранить ручные правки
            </Button>
            <Button
              view="outlined-danger"
              onClick={() => void performSync(syncModal.preview, syncModal.force, true)}
              loading={syncSourceMutation.isPending}
              qa="payroll-calendar-conflict-overwrite"
            >
              Перезаписать все
            </Button>
            <Button view="flat" onClick={() => setSyncModal(null)} qa="payroll-calendar-conflict-cancel">
              Отмена
            </Button>
          </div>
        </div>
      </Dialog.Body>
    </Dialog>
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
            {day.isOverride ? (
              <span
                className={styles.dayOverrideMark}
                title="Ручная правка"
                aria-label="Ручная правка"
                data-qa={`payroll-calendar-override-${day.date}`}
              >
                •
              </span>
            ) : null}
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
    if (day.isOverride) classes.push(styles.dayOverride);
    if (updateMutation.isPending || resetMutation.isPending) classes.push(styles.dayBusy);
    return classes.join(' ');
  };

  const renderMonthGrid = (): ReactNode => {
    if (monthDays.length === 0) {
      return (
        <PayrollEmptyState
          title="Календарь на этот месяц не заполнен"
          description="Загрузите производственный календарь из открытых источников, заполните год по эталонной базе или отредактируйте календарь."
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
                <div
                  key={date}
                  className={dayWrapperClass(day)}
                  data-qa={`payroll-calendar-day-${date}`}
                  data-override={day.isOverride ? 'true' : undefined}
                >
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
                      <Button
                        view="flat"
                        size="s"
                        className={styles.dayEditButton}
                        aria-label={`Изменить день ${formatDateRu(date)}`}
                        onClick={(event) => openDayEditor(date, event.currentTarget)}
                        qa={`payroll-calendar-edit-day-${date}`}
                      >
                        <Pencil width={14} height={14} aria-hidden />
                      </Button>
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
            <div
              key={day.date}
              className={dayWrapperClass(day)}
              data-qa={`payroll-calendar-mobile-day-${day.date}`}
              data-override={day.isOverride ? 'true' : undefined}
            >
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
                {day.isOverride ? (
                  <PayrollBadge tone="info" icon={<Pencil width={12} height={12} aria-hidden />}>
                    Ручная правка
                  </PayrollBadge>
                ) : null}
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
                  <Button
                    size="s"
                    view="outlined"
                    aria-label={`Изменить день ${formatDateRu(day.date)} (мобильный список)`}
                    onClick={(event) => openDayEditor(day.date, event.currentTarget)}
                    qa={`payroll-calendar-mobile-edit-day-${day.date}`}
                  >
                    <Pencil width={14} height={14} aria-hidden /> Изменить
                  </Button>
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
          (day) => day.dayType !== 'working' || meaningfulNote(day) !== null || day.isOverride,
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
                      title={`${CALENDAR_DAY_TYPE_LABEL[day.dayType]}${meaningfulNote(day) ? ` · ${meaningfulNote(day)}` : ''}${day.isOverride ? ' · ручная правка' : ''}`}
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

  const syncPermissionReason = 'Недостаточно прав: загрузка производственного календаря доступна администратору и менеджеру';
  const editPermissionReason = 'Недостаточно прав: редактирование календаря доступно администратору и менеджеру';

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
          <>
            <PayrollDisabledHint disabled={!canSync} reason={syncPermissionReason}>
              <Button
                view={sourceDays.length === 0 ? 'action' : 'outlined'}
                loading={syncBusy}
                disabled={!canSync || syncBusy || query.isLoading}
                onClick={() => void startSourceSync(false)}
                qa="payroll-calendar-sync"
              >
                <Button.Icon>
                  {sourceDays.length === 0 ? (
                    <CloudArrowUpIn width={16} height={16} aria-hidden />
                  ) : (
                    <ArrowRotateRight width={16} height={16} aria-hidden />
                  )}
                </Button.Icon>
                {sourceDays.length === 0 ? 'Загрузить производственный календарь' : 'Обновить из открытых источников'}
              </Button>
            </PayrollDisabledHint>
            {sourceDays.length > 0 ? (
              <PayrollDisabledHint disabled={!canSync} reason={syncPermissionReason}>
                <Button
                  view="outlined"
                  loading={syncBusy}
                  disabled={!canSync || syncBusy || query.isLoading}
                  onClick={() => void startSourceSync(true)}
                  qa="payroll-calendar-sync-force"
                >
                  Обновить принудительно
                </Button>
              </PayrollDisabledHint>
            ) : null}
            <PayrollDisabledHint disabled={!canUpdate} reason={editPermissionReason}>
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
          </>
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

      <div className={styles.calendarSourceBar} data-qa="payroll-calendar-source-info">
        <span className={styles.sourceMeta}>
          <span className={styles.muted}>Источник:</span>{' '}
          <span className={styles.strong} data-qa="payroll-calendar-source">
            {calendarSourceLabel(sourceName, isForecast)}
          </span>
        </span>
        {fetchedAt ? (
          <span className={styles.muted} data-qa="payroll-calendar-fetched-at">
            получено {formatCalendarDateTime(fetchedAt)}
          </span>
        ) : null}
        {isForecast ? (
          <PayrollBadge tone="warning" icon={<TriangleExclamation width={12} height={12} aria-hidden />}>
            Прогноз
          </PayrollBadge>
        ) : null}
        {overridesCount > 0 ? (
          <PayrollBadge tone="info" icon={<Pencil width={12} height={12} aria-hidden />}>
            Ручных правок: {overridesCount}
          </PayrollBadge>
        ) : null}
      </div>

      {syncError ? (
        <PayrollNotice tone="danger" role="alert" qa="payroll-calendar-sync-error">
          <div className={styles.stack} style={{ gap: 8 }}>
            <span>{syncError}</span>
            {lastSyncAttempt ? (
              <div>
                <Button
                  size="s"
                  view="outlined"
                  onClick={() => void startSourceSync(lastSyncAttempt.force)}
                  disabled={syncBusy}
                  qa="payroll-calendar-sync-retry"
                >
                  Повторить
                </Button>
              </div>
            ) : null}
          </div>
        </PayrollNotice>
      ) : null}

      {query.isLoading ? (
        <TableSkeleton rows={6} columns={7} label="Загрузка производственного календаря" />
      ) : query.isError ? (
        <ErrorState
          message="Не удалось загрузить производственный календарь. Проверьте соединение и повторите попытку."
          onRetry={() => void query.refetch()}
        />
      ) : (
        <>
          {displayDays.length > 0 ? (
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
      {forecastModal}
      {conflictModal}

      {openDayData ? (
        <CalendarDayEditor
          key={openDayData.date}
          day={openDayData}
          saving={updateMutation.isPending}
          onApply={applyDayEdit}
          onClose={() => setOpenDay(null)}
        />
      ) : null}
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
