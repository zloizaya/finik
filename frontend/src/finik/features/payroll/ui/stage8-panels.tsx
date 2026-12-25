'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useMemo, useState } from 'react';
import { Button, Select, TextInput } from '@gravity-ui/uikit';
import { Dialog } from '@/finik/shared/ui/app-dialog';
import { DatePicker } from '@gravity-ui/date-components';
import { Plus } from '@gravity-ui/icons';
import { ApiError } from '../../../shared/api/http-client';
import { errorToMessage } from '../../../shared/lib/form';
import {
  UI_DATE_FORMAT,
  formatDateRu,
  fromApiDate,
  isRangeValid,
  toApiDate,
  today,
} from '../../../shared/lib/date';
import { asKopecks, formatKopecks, parseRublesInput } from '../../../shared/lib/money';
import { notifyError, notifySuccess } from '../../../shared/lib/toasts';
import {
  ConfirmDialog,
  DataPagination,
  ErrorState,
} from '../../../shared/ui';
import { TableSkeleton } from '../../../shared/ui/data-table';
import { useAllEmployeesQuery } from '../api/payroll-api';
import { useWalletsQuery } from '../../wallets/api/wallet-api';
import { useHrOrdersQuery } from '../../employee/api/employee-hr-api';
import {
  useApproveBenefitMutation,
  useApproveSeveranceMutation,
  useApproveVacationMutation,
  useBenefitsQuery,
  useCancelBenefitMutation,
  useCancelSeveranceMutation,
  useCancelVacationMutation,
  useCreateBenefitMutation,
  useCreateSeveranceMutation,
  useCreateVacationMutation,
  useDeleteBenefitMutation,
  useDeleteSeveranceMutation,
  useDeleteVacationMutation,
  usePayBenefitMutation,
  usePaySeveranceMutation,
  usePayVacationMutation,
  usePreviewBenefitMutation,
  usePreviewSeveranceMutation,
  usePreviewVacationMutation,
  useSeverancesQuery,
  useVacationsQuery,
} from '../api/payroll-api';
import {
  ACCRUAL_STATUS_LABEL,
  BENEFIT_KIND_LABEL,
  BENEFIT_MODE_LABEL,
  type AccrualStatus,
  type BenefitKind,
  type BenefitMode,
  type EmployeeBenefit,
  type SeveranceCalculation,
  type VacationCalculation,
} from '../../../entities/payroll';
import { humanizePayrollError } from '../lib/payroll-errors';
import { humanizePayrollWarnings } from '../lib/payroll-warnings';
import {
  EmployeeSearchSelect,
  PayrollBadge,
  PayrollEmptyState,
  PayrollField,
  PayrollNotice,
} from './payroll-ui';
import styles from './payroll-ui.module.css';

function errMessage(error: unknown): string {
  if (error instanceof ApiError) return error.message;
  if (error instanceof Error) return errorToMessage(error);
  return 'Не удалось выполнить операцию. Повторите попытку.';
}

function parseMoney(value: string): number | null {
  const trimmed = value.trim();
  if (trimmed === '') return null;
  return parseRublesInput(trimmed);
}

function parseOptInt(value: string): number | null {
  const trimmed = value.trim();
  if (trimmed === '') return null;
  if (!/^\d+$/.test(trimmed)) return null;
  const parsed = Number(trimmed);
  return Number.isSafeInteger(parsed) ? parsed : null;
}

function moneyValue(value: unknown, currency = 'RUB'): string {
  const numeric = Number(value ?? 0);
  if (!Number.isFinite(numeric)) return '—';
  return formatKopecks(asKopecks(Math.trunc(numeric)), currency);
}

const STATUS_OPTIONS = [
  { value: 'all', content: 'Все статусы' },
  { value: 'draft', content: 'Черновик' },
  { value: 'approved', content: 'Утверждён' },
  { value: 'paid', content: 'Выплачен' },
  { value: 'cancelled', content: 'Отменён' },
];

const STATUS_TONES: Record<AccrualStatus, 'info' | 'success' | 'neutral' | 'warning'> = {
  draft: 'info',
  approved: 'warning',
  paid: 'success',
  cancelled: 'neutral',
};

function StatusBadge({ status, label }: { status: AccrualStatus; label?: string }) {
  return (
    <PayrollBadge tone={STATUS_TONES[status]}>
      {label || ACCRUAL_STATUS_LABEL[status]}
    </PayrollBadge>
  );
}

function WarningsList({ warnings }: { warnings: string[] }) {
  const human = humanizePayrollWarnings(warnings);
  if (human.length === 0) return null;
  return (
    <PayrollNotice tone="warning" title="Замечания к расчёту">
      <ul style={{ margin: 0, paddingInlineStart: 18 }}>
        {human.map((warning) => (
          <li key={warning}>{warning}</li>
        ))}
      </ul>
    </PayrollNotice>
  );
}

function AccrualPayDialog({
  open,
  title,
  amount,
  currency,
  onClose,
  onPay,
}: {
  open: boolean;
  title: string;
  amount: number;
  currency: string;
  onClose: () => void;
  onPay: (walletId: number, date: string, amount: number) => Promise<void>;
}) {
  const walletsQuery = useWalletsQuery(undefined, { enabled: open });
  const [walletId, setWalletId] = useState('');
  const [date, setDate] = useState(today());
  const [amountInput, setAmountInput] = useState(() =>
    amount > 0 ? (amount / 100).toFixed(2).replace('.', ',') : '',
  );
  const [error, setError] = useState<string | null>(null);
  const [saving, setSaving] = useState(false);

  const options = (walletsQuery.data?.items ?? []).map((wallet) => ({
    value: String(wallet.id),
    content: `${wallet.name} (${wallet.currency})`,
    disabled: wallet.currency !== currency,
  }));

  const parsedAmount = parseRublesInput(amountInput);
  const submit = async (): Promise<void> => {
    if (walletId === '') {
      setError('Выберите кошелёк для выплаты');
      return;
    }
    if (!date) {
      setError('Укажите дату выплаты');
      return;
    }
    if (parsedAmount === null || parsedAmount <= 0) {
      setError('Укажите корректную сумму');
      return;
    }
    setError(null);
    setSaving(true);
    try {
      await onPay(Number(walletId), date, parsedAmount);
      onClose();
    } catch (payError) {
      setError(errMessage(payError));
    } finally {
      setSaving(false);
    }
  };

  return (
    <Dialog open={open} onClose={onClose} size="m" qa="stage8-pay-dialog">
      <Dialog.Header caption={title} />
      <Dialog.Body>
        <div className={styles.formStack}>
          <PayrollNotice tone="info">
            {amount > 0
              ? `К выплате: ${formatKopecks(asKopecks(amount), currency)}. Будет создана расходная операция на выбранном кошельке.`
              : 'Сумма к выплате равна нулю — выплата недоступна.'}
          </PayrollNotice>
          <PayrollField
            label="Сумма выплаты"
            htmlFor="stage8-pay-amount"
            error={error?.includes('сумм') ? error : null}
            required
          >
            <TextInput
              id="stage8-pay-amount"
              value={amountInput}
              onUpdate={setAmountInput}
              qa="stage8-pay-amount"
            />
          </PayrollField>
          <PayrollField label="Кошелёк" htmlFor="stage8-pay-wallet" error={error?.includes('кошелёк') ? error : null} required>
            <Select
              id="stage8-pay-wallet"
              width="max"
              filterable
              value={walletId === '' ? [] : [walletId]}
              options={options}
              placeholder="Выберите кошелёк"
              onUpdate={(value) => setWalletId(value[0] ?? '')}
              qa="stage8-pay-wallet"
            />
          </PayrollField>
          <PayrollField label="Дата выплаты" htmlFor="stage8-pay-date" required>
            <DatePicker
              format={UI_DATE_FORMAT}
              value={fromApiDate(date)}
              onUpdate={(value) => {
                if (value) setDate(toApiDate(value));
              }}
            />
          </PayrollField>
          {error && !error.includes('кошелёк') ? (
            <PayrollNotice tone="danger" role="alert">
              {error}
            </PayrollNotice>
          ) : null}
        </div>
      </Dialog.Body>
      <Dialog.Footer
        onClickButtonCancel={onClose}
        onClickButtonApply={() => void submit()}
        textButtonCancel="Отмена"
        textButtonApply="Выплатить"
        loading={saving}
        propsButtonApply={{
          view: 'action',
          disabled: walletId === '' || parsedAmount === null || parsedAmount <= 0,
        }}
      />
    </Dialog>
  );
}

