'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useMemo, useState, type ReactNode } from 'react';
import { Button, Label, Select, Table, Text } from '@gravity-ui/uikit';
import type { TableColumnConfig } from '@gravity-ui/uikit';
import { ArrowLeft, ArrowRight } from '@gravity-ui/icons';
import {
  ContentCard,
  EmptyState,
  ErrorState,
  FilterBar,
  PageHeader,
  SectionLoader,
} from '../../shared/ui';
import { formatDateRu } from '../../shared/lib/date';
import { errorToMessage } from '../../shared/lib/form';
import {
  EMPLOYEE_CALENDAR_EVENT_LABEL,
  EMPLOYEE_CALENDAR_EVENT_TYPES,
  employeeCalendarMetaSummary,
  type EmployeeCalendarEvent,
  type EmployeeCalendarEventType,
} from '../../entities/employee-calendar';
import { useEmployeeCalendarQuery } from '../../features/employee/api/employee-calendar-api';
import {
  calendarPeriodRange,
  calendarPeriodTitle,
  calendarToday,
  shiftCalendarAnchor,
  type EmployeeCalendarView,
} from '../../features/employee-calendar/model/employee-calendar';
import styles from './employee-calendar-page.module.css';

const TYPE_THEMES: Record<
  EmployeeCalendarEventType,
  'normal' | 'info' | 'success' | 'warning' | 'danger'
> = {
  birthday: 'success',
  work_anniversary: 'info',
  probation_end: 'warning',
  contract_end: 'warning',
  document_expiring: 'danger',
  certification_expiring: 'danger',
  consent_expiring: 'danger',
  absence: 'normal',
};

const TYPE_OPTIONS = EMPLOYEE_CALENDAR_EVENT_TYPES.map((type) => ({
  value: type,
  content: EMPLOYEE_CALENDAR_EVENT_LABEL[type],
}));

/** Календарь кадровых событий (`#/employees/calendar`). */
export function EmployeeCalendarPage() {
  const [view, setView] = useState<EmployeeCalendarView>('month');
  const [anchor, setAnchor] = useState<string>(() => calendarToday());
  const [types, setTypes] = useState<EmployeeCalendarEventType[]>([
    ...EMPLOYEE_CALENDAR_EVENT_TYPES,
  ]);

  const range = useMemo(() => calendarPeriodRange(anchor, view), [anchor, view]);
  const query = useEmployeeCalendarQuery(range.from, range.to, types);
  const events = useMemo(() => query.data ?? [], [query.data]);

  const columns: TableColumnConfig<EmployeeCalendarEvent>[] = [
    {
      id: 'date',
      name: 'Дата',
      width: 120,
      template: (row) => <Text variant="body-2">{formatDateRu(row.date)}</Text>,
    },
    {
      id: 'type',
      name: 'Тип',
      width: 190,
      template: (row) => (
        <Label size="xs" theme={TYPE_THEMES[row.type]}>
          {EMPLOYEE_CALENDAR_EVENT_LABEL[row.type]}
        </Label>
      ),
    },
    {
      id: 'employee',
      name: 'Сотрудник',
      width: 220,
      template: (row) => <Text variant="body-2">{row.employeeName}</Text>,
    },
    {
      id: 'event',
      name: 'Событие',
      template: (row) => (
        <div className={styles.eventCell}>
          <Text variant="body-2">{row.title}</Text>
          {employeeCalendarMetaSummary(row) ? (
            <Text variant="caption-2" color="secondary">
              {employeeCalendarMetaSummary(row)}
            </Text>
          ) : null}
        </div>
      ),
    },
  ];

  const setTypeFilter = (values: string[]): void => {
    const selected = EMPLOYEE_CALENDAR_EVENT_TYPES.filter((type) => values.includes(type));
    setTypes(selected.length > 0 ? selected : [...EMPLOYEE_CALENDAR_EVENT_TYPES]);
  };

  let content: ReactNode;
  if (query.isLoading) {
    content = <SectionLoader label="Загрузка кадровых событий" />;
  } else if (query.isError) {
    content = (
      <ErrorState
        message={errorToMessage(query.error)}
        onRetry={() => void query.refetch()}
      />
    );
  } else if (events.length === 0) {
    content = (
      <EmptyState
        title="Событий не найдено"
        description="В выбранном периоде нет кадровых событий по отмеченным типам."
      />
    );
  } else {
    content = (
      <>
        <div className={styles.tableWrap}>
          <Table
            columns={columns}
            data={events}
            getRowId={(row) => `${row.date}|${row.type}|${row.employeeId}|${row.title}`}
            width="max"
            qa="employee-calendar-table"
            aria-label="Кадровые события"
          />
        </div>
        <div className={styles.mobileList} data-qa="employee-calendar-cards">
          {events.map((event) => (
            <div
              key={`${event.date}|${event.type}|${event.employeeId}|${event.title}`}
              className={styles.mobileCard}
            >
              <div className={styles.mobileCardHead}>
                <Text variant="subheader-2">{event.title}</Text>
                <Label size="xs" theme={TYPE_THEMES[event.type]}>
                  {EMPLOYEE_CALENDAR_EVENT_LABEL[event.type]}
                </Label>
              </div>
              <Text variant="caption-1" color="secondary">
                {formatDateRu(event.date)} · {event.employeeName}
              </Text>
              {employeeCalendarMetaSummary(event) ? (
                <Text variant="caption-2" color="secondary">
                  {employeeCalendarMetaSummary(event)}
                </Text>
              ) : null}
            </div>
          ))}
        </div>
      </>
    );
  }

  return (
    <div className={styles.page} data-qa="employee-calendar-page">
      <PageHeader
        title="Календарь кадров"
        subtitle="Дни рождения, годовщины, испытательный срок, договоры, документы и отсутствия"
      />

      <div className={styles.toolbar}>
        <div className={styles.periodNav}>
          <Button
            view="outlined"
            onClick={() => setAnchor((current) => shiftCalendarAnchor(current, view, -1))}
            aria-label="Предыдущий период"
            qa="employee-calendar-prev"
          >
            <ArrowLeft width={16} height={16} />
          </Button>
          <Button view="flat" onClick={() => setAnchor(calendarToday())} qa="employee-calendar-today">
            Сегодня
          </Button>
          <Button
            view="outlined"
            onClick={() => setAnchor((current) => shiftCalendarAnchor(current, view, 1))}
            aria-label="Следующий период"
            qa="employee-calendar-next"
          >
            <ArrowRight width={16} height={16} />
          </Button>
          <Text variant="subheader-2" className={styles.periodTitle} qa="employee-calendar-period">
            {calendarPeriodTitle(anchor, view)}
          </Text>
        </div>

        <div className={styles.viewSwitch} role="group" aria-label="Вид календаря">
          <Button
            view={view === 'month' ? 'action' : 'outlined'}
            size="m"
            onClick={() => setView('month')}
            qa="employee-calendar-mode-month"
          >
            Месяц
          </Button>
          <Button
            view={view === 'week' ? 'action' : 'outlined'}
            size="m"
            onClick={() => setView('week')}
            qa="employee-calendar-mode-week"
          >
            Неделя
          </Button>
        </div>
      </div>

      <FilterBar>
        <div className={styles.filterField}>
          <Select
            label="Типы событий"
            multiple
            width="max"
            value={types}
            options={TYPE_OPTIONS}
            onUpdate={setTypeFilter}
            qa="employee-calendar-types"
          />
        </div>
      </FilterBar>

      <ContentCard className={styles.card} ariaLabel="Кадровые события">
        {content}
      </ContentCard>
    </div>
  );
}
