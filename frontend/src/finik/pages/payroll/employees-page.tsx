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

import { useEffect, useMemo, useState } from 'react';
import { Button, DropdownMenu, Select, Table, TextInput } from '@gravity-ui/uikit';
import type { DropdownMenuItem, TableColumnConfig } from '@gravity-ui/uikit';
import { EllipsisVertical, Pencil, PersonXmark, Persons, Plus, TrashBin } from '@gravity-ui/icons';
import {
  useAllEmployeesQuery,
  useDeleteEmployeeMutation,
  useEmployeesQuery,
  useTerminateEmployeeMutation,
} from '../../features/payroll/api/payroll-api';
import { EmployeeFormModal } from '../../features/payroll/ui/employee-form-modal';
import { useAuthStore } from '../../features/auth/model/auth-store';
import { ConfirmDialog } from '../../shared/ui/confirm-dialog';
import { formatDateRu } from '../../shared/lib/date';
import { formatKopecks } from '../../shared/lib/money';
import { nextSortOrder, useHashFilters, type SortOrder } from '../../shared/lib/use-hash-filters';
import { notifyError, notifySuccess } from '../../shared/lib/toasts';
import {
  ContentCard,
  DataPagination,
  EmptyState,
  ErrorState,
  PageHeader,
} from '../../shared/ui';
import {
  DataCard,
  DataCardList,
  DataCardRow,
  NumberCell,
  ResponsiveFilters,
  SortableHeader,
  StatusLabel,
  TableSkeleton,
  TwoLineCell,
} from '../../shared/ui/data-table';
import tableStyles from '../../shared/ui/data-table.module.css';
import { EMPLOYEE_STATUS_LABEL, type Employee, type EmployeeStatus } from '../../entities/employee';
import styles from './employees-page.module.css';

type EmployeeStatusFilter = 'all' | EmployeeStatus;

interface EmployeesFilters {
  q: string;
  status: EmployeeStatusFilter;
  sort: string;
  order: SortOrder;
  page: number;
  perPage: number;
}

const DEFAULT_FILTERS: EmployeesFilters = {
  q: '',
  status: 'all',
  sort: 'fullName',
  order: 'asc',
  page: 1,
  perPage: 20,
};

const SORT_FIELDS = ['fullName', 'hireDate', 'salary', 'paymentDay', 'status', 'createdAt'];
const DEFAULT_ORDER: Record<string, SortOrder> = {
  fullName: 'asc',
  hireDate: 'desc',
  salary: 'desc',
  paymentDay: 'asc',
  status: 'asc',
  createdAt: 'desc',
};

const STATUS_THEMES: Record<EmployeeStatus, 'success' | 'info' | 'unknown'> = {
  active: 'success',
  on_leave: 'info',
  terminated: 'unknown',
};

const STATUS_OPTIONS = [
  { value: 'all', content: 'Все сотрудники' },
  { value: 'active', content: 'Работает' },
  { value: 'on_leave', content: 'В отпуске' },
  { value: 'terminated', content: 'Уволен' },
];

function parseFilters(params: URLSearchParams): EmployeesFilters {
  const status = params.get('status');
  const sortRaw = params.get('sort') ?? DEFAULT_FILTERS.sort;
  const pageRaw = Number(params.get('page'));
  const perPageRaw = Number(params.get('perPage'));

  return {
    q: (params.get('q') ?? '').slice(0, 255),
    status:
      status === 'active' || status === 'on_leave' || status === 'terminated'
        ? status
        : 'all',
    sort: SORT_FIELDS.includes(sortRaw) ? sortRaw : DEFAULT_FILTERS.sort,
    order: params.get('order') === 'desc' ? 'desc' : 'asc',
    page: Number.isFinite(pageRaw) && pageRaw > 0 ? Math.floor(pageRaw) : 1,
    perPage: [20, 50, 100, 200].includes(perPageRaw) ? perPageRaw : DEFAULT_FILTERS.perPage,
  };
}