/* ===== Отпускные ===== */

function VacationCreateDialog({
  open,
  employeeId,
  onClose,
}: {
  open: boolean;
  employeeId?: number;
  onClose: () => void;
}) {
  const employeesQuery = useAllEmployeesQuery(open);
  const createMutation = useCreateVacationMutation();
  const previewMutation = usePreviewVacationMutation();
  const [emp, setEmp] = useState(employeeId ? String(employeeId) : '');
  const [startDate, setStartDate] = useState(today());
  const [endDate, setEndDate] = useState(today());
  const [days, setDays] = useState('');
  const [manualEarnings, setManualEarnings] = useState('');
  const [manualDaily, setManualDaily] = useState('');
  const [preview, setPreview] = useState<Record<string, unknown> | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [saving, setSaving] = useState(false);

  const buildPayload = (): {
    employeeId: number;
    startDate: string;
    endDate: string;
    days: number | null;
    manualEarningsKopecks: number | null;
    manualAverageDailyKopecks: number | null;
  } | null => {
    const nextErrors: Record<string, string> = {};
    if (emp === '') nextErrors.employee = 'Выберите сотрудника';
    if (!startDate || !endDate) nextErrors.dates = 'Укажите даты отпуска';
    else if (!isRangeValid(startDate, endDate)) nextErrors.dates = 'Дата окончания не может быть раньше даты начала';
    if (days.trim() !== '') {
      const parsed = parseOptInt(days);
      if (parsed === null || parsed <= 0) nextErrors.days = 'Количество дней должно быть целым положительным числом';
    }
    const manualEarningsKopecks = parseMoney(manualEarnings);
    if (manualEarnings.trim() !== '' && manualEarningsKopecks === null) {
      nextErrors.manualEarnings = 'Введите сумму в рублях, например 50000 или 50000,50';
    }
    const manualAverageDailyKopecks = parseMoney(manualDaily);
    if (manualDaily.trim() !== '' && manualAverageDailyKopecks === null) {
      nextErrors.manualDaily = 'Введите сумму в рублях, например 1700 или 1700,50';
    }
    setErrors(nextErrors);
    if (Object.keys(nextErrors).length > 0) return null;
    return {
      employeeId: Number(emp),
      startDate,
      endDate,
      days: days.trim() === '' ? null : parseOptInt(days),
      manualEarningsKopecks,
      manualAverageDailyKopecks,
    };
  };

  const previewCalc = async (): Promise<void> => {
    setError(null);
    const payload = buildPayload();
    if (!payload) return;
    try {
      const result = await previewMutation.mutateAsync(payload);
      setPreview(result);
    } catch (previewError) {
      setPreview(null);
      setError(humanizePayrollError(previewError, 'Не удалось рассчитать отпускные').message);
    }
  };

  const save = async (): Promise<void> => {
    setError(null);
    const payload = buildPayload();
    if (!payload) return;
    setSaving(true);
    try {
      await createMutation.mutateAsync(payload);
      notifySuccess('Черновик отпускных создан', `${formatDateRu(startDate)} — ${formatDateRu(endDate)}`);
      onClose();
    } catch (saveError) {
      setError(humanizePayrollError(saveError, 'Не удалось создать отпускные').message);
    } finally {
      setSaving(false);
    }
  };

  const currency = typeof preview?.currency === 'string' ? preview.currency : 'RUB';

  return (
    <Dialog open={open} onClose={onClose} size="l" qa="vacation-create-dialog">
      <Dialog.Header caption="Новые отпускные" />
      <Dialog.Body>
        <div className={styles.formStack}>
          {error ? (
            <PayrollNotice tone="danger" role="alert">
              {error}
            </PayrollNotice>
          ) : null}
          <PayrollField label="Сотрудник" htmlFor="vacation-employee" error={errors.employee} required>
            <EmployeeSearchSelect
              id="vacation-employee"
              employees={employeesQuery.data ?? []}
              value={emp}
              onChange={(value) => setEmp(value)}
              errorMessage={errors.employee}
              qa="vacation-employee"
            />
          </PayrollField>
          <div className={styles.grid3}>
            <PayrollField label="Начало отпуска" htmlFor="vacation-start" required>
              <DatePicker
                format={UI_DATE_FORMAT}
                value={fromApiDate(startDate)}
                onUpdate={(value) => {
                  if (value) setStartDate(toApiDate(value));
                }}
              />
            </PayrollField>
            <PayrollField label="Окончание отпуска" htmlFor="vacation-end" error={errors.dates} required>
              <DatePicker
                format={UI_DATE_FORMAT}
                value={fromApiDate(endDate)}
                onUpdate={(value) => {
                  if (value) setEndDate(toApiDate(value));
                }}
              />
            </PayrollField>
            <PayrollField
              label="Дней отпуска"
              htmlFor="vacation-days"
              error={errors.days}
              hint="Необязательно: если пусто, рассчитается по календарю"
            >
              <TextInput
                id="vacation-days"
                value={days}
                onUpdate={setDays}
                controlProps={{ inputMode: 'numeric' }}
                validationState={errors.days ? 'invalid' : undefined}
                qa="vacation-days"
              />
            </PayrollField>
          </div>
          <div className={styles.grid2}>
            <PayrollField
              label="Ручной заработок за 12 месяцев"
              htmlFor="vacation-manual-earnings"
              error={errors.manualEarnings}
              hint="Необязательно. Заменяет автоматический расчёт среднего заработка."
            >
              <TextInput
                id="vacation-manual-earnings"
                value={manualEarnings}
                onUpdate={setManualEarnings}
                endContent={<span aria-hidden>₽</span>}
                controlProps={{ inputMode: 'decimal', style: { textAlign: 'right' } }}
                validationState={errors.manualEarnings ? 'invalid' : undefined}
              />
            </PayrollField>
            <PayrollField
              label="Ручной средний дневной заработок"
              htmlFor="vacation-manual-daily"
              error={errors.manualDaily}
              hint="Необязательно. Используется вместо расчёта по заработку."
            >
              <div className={styles.cardActions}>
                <TextInput
                  id="vacation-manual-daily"
                  value={manualDaily}
                  onUpdate={setManualDaily}
                  endContent={<span aria-hidden>₽</span>}
                  controlProps={{ inputMode: 'decimal', style: { textAlign: 'right' } }}
                  validationState={errors.manualDaily ? 'invalid' : undefined}
                />
                <Button
                  view="outlined"
                  onClick={() => void previewCalc()}
                  loading={previewMutation.isPending}
                  qa="vacation-preview-button"
                >
                  Рассчитать
                </Button>
              </div>
            </PayrollField>
          </div>
          {preview ? (
            <div className={styles.card} data-qa="vacation-preview">
              <div className={styles.cardHeader}>
                <span className={styles.cardTitle}>Предварительный расчёт</span>
                <PayrollBadge tone="info">Черновик</PayrollBadge>
              </div>
              <div className={styles.detailGrid}>
                <div className={styles.metricBox}>
                  <span className={styles.metricLabel}>Средний дневной заработок</span>
                  <span className={styles.metricValue}>
                    {moneyValue(preview.averageDailyKopecks, currency)}
                  </span>
                </div>
                <div className={styles.metricBox}>
                  <span className={styles.metricLabel}>Начислено</span>
                  <span className={styles.metricValue}>{moneyValue(preview.grossAmount, currency)}</span>
                </div>
                <div className={styles.metricBox}>
                  <span className={styles.metricLabel}>НДФЛ</span>
                  <span className={styles.metricValue}>{moneyValue(preview.ndfl, currency)}</span>
                </div>
                <div className={styles.metricBox}>
                  <span className={styles.metricLabel}>К выплате</span>
                  <span className={styles.metricValue}>{moneyValue(preview.payableAmount, currency)}</span>
                </div>
              </div>
              <WarningsList
                warnings={
                  Array.isArray(preview.warnings)
                    ? preview.warnings.filter((item): item is string => typeof item === 'string')
                    : []
                }
              />
            </div>
          ) : null}
        </div>
      </Dialog.Body>
      <Dialog.Footer
        onClickButtonCancel={onClose}
        onClickButtonApply={() => void save()}
        textButtonCancel="Отмена"
        textButtonApply="Сохранить черновик"
        loading={saving}
        propsButtonApply={{ view: 'action', qa: 'vacation-save-button' }}
      />
    </Dialog>
  );
}

