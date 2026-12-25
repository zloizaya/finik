'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useMemo, useState } from 'react';
import { Button, DropdownMenu, Select, TextInput } from '@gravity-ui/uikit';
import { Dialog } from '@/finik/shared/ui/app-dialog';
import type { DropdownMenuItem } from '@gravity-ui/uikit';
import { DatePicker } from '@gravity-ui/date-components';
import {
  ArrowDownToLine,
  Plus,
  TrashBin,
} from '@gravity-ui/icons';
import { ApiError } from '../../../shared/api/http-client';
import {
  UI_DATE_FORMAT,
  formatDateRu,
  fromApiDate,
  isRangeValid,
  toApiDate,
  today,
} from '../../../shared/lib/date';
import { errorToMessage } from '../../../shared/lib/form';
import { asKopecks, formatKopecks, parseRublesInput } from '../../../shared/lib/money';
import { PERMISSIONS, usePermission } from '../../../shared/lib/permissions';
import { notifyError, notifySuccess } from '../../../shared/lib/toasts';
import { nextSortOrder, type SortOrder } from '../../../shared/lib/use-hash-filters';
import {
  ConfirmDialog,
  DataPagination,
  ErrorState,
} from '../../../shared/ui';
import { DataCardRow, TableSkeleton } from '../../../shared/ui/data-table';
import { useAllEmployeesQuery } from '../api/payroll-api';
import {
  downloadEnforcementRegister,
  useCreateEnforcementDocumentMutation,
  useDeleteEnforcementDocumentMutation,
  useEnforcementDocumentsQuery,
  useEnforcementWithholdingsQuery,
  useTransferWithholdingMutation,
} from '../api/payroll-api';
import {
  ENFORCEMENT_KIND_LABEL,
  type EnforcementDocument,
  type EnforcementDocumentKind,
  type EnforcementWithholding,
  type EnforcementWithholdingStatus,
} from '../../../entities/payroll';
import { triggerBlobDownload } from '../../../shared/lib/download';
import {
  EmployeeSearchSelect,
  PayrollBadge,
  PayrollDisabledHint,
  PayrollEmptyState,
  PayrollField,
  PayrollNotice,
  PayrollTable,
  type PayrollColumn,
} from './payroll-ui';
import styles from './payroll-ui.module.css';

const DOC_STATUS_OPTIONS = [
  { value: 'all', content: 'Все статусы' },
  { value: 'active', content: 'Действует' },
  { value: 'suspended', content: 'Приостановлен' },
  { value: 'closed', content: 'Закрыт' },
  { value: 'cancelled', content: 'Отменён' },
];

const WITHHOLDING_STATUS_OPTIONS = [
  { value: 'all', content: 'Все статусы' },
  { value: 'withheld', content: 'Удержано' },
  { value: 'transferred', content: 'Перечислено' },
  { value: 'cancelled', content: 'Отменено' },
];

const SOURCE_LABEL: Record<string, string> = {
  payroll: 'Начисление',
  vacation: 'Отпускные',
  benefit: 'Пособие',
  severance: 'Расчёт при увольнении',
};

type PeriodPreset = 'month' | 'quarter' | 'year';

interface PeriodRange {
  from: string;
  to: string;
}

