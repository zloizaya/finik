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

import { useEffect, useState } from 'react';
import { Button, DropdownMenu, Label, Select, Table, Text, TextInput } from '@gravity-ui/uikit';
import type { DropdownMenuItem, TableColumnConfig } from '@gravity-ui/uikit';
import { Pencil, PersonXmark, Plus, TrashBin } from '@gravity-ui/icons';
import {
  useDeleteEmployeeMutation,
  useEmployeesQuery,
  useTerminateEmployeeMutation,
} from '../../features/payroll/api/payroll-api';
import { EmployeeFormModal } from '../../features/payroll/ui/employee-form-modal';
import { ConfirmDialog } from '../../shared/ui/confirm-dialog';
import { formatDateRu } from '../../shared/lib/date';
import { formatKopecks } from '../../shared/lib/money';
import { notifyError, notifySuccess } from '../../shared/lib/toasts';
import {
  ContentCard,
  DataPagination,
  EmptyState,
  ErrorState,
  FilterBar,
  PageHeader,
  SectionLoader,
} from '../../shared/ui';
import { usePageState } from '../../shared/lib/use-pagination';
import { EMPLOYEE_STATUS_LABEL, type Employee } from '../../entities/employee';
import styles from './employees-page.module.css';

const STATUS_THEMES: Record<Employee['status'], 'success' | 'warning' | 'unknown'> = {
  active: 'success',
  on_leave: 'warning',
  terminated: 'unknown',
};

function useDebouncedValue<T>(value: T, delayMs: number): T {
  const [debounced, setDebounced] = useState(value);
  useEffect(() => {
    const timer = window.setTimeout(() => setDebounced(value), delayMs);
    return () => window.clearTimeout(timer);
  }, [value, delayMs]);
  return debounced;
}

/** Employees reference book (GET /employees). */
export function EmployeesPage() {
  const [inputValue, setInputValue] = useState('');
  const search = useDebouncedValue(inputValue.trim(), 300);
  const [statusFilter, setStatusFilter] = useState<string>('all');
  const [createOpen, setCreateOpen] = useState(false);
  const [editing, setEditing] = useState<Employee | null>(null);
  const [terminating, setTerminating] = useState<Employee | null>(null);
  const [deleting, setDeleting] = useState<Employee | null>(null);
  const paging = usePageState(25);
  const deleteMutation = useDeleteEmployeeMutation();
  const terminateMutation = useTerminateEmployeeMutation();

  useEffect(() => {
    paging.reset();
  }, [search, statusFilter, paging.reset]);

  const employeesQuery = useEmployeesQuery(
    {
      search,
      status: statusFilter === 'all' ? null : (statusFilter as Employee['status']),
    },
    paging.page,
    paging.perPage,
  );

  const runTerminate = (employee: Employee): void => {
    terminateMutation
      .mutateAsync({ id: employee.id })
      .then(() => {
        notifySuccess('Сотрудник уволен', employee.fullName);
        setTerminating(null);
      })
      .catch((error: unknown) =>
        notifyError('Не удалось уволить сотрудника', error instanceof Error ? error.message : undefined),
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
        notifyError('Не удалось удалить сотрудника', error instanceof Error ? error.message : undefined),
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

  const columns: TableColumnConfig<Employee>[] = [
    {
      id: 'fullName',
      name: 'Сотрудник',
      template: (employee) => (
        <div>
          <span className={styles.name}>{employee.fullName}</span>
          <span className={styles.sub}>{employee.position}</span>
        </div>
      ),
    },
    { id: 'hireDate', name: 'Приём', template: (employee) => formatDateRu(employee.hireDate) },
    {
      id: 'terminationDate',
      name: 'Увольнение',
      template: (employee) =>
        employee.terminationDate ? formatDateRu(employee.terminationDate) : <Text color="secondary">—</Text>,
    },
    {
      id: 'salary',
      name: 'Оклад',
      align: 'end',
      template: (employee) => `${formatKopecks(employee.salary)} ${employee.currency}`,
    },
    {
      id: 'paymentDay',
      name: 'День выплаты',
      align: 'end',
      template: (employee) => String(employee.paymentDay),
    },
    {
      id: 'status',
      name: 'Статус',
      template: (employee) => (
        <Label size="s" theme={STATUS_THEMES[employee.status]}>
          {EMPLOYEE_STATUS_LABEL[employee.status]}
        </Label>
      ),
    },
    {
      id: 'actions',
      name: '',
      template: (employee) => (
        <DropdownMenu
          aria-label={`Действия с сотрудником «${employee.fullName}»`}
          items={rowActions(employee)}
        />
      ),
      width: 60,
    },
  ];

  let content: React.ReactNode;
  if (employeesQuery.isLoading) {
    content = <SectionLoader />;
  } else if (employeesQuery.isError) {
    content = <ErrorState message={employeesQuery.error.message} onRetry={() => void employeesQuery.refetch()} />;
  } else if (!employeesQuery.data || employeesQuery.data.items.length === 0) {
    content = (
      <EmptyState
        title={search ? 'Ничего не найдено' : 'Сотрудников пока нет'}
        description={search ? 'Измените поисковый запрос' : 'Добавьте первого сотрудника'}
      />
    );
  } else {
    content = (
      <>
        <Table
          columns={columns}
          data={employeesQuery.data.items}
          getRowId={(employee) => String(employee.id)}
          width="max"
          qa="employees-table"
        />
        <DataPagination page={employeesQuery.data} onPageChange={paging.onPageChange} />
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
            <Plus width={16} height={16} aria-hidden />
            Новый сотрудник
          </Button>
        }
      />

      <FilterBar>
        <TextInput
          label="Поиск"
          placeholder="ФИО или должность"
          value={inputValue}
          onUpdate={setInputValue}
          hasClear
          qa="employee-search"
        />
        <Select
          label="Статус"
          width="max"
          value={[statusFilter]}
          options={[
            { value: 'all', content: 'Все' },
            { value: 'active', content: 'Работает' },
            { value: 'on_leave', content: 'В отпуске' },
            { value: 'terminated', content: 'Уволен' },
          ]}
          onUpdate={(value) => setStatusFilter(value[0] ?? 'all')}
          qa="employee-status-filter"
        />
      </FilterBar>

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