type Stage8Confirm<T> = { kind: 'approve' | 'cancel' | 'delete'; item: T };

export function VacationsPanel({ employeeId }: { employeeId?: number }) {
  const employeesQuery = useAllEmployeesQuery(employeeId === undefined);
  const [status, setStatus] = useState('all');
  const [employee, setEmployee] = useState(employeeId ? String(employeeId) : 'all');
  const [page, setPage] = useState(1);
  const [perPage, setPerPage] = useState(20);
  const [createOpen, setCreateOpen] = useState(false);
  const [paying, setPaying] = useState<{ id: number; name: string; amount: number; currency: string } | null>(null);
  const [confirm, setConfirm] = useState<Stage8Confirm<VacationCalculation> | null>(null);

  const effectiveEmployee = employeeId ?? (employee === 'all' ? null : Number(employee));
  const query = useVacationsQuery(
    { employeeId: effectiveEmployee, status: status === 'all' ? null : status },
    page,
    perPage,
  );
  const approve = useApproveVacationMutation();
  const cancel = useCancelVacationMutation();
  const remove = useDeleteVacationMutation();
  const pay = usePayVacationMutation();

  const items = query.data?.items ?? [];
  const filterCount = (status !== 'all' ? 1 : 0) + (employeeId === undefined && employee !== 'all' ? 1 : 0);
  const resetFilters = (): void => {
    setStatus('all');
    if (employeeId === undefined) setEmployee('all');
    setPage(1);
  };

  const runConfirm = async (): Promise<void> => {
    if (!confirm) return;
    const { kind, item } = confirm;
    try {
      if (kind === 'approve') {
        await approve.mutateAsync(item.id);
        notifySuccess('Отпускные утверждены', item.employeeName);
      } else if (kind === 'cancel') {
        await cancel.mutateAsync(item.id);
        notifySuccess('Отпускные отменены', item.employeeName);
      } else {
        await remove.mutateAsync(item.id);
        notifySuccess('Черновик отпускных удалён', item.employeeName);
      }
      setConfirm(null);
    } catch (error) {
      setConfirm(null);
      const human = humanizePayrollError(error, 'Операция не выполнена');
      notifyError(human.title, human.message);
    }
  };

  const loadingConfirm =
    approve.isPending || cancel.isPending || remove.isPending;

  return (
    <div className={styles.panel} data-qa="vacations-panel">
      <div className={styles.sectionHeader}>
        <div className={styles.stack} style={{ gap: 2 }}>
          <h2 className={styles.sectionTitle}>Отпускные</h2>
          <span className={styles.hint}>
            Средний заработок за 12 месяцев и 29,3 дня; черновик утверждается и выплачивается отдельно.
          </span>
        </div>
        <Button view="action" onClick={() => setCreateOpen(true)} qa="vacation-create-button">
          <Button.Icon>
            <Plus width={16} height={16} aria-hidden />
          </Button.Icon>
          Новые отпускные
        </Button>
      </div>

      <div className={styles.toolbar}>
        {employeeId === undefined ? (
          <EmployeeSearchSelect
            employees={employeesQuery.data ?? []}
            value={employee}
            onChange={(value) => {
              setEmployee(value || 'all');
              setPage(1);
            }}
            includeAll
            label="Сотрудник"
            width={300}
            qa="vacation-filter-employee"
          />
        ) : null}
        <Select
          label="Статус"
          width={200}
          value={[status]}
          options={STATUS_OPTIONS}
          onUpdate={(value) => {
            setStatus(value[0] ?? 'all');
            setPage(1);
          }}
          qa="vacation-filter-status"
        />
        {filterCount > 0 ? (
          <Button view="flat" onClick={resetFilters}>
            Сбросить фильтры
          </Button>
        ) : null}
      </div>

      {query.isLoading ? (
        <TableSkeleton rows={4} columns={4} label="Загрузка отпускных" />
      ) : query.isError ? (
        <ErrorState
          message="Не удалось загрузить отпускные. Проверьте соединение и повторите попытку."
          onRetry={() => void query.refetch()}
        />
      ) : items.length === 0 ? (
        <PayrollEmptyState
          title={filterCount > 0 ? 'Отпускные не найдены' : 'Отпускных пока нет'}
          description={
            filterCount > 0
              ? 'Измените фильтры или сбросьте их, чтобы увидеть все расчёты отпускных.'
              : 'Создайте черновик расчёта отпускных — система рассчитает средний заработок и налоги.'
          }
          action={
            filterCount > 0 ? (
              <Button view="outlined" onClick={resetFilters}>
                Сбросить фильтры
              </Button>
            ) : (
              <Button view="action" onClick={() => setCreateOpen(true)}>
                Новые отпускные
              </Button>
            )
          }
          qa="vacations-empty"
        />
      ) : (
        <>
          <div className={styles.list}>
            {items.map((item) => (
              <article key={item.id} className={styles.card} data-qa={`vacation-card-${item.id}`}>
                <div className={styles.cardHeader}>
                  <div className={styles.stack} style={{ gap: 2 }}>
                    <span className={styles.cardTitle}>
                      {item.employeeName} · {formatDateRu(item.startDate)} — {formatDateRu(item.endDate)} ({item.days} дн.)
                    </span>
                    <span className={styles.hint}>
                      Начислено {formatKopecks(item.grossAmount, item.currency)} · к выплате{' '}
                      {formatKopecks(item.payableAmount, item.currency)}
                    </span>
                  </div>
                  <StatusBadge status={item.status} label={item.statusLabel} />
                </div>
                <div className={styles.detailGrid}>
                  <div className={styles.metricBox}>
                    <span className={styles.metricLabel}>Средний дневной</span>
                    <span className={styles.metricValue}>
                      {formatKopecks(item.averageDailyKopecks, item.currency)}
                    </span>
                  </div>
                  <div className={styles.metricBox}>
                    <span className={styles.metricLabel}>НДФЛ</span>
                    <span className={styles.metricValue}>{formatKopecks(item.ndfl, item.currency)}</span>
                  </div>
                  <div className={styles.metricBox}>
                    <span className={styles.metricLabel}>Взносы</span>
                    <span className={styles.metricValue}>
                      {formatKopecks(item.contributions, item.currency)}
                    </span>
                  </div>
                  <div className={styles.metricBox}>
                    <span className={styles.metricLabel}>Удержания</span>
                    <span className={styles.metricValue}>
                      {formatKopecks(item.deductionAmount, item.currency)}
                    </span>
                  </div>
                  <div className={styles.metricBox}>
                    <span className={styles.metricLabel}>К выплате</span>
                    <span className={styles.metricValue}>
                      {formatKopecks(item.payableAmount, item.currency)}
                    </span>
                  </div>
                </div>
                <WarningsList warnings={item.warnings} />
                <div className={styles.cardActions}>
                  {item.status === 'draft' ? (
                    <>
                      <Button size="s" view="action" onClick={() => setConfirm({ kind: 'approve', item })}>
                        Утвердить
                      </Button>
                      <Button size="s" view="outlined-danger" onClick={() => setConfirm({ kind: 'delete', item })}>
                        Удалить
                      </Button>
                    </>
                  ) : null}
                  {item.status === 'approved' ? (
                    <Button
                      size="s"
                      view="action"
                      onClick={() =>
                        setPaying({ id: item.id, name: item.employeeName, amount: item.payableAmount, currency: item.currency })
                      }
                    >
                      Выплатить
                    </Button>
                  ) : null}
                  {item.status === 'draft' || item.status === 'approved' ? (
                    <Button size="s" view="outlined" onClick={() => setConfirm({ kind: 'cancel', item })}>
                      Отменить
                    </Button>
                  ) : null}
                </div>
              </article>
            ))}
          </div>
          <DataPagination
            page={query.data}
            onPageChange={(nextPage, nextPerPage) => {
              setPage(nextPage);
              setPerPage(nextPerPage);
            }}
          />
        </>
      )}

      {createOpen ? (
        <VacationCreateDialog open employeeId={employeeId} onClose={() => setCreateOpen(false)} />
      ) : null}
      {paying ? (
        <AccrualPayDialog
          open
          title={`Выплата отпускных · ${paying.name}`}
          amount={paying.amount}
          currency={paying.currency}
          onClose={() => setPaying(null)}
          onPay={async (walletId, date, amount) => {
            await pay.mutateAsync({ id: paying.id, payload: { walletId, date, amount } });
            notifySuccess('Отпускные выплачены');
          }}
        />
      ) : null}

      <ConfirmDialog
        open={confirm !== null}
        title={
          confirm?.kind === 'approve'
            ? 'Утвердить отпускные?'
            : confirm?.kind === 'cancel'
              ? 'Отменить отпускные?'
              : 'Удалить черновик отпускных?'
        }
        message={
          confirm?.kind === 'approve'
            ? `Расчёт отпускных для ${confirm.item.employeeName} будет утверждён. После утверждения можно выплатить сумму к выплате.`
            : confirm?.kind === 'cancel'
              ? `Расчёт отпускных для ${confirm.item.employeeName} будет отменён и исключён из расчёта ФОТ.`
              : `Черновик отпускных для ${confirm?.item.employeeName ?? ''} будет удалён безвозвратно.`
        }
        confirmLabel={confirm?.kind === 'approve' ? 'Утвердить' : confirm?.kind === 'cancel' ? 'Отменить' : 'Удалить'}
        danger={confirm?.kind !== 'approve'}
        loading={loadingConfirm}
        onConfirm={() => void runConfirm()}
        onClose={() => setConfirm(null)}
      />
    </div>
  );
}