/** Employees reference book (GET /employees). */
export function EmployeesPage() {
  const isAdmin = useAuthStore((state) => state.roles.includes('admin'));
  const [filters, update] = useHashFilters(DEFAULT_FILTERS, parseFilters);
  const [searchDraft, setSearchDraft] = useState<string | null>(null);
  const searchInput = searchDraft ?? filters.q;
  const [suggestionsOpen, setSuggestionsOpen] = useState(false);
  const [createOpen, setCreateOpen] = useState(false);
  const [editing, setEditing] = useState<Employee | null>(null);
  const [terminating, setTerminating] = useState<Employee | null>(null);
  const [deleting, setDeleting] = useState<Employee | null>(null);

  const deleteMutation = useDeleteEmployeeMutation();
  const terminateMutation = useTerminateEmployeeMutation();
  const employeesQuery = useEmployeesQuery(
    {
      search: filters.q || undefined,
      status: filters.status === 'all' ? null : filters.status,
      sort: filters.sort,
      order: filters.order,
    },
    filters.page,
    filters.perPage,
  );
  const suggestionsQuery = useAllEmployeesQuery();

  useEffect(() => {
    const timer = window.setTimeout(() => {
      const value = searchInput.trim();
      if (value !== filters.q) update({ q: value, page: 1 });
    }, 300);
    return () => window.clearTimeout(timer);
  }, [searchInput, filters.q, update]);

  const suggestions = useMemo(() => {
    const query = searchInput.trim().toLocaleLowerCase('ru');
    if (query.length < 2) return [];
    return (suggestionsQuery.data ?? [])
      .filter(
        (employee) =>
          employee.fullName.toLocaleLowerCase('ru').includes(query) ||
          employee.position.toLocaleLowerCase('ru').includes(query),
      )
      .slice(0, 6);
  }, [searchInput, suggestionsQuery.data]);

  const changeSort = (field: string) => {
    const next = nextSortOrder(filters.sort, filters.order, field, DEFAULT_ORDER[field] ?? 'asc');
    update({ ...next, page: 1 });
  };

  const resetFilters = () => update(DEFAULT_FILTERS);
  const activeFilterCount = (filters.q !== '' ? 1 : 0) + (filters.status !== 'all' ? 1 : 0);
  const isFiltered = activeFilterCount > 0;

  const runTerminate = (employee: Employee): void => {
    terminateMutation
      .mutateAsync({ id: employee.id })
      .then(() => {
        notifySuccess('Сотрудник уволен', employee.fullName);
        setTerminating(null);
      })
      .catch((error: unknown) =>
        notifyError(
          'Не удалось уволить сотрудника',
          error instanceof Error ? error.message : 'Не удалось выполнить операцию. Повторите попытку.',
        ),
      );
  };

  const runDelete = (employee: Employee): void => {
    deleteMutation
      .mutateAsync(employee.id)
      .then(() => {
        notifySuccess('Сотрудник удалён', employee.fullName);
        setDeleting(null);
      })
      .catch((error: unknown) =>
        notifyError(
          'Не удалось удалить сотрудника',
          error instanceof Error ? error.message : 'Не удалось выполнить операцию. Повторите попытку.',
        ),
      );
  };

  const rowActions = (employee: Employee): DropdownMenuItem[] => {
    const items: DropdownMenuItem[] = [];
    if (employee.status !== 'terminated') {
      items.push(
        {
          action: () => setEditing(employee),
          text: 'Изменить',
          iconStart: <Pencil width={16} height={16} />,
        },
        {
          action: () => setTerminating(employee),
          text: 'Уволить',
          theme: 'danger',
          iconStart: <PersonXmark width={16} height={16} />,
        },
      );
    }
    items.push({
      action: () => setDeleting(employee),
      text: 'Удалить',
      theme: 'danger',
      iconStart: <TrashBin width={16} height={16} />,
    });
    return items;
  };

  const actionsSwitcher = (employee: Employee) => (
    <DropdownMenu
      items={rowActions(employee)}
      size="s"
      switcher={
        <Button view="flat" size="s" aria-label={`Действия с сотрудником «${employee.fullName}»`}>
          <Button.Icon>
            <EllipsisVertical width={16} height={16} aria-hidden />
          </Button.Icon>
        </Button>
      }
    />
  );

  const columns: TableColumnConfig<Employee>[] = [
    {
      id: 'fullName',
      name: () => (
        <SortableHeader
          label="Сотрудник"
          field="fullName"
          sort={filters.sort}
          order={filters.order}
          onSort={changeSort}
        />
      ),
      width: '30%',
      template: (employee) => (
        <TwoLineCell primary={employee.fullName} secondary={employee.position} />
      ),
    },
    ...(isAdmin
      ? [
          {
            id: 'user',
            name: 'Пользователь',
            width: '14%',
            template: (employee: Employee) =>
              employee.userName ? (
                <span title={employee.userEmail ?? undefined}>{employee.userName}</span>
              ) : (
                <span className={styles.muted}>—</span>
              ),
          } satisfies TableColumnConfig<Employee>,
        ]
      : []),
    {
      id: 'hireDate',
      name: () => (
        <SortableHeader
          label="Приём"
          field="hireDate"
          sort={filters.sort}
          order={filters.order}
          onSort={changeSort}
        />
      ),
      width: '12%',
      template: (employee) => formatDateRu(employee.hireDate),
    },
    {
      id: 'terminationDate',
      name: 'Увольнение',
      width: '12%',
      template: (employee) =>
        employee.terminationDate ? (
          formatDateRu(employee.terminationDate)
        ) : (
          <span className={styles.muted}>—</span>
        ),
    },
    {
      id: 'salary',
      name: () => (
        <SortableHeader
          label="Оклад"
          field="salary"
          sort={filters.sort}
          order={filters.order}
          onSort={changeSort}
          align="end"
        />
      ),
      align: 'end',
      width: '14%',
      template: (employee) => (
        <NumberCell value={formatKopecks(employee.salary, employee.currency)} />
      ),
    },
    {
      id: 'paymentDay',
      name: () => (
        <SortableHeader
          label="День выплаты"
          field="paymentDay"
          sort={filters.sort}
          order={filters.order}
          onSort={changeSort}
          align="end"
        />
      ),
      align: 'end',
      width: '10%',
      template: (employee) => <NumberCell value={String(employee.paymentDay)} />,
    },
    {
      id: 'status',
      name: () => (
        <SortableHeader
          label="Статус"
          field="status"
          sort={filters.sort}
          order={filters.order}
          onSort={changeSort}
        />
      ),
      width: '10%',
      template: (employee) => (
        <StatusLabel theme={STATUS_THEMES[employee.status]}>
          {EMPLOYEE_STATUS_LABEL[employee.status]}
        </StatusLabel>
      ),
    },
    {
      id: 'actions',
      name: '',
      template: actionsSwitcher,
      width: 60,
      align: 'end',
      sticky: 'end',
    },
  ];

  let content: React.ReactNode;
  if (employeesQuery.isLoading) {
    content = <TableSkeleton rows={8} columns={isAdmin ? 8 : 7} label="Загрузка сотрудников" />;
  } else if (employeesQuery.isError) {
    content = (
      <ErrorState
        message="Не удалось загрузить сотрудников. Проверьте соединение и повторите попытку."
        onRetry={() => void employeesQuery.refetch()}
      />
    );
  } else if (!employeesQuery.data || employeesQuery.data.items.length === 0) {
    content = (
      <EmptyState
        title={isFiltered ? 'Ничего не найдено' : 'Сотрудников пока нет'}
        description={
          isFiltered
            ? 'Измените поисковый запрос или сбросьте фильтры'
            : 'Добавьте первого сотрудника, чтобы рассчитывать ФОТ и выплаты'
        }
        icon={
          isFiltered ? undefined : <Persons width={40} height={40} aria-hidden />
        }
        action={
          isFiltered ? (
            <Button view="outlined" onClick={resetFilters}>
              Сбросить фильтры
            </Button>
          ) : (
            <Button view="action" onClick={() => setCreateOpen(true)}>
              <Button.Icon>
                <Plus />
              </Button.Icon>
              Новый сотрудник
            </Button>
          )
        }
      />
    );
  } else {
    content = (
      <>
        <div className={tableStyles.tableOnly}>
          <Table
            columns={columns}
            data={employeesQuery.data.items}
            getRowId={(employee) => String(employee.id)}
            width="max"
            className={tableStyles.table}
            qa="employees-table"
            aria-label="Сотрудники"
          />
        </div>
        <DataCardList label="Сотрудники" busy={employeesQuery.isFetching}>
          {employeesQuery.data.items.map((employee) => (
            <DataCard
              key={employee.id}
              title={employee.fullName}
              subtitle={employee.position}
              badge={
                <StatusLabel theme={STATUS_THEMES[employee.status]}>
                  {EMPLOYEE_STATUS_LABEL[employee.status]}
                </StatusLabel>
              }
              actions={actionsSwitcher(employee)}
            >
              <DataCardRow label="Приём">{formatDateRu(employee.hireDate)}</DataCardRow>
              {isAdmin ? (
                <DataCardRow label="Пользователь">{employee.userName ?? '—'}</DataCardRow>
              ) : null}
              {employee.terminationDate ? (
                <DataCardRow label="Увольнение">
                  {formatDateRu(employee.terminationDate)}
                </DataCardRow>
              ) : null}
              <DataCardRow label="Оклад">
                <NumberCell value={formatKopecks(employee.salary, employee.currency)} />
              </DataCardRow>
              <DataCardRow label="День выплаты">
                <NumberCell value={String(employee.paymentDay)} />
              </DataCardRow>
            </DataCard>
          ))}
        </DataCardList>
        <DataPagination
          page={employeesQuery.data}
          onPageChange={(page, perPage) => update({ page, perPage })}
        />
      </>
    );
  }

  return (
    <div className={styles.page}>
      <PageHeader
        title="Сотрудники"
        subtitle="Справочник сотрудников и условия оплаты труда"
        actions={
          <Button view="action" onClick={() => setCreateOpen(true)} qa="employee-create-button">
            <Button.Icon>
              <Plus />
            </Button.Icon>
            Новый сотрудник
          </Button>
        }
      />

      <ResponsiveFilters activeCount={activeFilterCount} onReset={resetFilters}>
        <div
          className={styles.searchWrap}
          role="combobox"
          aria-expanded={suggestionsOpen && suggestions.length > 0}
          aria-haspopup="listbox"
          aria-controls="employee-search-suggestions"
          aria-owns="employee-search-suggestions"
        >
          <TextInput
            label="Поиск"
            placeholder="ФИО или должность"
            value={searchInput}
            onUpdate={setSearchDraft}
            onFocus={() => {
              setSearchDraft(filters.q);
              setSuggestionsOpen(true);
            }}
            onBlur={() =>
              window.setTimeout(() => {
                setSuggestionsOpen(false);
              }, 120)
            }
            onKeyDown={(event) => {
              if (event.key === 'Escape') {
                setSuggestionsOpen(false);
                return;
              }
              if (event.key === 'ArrowDown' && suggestions.length > 0) {
                event.preventDefault();
                document
                  .querySelector<HTMLButtonElement>('#employee-search-suggestions button')
                  ?.focus();
              }
            }}
            hasClear
            qa="employee-search"
            controlProps={{
              'aria-autocomplete': 'list',
              'aria-controls': 'employee-search-suggestions',
            }}
          />
          {suggestionsOpen && suggestions.length > 0 ? (
            <ul
              id="employee-search-suggestions"
              role="listbox"
              className={styles.suggestions}
              aria-label="Подсказки сотрудников"
            >
              {suggestions.map((employee) => (
                <li key={employee.id} role="option" aria-selected={false}>
                  <button
                    type="button"
                    className={styles.suggestion}
                    onMouseDown={(event) => event.preventDefault()}
                    onClick={() => {
                      setSearchDraft(employee.fullName);
                      update({ q: employee.fullName, page: 1 });
                      setSuggestionsOpen(false);
                    }}
                  >
                    <span className={styles.suggestionName}>{employee.fullName}</span>
                    <span className={styles.suggestionPosition}>{employee.position}</span>
                  </button>
                </li>
              ))}
            </ul>
          ) : null}
        </div>
        <Select
          label="Статус"
          value={[filters.status]}
          options={STATUS_OPTIONS}
          onUpdate={(value) =>
            update({ status: (value[0] ?? 'all') as EmployeeStatusFilter, page: 1 })
          }
          width={220}
          qa="employee-status-filter"
        />
      </ResponsiveFilters>

      <ContentCard className={styles.tableCard} ariaLabel="Список сотрудников">
        {content}
      </ContentCard>

      <EmployeeFormModal open={createOpen} onClose={() => setCreateOpen(false)} />
      <EmployeeFormModal
        open={editing !== null}
        employee={editing}
        onClose={() => setEditing(null)}
      />

      <ConfirmDialog
        open={terminating !== null}
        title="Уволить сотрудника?"
        message={
          <>
            Сотрудник <b>{terminating?.fullName}</b> будет уволен на текущую дату. Действие
            необратимо: начисления за закрытые периоды останутся в истории.
          </>
        }
        confirmLabel="Уволить"
        danger
        loading={terminateMutation.isPending}
        onConfirm={() => terminating && void runTerminate(terminating)}
        onClose={() => setTerminating(null)}
      />

      <ConfirmDialog
        open={deleting !== null}
        title="Удалить сотрудника?"
        message={
          <>
            Карточка <b>{deleting?.fullName}</b> будет удалена. Если есть начисления, удаление
            будет отклонено.
          </>
        }
        confirmLabel="Удалить"
        danger
        loading={deleteMutation.isPending}
        onConfirm={() => deleting && void runDelete(deleting)}
        onClose={() => setDeleting(null)}
      />
    </div>
  );
}