function formatApiDate(date: Date): string {
  return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`;
}

function periodRange(preset: PeriodPreset, base = new Date()): PeriodRange {
  const year = base.getFullYear();
  const month = base.getMonth();
  if (preset === 'month') {
    return {
      from: formatApiDate(new Date(year, month, 1)),
      to: formatApiDate(new Date(year, month + 1, 0)),
    };
  }
  if (preset === 'quarter') {
    const quarterStart = Math.floor(month / 3) * 3;
    return {
      from: formatApiDate(new Date(year, quarterStart, 1)),
      to: formatApiDate(new Date(year, quarterStart + 3, 0)),
    };
  }
  return {
    from: formatApiDate(new Date(year, 0, 1)),
    to: formatApiDate(new Date(year, 11, 31)),
  };
}

function errMessage(error: unknown): string {
  if (error instanceof ApiError) return error.message;
  return errorToMessage(error);
}

function parseOptInt(value: string): number | null {
  const trimmed = value.trim();
  if (trimmed === '') return null;
  if (!/^\d+$/.test(trimmed)) return null;
  const parsed = Number(trimmed);
  return Number.isSafeInteger(parsed) ? parsed : null;
}

function parseMoney(value: string): number | null {
  const trimmed = value.trim();
  if (trimmed === '') return null;
  return parseRublesInput(trimmed);
}

function percentToBps(value: string): number | null {
  const trimmed = value.trim().replace(',', '.');
  if (trimmed === '') return null;
  if (!/^\d+(?:\.\d{1,2})?$/.test(trimmed)) return null;
  const [whole, fraction = ''] = trimmed.split('.');
  return Number(whole) * 100 + Number((fraction + '00').slice(0, 2));
}

function percentLabel(bps: number): string {
  const value = bps / 100;
  return `${Number.isInteger(value) ? value : value.toFixed(2).replace('.', ',')} %`;
}

function statusTone(status: string): 'success' | 'info' | 'warning' | 'neutral' {
  if (status === 'active' || status === 'transferred' || status === 'paid') return 'success';
  if (status === 'suspended' || status === 'withheld') return 'info';
  if (status === 'closed') return 'neutral';
  return 'neutral';
}

function openPayrollTab(tab: string): void {
  if (typeof window === 'undefined') return;
  const current = window.location.hash || '#/payroll';
  const base = current.split('?')[0] || '#/payroll';
  const params = new URLSearchParams(current.split('?')[1] ?? '');
  params.set('tab', tab);
  window.history.replaceState(null, '', `${base}?${params.toString()}`);
  window.dispatchEvent(new HashChangeEvent('hashchange'));
}

function EnforcementDocumentCreateDialog({
  open,
  defaultEmployeeId,
  onClose,
}: {
  open: boolean;
  defaultEmployeeId?: number | null;
  onClose: () => void;
}) {
  const employeesQuery = useAllEmployeesQuery(open);
  const create = useCreateEnforcementDocumentMutation();
  const [emp, setEmp] = useState(defaultEmployeeId ? String(defaultEmployeeId) : '');
  const [kind, setKind] = useState<EnforcementDocumentKind>('alimony');
  const [recipient, setRecipient] = useState('');
  const [basis, setBasis] = useState('');
  const [percent, setPercent] = useState('25');
  const [fixed, setFixed] = useState('');
  const [periodStart, setPeriodStart] = useState(today());
  const [periodEnd, setPeriodEnd] = useState('');
  const [priority, setPriority] = useState('100');
  const [maxWithholding, setMaxWithholding] = useState('');
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [serverError, setServerError] = useState<string | null>(null);
  const [saving, setSaving] = useState(false);

  const validate = (): Record<string, string> => {
    const next: Record<string, string> = {};
    if (emp === '') next.employee = 'Выберите сотрудника';
    if (recipient.trim() === '') next.recipient = 'Укажите получателя удержания';
    if (basis.trim() === '') next.basis = 'Укажите документ-основание';
    const percentBps = percent.trim() === '' ? null : percentToBps(percent);
    const fixedKopecks = parseMoney(fixed);
    if (percent.trim() !== '' && percentBps === null) {
      next.percent = 'Введите процент от 1 до 100, например 25 или 25,5';
    } else if (percentBps !== null && (percentBps < 1 || percentBps > 10000)) {
      next.percent = 'Процент должен быть от 0,01 до 100';
    }
    if (fixed.trim() !== '' && fixedKopecks === null) {
      next.fixed = 'Введите сумму в рублях, например 5000 или 5000,50';
    } else if (fixedKopecks !== null && fixedKopecks < 1) {
      next.fixed = 'Сумма должна быть больше нуля';
    }
    if (percentBps === null && fixedKopecks === null) {
      next.percent = 'Укажите процент или фиксированную сумму';
    }
    if (percentBps !== null && fixedKopecks !== null) {
      next.fixed = 'Укажите только один вариант: процент или фиксированную сумму';
    }
    if (periodStart === '') next.periodStart = 'Укажите дату начала';
    if (periodEnd !== '' && !isRangeValid(periodStart, periodEnd)) {
      next.periodEnd = 'Дата окончания не может быть раньше начала';
    }
    if (priority.trim() !== '' && parseOptInt(priority) === null) {
      next.priority = 'Приоритет — целое положительное число';
    }
    if (maxWithholding.trim() !== '') {
      const maxBps = percentToBps(maxWithholding);
      if (maxBps === null || maxBps < 1 || maxBps > 10000) {
        next.maxWithholding = 'Максимальный процент — от 0,01 до 100';
      }
    }
    return next;
  };

  const save = async (): Promise<void> => {
    setServerError(null);
    const validation = validate();
    setErrors(validation);
    if (Object.keys(validation).length > 0) return;
    const percentBps = percent.trim() === '' ? null : percentToBps(percent);
    const fixedKopecks = parseMoney(fixed);
    const maxBps = maxWithholding.trim() === '' ? null : percentToBps(maxWithholding);
    setSaving(true);
    try {
      await create.mutateAsync({
        employeeId: Number(emp),
        kind,
        recipient: recipient.trim(),
        basisDocument: basis.trim(),
        percentBps: fixedKopecks !== null ? null : percentBps,
        fixedAmountKopecks: fixedKopecks,
        periodStart,
        periodEnd: periodEnd.trim() === '' ? null : periodEnd,
        maxWithholdingBps: maxBps,
        priority: parseOptInt(priority) ?? 100,
        status: 'active',
      });
      notifySuccess('Исполнительный документ создан');
      onClose();
    } catch (error) {
      setServerError(errMessage(error));
    } finally {
      setSaving(false);
    }
  };

  const employees = employeesQuery.data ?? [];

  return (
    <Dialog open={open} onClose={onClose} size="l" qa="enforcement-document-dialog">
      <Dialog.Header caption="Новый исполнительный документ" />
      <Dialog.Body>
        <div className={styles.formStack}>
          {serverError ? (
            <PayrollNotice tone="danger" role="alert">
              {serverError}
            </PayrollNotice>
          ) : null}
          <PayrollField label="Сотрудник" htmlFor="enforcement-employee" error={errors.employee} required>
            <EmployeeSearchSelect
              id="enforcement-employee"
              employees={employees}
              value={emp}
              onChange={(value) => {
                setEmp(value);
                setErrors((previous) => ({ ...previous, employee: '' }));
              }}
              qa="enforcement-doc-employee"
            />
          </PayrollField>
          <div className={styles.grid3}>
            <PayrollField label="Вид удержания" htmlFor="enforcement-kind" required>
              <Select
                id="enforcement-kind"
                width="max"
                value={[kind]}
                options={(Object.keys(ENFORCEMENT_KIND_LABEL) as EnforcementDocumentKind[]).map((value) => ({
                  value,
                  content: ENFORCEMENT_KIND_LABEL[value],
                }))}
                onUpdate={(value) => setKind((value[0] ?? 'alimony') as EnforcementDocumentKind)}
                qa="enforcement-doc-kind"
              />
            </PayrollField>
            <PayrollField label="Получатель" htmlFor="enforcement-recipient" error={errors.recipient} required>
              <TextInput
                id="enforcement-recipient"
                value={recipient}
                onUpdate={setRecipient}
                placeholder="Например, отдел судебных приставов"
                validationState={errors.recipient ? 'invalid' : undefined}
                qa="enforcement-doc-recipient"
              />
            </PayrollField>
            <PayrollField
              label="Документ-основание"
              htmlFor="enforcement-basis"
              error={errors.basis}
              hint="Номер и дата исполнительного листа или соглашения"
              required
            >
              <TextInput
                id="enforcement-basis"
                value={basis}
                onUpdate={setBasis}
                placeholder="Например, исполнительный лист № 123"
                validationState={errors.basis ? 'invalid' : undefined}
                qa="enforcement-doc-basis"
              />
            </PayrollField>
          </div>
          <div className={styles.grid3}>
            <PayrollField
              label="Процент удержания"
              htmlFor="enforcement-percent"
              error={errors.percent}
              hint="Например, 25 для четверти дохода"
            >
              <TextInput
                id="enforcement-percent"
                value={percent}
                onUpdate={setPercent}
                endContent={<span aria-hidden>%</span>}
                controlProps={{ inputMode: 'decimal', style: { textAlign: 'right' } }}
                validationState={errors.percent ? 'invalid' : undefined}
                qa="enforcement-doc-percent"
              />
            </PayrollField>
            <PayrollField
              label="Фиксированная сумма"
              htmlFor="enforcement-fixed"
              error={errors.fixed}
              hint="Укажите либо процент, либо фиксированную сумму"
            >
              <TextInput
                id="enforcement-fixed"
                value={fixed}
                onUpdate={setFixed}
                endContent={<span aria-hidden>₽</span>}
                placeholder="Например, 5 000,00"
                controlProps={{ inputMode: 'decimal', style: { textAlign: 'right' } }}
                validationState={errors.fixed ? 'invalid' : undefined}
                qa="enforcement-doc-fixed"
              />
            </PayrollField>
            <PayrollField
              label="Приоритет"
              htmlFor="enforcement-priority"
              error={errors.priority}
              hint="Меньше число — выше очередь удержания (по умолчанию 100)"
            >
              <TextInput
                id="enforcement-priority"
                value={priority}
                onUpdate={setPriority}
                controlProps={{ inputMode: 'numeric' }}
                validationState={errors.priority ? 'invalid' : undefined}
                qa="enforcement-doc-priority"
              />
            </PayrollField>
          </div>
          <div className={styles.grid3}>
            <PayrollField label="Период с" htmlFor="enforcement-period-start" error={errors.periodStart} required>
              <DatePicker
                format={UI_DATE_FORMAT}
                value={fromApiDate(periodStart)}
                onUpdate={(value) => {
                  if (value) setPeriodStart(toApiDate(value));
                }}
              />
            </PayrollField>
            <PayrollField
              label="Период по"
              htmlFor="enforcement-period-end"
              error={errors.periodEnd}
              hint="Оставьте пустым для бессрочного удержания"
            >
              <DatePicker
                format={UI_DATE_FORMAT}
                value={fromApiDate(periodEnd)}
                onUpdate={(value) => {
                  if (value) setPeriodEnd(toApiDate(value));
                }}
              />
            </PayrollField>
            <PayrollField
              label="Максимальный процент"
              htmlFor="enforcement-max"
              error={errors.maxWithholding}
              hint="Необязательно; ограничивает удержание по документу"
            >
              <TextInput
                id="enforcement-max"
                value={maxWithholding}
                onUpdate={setMaxWithholding}
                endContent={<span aria-hidden>%</span>}
                controlProps={{ inputMode: 'decimal', style: { textAlign: 'right' } }}
                validationState={errors.maxWithholding ? 'invalid' : undefined}
                qa="enforcement-doc-max"
              />
            </PayrollField>
          </div>
        </div>
      </Dialog.Body>
      <Dialog.Footer
        onClickButtonCancel={onClose}
        onClickButtonApply={() => void save()}
        textButtonCancel="Отмена"
        textButtonApply="Сохранить"
        loading={saving}
        propsButtonApply={{ view: 'action', qa: 'enforcement-doc-save' }}
      />
    </Dialog>
  );
}

function WithholdingInfoDialog({
  open,
  activeDocumentsCount,
  onClose,
  onGoToAccruals,
}: {
  open: boolean;
  activeDocumentsCount: number;
  onClose: () => void;
  onGoToAccruals: () => void;
}) {
  return (
    <Dialog open={open} onClose={onClose} size="m" qa="enforcement-withholding-dialog">
      <Dialog.Header caption="Создать удержание" />
      <Dialog.Body>
        <div className={styles.stack}>
          <PayrollNotice tone="info">
            Удержания формируются автоматически при расчёте начислений, отпускных, пособий и расчёта при
            увольнении по действующим исполнительным документам. Отдельная ручная запись в журнале не требуется.
          </PayrollNotice>
          <p className={styles.muted} style={{ margin: 0 }}>
            Активных исполнительных документов: {activeDocumentsCount}. Если документа ещё нет, сначала добавьте
            исполнительный лист, соглашение об алиментах или иной документ.
          </p>
        </div>
      </Dialog.Body>
      <Dialog.Footer
        onClickButtonCancel={onClose}
        onClickButtonApply={onGoToAccruals}
        textButtonCancel="Закрыть"
        textButtonApply="Перейти к начислениям"
        propsButtonApply={{ view: 'action', qa: 'enforcement-go-accruals' }}
      />
    </Dialog>
  );
}

/** Удержания по исполнительным документам: документы и журнал удержаний. */
export function EnforcementPanel({ employeeId }: { employeeId?: number }) {
  const defaultRange = useMemo(() => periodRange('year'), []);
  const [employee, setEmployee] = useState(employeeId ? String(employeeId) : 'all');
  const [docStatus, setDocStatus] = useState('all');
  const [withholdingStatus, setWithholdingStatus] = useState<'all' | EnforcementWithholdingStatus>('all');
  const [preset, setPreset] = useState<PeriodPreset | null>('year');
  const [range, setRange] = useState<PeriodRange>(defaultRange);
  const [page, setPage] = useState(1);
  const [perPage, setPerPage] = useState(20);
  const [wPage, setWPage] = useState(1);
  const [wPerPage, setWPerPage] = useState(20);
  const [sort, setSort] = useState('period');
  const [order, setOrder] = useState<SortOrder>('desc');
  const [createOpen, setCreateOpen] = useState(false);
  const [withholdingInfoOpen, setWithholdingInfoOpen] = useState(false);
  const [deleting, setDeleting] = useState<EnforcementDocument | null>(null);
  const [transferring, setTransferring] = useState<EnforcementWithholding | null>(null);
  const [exporting, setExporting] = useState<'csv' | 'json' | null>(null);

  const canCreate = usePermission(PERMISSIONS.payrollEnforcementCreate);
  const canDelete = usePermission(PERMISSIONS.payrollEnforcementDelete);
  const canTransfer = usePermission(PERMISSIONS.payrollEnforcementTransfer);
  const canRegister = usePermission(PERMISSIONS.payrollEnforcementRegister);

  const employeesQuery = useAllEmployeesQuery(employeeId === undefined);
  const effectiveEmployee = employeeId ?? (employee === 'all' ? null : Number(employee));

  const docsQuery = useEnforcementDocumentsQuery(
    {
      employeeId: effectiveEmployee,
      status: docStatus === 'all' ? null : docStatus,
    },
    page,
    perPage,
  );
  const withholdingsQuery = useEnforcementWithholdingsQuery(
    {
      employeeId: effectiveEmployee,
      status: withholdingStatus === 'all' ? null : withholdingStatus,
      from: range.from || null,
      to: range.to || null,
    },
    wPage,
    wPerPage,
  );
  const deleteMutation = useDeleteEnforcementDocumentMutation();
  const transferMutation = useTransferWithholdingMutation();

  const employeesData = employeesQuery.data;
  const employees = useMemo(() => employeesData ?? [], [employeesData]);
  const employeeById = useMemo(() => new Map(employees.map((item) => [item.id, item])), [employees]);
  const docsData = docsQuery.data?.items;
  const docs = useMemo(() => docsData ?? [], [docsData]);
  const withholdingsData = withholdingsQuery.data?.items;
  const withholdings = useMemo(() => withholdingsData ?? [], [withholdingsData]);
  const docById = useMemo(() => new Map(docs.map((doc) => [doc.id, doc])), [docs]);

  const activeDocumentsCount = docs.filter((doc) => doc.status === 'active').length;

  const resetFilters = (): void => {
    const nextRange = periodRange('year');
    setEmployee(employeeId ? String(employeeId) : 'all');
    setDocStatus('all');
    setWithholdingStatus('all');
    setPreset('year');
    setRange(nextRange);
    setPage(1);
    setWPage(1);
    setSort('period');
    setOrder('desc');
  };

  const changePreset = (next: PeriodPreset): void => {
    setPreset(next);
    setRange(periodRange(next));
    setWPage(1);
  };

  const activeFilterCount =
    (employee !== 'all' ? 1 : 0)
    + (docStatus !== 'all' ? 1 : 0)
    + (withholdingStatus !== 'all' ? 1 : 0)
    + (preset !== 'year' || range.from !== defaultRange.from || range.to !== defaultRange.to ? 1 : 0);

  const sortedWithholdings = useMemo(() => {
    const factor = order === 'asc' ? 1 : -1;
    return [...withholdings].sort((left, right) => {
      let result = 0;
      const leftDoc = docById.get(left.documentId);
      const rightDoc = docById.get(right.documentId);
      const leftEmployee = employeeById.get(left.employeeId)?.fullName ?? '';
      const rightEmployee = employeeById.get(right.employeeId)?.fullName ?? '';
      switch (sort) {
        case 'employee':
          result = leftEmployee.localeCompare(rightEmployee, 'ru');
          break;
        case 'document':
          result = (leftDoc?.kindLabel ?? '').localeCompare(rightDoc?.kindLabel ?? '', 'ru');
          break;
        case 'amount':
          result = left.withheldAmountKopecks - right.withheldAmountKopecks;
          break;
        case 'status':
          result = left.status.localeCompare(right.status);
          break;
        case 'period':
        default:
          result = left.accrualDate.localeCompare(right.accrualDate);
          break;
      }
      return result === 0 ? left.id - right.id : result * factor;
    });
  }, [docById, employeeById, order, sort, withholdings]);

  const changeSort = (field: string): void => {
    const next = nextSortOrder(sort, order, field, field === 'employee' || field === 'document' ? 'asc' : 'desc');
    setSort(next.sort);
    setOrder(next.order);
  };

  const downloadRegister = async (format: 'csv' | 'json'): Promise<void> => {
    if (!isRangeValid(range.from, range.to)) {
      notifyError('Неверный период', 'Дата начала периода не может быть позже даты окончания.');
      return;
    }
    setExporting(format);
    try {
      // Серверный реестр принимает период; фильтры сотрудника/статуса применяем
      // локально, чтобы содержимое файла точно совпадало с выбранными фильтрами.
      const { blob } = await downloadEnforcementRegister(range.from, range.to, 'json');
      const text = await blob.text();
      let payload: {
        items?: Array<Record<string, unknown>>;
      } = {};
      try {
        payload = JSON.parse(text) as typeof payload;
      } catch {
        payload = {};
      }
      const allItems = Array.isArray(payload.items) ? payload.items : [];
      const items = allItems.filter((item) => {
        if (effectiveEmployee !== null && Number(item['employeeId']) !== effectiveEmployee) return false;
        if (withholdingStatus !== 'all' && String(item['status'] ?? '') !== withholdingStatus) return false;
        return true;
      });
      let outputBlob: Blob;
      if (format === 'json') {
        const totals = items.reduce<{
          count: number;
          withheldAmount: number;
          transferredAmount: number;
          arrearsAmount: number;
        }>(
          (acc, item) => ({
            count: acc.count + 1,
            withheldAmount: acc.withheldAmount + Number(item['withheldAmount'] ?? 0),
            transferredAmount: acc.transferredAmount + Number(item['transferredAmount'] ?? 0),
            arrearsAmount: acc.arrearsAmount + Number(item['arrearsAfter'] ?? 0),
          }),
          { count: 0, withheldAmount: 0, transferredAmount: 0, arrearsAmount: 0 },
        );
        outputBlob = new Blob(
          [
            JSON.stringify(
              {
                from: range.from,
                to: range.to,
                generatedAt: new Date().toISOString(),
                filters: {
                  employeeId: effectiveEmployee,
                  status: withholdingStatus === 'all' ? null : withholdingStatus,
                },
                items,
                totals,
              },
              null,
              2,
            ),
          ],
          { type: 'application/json;charset=utf-8' },
        );
      } else {
        const headers = [
          'id',
          'documentId',
          'employeeId',
          'employeeName',
          'kind',
          'recipient',
          'basisDocument',
          'sourceType',
          'sourceId',
          'accrualDate',
          'baseAmount',
          'claimedAmount',
          'withheldAmount',
          'transferredAmount',
          'arrearsBefore',
          'arrearsAfter',
          'status',
        ];
        const csvCell = (value: unknown): string => `"${String(value ?? '').replace(/"/g, '""')}"`;
        const lines = [
          headers.join(','),
          ...items.map((item) => headers.map((header) => csvCell(item[header])).join(',')),
        ];
        outputBlob = new Blob([lines.join('\n')], { type: 'text/csv;charset=utf-8' });
      }
      const filename = `enforcement_register_${range.from}_${range.to}.${format}`;
      triggerBlobDownload(outputBlob, filename);
      notifySuccess('Реестр сформирован', `Формат: ${format.toUpperCase()} · записей: ${items.length}`);
    } catch (error) {
      notifyError('Не удалось скачать реестр', errMessage(error));
    } finally {
      setExporting(null);
    }
  };

  const deleteDocument = async (doc: EnforcementDocument): Promise<void> => {
    try {
      await deleteMutation.mutateAsync(doc.id);
      notifySuccess('Исполнительный документ удалён', `${doc.kindLabel} · ${doc.employeeName}`);
      setDeleting(null);
    } catch (error) {
      notifyError('Не удалось удалить документ', errMessage(error));
    }
  };

  const markTransferred = async (row: EnforcementWithholding): Promise<void> => {
    try {
      await transferMutation.mutateAsync(row.id);
      const name = employeeById.get(row.employeeId)?.fullName ?? 'Сотрудник';
      notifySuccess('Удержание отмечено перечисленным', `${name} · ${formatKopecks(asKopecks(row.withheldAmountKopecks))}`);
      setTransferring(null);
    } catch (error) {
      notifyError('Не удалось отметить удержание', errMessage(error));
    }
  };

  const exportItems: DropdownMenuItem[] = [
    {
      text: 'CSV',
      action: () => void downloadRegister('csv'),
    },
    {
      text: 'JSON',
      action: () => void downloadRegister('json'),
    },
  ];

  const journalColumns: Array<PayrollColumn<EnforcementWithholding>> = [
    {
      key: 'employee',
      label: 'Сотрудник',
      sortField: 'employee',
      render: (row) => (
        <div className={styles.stack} style={{ gap: 2 }}>
          <span className={styles.strong}>{employeeById.get(row.employeeId)?.fullName ?? 'Сотрудник'}</span>
          <span className={styles.hint}>{employeeById.get(row.employeeId)?.position ?? '—'}</span>
        </div>
      ),
    },
    {
      key: 'document',
      label: 'Документ',
      sortField: 'document',
      render: (row) => {
        const doc = docById.get(row.documentId);
        return (
          <div className={styles.stack} style={{ gap: 2 }}>
            <span>{doc ? `${doc.kindLabel} · ${doc.recipient}` : 'Исполнительный документ'}</span>
            <span className={styles.hint}>{SOURCE_LABEL[row.sourceType] ?? 'Выплата'}</span>
          </div>
        );
      },
    },
    {
      key: 'period',
      label: 'Период',
      sortField: 'period',
      render: (row) => formatDateRu(row.accrualDate),
    },
    {
      key: 'amount',
      label: 'Сумма',
      align: 'end',
      sortField: 'amount',
      render: (row) => (
        <div className={styles.stack} style={{ gap: 2, alignItems: 'flex-end' }}>
          <span className={styles.numeric}>{formatKopecks(asKopecks(row.withheldAmountKopecks))}</span>
          <span className={styles.hint}>База: {formatKopecks(asKopecks(row.baseAmountKopecks))}</span>
        </div>
      ),
    },
    {
      key: 'status',
      label: 'Статус',
      sortField: 'status',
      render: (row) => (
        <PayrollBadge tone={statusTone(row.status)}>{row.statusLabel}</PayrollBadge>
      ),
    },
    {
      key: 'actions',
      label: 'Действия',
      align: 'end',
      render: (row) =>
        row.status === 'withheld' ? (
          <PayrollDisabledHint disabled={!canTransfer} reason="Недостаточно прав для отметки перечисления">
            <Button
              size="s"
              view="outlined"
              disabled={!canTransfer}
              onClick={() => setTransferring(row)}
              qa={`enforcement-transfer-${row.id}`}
            >
              Отметить перечисленным
            </Button>
          </PayrollDisabledHint>
        ) : (
          <span className={styles.muted}>—</span>
        ),
    },
  ];

  const rangeInvalid = !isRangeValid(range.from, range.to);

  return (
    <div className={styles.panel} data-qa="enforcement-panel">
      <div className={styles.card}>
        <div className={styles.cardHeader}>
          <div className={styles.stack} style={{ gap: 2 }}>
            <h3 className={styles.cardTitle}>Фильтры удержаний</h3>
            <span className={styles.hint}>
              Сотрудник и период применяются к обоим блокам; статусы документов и журнала выбираются отдельно.
            </span>
          </div>
          <Button
            view="outlined"
            size="s"
            onClick={resetFilters}
            disabled={activeFilterCount === 0}
            qa="enforcement-reset-filters"
          >
            Сбросить фильтры
          </Button>
        </div>
        <div className={styles.toolbar}>
          {employeeId === undefined ? (
            <EmployeeSearchSelect
              employees={employees}
              value={employee}
              onChange={(value) => {
                setEmployee(value || 'all');
                setPage(1);
                setWPage(1);
              }}
              includeAll
              label="Сотрудник"
              qa="enforcement-employee-filter"
              width={300}
            />
          ) : null}
          <div className={styles.field}>
            <span className={styles.fieldLabel}>Период журнала</span>
            <div className={styles.segmented} role="group" aria-label="Пресет периода">
              {(
                [
                  ['month', 'Месяц'],
                  ['quarter', 'Квартал'],
                  ['year', 'Год'],
                ] as Array<[PeriodPreset, string]>
              ).map(([value, label]) => (
                <button
                  key={value}
                  type="button"
                  className={`${styles.segment} ${preset === value ? styles.segmentActive : ''}`}
                  aria-pressed={preset === value}
                  onClick={() => changePreset(value)}
                  data-qa={`enforcement-period-${value}`}
                >
                  {label}
                </button>
              ))}
            </div>
          </div>
          <div className={styles.field}>
            <label className={styles.fieldLabel} htmlFor="enforcement-from">
              Период с
            </label>
            <span data-qa="enforcement-period-from">
              <DatePicker
                id="enforcement-from"
                format={UI_DATE_FORMAT}
                value={fromApiDate(range.from)}
                onUpdate={(value) => {
                  if (!value) return;
                  setPreset(null);
                  setRange((previous) => ({ ...previous, from: toApiDate(value) }));
                  setWPage(1);
                }}
              />
            </span>
          </div>
          <div className={styles.field}>
            <label className={styles.fieldLabel} htmlFor="enforcement-to">
              Период по
            </label>
            <span data-qa="enforcement-period-to">
              <DatePicker
                id="enforcement-to"
                format={UI_DATE_FORMAT}
                value={fromApiDate(range.to)}
                onUpdate={(value) => {
                  if (!value) return;
                  setPreset(null);
                  setRange((previous) => ({ ...previous, to: toApiDate(value) }));
                  setWPage(1);
                }}
              />
            </span>
          </div>
          <span className={styles.spacer} />
          <PayrollDisabledHint disabled={!canRegister} reason="Недостаточно прав для скачивания реестра">
            <DropdownMenu
              items={exportItems}
              switcher={
                <Button
                  view="outlined"
                  loading={exporting !== null}
                  disabled={!canRegister}
                  qa="enforcement-download-menu"
                >
                  <Button.Icon>
                    <ArrowDownToLine width={16} height={16} aria-hidden />
                  </Button.Icon>
                  Скачать
                </Button>
              }
            />
          </PayrollDisabledHint>
        </div>
        <span className={styles.hint} data-qa="enforcement-export-hint">
          В реестр CSV/JSON будут включены удержания за период с {formatDateRu(range.from)} по{' '}
          {formatDateRu(range.to)} с учётом фильтров: сотрудник —{' '}
          {effectiveEmployee === null
            ? 'все'
            : (employeeById.get(effectiveEmployee)?.fullName ?? 'выбранный сотрудник')}
          ; статус —{' '}
          {withholdingStatus === 'all'
            ? 'все'
            : (WITHHOLDING_STATUS_OPTIONS.find((option) => option.value === withholdingStatus)?.content ??
              'выбранный')}.
        </span>
        {rangeInvalid ? (
          <PayrollNotice tone="warning" role="alert">
            Дата начала периода позже даты окончания — исправьте период.
          </PayrollNotice>
        ) : null}
      </div>

      <section className={styles.section} aria-labelledby="enforcement-documents-title">
        <div className={styles.sectionHeader}>
          <div className={styles.sectionTitleWrap}>
            <h3 id="enforcement-documents-title" className={styles.sectionTitle}>
              Исполнительные документы
            </h3>
            <span className={styles.counter} data-qa="enforcement-documents-count">
              {docsQuery.data?.total ?? docs.length}
            </span>
          </div>
          <div className={styles.cardActions}>
            <Select
              label="Статус документа"
              width={200}
              value={[docStatus]}
              options={DOC_STATUS_OPTIONS}
              onUpdate={(value) => {
                setDocStatus(value[0] ?? 'all');
                setPage(1);
              }}
              qa="enforcement-doc-status-filter"
            />
            <PayrollDisabledHint disabled={!canCreate} reason="Недостаточно прав для создания документа">
              <Button
                view="action"
                disabled={!canCreate}
                onClick={() => setCreateOpen(true)}
                qa="enforcement-create-button"
              >
                <Button.Icon>
                  <Plus width={16} height={16} aria-hidden />
                </Button.Icon>
                Новый документ
              </Button>
            </PayrollDisabledHint>
          </div>
        </div>

        {docsQuery.isLoading ? (
          <TableSkeleton rows={3} columns={4} label="Загрузка исполнительных документов" />
        ) : docsQuery.isError ? (
          <ErrorState
            message="Не удалось загрузить исполнительные документы. Проверьте соединение и повторите попытку."
            onRetry={() => void docsQuery.refetch()}
          />
        ) : docs.length === 0 ? (
          <PayrollEmptyState
            title={activeFilterCount > 0 ? 'Документы не найдены' : 'Исполнительных документов пока нет'}
            description={
              activeFilterCount > 0
                ? 'Измените фильтры или сбросьте их, чтобы увидеть все исполнительные документы.'
                : 'Добавьте исполнительный лист, соглашение об алиментах или иной документ — удержания будут рассчитываться автоматически при выплатах.'
            }
            action={
              canCreate ? (
                <Button view="action" onClick={() => setCreateOpen(true)} qa="enforcement-empty-create">
                  <Button.Icon>
                    <Plus width={16} height={16} aria-hidden />
                  </Button.Icon>
                  Добавить исполнительный лист
                </Button>
              ) : undefined
            }
            qa="enforcement-documents-empty"
          />
        ) : (
          <>
            <div className={styles.list} role="list" aria-label="Исполнительные документы">
              {docs.map((doc) => (
                <article key={doc.id} className={styles.card} data-qa={`enforcement-document-${doc.id}`}>
                  <div className={styles.cardHeader}>
                    <div className={styles.stack} style={{ gap: 2 }}>
                      <span className={styles.strong}>
                        {doc.employeeName} · {doc.kindLabel}
                      </span>
                      <span className={styles.cardSubtitle}>{doc.recipient}</span>
                    </div>
                    <PayrollBadge tone={statusTone(doc.status)}>{doc.statusLabel}</PayrollBadge>
                  </div>
                  <div className={styles.meta}>
                    <span>Основание: {doc.basisDocument}</span>
                    <span>
                      Размер:{' '}
                      {doc.percentBps !== null
                        ? percentLabel(doc.percentBps)
                        : doc.fixedAmountKopecks !== null
                          ? formatKopecks(doc.fixedAmountKopecks)
                          : '—'}
                    </span>
                    <span>
                      Период: {formatDateRu(doc.periodStart)} — {doc.periodEnd ? formatDateRu(doc.periodEnd) : 'бессрочно'}
                    </span>
                    <span>Приоритет: {doc.priority}</span>
                  </div>
                  <div className={styles.cardActions}>
                    <PayrollDisabledHint disabled={!canDelete} reason="Недостаточно прав для удаления документа">
                      <Button
                        size="s"
                        view="outlined-danger"
                        disabled={!canDelete}
                        onClick={() => setDeleting(doc)}
                        qa={`enforcement-document-delete-${doc.id}`}
                      >
                        <Button.Icon>
                          <TrashBin width={14} height={14} aria-hidden />
                        </Button.Icon>
                        Удалить
                      </Button>
                    </PayrollDisabledHint>
                  </div>
                </article>
              ))}
            </div>
            <DataPagination
              page={docsQuery.data}
              onPageChange={(nextPage, nextPerPage) => {
                setPage(nextPage);
                setPerPage(nextPerPage);
              }}
            />
          </>
        )}
      </section>

      <section className={styles.section} aria-labelledby="enforcement-journal-title">
        <div className={styles.sectionHeader}>
          <div className={styles.sectionTitleWrap}>
            <h3 id="enforcement-journal-title" className={styles.sectionTitle}>
              Журнал удержаний
            </h3>
            <span className={styles.counter} data-qa="enforcement-withholdings-count">
              {withholdingsQuery.data?.total ?? withholdings.length}
            </span>
          </div>
          <div className={styles.cardActions}>
            <Select
              label="Статус удержания"
              width={200}
              value={[withholdingStatus]}
              options={WITHHOLDING_STATUS_OPTIONS}
              onUpdate={(value) => {
                setWithholdingStatus((value[0] ?? 'all') as 'all' | EnforcementWithholdingStatus);
                setWPage(1);
              }}
              qa="enforcement-withholding-status-filter"
            />
            <Button view="action" onClick={() => setWithholdingInfoOpen(true)} qa="enforcement-create-withholding">
              <Button.Icon>
                <Plus width={16} height={16} aria-hidden />
              </Button.Icon>
              Создать удержание
            </Button>
          </div>
        </div>

        {withholdingsQuery.isLoading ? (
          <TableSkeleton rows={5} columns={6} label="Загрузка журнала удержаний" />
        ) : withholdingsQuery.isError ? (
          <ErrorState
            message="Не удалось загрузить журнал удержаний. Проверьте соединение и повторите попытку."
            onRetry={() => void withholdingsQuery.refetch()}
          />
        ) : withholdings.length === 0 ? (
          <PayrollEmptyState
            title={
              activeFilterCount > 0 ? 'Удержания не найдены' : 'Удержаний пока нет'
            }
            description={
              activeFilterCount > 0
                ? 'Измените фильтры или сбросьте их, чтобы увидеть все удержания за период.'
                : 'Удержания появляются автоматически после расчёта выплат по действующим исполнительным документам.'
            }
            action={
              <>
                <Button view="action" onClick={() => setWithholdingInfoOpen(true)} qa="enforcement-empty-withholding">
                  <Button.Icon>
                    <Plus width={16} height={16} aria-hidden />
                  </Button.Icon>
                  Создать удержание
                </Button>
                {activeFilterCount > 0 ? (
                  <Button view="outlined" onClick={resetFilters}>
                    Сбросить фильтры
                  </Button>
                ) : null}
              </>
            }
            qa="enforcement-withholdings-empty"
          />
        ) : (
          <>
            <PayrollTable
              columns={journalColumns}
              rows={sortedWithholdings}
              rowKey={(row) => row.id}
              sort={sort}
              order={order}
              onSort={changeSort}
              ariaLabel="Журнал удержаний"
              qa="enforcement-journal-table"
              mobileCard={(row) => {
                const doc = docById.get(row.documentId);
                return (
                  <div className={styles.card} data-qa={`enforcement-withholding-${row.id}`}>
                    <div className={styles.cardHeader}>
                      <div className={styles.stack} style={{ gap: 2 }}>
                        <span className={styles.strong}>
                          {employeeById.get(row.employeeId)?.fullName ?? 'Сотрудник'}
                        </span>
                        <span className={styles.hint}>
                          {doc ? `${doc.kindLabel} · ${doc.recipient}` : 'Исполнительный документ'}
                        </span>
                      </div>
                      <PayrollBadge tone={statusTone(row.status)}>{row.statusLabel}</PayrollBadge>
                    </div>
                    <DataCardRow label="Период">{formatDateRu(row.accrualDate)}</DataCardRow>
                    <DataCardRow label="Сумма">{formatKopecks(asKopecks(row.withheldAmountKopecks))}</DataCardRow>
                    <DataCardRow label="База">{formatKopecks(asKopecks(row.baseAmountKopecks))}</DataCardRow>
                    <DataCardRow label="Источник">{SOURCE_LABEL[row.sourceType] ?? 'Выплата'}</DataCardRow>
                    {row.status === 'withheld' ? (
                      <Button
                        size="s"
                        view="outlined"
                        disabled={!canTransfer}
                        onClick={() => setTransferring(row)}
                      >
                        Отметить перечисленным
                      </Button>
                    ) : null}
                  </div>
                );
              }}
            />
            <DataPagination
              page={withholdingsQuery.data}
              onPageChange={(nextPage, nextPerPage) => {
                setWPage(nextPage);
                setWPerPage(nextPerPage);
              }}
            />
          </>
        )}
      </section>

      {createOpen ? (
        <EnforcementDocumentCreateDialog
          open
          defaultEmployeeId={employee === 'all' ? null : Number(employee)}
          onClose={() => setCreateOpen(false)}
        />
      ) : null}
      <WithholdingInfoDialog
        open={withholdingInfoOpen}
        activeDocumentsCount={activeDocumentsCount}
        onClose={() => setWithholdingInfoOpen(false)}
        onGoToAccruals={() => {
          setWithholdingInfoOpen(false);
          openPayrollTab('payments');
        }}
      />

      <ConfirmDialog
        open={deleting !== null}
        title="Удалить исполнительный документ?"
        message={
          <>
            Документ <b>{deleting?.kindLabel}</b> для сотрудника <b>{deleting?.employeeName}</b> будет удалён.
            История удержаний по нему сохранится, новые удержания начисляться не будут.
          </>
        }
        confirmLabel="Удалить"
        danger
        loading={deleteMutation.isPending}
        onConfirm={() => deleting && void deleteDocument(deleting)}
        onClose={() => setDeleting(null)}
      />

      <ConfirmDialog
        open={transferring !== null}
        title="Отметить удержание перечисленным?"
        message={
          <>
            Удержание на сумму <b>{transferring ? formatKopecks(asKopecks(transferring.withheldAmountKopecks)) : '—'}</b>{' '}
            по сотруднику{' '}
            <b>
              {transferring
                ? (employeeById.get(transferring.employeeId)?.fullName ?? 'Сотрудник')
                : ''}
            </b>{' '}
            будет отмечено как перечисленное. Изменить статус обратно нельзя.
          </>
        }
        confirmLabel="Отметить перечисленным"
        loading={transferMutation.isPending}
        onConfirm={() => transferring && void markTransferred(transferring)}
        onClose={() => setTransferring(null)}
      />
    </div>
  );
}