/* ===== Пособия ===== */

function BenefitCreateDialog({
  open,
  employeeId,
  onClose,
}: {
  open: boolean;
  employeeId?: number;
  onClose: () => void;
}) {
  const employeesQuery = useAllEmployeesQuery(open);
  const createMutation = useCreateBenefitMutation();
  const previewMutation = usePreviewBenefitMutation();
  const [emp, setEmp] = useState(employeeId ? String(employeeId) : '');
  const [kind, setKind] = useState<BenefitKind>('maternity');
  const [mode, setMode] = useState<BenefitMode>('informational');
  const [startDate, setStartDate] = useState(today());
  const [endDate, setEndDate] = useState('');
  const [maternityCase, setMaternityCase] = useState('normal');
  const [childOrder, setChildOrder] = useState('1');
  const [manualAmount, setManualAmount] = useState('');
  const [preview, setPreview] = useState<Record<string, unknown> | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [saving, setSaving] = useState(false);

  const buildPayload = () => {
    const nextErrors: Record<string, string> = {};
    if (emp === '') nextErrors.employee = 'Выберите сотрудника';
    if (!startDate) nextErrors.dates = 'Укажите дату начала';
    if (endDate !== '' && !isRangeValid(startDate, endDate)) {
      nextErrors.dates = 'Дата окончания не может быть раньше даты начала';
    }
    const manualAmountKopecks = parseMoney(manualAmount);
    if (manualAmount.trim() !== '' && manualAmountKopecks === null) {
      nextErrors.manualAmount = 'Введите сумму в рублях, например 10000 или 10000,50';
    }
    const childOrderValue = parseOptInt(childOrder);
    if (childOrderValue === null || childOrderValue < 1) {
      nextErrors.childOrder = 'Порядок ребёнка — целое число от 1';
    }
    setErrors(nextErrors);
    if (Object.keys(nextErrors).length > 0) return null;
    return {
      employeeId: Number(emp),
      kind,
      mode,
      startDate,
      endDate: endDate.trim() === '' ? null : endDate.trim(),
      maternityCase: kind === 'maternity' ? maternityCase : null,
      childOrder: childOrderValue ?? 1,
      manualAmountKopecks,
    };
  };

  const previewCalc = async (): Promise<void> => {
    setError(null);
    const payload = buildPayload();
    if (!payload) return;
    try {
      setPreview(await previewMutation.mutateAsync(payload));
    } catch (previewError) {
      setPreview(null);
      setError(humanizePayrollError(previewError, 'Не удалось рассчитать пособие').message);
    }
  };

  const save = async (): Promise<void> => {
    setError(null);
    const payload = buildPayload();
    if (!payload) return;
    setSaving(true);
    try {
      await createMutation.mutateAsync(payload);
      notifySuccess('Черновик пособия создан');
      onClose();
    } catch (saveError) {
      setError(humanizePayrollError(saveError, 'Не удалось создать пособие').message);
    } finally {
      setSaving(false);
    }
  };

  const currency = typeof preview?.currency === 'string' ? preview.currency : 'RUB';

  return (
    <Dialog open={open} onClose={onClose} size="l" qa="benefit-create-dialog">
      <Dialog.Header caption="Новое пособие" />
      <Dialog.Body>
        <div className={styles.formStack}>
          {error ? (
            <PayrollNotice tone="danger" role="alert">
              {error}
            </PayrollNotice>
          ) : null}
          <PayrollField label="Сотрудник" htmlFor="benefit-employee" error={errors.employee} required>
            <EmployeeSearchSelect
              id="benefit-employee"
              employees={employeesQuery.data ?? []}
              value={emp}
              onChange={(value) => setEmp(value)}
              errorMessage={errors.employee}
              qa="benefit-employee"
            />
          </PayrollField>
          <div className={styles.grid3}>
            <PayrollField label="Вид пособия" htmlFor="benefit-kind" required>
              <Select
                id="benefit-kind"
                width="max"
                value={[kind]}
                options={[
                  { value: 'maternity', content: BENEFIT_KIND_LABEL.maternity },
                  { value: 'childcare', content: BENEFIT_KIND_LABEL.childcare },
                ]}
                onUpdate={(value) => setKind((value[0] ?? 'maternity') as BenefitKind)}
              />
            </PayrollField>
            <PayrollField
              label="Режим расчёта"
              htmlFor="benefit-mode"
              hint="Информационно — без расходов и налогов; выплата работодателем — с выплатой и налогами"
            >
              <Select
                id="benefit-mode"
                width="max"
                value={[mode]}
                options={[
                  { value: 'informational', content: BENEFIT_MODE_LABEL.informational },
                  { value: 'employer_paid', content: BENEFIT_MODE_LABEL.employer_paid },
                ]}
                onUpdate={(value) => setMode((value[0] ?? 'informational') as BenefitMode)}
              />
            </PayrollField>
            <PayrollField label="Порядок ребёнка" htmlFor="benefit-child-order" error={errors.childOrder}>
              <TextInput
                id="benefit-child-order"
                value={childOrder}
                onUpdate={setChildOrder}
                controlProps={{ inputMode: 'numeric' }}
                validationState={errors.childOrder ? 'invalid' : undefined}
              />
            </PayrollField>
          </div>
          <div className={styles.grid3}>
            <PayrollField label="Дата начала" htmlFor="benefit-start" error={errors.dates} required>
              <DatePicker
                format={UI_DATE_FORMAT}
                value={fromApiDate(startDate)}
                onUpdate={(value) => {
                  if (value) setStartDate(toApiDate(value));
                }}
              />
            </PayrollField>
            <PayrollField label="Дата окончания" htmlFor="benefit-end" hint="Необязательно">
              <DatePicker
                format={UI_DATE_FORMAT}
                value={fromApiDate(endDate)}
                onUpdate={(value) => {
                  if (value) setEndDate(toApiDate(value));
                }}
              />
            </PayrollField>
            {kind === 'maternity' ? (
              <PayrollField label="Течение беременности" htmlFor="benefit-maternity-case">
                <Select
                  id="benefit-maternity-case"
                  width="max"
                  value={[maternityCase]}
                  options={[
                    { value: 'normal', content: 'Обычные роды (140 дней)' },
                    { value: 'complicated', content: 'Осложнённые роды (156 дней)' },
                    { value: 'multiple', content: 'Многоплодная беременность (194 дня)' },
                  ]}
                  onUpdate={(value) => setMaternityCase(value[0] ?? 'normal')}
                />
              </PayrollField>
            ) : null}
          </div>
          <div className={styles.grid2}>
            <PayrollField
              label="Ручная сумма пособия"
              htmlFor="benefit-manual-amount"
              error={errors.manualAmount}
              hint="Необязательно. Используется вместо автоматического расчёта."
            >
              <TextInput
                id="benefit-manual-amount"
                value={manualAmount}
                onUpdate={setManualAmount}
                endContent={<span aria-hidden>₽</span>}
                controlProps={{ inputMode: 'decimal', style: { textAlign: 'right' } }}
                validationState={errors.manualAmount ? 'invalid' : undefined}
              />
            </PayrollField>
            <div className={styles.field} style={{ justifyContent: 'flex-end' }}>
              <Button
                view="outlined"
                onClick={() => void previewCalc()}
                loading={previewMutation.isPending}
                qa="benefit-preview-button"
              >
                Рассчитать
              </Button>
            </div>
          </div>
          {preview ? (
            <div className={styles.card} data-qa="benefit-preview">
              <div className={styles.cardHeader}>
                <span className={styles.cardTitle}>Предварительный расчёт</span>
                <PayrollBadge tone="info">Черновик</PayrollBadge>
              </div>
              <div className={styles.detailGrid}>
                <div className={styles.metricBox}>
                  <span className={styles.metricLabel}>Начислено</span>
                  <span className={styles.metricValue}>{moneyValue(preview.grossAmount, currency)}</span>
                </div>
                <div className={styles.metricBox}>
                  <span className={styles.metricLabel}>Информационно (СФР)</span>
                  <span className={styles.metricValue}>
                    {moneyValue(preview.informationalAmount, currency)}
                  </span>
                </div>
                <div className={styles.metricBox}>
                  <span className={styles.metricLabel}>Работодатель</span>
                  <span className={styles.metricValue}>
                    {moneyValue(preview.employerAmount, currency)}
                  </span>
                </div>
                <div className={styles.metricBox}>
                  <span className={styles.metricLabel}>НДФЛ</span>
                  <span className={styles.metricValue}>{moneyValue(preview.ndfl, currency)}</span>
                </div>
                <div className={styles.metricBox}>
                  <span className={styles.metricLabel}>К выплате</span>
                  <span className={styles.metricValue}>
                    {moneyValue(preview.payableAmount, currency)}
                  </span>
                </div>
              </div>
              <WarningsList
                warnings={
                  Array.isArray(preview.warnings)
                    ? preview.warnings.filter((item): item is string => typeof item === 'string')
                    : []
                }
              />
            </div>
          ) : null}
        </div>
      </Dialog.Body>
      <Dialog.Footer
        onClickButtonCancel={onClose}
        onClickButtonApply={() => void save()}
        textButtonCancel="Отмена"
        textButtonApply="Сохранить черновик"
        loading={saving}
        propsButtonApply={{ view: 'action', qa: 'benefit-save-button' }}
      />
    </Dialog>
  );
}

export function BenefitsPanel({ employeeId }: { employeeId?: number }) {
  const employeesQuery = useAllEmployeesQuery(employeeId === undefined);
  const [status, setStatus] = useState('all');
  const [employee, setEmployee] = useState(employeeId ? String(employeeId) : 'all');
  const [page, setPage] = useState(1);
  const [perPage, setPerPage] = useState(20);
  const [createOpen, setCreateOpen] = useState(false);
  const [paying, setPaying] = useState<{ id: number; name: string; amount: number; currency: string } | null>(null);
  const [confirm, setConfirm] = useState<Stage8Confirm<EmployeeBenefit> | null>(null);

  const effectiveEmployee = employeeId ?? (employee === 'all' ? null : Number(employee));
  const query = useBenefitsQuery(
    { employeeId: effectiveEmployee, status: status === 'all' ? null : status },
    page,
    perPage,
  );
  const approve = useApproveBenefitMutation();
  const cancel = useCancelBenefitMutation();
  const remove = useDeleteBenefitMutation();
  const pay = usePayBenefitMutation();
  const items = query.data?.items ?? [];
  const filterCount = (status !== 'all' ? 1 : 0) + (employeeId === undefined && employee !== 'all' ? 1 : 0);
  const resetFilters = (): void => {
    setStatus('all');
    if (employeeId === undefined) setEmployee('all');
    setPage(1);
  };

  const runConfirm = async (): Promise<void> => {
    if (!confirm) return;
    const { kind, item } = confirm;
    try {
      if (kind === 'approve') {
        await approve.mutateAsync(item.id);
        notifySuccess('Пособие утверждено', item.employeeName);
      } else if (kind === 'cancel') {
        await cancel.mutateAsync(item.id);
        notifySuccess('Пособие отменено', item.employeeName);
      } else {
        await remove.mutateAsync(item.id);
        notifySuccess('Черновик пособия удалён', item.employeeName);
      }
      setConfirm(null);
    } catch (error) {
      setConfirm(null);
      const human = humanizePayrollError(error, 'Операция не выполнена');
      notifyError(human.title, human.message);
    }
  };

  const loadingConfirm = approve.isPending || cancel.isPending || remove.isPending;

  return (
    <div className={styles.panel} data-qa="benefits-panel">
      <div className={styles.sectionHeader}>
        <div className={styles.stack} style={{ gap: 2 }}>
          <h2 className={styles.sectionTitle}>Пособия</h2>
          <span className={styles.hint}>
            Беременность и роды, уход за ребёнком до 1,5 лет. Информационные пособия СФР не входят в расходы
            работодателя.
          </span>
        </div>
        <Button view="action" onClick={() => setCreateOpen(true)} qa="benefit-create-button">
          <Button.Icon>
            <Plus width={16} height={16} aria-hidden />
          </Button.Icon>
          Новое пособие
        </Button>
      </div>

      <div className={styles.toolbar}>
        {employeeId === undefined ? (
          <EmployeeSearchSelect
            employees={employeesQuery.data ?? []}
            value={employee}
            onChange={(value) => {
              setEmployee(value || 'all');
              setPage(1);
            }}
            includeAll
            label="Сотрудник"
            width={300}
            qa="benefit-filter-employee"
          />
        ) : null}
        <Select
          label="Статус"
          width={200}
          value={[status]}
          options={STATUS_OPTIONS}
          onUpdate={(value) => {
            setStatus(value[0] ?? 'all');
            setPage(1);
          }}
          qa="benefit-filter-status"
        />
        {filterCount > 0 ? (
          <Button view="flat" onClick={resetFilters}>
            Сбросить фильтры
          </Button>
        ) : null}
      </div>

      {query.isLoading ? (
        <TableSkeleton rows={4} columns={4} label="Загрузка пособий" />
      ) : query.isError ? (
        <ErrorState
          message="Не удалось загрузить пособия. Проверьте соединение и повторите попытку."
          onRetry={() => void query.refetch()}
        />
      ) : items.length === 0 ? (
        <PayrollEmptyState
          title={filterCount > 0 ? 'Пособия не найдены' : 'Пособий пока нет'}
          description={
            filterCount > 0
              ? 'Измените фильтры или сбросьте их, чтобы увидеть все пособия.'
              : 'Создайте расчёт пособия по беременности и родам или уходу за ребёнком.'
          }
          action={
            filterCount > 0 ? (
              <Button view="outlined" onClick={resetFilters}>
                Сбросить фильтры
              </Button>
            ) : (
              <Button view="action" onClick={() => setCreateOpen(true)}>
                Новое пособие
              </Button>
            )
          }
          qa="benefits-empty"
        />
      ) : (
        <>
          <div className={styles.list}>
            {items.map((item) => (
              <article key={item.id} className={styles.card} data-qa={`benefit-card-${item.id}`}>
                <div className={styles.cardHeader}>
                  <div className={styles.stack} style={{ gap: 2 }}>
                    <span className={styles.cardTitle}>
                      {item.employeeName} · {item.kindLabel} · {formatDateRu(item.startDate)}
                      {item.endDate ? ` — ${formatDateRu(item.endDate)}` : ''}
                    </span>
                    <span className={styles.hint}>
                      {item.isInformational ? 'Информационно — СФР' : 'Выплата работодателем'} ·{' '}
                      {formatKopecks(item.payableAmount, item.currency)} к выплате
                    </span>
                  </div>
                  <div className={styles.cardActions}>
                    <PayrollBadge tone={item.isInformational ? 'info' : 'success'}>
                      {item.isInformational ? 'Информационно · СФР' : 'Выплата работодателем'}
                    </PayrollBadge>
                    <StatusBadge status={item.status} label={item.statusLabel} />
                  </div>
                </div>
                <div className={styles.detailGrid}>
                  <div className={styles.metricBox}>
                    <span className={styles.metricLabel}>Всего</span>
                    <span className={styles.metricValue}>{formatKopecks(item.grossAmount, item.currency)}</span>
                  </div>
                  <div className={styles.metricBox}>
                    <span className={styles.metricLabel}>Информационно (СФР)</span>
                    <span className={styles.metricValue}>
                      {formatKopecks(item.informationalAmount, item.currency)}
                    </span>
                  </div>
                  <div className={styles.metricBox}>
                    <span className={styles.metricLabel}>Работодатель</span>
                    <span className={styles.metricValue}>
                      {formatKopecks(item.employerAmount, item.currency)}
                    </span>
                  </div>
                  <div className={styles.metricBox}>
                    <span className={styles.metricLabel}>НДФЛ</span>
                    <span className={styles.metricValue}>{formatKopecks(item.ndfl, item.currency)}</span>
                  </div>
                  <div className={styles.metricBox}>
                    <span className={styles.metricLabel}>К выплате</span>
                    <span className={styles.metricValue}>
                      {formatKopecks(item.payableAmount, item.currency)}
                    </span>
                  </div>
                  <div className={styles.metricBox}>
                    <span className={styles.metricLabel}>Месяцев в графике</span>
                    <span className={styles.metricValue}>{item.accruals.length}</span>
                  </div>
                </div>
                <WarningsList warnings={item.warnings} />
                <div className={styles.cardActions}>
                  {item.status === 'draft' ? (
                    <>
                      <Button size="s" view="action" onClick={() => setConfirm({ kind: 'approve', item })}>
                        Утвердить
                      </Button>
                      <Button size="s" view="outlined-danger" onClick={() => setConfirm({ kind: 'delete', item })}>
                        Удалить
                      </Button>
                    </>
                  ) : null}
                  {item.status === 'approved' && !item.isInformational ? (
                    <Button
                      size="s"
                      view="action"
                      onClick={() =>
                        setPaying({ id: item.id, name: item.employeeName, amount: item.payableAmount, currency: item.currency })
                      }
                    >
                      Выплатить
                    </Button>
                  ) : null}
                  {item.status === 'draft' || item.status === 'approved' ? (
                    <Button size="s" view="outlined" onClick={() => setConfirm({ kind: 'cancel', item })}>
                      Отменить
                    </Button>
                  ) : null}
                </div>
              </article>
            ))}
          </div>
          <DataPagination
            page={query.data}
            onPageChange={(nextPage, nextPerPage) => {
              setPage(nextPage);
              setPerPage(nextPerPage);
            }}
          />
        </>
      )}

      {createOpen ? (
        <BenefitCreateDialog open employeeId={employeeId} onClose={() => setCreateOpen(false)} />
      ) : null}
      {paying ? (
        <AccrualPayDialog
          open
          title={`Выплата пособия · ${paying.name}`}
          amount={paying.amount}
          currency={paying.currency}
          onClose={() => setPaying(null)}
          onPay={async (walletId, date, amount) => {
            await pay.mutateAsync({ id: paying.id, payload: { walletId, date, amount } });
            notifySuccess('Пособие выплачено');
          }}
        />
      ) : null}

      <ConfirmDialog
        open={confirm !== null}
        title={
          confirm?.kind === 'approve'
            ? 'Утвердить пособие?'
            : confirm?.kind === 'cancel'
              ? 'Отменить пособие?'
              : 'Удалить черновик пособия?'
        }
        message={
          confirm?.kind === 'approve'
            ? `Расчёт пособия для ${confirm.item.employeeName} будет утверждён.`
            : confirm?.kind === 'cancel'
              ? `Пособие для ${confirm.item.employeeName} будет отменено и исключено из расчёта.`
              : `Черновик пособия для ${confirm?.item.employeeName ?? ''} будет удалён безвозвратно.`
        }
        confirmLabel={confirm?.kind === 'approve' ? 'Утвердить' : confirm?.kind === 'cancel' ? 'Отменить' : 'Удалить'}
        danger={confirm?.kind !== 'approve'}
        loading={loadingConfirm}
        onConfirm={() => void runConfirm()}
        onClose={() => setConfirm(null)}
      />
    </div>
  );
}

/* ===== Расчёт при увольнении ===== */

function SeveranceCreateDialog({
  open,
  employeeId,
  prefillOrderId,
  prefillDate,
  onClose,
}: {
  open: boolean;
  employeeId?: number;
  prefillOrderId?: number | null;
  prefillDate?: string | null;
  onClose: () => void;
}) {
  const employeesQuery = useAllEmployeesQuery(open);
  const createMutation = useCreateSeveranceMutation();
  const previewMutation = usePreviewSeveranceMutation();
  const [emp, setEmp] = useState(employeeId ? String(employeeId) : '');
  const [terminationDate, setTerminationDate] = useState(prefillDate || today());
  const [severanceDays, setSeveranceDays] = useState('');
  const [unusedDays, setUnusedDays] = useState('');
  const [preview, setPreview] = useState<Record<string, unknown> | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [saving, setSaving] = useState(false);

  const buildPayload = () => {
    const nextErrors: Record<string, string> = {};
    if (emp === '') nextErrors.employee = 'Выберите сотрудника';
    if (!terminationDate) nextErrors.date = 'Укажите дату увольнения';
    if (severanceDays.trim() !== '' && (parseOptInt(severanceDays) === null || (parseOptInt(severanceDays) ?? 0) <= 0)) {
      nextErrors.severanceDays = 'Количество дней должно быть целым положительным числом';
    }
    if (unusedDays.trim() !== '' && parseOptInt(unusedDays) === null) {
      nextErrors.unusedDays = 'Количество дней должно быть целым неотрицательным числом';
    }
    setErrors(nextErrors);
    if (Object.keys(nextErrors).length > 0) return null;
    return {
      employeeId: Number(emp),
      terminationDate: terminationDate.trim() === '' ? null : terminationDate.trim(),
      terminationHrOrderId: prefillOrderId ?? null,
      severanceDays: severanceDays.trim() === '' ? null : parseOptInt(severanceDays),
      unusedVacationDays: unusedDays.trim() === '' ? null : parseOptInt(unusedDays),
    };
  };

  const previewCalc = async (): Promise<void> => {
    setError(null);
    const payload = buildPayload();
    if (!payload) return;
    try {
      setPreview(await previewMutation.mutateAsync(payload));
    } catch (previewError) {
      setPreview(null);
      setError(humanizePayrollError(previewError, 'Не удалось рассчитать выплату').message);
    }
  };

  const save = async (): Promise<void> => {
    setError(null);
    const payload = buildPayload();
    if (!payload) return;
    setSaving(true);
    try {
      await createMutation.mutateAsync(payload);
      notifySuccess('Черновик расчёта при увольнении создан');
      onClose();
    } catch (saveError) {
      setError(humanizePayrollError(saveError, 'Не удалось создать расчёт').message);
    } finally {
      setSaving(false);
    }
  };

  const currency = typeof preview?.currency === 'string' ? preview.currency : 'RUB';
  const unusedSource =
    preview?.unusedVacationDaysSource === 'manual'
      ? 'указано вручную'
      : preview?.unusedVacationDaysSource === 'derived'
        ? 'рассчитано автоматически'
        : null;

  return (
    <Dialog open={open} onClose={onClose} size="l" qa="severance-create-dialog">
      <Dialog.Header caption="Расчёт при увольнении" />
      <Dialog.Body>
        <div className={styles.formStack}>
          {error ? (
            <PayrollNotice tone="danger" role="alert">
              {error}
            </PayrollNotice>
          ) : null}
          <PayrollField label="Сотрудник" htmlFor="severance-employee" error={errors.employee} required>
            <EmployeeSearchSelect
              id="severance-employee"
              employees={employeesQuery.data ?? []}
              value={emp}
              onChange={(value) => setEmp(value)}
              errorMessage={errors.employee}
              qa="severance-employee"
            />
          </PayrollField>
          <div className={styles.grid3}>
            <PayrollField label="Дата увольнения" htmlFor="severance-date" error={errors.date} required>
              <DatePicker
                format={UI_DATE_FORMAT}
                value={fromApiDate(terminationDate)}
                onUpdate={(value) => {
                  if (value) setTerminationDate(toApiDate(value));
                }}
              />
            </PayrollField>
            <PayrollField
              label="Дней выходного пособия"
              htmlFor="severance-days"
              error={errors.severanceDays}
              hint="Пусто — значение из политики ФОТ"
            >
              <TextInput
                id="severance-days"
                value={severanceDays}
                onUpdate={setSeveranceDays}
                controlProps={{ inputMode: 'numeric' }}
                validationState={errors.severanceDays ? 'invalid' : undefined}
              />
            </PayrollField>
            <PayrollField
              label="Дней неиспользованного отпуска"
              htmlFor="severance-unused-days"
              error={errors.unusedDays}
              hint="Пусто — рассчитается автоматически по отпускам"
            >
              <TextInput
                id="severance-unused-days"
                value={unusedDays}
                onUpdate={setUnusedDays}
                controlProps={{ inputMode: 'numeric' }}
                validationState={errors.unusedDays ? 'invalid' : undefined}
              />
            </PayrollField>
          </div>
          <div className={styles.cardActions}>
            <Button
              view="outlined"
              onClick={() => void previewCalc()}
              loading={previewMutation.isPending}
              qa="severance-preview-button"
            >
              Рассчитать
            </Button>
            {prefillOrderId ? (
              <span className={styles.hint}>
                Данные приказа об увольнении учтены автоматически.
              </span>
            ) : null}
          </div>
          {preview ? (
            <div className={styles.card} data-qa="severance-preview">
              <div className={styles.cardHeader}>
                <span className={styles.cardTitle}>Предварительный расчёт</span>
                <PayrollBadge tone="info">Черновик</PayrollBadge>
              </div>
              <div className={styles.detailGrid}>
                <div className={styles.metricBox}>
                  <span className={styles.metricLabel}>Выходное пособие</span>
                  <span className={styles.metricValue}>
                    {moneyValue(preview.severanceAmountKopecks, currency)}
                  </span>
                </div>
                <div className={styles.metricBox}>
                  <span className={styles.metricLabel}>Компенсация отпуска</span>
                  <span className={styles.metricValue}>
                    {moneyValue(preview.vacationCompensationKopecks, currency)}
                  </span>
                </div>
                <div className={styles.metricBox}>
                  <span className={styles.metricLabel}>Освобождено от НДФЛ</span>
                  <span className={styles.metricValue}>
                    {moneyValue(preview.exemptAmountKopecks, currency)}
                  </span>
                </div>
                <div className={styles.metricBox}>
                  <span className={styles.metricLabel}>НДФЛ</span>
                  <span className={styles.metricValue}>{moneyValue(preview.ndfl, currency)}</span>
                </div>
                <div className={styles.metricBox}>
                  <span className={styles.metricLabel}>К выплате</span>
                  <span className={styles.metricValue}>
                    {moneyValue(preview.payableAmount, currency)}
                  </span>
                </div>
                <div className={styles.metricBox}>
                  <span className={styles.metricLabel}>Дней отпуска</span>
                  <span className={styles.metricValue}>
                    {String(preview.unusedVacationDays ?? 0)}
                    {unusedSource ? ` (${unusedSource})` : ''}
                  </span>
                </div>
              </div>
              <WarningsList
                warnings={
                  Array.isArray(preview.warnings)
                    ? preview.warnings.filter((item): item is string => typeof item === 'string')
                    : []
                }
              />
            </div>
          ) : null}
        </div>
      </Dialog.Body>
      <Dialog.Footer
        onClickButtonCancel={onClose}
        onClickButtonApply={() => void save()}
        textButtonCancel="Отмена"
        textButtonApply="Сохранить черновик"
        loading={saving}
        propsButtonApply={{ view: 'action', qa: 'severance-save-button' }}
      />
    </Dialog>
  );
}

export function SeverancePanel({ employeeId }: { employeeId?: number }) {
  const employeesQuery = useAllEmployeesQuery(employeeId === undefined);
  const ordersQuery = useHrOrdersQuery(employeeId ?? 0, employeeId !== undefined);
  const [status, setStatus] = useState('all');
  const [employee, setEmployee] = useState(employeeId ? String(employeeId) : 'all');
  const [page, setPage] = useState(1);
  const [perPage, setPerPage] = useState(20);
  const [createOpen, setCreateOpen] = useState(false);
  const [paying, setPaying] = useState<{ id: number; name: string; amount: number; currency: string } | null>(null);
  const [confirm, setConfirm] = useState<Stage8Confirm<SeveranceCalculation> | null>(null);

  const effectiveEmployee = employeeId ?? (employee === 'all' ? null : Number(employee));
  const query = useSeverancesQuery(
    { employeeId: effectiveEmployee, status: status === 'all' ? null : status },
    page,
    perPage,
  );
  const approve = useApproveSeveranceMutation();
  const cancel = useCancelSeveranceMutation();
  const remove = useDeleteSeveranceMutation();
  const pay = usePaySeveranceMutation();
  const employeeOptions = employeesQuery.data ?? [];

  const latestTerminationOrder = useMemo(() => {
    const orders = ordersQuery.data ?? [];
    return [...orders].reverse().find((order) => order.type === 'termination') ?? null;
  }, [ordersQuery.data]);
  const prefillDate =
    typeof latestTerminationOrder?.payload.terminationDate === 'string'
      ? latestTerminationOrder.payload.terminationDate
      : latestTerminationOrder?.date ?? null;

  const items = query.data?.items ?? [];
  const filterCount = (status !== 'all' ? 1 : 0) + (employeeId === undefined && employee !== 'all' ? 1 : 0);
  const resetFilters = (): void => {
    setStatus('all');
    if (employeeId === undefined) setEmployee('all');
    setPage(1);
  };

  const runConfirm = async (): Promise<void> => {
    if (!confirm) return;
    const { kind, item } = confirm;
    try {
      if (kind === 'approve') {
        await approve.mutateAsync(item.id);
        notifySuccess('Расчёт при увольнении утверждён', item.employeeName);
      } else if (kind === 'cancel') {
        await cancel.mutateAsync(item.id);
        notifySuccess('Расчёт при увольнении отменён', item.employeeName);
      } else {
        await remove.mutateAsync(item.id);
        notifySuccess('Черновик расчёта удалён', item.employeeName);
      }
      setConfirm(null);
    } catch (error) {
      setConfirm(null);
      const human = humanizePayrollError(error, 'Операция не выполнена');
      notifyError(human.title, human.message);
    }
  };

  const loadingConfirm = approve.isPending || cancel.isPending || remove.isPending;

  return (
    <div className={styles.panel} data-qa="severance-panel">
      <div className={styles.sectionHeader}>
        <div className={styles.stack} style={{ gap: 2 }}>
          <h2 className={styles.sectionTitle}>Расчёт при увольнении</h2>
          <span className={styles.hint}>
            Выходное пособие, компенсация неиспользованного отпуска и налоги. Суммы освобождения учитываются
            автоматически по политике ФОТ.
          </span>
        </div>
        <Button view="action" onClick={() => setCreateOpen(true)} qa="severance-create-button">
          <Button.Icon>
            <Plus width={16} height={16} aria-hidden />
          </Button.Icon>
          Расчёт при увольнении
        </Button>
      </div>

      {latestTerminationOrder ? (
        <PayrollNotice tone="info">
          Найден приказ об увольнении от {formatDateRu(latestTerminationOrder.date)} — поля расчёта заполнятся
          автоматически.
        </PayrollNotice>
      ) : null}

      <div className={styles.toolbar}>
        {employeeId === undefined ? (
          <EmployeeSearchSelect
            employees={employeeOptions}
            value={employee}
            onChange={(value) => {
              setEmployee(value || 'all');
              setPage(1);
            }}
            includeAll
            label="Сотрудник"
            width={300}
            qa="severance-filter-employee"
          />
        ) : null}
        <Select
          label="Статус"
          width={200}
          value={[status]}
          options={STATUS_OPTIONS}
          onUpdate={(value) => {
            setStatus(value[0] ?? 'all');
            setPage(1);
          }}
          qa="severance-filter-status"
        />
        {filterCount > 0 ? (
          <Button view="flat" onClick={resetFilters}>
            Сбросить фильтры
          </Button>
        ) : null}
      </div>

      {query.isLoading ? (
        <TableSkeleton rows={4} columns={4} label="Загрузка расчётов при увольнении" />
      ) : query.isError ? (
        <ErrorState
          message="Не удалось загрузить расчёты при увольнении. Проверьте соединение и повторите попытку."
          onRetry={() => void query.refetch()}
        />
      ) : items.length === 0 ? (
        <PayrollEmptyState
          title={filterCount > 0 ? 'Расчёты не найдены' : 'Расчётов пока нет'}
          description={
            filterCount > 0
              ? 'Измените фильтры или сбросьте их, чтобы увидеть все расчёты при увольнении.'
              : 'Создайте расчёт при увольнении — выходное пособие и компенсация отпуска рассчитаются автоматически.'
          }
          action={
            filterCount > 0 ? (
              <Button view="outlined" onClick={resetFilters}>
                Сбросить фильтры
              </Button>
            ) : (
              <Button view="action" onClick={() => setCreateOpen(true)}>
                Расчёт при увольнении
              </Button>
            )
          }
          qa="severance-empty"
        />
      ) : (
        <>
          <div className={styles.list}>
            {items.map((item) => (
              <article key={item.id} className={styles.card} data-qa={`severance-card-${item.id}`}>
                <div className={styles.cardHeader}>
                  <div className={styles.stack} style={{ gap: 2 }}>
                    <span className={styles.cardTitle}>
                      {item.employeeName} · увольнение {formatDateRu(item.terminationDate)}
                    </span>
                    <span className={styles.hint}>
                      Выходное пособие {formatKopecks(item.severanceAmountKopecks, item.currency)} · компенсация{' '}
                      {formatKopecks(item.vacationCompensationKopecks, item.currency)} ({item.unusedVacationDays} дн.)
                    </span>
                  </div>
                  <StatusBadge status={item.status} label={item.statusLabel} />
                </div>
                <div className={styles.detailGrid}>
                  <div className={styles.metricBox}>
                    <span className={styles.metricLabel}>Освобождено от НДФЛ</span>
                    <span className={styles.metricValue}>
                      {formatKopecks(item.exemptAmountKopecks, item.currency)}
                    </span>
                  </div>
                  <div className={styles.metricBox}>
                    <span className={styles.metricLabel}>НДФЛ</span>
                    <span className={styles.metricValue}>{formatKopecks(item.ndfl, item.currency)}</span>
                  </div>
                  <div className={styles.metricBox}>
                    <span className={styles.metricLabel}>Взносы</span>
                    <span className={styles.metricValue}>
                      {formatKopecks(item.contributions, item.currency)}
                    </span>
                  </div>
                  <div className={styles.metricBox}>
                    <span className={styles.metricLabel}>К выплате</span>
                    <span className={styles.metricValue}>
                      {formatKopecks(item.payableAmount, item.currency)}
                    </span>
                  </div>
                </div>
                <WarningsList warnings={item.warnings} />
                <div className={styles.cardActions}>
                  {item.status === 'draft' ? (
                    <>
                      <Button size="s" view="action" onClick={() => setConfirm({ kind: 'approve', item })}>
                        Утвердить
                      </Button>
                      <Button size="s" view="outlined-danger" onClick={() => setConfirm({ kind: 'delete', item })}>
                        Удалить
                      </Button>
                    </>
                  ) : null}
                  {item.status === 'approved' ? (
                    <Button
                      size="s"
                      view="action"
                      onClick={() =>
                        setPaying({ id: item.id, name: item.employeeName, amount: item.payableAmount, currency: item.currency })
                      }
                    >
                      Выплатить
                    </Button>
                  ) : null}
                  {item.status === 'draft' || item.status === 'approved' ? (
                    <Button size="s" view="outlined" onClick={() => setConfirm({ kind: 'cancel', item })}>
                      Отменить
                    </Button>
                  ) : null}
                </div>
              </article>
            ))}
          </div>
          <DataPagination
            page={query.data}
            onPageChange={(nextPage, nextPerPage) => {
              setPage(nextPage);
              setPerPage(nextPerPage);
            }}
          />
        </>
      )}

      {createOpen ? (
        <SeveranceCreateDialog
          open
          employeeId={employeeId}
          prefillOrderId={latestTerminationOrder?.id ?? null}
          prefillDate={prefillDate}
          onClose={() => setCreateOpen(false)}
        />
      ) : null}
      {paying ? (
        <AccrualPayDialog
          open
          title={`Выплата при увольнении · ${paying.name}`}
          amount={paying.amount}
          currency={paying.currency}
          onClose={() => setPaying(null)}
          onPay={async (walletId, date, amount) => {
            await pay.mutateAsync({ id: paying.id, payload: { walletId, date, amount } });
            notifySuccess('Расчёт выплачен');
          }}
        />
      ) : null}

      <ConfirmDialog
        open={confirm !== null}
        title={
          confirm?.kind === 'approve'
            ? 'Утвердить расчёт при увольнении?'
            : confirm?.kind === 'cancel'
              ? 'Отменить расчёт при увольнении?'
              : 'Удалить черновик расчёта?'
        }
        message={
          confirm?.kind === 'approve'
            ? `Расчёт при увольнении для ${confirm.item.employeeName} будет утверждён.`
            : confirm?.kind === 'cancel'
              ? `Расчёт при увольнении для ${confirm.item.employeeName} будет отменён.`
              : `Черновик расчёта для ${confirm?.item.employeeName ?? ''} будет удалён безвозвратно.`
        }
        confirmLabel={confirm?.kind === 'approve' ? 'Утвердить' : confirm?.kind === 'cancel' ? 'Отменить' : 'Удалить'}
        danger={confirm?.kind !== 'approve'}
        loading={loadingConfirm}
        onConfirm={() => void runConfirm()}
        onClose={() => setConfirm(null)}
      />
    </div>
  );
}
