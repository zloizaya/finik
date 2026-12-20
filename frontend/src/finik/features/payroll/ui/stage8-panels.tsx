'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useMemo, useState } from 'react';
import { Button, Dialog, Label, Select, Text, TextInput } from '@gravity-ui/uikit';
import { formatDateRu, today } from '../../../shared/lib/date';
import { triggerBlobDownload } from '../../../shared/lib/download';
import { asKopecks, formatKopecks as formatKopecksRaw, parseRublesInput } from '../../../shared/lib/money';

function fmt(value: unknown, currency = 'RUB'): string {
  return formatKopecksRaw(asKopecks(Number(value ?? 0)), currency);
}
import { notifyError, notifySuccess } from '../../../shared/lib/toasts';
import { DataPagination, EmptyState, ErrorState, SectionLoader } from '../../../shared/ui';
import { useAllEmployeesQuery } from '../api/payroll-api';
import { useWalletsQuery } from '../../wallets/api/wallet-api';
import { useHrOrdersQuery } from '../../employee/api/employee-hr-api';
import {
  downloadEnforcementRegister,
  downloadPayrollReportExport,
  useApproveBenefitMutation,
  useApproveSeveranceMutation,
  useApproveVacationMutation,
  useBenefitsQuery,
  useCancelBenefitMutation,
  useCancelSeveranceMutation,
  useCancelVacationMutation,
  useCreateBenefitMutation,
  useCreateEnforcementDocumentMutation,
  useCreateSeveranceMutation,
  useCreateVacationMutation,
  useDeleteBenefitMutation,
  useDeleteEnforcementDocumentMutation,
  useDeleteSeveranceMutation,
  useDeleteVacationMutation,
  useEnforcementDocumentsQuery,
  useEnforcementWithholdingsQuery,
  useExport2NdflMutation,
  useExport6NdflMutation,
  useNdfl2ReportQuery,
  useNdfl6ReportQuery,
  usePayBenefitMutation,
  usePaySeveranceMutation,
  usePayVacationMutation,
  usePayrollReportExportsQuery,
  usePreviewBenefitMutation,
  usePreviewSeveranceMutation,
  usePreviewVacationMutation,
  useSeverancesQuery,
  useTransferWithholdingMutation,
  useVacationsQuery,
} from '../api/payroll-api';
import {
  ACCRUAL_STATUS_LABEL,
  BENEFIT_KIND_LABEL,
  BENEFIT_MODE_LABEL,
  ENFORCEMENT_KIND_LABEL,
  type AccrualStatus,
  type BenefitKind,
  type BenefitMode,
  type EnforcementDocument,
  type EnforcementDocumentKind,
} from '../../../entities/payroll';
import styles from './stage8-panels.module.css';

function errMessage(error: unknown): string {
  return error instanceof Error ? error.message : 'Не удалось выполнить операцию. Повторите попытку.';
}

function parseMoney(value: string): number | null {
  const trimmed = value.trim();
  if (trimmed === '') return null;
  const parsed = parseRublesInput(trimmed);
  return parsed === null ? null : parsed;
}

function parseOptInt(value: string): number | null {
  const trimmed = value.trim();
  if (trimmed === '') return null;
  if (!/^\d+$/.test(trimmed)) return null;
  const parsed = Number(trimmed);
  return Number.isSafeInteger(parsed) ? parsed : null;
}

function percentToBps(value: string): number | null {
  const trimmed = value.trim().replace(',', '.');
  if (trimmed === '') return null;
  if (!/^\d+(?:\.\d{1,2})?$/.test(trimmed)) return null;
  const [whole, fraction = ''] = trimmed.split('.');
  return Number(whole) * 100 + Number((fraction + '00').slice(0, 2));
}

const STATUS_OPTIONS = [
  { value: 'all', content: 'Все статусы' },
  { value: 'draft', content: 'Черновик' },
  { value: 'approved', content: 'Утверждён' },
  { value: 'paid', content: 'Выплачен' },
  { value: 'cancelled', content: 'Отменён' },
];

const STATUS_THEME: Record<AccrualStatus, 'info' | 'success' | 'unknown' | 'warning'> = {
  draft: 'info',
  approved: 'warning',
  paid: 'success',
  cancelled: 'unknown',
};

function StatusBadge({ status, label }: { status: AccrualStatus; label: string }) {
  return <Label theme={STATUS_THEME[status]}>{label || ACCRUAL_STATUS_LABEL[status]}</Label>;
}

function WarningsList({ warnings }: { warnings: string[] }) {
  if (warnings.length === 0) return null;
  return (
    <ul className={styles.warnings}>
      {warnings.map((warning) => (
        <li key={warning}>{warning}</li>
      ))}
    </ul>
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
  onPay: (walletId: number, date: string) => Promise<void>;
}) {
  const walletsQuery = useWalletsQuery(undefined, { enabled: open });
  const [walletId, setWalletId] = useState('');
  const [date, setDate] = useState(today());
  const [error, setError] = useState<string | null>(null);
  const [saving, setSaving] = useState(false);

  const options = (walletsQuery.data?.items ?? []).map((wallet) => ({
    value: String(wallet.id),
    content: `${wallet.name} (${wallet.currency})`,
    disabled: wallet.currency !== currency,
  }));

  const submit = async () => {
    if (walletId === '') {
      setError('Выберите кошелёк');
      return;
    }
    setError(null);
    setSaving(true);
    try {
      await onPay(Number(walletId), date);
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
        <div className={styles.form}>
          <Text>{amount > 0 ? `К выплате: ${fmt(amount, currency)}` : 'Сумма к выплате 0'}</Text>
          <div className={styles.field}>
            <span className={styles.label}>Кошелёк</span>
            <Select
              filterable
              value={walletId === '' ? [] : [walletId]}
              options={options}
              onUpdate={(value) => setWalletId(value[0] ?? '')}
              qa="stage8-pay-wallet"
            />
          </div>
          <div className={styles.field}>
            <span className={styles.label}>Дата выплаты (YYYY-MM-DD)</span>
            <TextInput value={date} onUpdate={setDate} />
          </div>
          {error ? <span className={styles.error}>{error}</span> : null}
        </div>
      </Dialog.Body>
      <Dialog.Footer
        onClickButtonCancel={onClose}
        onClickButtonApply={() => void submit()}
        textButtonCancel="Отмена"
        textButtonApply="Выплатить"
        loading={saving}
        propsButtonApply={{ view: 'action', disabled: walletId === '' || amount <= 0 }}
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
  const [hrOrderId, setHrOrderId] = useState('');
  const [absenceId, setAbsenceId] = useState('');
  const [manualEarnings, setManualEarnings] = useState('');
  const [manualDaily, setManualDaily] = useState('');
  const [preview, setPreview] = useState<Record<string, unknown> | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [saving, setSaving] = useState(false);

  const employeeOptions = (employeesQuery.data ?? []).map((employee) => ({
    value: String(employee.id),
    content: `${employee.fullName} · ${employee.position}`,
  }));

  const buildPayload = () => {
    if (emp === '') throw new Error('Выберите сотрудника');
    const payload = {
      employeeId: Number(emp),
      startDate,
      endDate,
      days: days.trim() === '' ? null : parseOptInt(days),
      hrOrderId: hrOrderId.trim() === '' ? null : parseOptInt(hrOrderId),
      absenceId: absenceId.trim() === '' ? null : parseOptInt(absenceId),
      manualEarningsKopecks: parseMoney(manualEarnings),
      manualAverageDailyKopecks: parseMoney(manualDaily),
    };
    if (payload.days === null && days.trim() !== '') throw new Error('Дни должны быть целым числом');
    if (payload.hrOrderId === null && hrOrderId.trim() !== '') throw new Error('Номер приказа должен быть числом');
    if (payload.absenceId === null && absenceId.trim() !== '') throw new Error('ID отсутствия должен быть числом');
    return payload;
  };

  const previewCalc = async () => {
    setError(null);
    try {
      const result = await previewMutation.mutateAsync(buildPayload());
      setPreview(result);
    } catch (previewError) {
      setPreview(null);
      setError(errMessage(previewError));
    }
  };

  const save = async () => {
    setError(null);
    setSaving(true);
    try {
      const payload = buildPayload();
      await createMutation.mutateAsync(payload);
      notifySuccess('Черновик отпускных создан', startDate);
      onClose();
    } catch (saveError) {
      setError(errMessage(saveError));
    } finally {
      setSaving(false);
    }
  };

  return (
    <Dialog open={open} onClose={onClose} size="l" qa="vacation-create-dialog">
      <Dialog.Header caption="Новые отпускные" />
      <Dialog.Body>
        <div className={styles.form}>
          <div className={styles.field}>
            <span className={styles.label}>Сотрудник</span>
            <Select filterable value={emp === '' ? [] : [emp]} options={employeeOptions} onUpdate={(v) => setEmp(v[0] ?? '')} qa="vacation-employee" />
          </div>
          <div className={styles.grid3}>
            <TextInput label="Начало (YYYY-MM-DD)" value={startDate} onUpdate={setStartDate} qa="vacation-start" />
            <TextInput label="Окончание (YYYY-MM-DD)" value={endDate} onUpdate={setEndDate} qa="vacation-end" />
            <TextInput label="Дней (необязательно)" value={days} onUpdate={setDays} qa="vacation-days" />
          </div>
          <div className={styles.grid3}>
            <TextInput label="Приказ об отпуске (ID)" value={hrOrderId} onUpdate={setHrOrderId} />
            <TextInput label="Отсутствие (ID)" value={absenceId} onUpdate={setAbsenceId} />
            <TextInput label="Ручной заработок, ₽" value={manualEarnings} onUpdate={setManualEarnings} />
          </div>
          <div className={styles.grid}>
            <TextInput label="Ручной средний дневной, ₽" value={manualDaily} onUpdate={setManualDaily} />
            <div className={styles.field}>
              <span className={styles.label}>Предпросмотр</span>
              <Button view="outlined" onClick={() => void previewCalc()} loading={previewMutation.isPending} qa="vacation-preview-button">
                Рассчитать
              </Button>
            </div>
          </div>
          {preview ? (
            <div className={styles.card} data-qa="vacation-preview">
              <span className={styles.cardMeta}>
                Средний дневной: {fmt(Number(preview.averageDailyKopecks ?? 0), String(preview.currency ?? 'RUB'))} ·
                Начислено: {fmt(Number(preview.grossAmount ?? 0), String(preview.currency ?? 'RUB'))} ·
                НДФЛ: {fmt(Number(preview.ndfl ?? 0), String(preview.currency ?? 'RUB'))} ·
                К выплате: {fmt(Number(preview.payableAmount ?? 0), String(preview.currency ?? 'RUB'))}
              </span>
              <WarningsList warnings={Array.isArray(preview.warnings) ? preview.warnings.filter((w): w is string => typeof w === 'string') : []} />
            </div>
          ) : null}
          {error ? <span className={styles.error} role="alert">{error}</span> : null}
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

export function VacationsPanel({ employeeId }: { employeeId?: number }) {
  const employeesQuery = useAllEmployeesQuery(employeeId === undefined);
  const [status, setStatus] = useState('all');
  const [employee, setEmployee] = useState(employeeId ? String(employeeId) : 'all');
  const [page, setPage] = useState(1);
  const [perPage, setPerPage] = useState(20);
  const [createOpen, setCreateOpen] = useState(false);
  const [paying, setPaying] = useState<{ id: number; name: string; amount: number; currency: string } | null>(null);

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

  const employeeOptions = [
    { value: 'all', content: 'Все сотрудники' },
    ...(employeesQuery.data ?? []).map((item) => ({ value: String(item.id), content: item.fullName })),
  ];

  const act = async (fn: () => Promise<unknown>, okTitle: string) => {
    try {
      await fn();
      notifySuccess(okTitle);
    } catch (error) {
      notifyError('Операция не выполнена', errMessage(error));
    }
  };

  const items = query.data?.items ?? [];

  return (
    <div className={styles.panel} data-qa="vacations-panel">
      <div className={styles.toolbar}>
        {employeeId === undefined ? (
          <Select label="Сотрудник" width={260} filterable value={[employee]} options={employeeOptions} onUpdate={(v) => { setEmployee(v[0] ?? 'all'); setPage(1); }} />
        ) : null}
        <Select label="Статус" width={200} value={[status]} options={STATUS_OPTIONS} onUpdate={(v) => { setStatus(v[0] ?? 'all'); setPage(1); }} />
        <div className={styles.spacer} />
        <Button view="action" onClick={() => setCreateOpen(true)} qa="vacation-create-button">
          Новые отпускные
        </Button>
      </div>
      {query.isLoading ? (
        <SectionLoader label="Загрузка отпускных" />
      ) : query.isError ? (
        <ErrorState message="Не удалось загрузить отпускные" onRetry={() => void query.refetch()} />
      ) : items.length === 0 ? (
        <EmptyState title="Отпускных пока нет" description="Создайте черновик расчёта отпускных" />
      ) : (
        <>
          <div className={styles.list}>
            {items.map((item) => (
              <div key={item.id} className={styles.card} data-qa={`vacation-card-${item.id}`}>
                <div className={styles.cardHead}>
                  <span className={styles.cardTitle}>{item.employeeName} · {formatDateRu(item.startDate)} — {formatDateRu(item.endDate)} ({item.days} дн.)</span>
                  <StatusBadge status={item.status} label={item.statusLabel} />
                </div>
                <div className={styles.cardMeta}>
                  <span>Средний дневной: {fmt(item.averageDailyKopecks, item.currency)}</span>
                  <span>Начислено: {fmt(item.grossAmount, item.currency)}</span>
                  <span>НДФЛ: {fmt(item.ndfl, item.currency)}</span>
                  <span>Взносы: {fmt(item.contributions, item.currency)}</span>
                  <span>Удержания: {fmt(item.deductionAmount, item.currency)}</span>
                  <span>К выплате: {fmt(item.payableAmount, item.currency)}</span>
                  {item.hrOrderId ? <span>Приказ: #{item.hrOrderId}</span> : null}
                  {item.absenceId ? <span>Отсутствие: #{item.absenceId}</span> : null}
                </div>
                <WarningsList warnings={item.warnings} />
                <div className={styles.cardActions}>
                  {item.status === 'draft' ? (
                    <>
                      <Button size="s" view="action" onClick={() => void act(() => approve.mutateAsync(item.id), 'Отпускные утверждены')}>Утвердить</Button>
                      <Button size="s" view="outlined-danger" onClick={() => void act(() => remove.mutateAsync(item.id), 'Черновик удалён')}>Удалить</Button>
                    </>
                  ) : null}
                  {item.status === 'approved' ? (
                    <Button size="s" view="action" onClick={() => setPaying({ id: item.id, name: item.employeeName, amount: item.payableAmount, currency: item.currency })}>Выплатить</Button>
                  ) : null}
                  {item.status === 'draft' || item.status === 'approved' ? (
                    <Button size="s" view="outlined" onClick={() => void act(() => cancel.mutateAsync(item.id), 'Отпускные отменены')}>Отменить</Button>
                  ) : null}
                </div>
              </div>
            ))}
          </div>
          <DataPagination page={query.data} onPageChange={(nextPage, nextPerPage) => { setPage(nextPage); setPerPage(nextPerPage); }} />
        </>
      )}
      {createOpen ? <VacationCreateDialog open employeeId={employeeId} onClose={() => setCreateOpen(false)} /> : null}
      {paying ? (
        <AccrualPayDialog
          open
          title={`Выплата отпускных · ${paying.name}`}
          amount={paying.amount}
          currency={paying.currency}
          onClose={() => setPaying(null)}
          onPay={async (walletId, date) => {
            await pay.mutateAsync({ id: paying.id, payload: { walletId, date } });
            notifySuccess('Отпускные выплачены');
          }}
        />
      ) : null}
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
  const [saving, setSaving] = useState(false);

  const employeeOptions = (employeesQuery.data ?? []).map((employee) => ({ value: String(employee.id), content: employee.fullName }));
  const buildPayload = () => {
    if (emp === '') throw new Error('Выберите сотрудника');
    return {
      employeeId: Number(emp),
      kind,
      mode,
      startDate,
      endDate: endDate.trim() === '' ? null : endDate.trim(),
      maternityCase: kind === 'maternity' ? maternityCase : null,
      childOrder: parseOptInt(childOrder) ?? 1,
      manualAmountKopecks: parseMoney(manualAmount),
    };
  };

  const previewCalc = async () => {
    setError(null);
    try {
      setPreview(await previewMutation.mutateAsync(buildPayload()));
    } catch (previewError) {
      setPreview(null);
      setError(errMessage(previewError));
    }
  };
  const save = async () => {
    setError(null);
    setSaving(true);
    try {
      await createMutation.mutateAsync(buildPayload());
      notifySuccess('Черновик пособия создан');
      onClose();
    } catch (saveError) {
      setError(errMessage(saveError));
    } finally {
      setSaving(false);
    }
  };

  return (
    <Dialog open={open} onClose={onClose} size="l" qa="benefit-create-dialog">
      <Dialog.Header caption="Новое пособие" />
      <Dialog.Body>
        <div className={styles.form}>
          <div className={styles.field}>
            <span className={styles.label}>Сотрудник</span>
            <Select filterable value={emp === '' ? [] : [emp]} options={employeeOptions} onUpdate={(v) => setEmp(v[0] ?? '')} />
          </div>
          <div className={styles.grid3}>
            <div className={styles.field}>
              <span className={styles.label}>Вид</span>
              <Select value={[kind]} options={[{ value: 'maternity', content: BENEFIT_KIND_LABEL.maternity }, { value: 'childcare', content: BENEFIT_KIND_LABEL.childcare }]} onUpdate={(v) => setKind((v[0] ?? 'maternity') as BenefitKind)} />
            </div>
            <div className={styles.field}>
              <span className={styles.label}>Режим</span>
              <Select value={[mode]} options={[{ value: 'informational', content: BENEFIT_MODE_LABEL.informational }, { value: 'employer_paid', content: BENEFIT_MODE_LABEL.employer_paid }]} onUpdate={(v) => setMode((v[0] ?? 'informational') as BenefitMode)} />
            </div>
            <TextInput label="Порядок ребёнка" value={childOrder} onUpdate={setChildOrder} />
          </div>
          <div className={styles.grid3}>
            <TextInput label="Начало (YYYY-MM-DD)" value={startDate} onUpdate={setStartDate} />
            <TextInput label="Окончание (необязательно)" value={endDate} onUpdate={setEndDate} />
            {kind === 'maternity' ? (
              <div className={styles.field}>
                <span className={styles.label}>Случай</span>
                <Select value={[maternityCase]} options={[{ value: 'normal', content: 'Обычный (140)' }, { value: 'complicated', content: 'Осложнённые (156)' }, { value: 'multiple', content: 'Многоплодная (194)' }]} onUpdate={(v) => setMaternityCase(v[0] ?? 'normal')} />
              </div>
            ) : null}
          </div>
          <div className={styles.grid}>
            <TextInput label="Ручная сумма, ₽" value={manualAmount} onUpdate={setManualAmount} />
            <div className={styles.field}>
              <span className={styles.label}>Предпросмотр</span>
              <Button view="outlined" onClick={() => void previewCalc()} loading={previewMutation.isPending}>Рассчитать</Button>
            </div>
          </div>
          {preview ? (
            <div className={styles.card} data-qa="benefit-preview">
              <span className={styles.cardMeta}>
                Начислено: {fmt(Number(preview.grossAmount ?? 0))} ·
                Информационно (СФР): {fmt(Number(preview.informationalAmount ?? 0))} ·
                Работодатель: {fmt(Number(preview.employerAmount ?? 0))} ·
                НДФЛ: {fmt(Number(preview.ndfl ?? 0))} ·
                К выплате: {fmt(Number(preview.payableAmount ?? 0))}
              </span>
            </div>
          ) : null}
          {error ? <span className={styles.error} role="alert">{error}</span> : null}
        </div>
      </Dialog.Body>
      <Dialog.Footer onClickButtonCancel={onClose} onClickButtonApply={() => void save()} textButtonCancel="Отмена" textButtonApply="Сохранить черновик" loading={saving} propsButtonApply={{ view: 'action' }} />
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
  const effectiveEmployee = employeeId ?? (employee === 'all' ? null : Number(employee));
  const query = useBenefitsQuery({ employeeId: effectiveEmployee, status: status === 'all' ? null : status }, page, perPage);
  const approve = useApproveBenefitMutation();
  const cancel = useCancelBenefitMutation();
  const remove = useDeleteBenefitMutation();
  const pay = usePayBenefitMutation();
  const employeeOptions = [{ value: 'all', content: 'Все сотрудники' }, ...(employeesQuery.data ?? []).map((item) => ({ value: String(item.id), content: item.fullName }))];
  const act = async (fn: () => Promise<unknown>, okTitle: string) => {
    try { await fn(); notifySuccess(okTitle); } catch (error) { notifyError('Операция не выполнена', errMessage(error)); }
  };
  const items = query.data?.items ?? [];

  return (
    <div className={styles.panel} data-qa="benefits-panel">
      <div className={styles.toolbar}>
        {employeeId === undefined ? <Select label="Сотрудник" width={260} filterable value={[employee]} options={employeeOptions} onUpdate={(v) => { setEmployee(v[0] ?? 'all'); setPage(1); }} /> : null}
        <Select label="Статус" width={200} value={[status]} options={STATUS_OPTIONS} onUpdate={(v) => { setStatus(v[0] ?? 'all'); setPage(1); }} />
        <div className={styles.spacer} />
        <Button view="action" onClick={() => setCreateOpen(true)} qa="benefit-create-button">Новое пособие</Button>
      </div>
      {query.isLoading ? <SectionLoader label="Загрузка пособий" /> : query.isError ? <ErrorState message="Не удалось загрузить пособия" onRetry={() => void query.refetch()} /> : items.length === 0 ? <EmptyState title="Пособий пока нет" description="Создайте расчёт пособия" /> : (
        <>
          <div className={styles.list}>
            {items.map((item) => (
              <div key={item.id} className={styles.card} data-qa={`benefit-card-${item.id}`}>
                <div className={styles.cardHead}>
                  <span className={styles.cardTitle}>{item.employeeName} · {item.kindLabel} · {formatDateRu(item.startDate)}{item.endDate ? ` — ${formatDateRu(item.endDate)}` : ''}</span>
                  <div className={styles.cardActions}>
                    {item.isInformational ? <Label theme="info">Информационно · СФР</Label> : <Label theme="success">Выплата работодателем</Label>}
                    <StatusBadge status={item.status} label={item.statusLabel} />
                  </div>
                </div>
                <div className={styles.cardMeta}>
                  <span>Всего: {fmt(item.grossAmount, item.currency)}</span>
                  <span>Информационно (СФР): {fmt(item.informationalAmount, item.currency)}</span>
                  <span>Работодатель: {fmt(item.employerAmount, item.currency)}</span>
                  <span>НДФЛ: {fmt(item.ndfl, item.currency)}</span>
                  <span>К выплате: {fmt(item.payableAmount, item.currency)}</span>
                  <span>Месяцев в графике: {item.accruals.length}</span>
                </div>
                <WarningsList warnings={item.warnings} />
                <div className={styles.cardActions}>
                  {item.status === 'draft' ? (
                    <>
                      <Button size="s" view="action" onClick={() => void act(() => approve.mutateAsync(item.id), 'Пособие утверждено')}>Утвердить</Button>
                      <Button size="s" view="outlined-danger" onClick={() => void act(() => remove.mutateAsync(item.id), 'Черновик удалён')}>Удалить</Button>
                    </>
                  ) : null}
                  {item.status === 'approved' && !item.isInformational ? (
                    <Button size="s" view="action" onClick={() => setPaying({ id: item.id, name: item.employeeName, amount: item.payableAmount, currency: item.currency })}>Выплатить</Button>
                  ) : null}
                  {item.status === 'draft' || item.status === 'approved' ? (
                    <Button size="s" view="outlined" onClick={() => void act(() => cancel.mutateAsync(item.id), 'Пособие отменено')}>Отменить</Button>
                  ) : null}
                </div>
              </div>
            ))}
          </div>
          <DataPagination page={query.data} onPageChange={(nextPage, nextPerPage) => { setPage(nextPage); setPerPage(nextPerPage); }} />
        </>
      )}
      {createOpen ? <BenefitCreateDialog open employeeId={employeeId} onClose={() => setCreateOpen(false)} /> : null}
      {paying ? (
        <AccrualPayDialog open title={`Выплата пособия · ${paying.name}`} amount={paying.amount} currency={paying.currency} onClose={() => setPaying(null)} onPay={async (walletId, date) => { await pay.mutateAsync({ id: paying.id, payload: { walletId, date } }); notifySuccess('Пособие выплачено'); }} />
      ) : null}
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
  const [orderId, setOrderId] = useState(prefillOrderId ? String(prefillOrderId) : '');
  const [contractId, setContractId] = useState('');
  const [severanceDays, setSeveranceDays] = useState('');
  const [unusedDays, setUnusedDays] = useState('');
  const [preview, setPreview] = useState<Record<string, unknown> | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [saving, setSaving] = useState(false);
  const employeeOptions = (employeesQuery.data ?? []).map((employee) => ({ value: String(employee.id), content: employee.fullName }));

  const buildPayload = () => {
    if (emp === '') throw new Error('Выберите сотрудника');
    const payload = {
      employeeId: Number(emp),
      terminationDate: terminationDate.trim() === '' ? null : terminationDate.trim(),
      terminationHrOrderId: orderId.trim() === '' ? null : parseOptInt(orderId),
      contractId: contractId.trim() === '' ? null : parseOptInt(contractId),
      severanceDays: severanceDays.trim() === '' ? null : parseOptInt(severanceDays),
      unusedVacationDays: unusedDays.trim() === '' ? null : parseOptInt(unusedDays),
    };
    if (payload.terminationHrOrderId === null && orderId.trim() !== '') throw new Error('ID приказа должен быть числом');
    if (payload.contractId === null && contractId.trim() !== '') throw new Error('ID договора должен быть числом');
    return payload;
  };
  const previewCalc = async () => {
    setError(null);
    try { setPreview(await previewMutation.mutateAsync(buildPayload())); } catch (e) { setPreview(null); setError(errMessage(e)); }
  };
  const save = async () => {
    setError(null);
    setSaving(true);
    try {
      await createMutation.mutateAsync(buildPayload());
      notifySuccess('Черновик расчёта при увольнении создан');
      onClose();
    } catch (e) { setError(errMessage(e)); } finally { setSaving(false); }
  };

  return (
    <Dialog open={open} onClose={onClose} size="l" qa="severance-create-dialog">
      <Dialog.Header caption="Расчёт при увольнении" />
      <Dialog.Body>
        <div className={styles.form}>
          <div className={styles.field}>
            <span className={styles.label}>Сотрудник</span>
            <Select filterable value={emp === '' ? [] : [emp]} options={employeeOptions} onUpdate={(v) => setEmp(v[0] ?? '')} />
          </div>
          <div className={styles.grid3}>
            <TextInput label="Дата увольнения" value={terminationDate} onUpdate={setTerminationDate} />
            <TextInput label="Приказ об увольнении (ID)" value={orderId} onUpdate={setOrderId} />
            <TextInput label="Договор (ID)" value={contractId} onUpdate={setContractId} />
          </div>
          <div className={styles.grid3}>
            <TextInput label="Дней выходного пособия" value={severanceDays} onUpdate={setSeveranceDays} />
            <TextInput label="Дней неиспользованного отпуска" value={unusedDays} onUpdate={setUnusedDays} />
            <div className={styles.field}>
              <span className={styles.label}>Предпросмотр</span>
              <Button view="outlined" onClick={() => void previewCalc()} loading={previewMutation.isPending}>Рассчитать</Button>
            </div>
          </div>
          {prefillOrderId ? <span className={styles.hint}>Заполнено по приказу об увольнении #{prefillOrderId}</span> : null}
          {preview ? (
            <div className={styles.card} data-qa="severance-preview">
              <span className={styles.cardMeta}>
                Выходное пособие: {fmt(Number(preview.severanceAmountKopecks ?? 0))} ·
                Компенсация отпуска: {fmt(Number(preview.vacationCompensationKopecks ?? 0))} ·
                Освобождено: {fmt(Number(preview.exemptAmountKopecks ?? 0))} ·
                НДФЛ: {fmt(Number(preview.ndfl ?? 0))} ·
                К выплате: {fmt(Number(preview.payableAmount ?? 0))} ·
                Дней отпуска: {String(preview.unusedVacationDays ?? 0)} ({String(preview.unusedVacationDaysSource ?? 'derived')})
              </span>
            </div>
          ) : null}
          {error ? <span className={styles.error} role="alert">{error}</span> : null}
        </div>
      </Dialog.Body>
      <Dialog.Footer onClickButtonCancel={onClose} onClickButtonApply={() => void save()} textButtonCancel="Отмена" textButtonApply="Сохранить черновик" loading={saving} propsButtonApply={{ view: 'action' }} />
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
  const effectiveEmployee = employeeId ?? (employee === 'all' ? null : Number(employee));
  const query = useSeverancesQuery({ employeeId: effectiveEmployee, status: status === 'all' ? null : status }, page, perPage);
  const approve = useApproveSeveranceMutation();
  const cancel = useCancelSeveranceMutation();
  const remove = useDeleteSeveranceMutation();
  const pay = usePaySeveranceMutation();
  const employeeOptions = [{ value: 'all', content: 'Все сотрудники' }, ...(employeesQuery.data ?? []).map((item) => ({ value: String(item.id), content: item.fullName }))];
  const latestTerminationOrder = useMemo(() => {
    const orders = ordersQuery.data ?? [];
    return [...orders].reverse().find((order) => order.type === 'termination') ?? null;
  }, [ordersQuery.data]);
  const prefillDate = typeof latestTerminationOrder?.payload.terminationDate === 'string'
    ? latestTerminationOrder.payload.terminationDate
    : latestTerminationOrder?.date ?? null;
  const act = async (fn: () => Promise<unknown>, okTitle: string) => {
    try { await fn(); notifySuccess(okTitle); } catch (error) { notifyError('Операция не выполнена', errMessage(error)); }
  };
  const items = query.data?.items ?? [];

  return (
    <div className={styles.panel} data-qa="severance-panel">
      <div className={styles.toolbar}>
        {employeeId === undefined ? <Select label="Сотрудник" width={260} filterable value={[employee]} options={employeeOptions} onUpdate={(v) => { setEmployee(v[0] ?? 'all'); setPage(1); }} /> : null}
        <Select label="Статус" width={200} value={[status]} options={STATUS_OPTIONS} onUpdate={(v) => { setStatus(v[0] ?? 'all'); setPage(1); }} />
        <div className={styles.spacer} />
        <Button view="action" onClick={() => setCreateOpen(true)} qa="severance-create-button">Расчёт при увольнении</Button>
      </div>
      {latestTerminationOrder ? (
        <span className={styles.hint}>Найден приказ об увольнении #{latestTerminationOrder.id} от {formatDateRu(latestTerminationOrder.date)} — поля расчёта заполнятся из него</span>
      ) : null}
      {query.isLoading ? <SectionLoader label="Загрузка расчётов" /> : query.isError ? <ErrorState message="Не удалось загрузить расчёты" onRetry={() => void query.refetch()} /> : items.length === 0 ? <EmptyState title="Расчётов пока нет" description="Создайте расчёт при увольнении" /> : (
        <>
          <div className={styles.list}>
            {items.map((item) => (
              <div key={item.id} className={styles.card} data-qa={`severance-card-${item.id}`}>
                <div className={styles.cardHead}>
                  <span className={styles.cardTitle}>{item.employeeName} · увольнение {formatDateRu(item.terminationDate)}</span>
                  <StatusBadge status={item.status} label={item.statusLabel} />
                </div>
                <div className={styles.cardMeta}>
                  <span>Выходное пособие: {fmt(item.severanceAmountKopecks, item.currency)}</span>
                  <span>Компенсация отпуска: {fmt(item.vacationCompensationKopecks, item.currency)} ({item.unusedVacationDays} дн.)</span>
                  <span>Освобождено: {fmt(item.exemptAmountKopecks, item.currency)}</span>
                  <span>НДФЛ: {fmt(item.ndfl, item.currency)}</span>
                  <span>К выплате: {fmt(item.payableAmount, item.currency)}</span>
                  {item.terminationHrOrderId ? <span>Приказ: #{item.terminationHrOrderId}</span> : null}
                </div>
                <WarningsList warnings={item.warnings} />
                <div className={styles.cardActions}>
                  {item.status === 'draft' ? (
                    <>
                      <Button size="s" view="action" onClick={() => void act(() => approve.mutateAsync(item.id), 'Расчёт утверждён')}>Утвердить</Button>
                      <Button size="s" view="outlined-danger" onClick={() => void act(() => remove.mutateAsync(item.id), 'Черновик удалён')}>Удалить</Button>
                    </>
                  ) : null}
                  {item.status === 'approved' ? <Button size="s" view="action" onClick={() => setPaying({ id: item.id, name: item.employeeName, amount: item.payableAmount, currency: item.currency })}>Выплатить</Button> : null}
                  {item.status === 'draft' || item.status === 'approved' ? <Button size="s" view="outlined" onClick={() => void act(() => cancel.mutateAsync(item.id), 'Расчёт отменён')}>Отменить</Button> : null}
                </div>
              </div>
            ))}
          </div>
          <DataPagination page={query.data} onPageChange={(nextPage, nextPerPage) => { setPage(nextPage); setPerPage(nextPerPage); }} />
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
      {paying ? <AccrualPayDialog open title={`Выплата при увольнении · ${paying.name}`} amount={paying.amount} currency={paying.currency} onClose={() => setPaying(null)} onPay={async (walletId, date) => { await pay.mutateAsync({ id: paying.id, payload: { walletId, date } }); notifySuccess('Расчёт выплачен'); }} /> : null}
    </div>
  );
}

/* ===== Удержания по исполнительным документам ===== */

function EnforcementDocumentDialog({ open, employeeId, onClose }: { open: boolean; employeeId?: number; onClose: () => void }) {
  const employeesQuery = useAllEmployeesQuery(open);
  const create = useCreateEnforcementDocumentMutation();
  const [emp, setEmp] = useState(employeeId ? String(employeeId) : '');
  const [kind, setKind] = useState<EnforcementDocumentKind>('alimony');
  const [recipient, setRecipient] = useState('');
  const [basis, setBasis] = useState('');
  const [percent, setPercent] = useState('25');
  const [fixed, setFixed] = useState('');
  const [periodStart, setPeriodStart] = useState(today());
  const [periodEnd, setPeriodEnd] = useState('');
  const [priority, setPriority] = useState('100');
  const [error, setError] = useState<string | null>(null);
  const [saving, setSaving] = useState(false);
  const employeeOptions = (employeesQuery.data ?? []).map((employee) => ({ value: String(employee.id), content: employee.fullName }));

  const save = async () => {
    setError(null);
    try {
      if (emp === '') throw new Error('Выберите сотрудника');
      const percentBps = percent.trim() === '' ? null : percentToBps(percent);
      const fixedKopecks = parseMoney(fixed);
      if (percentBps === null && fixedKopecks === null) throw new Error('Укажите процент или фиксированную сумму');
      setSaving(true);
      await create.mutateAsync({
        employeeId: Number(emp),
        kind,
        recipient: recipient.trim(),
        basisDocument: basis.trim(),
        percentBps: fixedKopecks !== null ? null : percentBps,
        fixedAmountKopecks: fixedKopecks,
        periodStart,
        periodEnd: periodEnd.trim() === '' ? null : periodEnd.trim(),
        priority: parseOptInt(priority) ?? 100,
        status: 'active',
      });
      notifySuccess('Исполнительный документ создан');
      onClose();
    } catch (e) {
      setError(errMessage(e));
    } finally {
      setSaving(false);
    }
  };

  return (
    <Dialog open={open} onClose={onClose} size="l" qa="enforcement-document-dialog">
      <Dialog.Header caption="Исполнительный документ" />
      <Dialog.Body>
        <div className={styles.form}>
          <div className={styles.field}>
            <span className={styles.label}>Сотрудник</span>
            <Select filterable value={emp === '' ? [] : [emp]} options={employeeOptions} onUpdate={(v) => setEmp(v[0] ?? '')} />
          </div>
          <div className={styles.grid3}>
            <div className={styles.field}>
              <span className={styles.label}>Вид</span>
              <Select value={[kind]} options={(Object.keys(ENFORCEMENT_KIND_LABEL) as EnforcementDocumentKind[]).map((value) => ({ value, content: ENFORCEMENT_KIND_LABEL[value] }))} onUpdate={(v) => setKind((v[0] ?? 'alimony') as EnforcementDocumentKind)} />
            </div>
            <TextInput label="Получатель" value={recipient} onUpdate={setRecipient} />
            <TextInput label="Основание (документ)" value={basis} onUpdate={setBasis} />
          </div>
          <div className={styles.grid3}>
            <TextInput label="Процент, %" value={percent} onUpdate={setPercent} />
            <TextInput label="Фиксированная сумма, ₽" value={fixed} onUpdate={setFixed} />
            <TextInput label="Приоритет (меньше — выше)" value={priority} onUpdate={setPriority} />
          </div>
          <div className={styles.grid}>
            <TextInput label="Период с (YYYY-MM-DD)" value={periodStart} onUpdate={setPeriodStart} />
            <TextInput label="Период по (необязательно)" value={periodEnd} onUpdate={setPeriodEnd} />
          </div>
          {error ? <span className={styles.error}>{error}</span> : null}
        </div>
      </Dialog.Body>
      <Dialog.Footer onClickButtonCancel={onClose} onClickButtonApply={() => void save()} textButtonCancel="Отмена" textButtonApply="Сохранить" loading={saving} propsButtonApply={{ view: 'action' }} />
    </Dialog>
  );
}

export function EnforcementPanel({ employeeId }: { employeeId?: number }) {
  const [docStatus, setDocStatus] = useState('all');
  const [docEmployee, setDocEmployee] = useState(employeeId ? String(employeeId) : 'all');
  const [page, setPage] = useState(1);
  const [perPage, setPerPage] = useState(20);
  const [createOpen, setCreateOpen] = useState(false);
  const [wStatus, setWStatus] = useState('all');
  const [wPage, setWPage] = useState(1);
  const [registerFrom, setRegisterFrom] = useState(`${new Date().getFullYear()}-01-01`);
  const [registerTo, setRegisterTo] = useState(today());
  const employeesQuery = useAllEmployeesQuery(employeeId === undefined);
  const effectiveEmployee = employeeId ?? (docEmployee === 'all' ? null : Number(docEmployee));
  const docsQuery = useEnforcementDocumentsQuery({ employeeId: effectiveEmployee, status: docStatus === 'all' ? null : docStatus }, page, perPage);
  const withholdingsQuery = useEnforcementWithholdingsQuery({ employeeId: effectiveEmployee, status: wStatus === 'all' ? null : wStatus }, wPage, perPage);
  const remove = useDeleteEnforcementDocumentMutation();
  const transfer = useTransferWithholdingMutation();
  const employeeOptions = [{ value: 'all', content: 'Все сотрудники' }, ...(employeesQuery.data ?? []).map((item) => ({ value: String(item.id), content: item.fullName }))];
  const docs = docsQuery.data?.items ?? [];
  const withholdings = withholdingsQuery.data?.items ?? [];

  const downloadRegister = async (format: 'csv' | 'json') => {
    try {
      const { blob, filename } = await downloadEnforcementRegister(registerFrom, registerTo, format);
      triggerBlobDownload(blob, filename ?? `enforcement_register_${registerFrom}_${registerTo}.${format}`);
    } catch (error) {
      notifyError('Не удалось скачать реестр', errMessage(error));
    }
  };

  return (
    <div className={styles.panel} data-qa="enforcement-panel">
      <section className={styles.section}>
        <h3 className={styles.sectionTitle}>Исполнительные документы</h3>
        <div className={styles.toolbar}>
          {employeeId === undefined ? <Select label="Сотрудник" width={240} filterable value={[docEmployee]} options={employeeOptions} onUpdate={(v) => { setDocEmployee(v[0] ?? 'all'); setPage(1); }} /> : null}
          <Select label="Статус" width={190} value={[docStatus]} options={[{ value: 'all', content: 'Все' }, { value: 'active', content: 'Действует' }, { value: 'suspended', content: 'Приостановлен' }, { value: 'closed', content: 'Закрыт' }, { value: 'cancelled', content: 'Отменён' }]} onUpdate={(v) => { setDocStatus(v[0] ?? 'all'); setPage(1); }} />
          <div className={styles.spacer} />
          <Button view="action" onClick={() => setCreateOpen(true)} qa="enforcement-create-button">Новый документ</Button>
        </div>
        {docsQuery.isLoading ? <SectionLoader label="Загрузка документов" /> : docsQuery.isError ? <ErrorState message="Не удалось загрузить исполнительные документы" onRetry={() => void docsQuery.refetch()} /> : docs.length === 0 ? <EmptyState title="Документов нет" description="Добавьте исполнительный лист или алименты" /> : (
          <div className={styles.list}>
            {docs.map((doc: EnforcementDocument) => (
              <div key={doc.id} className={styles.card} data-qa={`enforcement-document-${doc.id}`}>
                <div className={styles.cardHead}>
                  <span className={styles.cardTitle}>{doc.employeeName} · {doc.kindLabel} · {doc.recipient}</span>
                  <Label theme={doc.status === 'active' ? 'success' : 'unknown'}>{doc.statusLabel}</Label>
                </div>
                <div className={styles.cardMeta}>
                  <span>Основание: {doc.basisDocument}</span>
                  <span>{doc.percentBps !== null ? `${doc.percentBps / 100}%` : doc.fixedAmountKopecks !== null ? fmt(doc.fixedAmountKopecks) : '—'}</span>
                  <span>Период: {formatDateRu(doc.periodStart)} — {doc.periodEnd ? formatDateRu(doc.periodEnd) : 'бессрочно'}</span>
                  <span>Приоритет: {doc.priority}</span>
                </div>
                <div className={styles.cardActions}>
                  <Button size="s" view="outlined-danger" onClick={async () => { try { await remove.mutateAsync(doc.id); notifySuccess('Документ удалён'); } catch (e) { notifyError('Не удалось удалить', errMessage(e)); } }}>Удалить</Button>
                </div>
              </div>
            ))}
          </div>
        )}
        <DataPagination page={docsQuery.data} onPageChange={(p, pp) => { setPage(p); setPerPage(pp); }} />
      </section>

      <section className={styles.section}>
        <h3 className={styles.sectionTitle}>Журнал удержаний</h3>
        <div className={styles.toolbar}>
          <Select label="Статус" width={190} value={[wStatus]} options={[{ value: 'all', content: 'Все' }, { value: 'withheld', content: 'Удержано' }, { value: 'transferred', content: 'Перечислено' }, { value: 'cancelled', content: 'Отменено' }]} onUpdate={(v) => { setWStatus(v[0] ?? 'all'); setWPage(1); }} />
          <TextInput label="Реестр с" value={registerFrom} onUpdate={setRegisterFrom} />
          <TextInput label="Реестр по" value={registerTo} onUpdate={setRegisterTo} />
          <Button view="outlined" onClick={() => void downloadRegister('csv')} qa="enforcement-register-csv">Скачать CSV</Button>
          <Button view="outlined" onClick={() => void downloadRegister('json')} qa="enforcement-register-json">Скачать JSON</Button>
        </div>
        {withholdingsQuery.isLoading ? <SectionLoader label="Загрузка удержаний" /> : withholdingsQuery.isError ? <ErrorState message="Не удалось загрузить журнал удержаний" onRetry={() => void withholdingsQuery.refetch()} /> : withholdings.length === 0 ? <EmptyState title="Удержаний нет" description="Удержания появятся после расчёта выплат" /> : (
          <div className={styles.tableWrap}>
            <table className={styles.table}>
              <thead>
                <tr>
                  <th>ID</th>
                  <th>Сотрудник</th>
                  <th>Источник</th>
                  <th>Дата</th>
                  <th className={styles.right}>База</th>
                  <th className={styles.right}>Удержано</th>
                  <th className={styles.right}>Долг</th>
                  <th>Статус</th>
                  <th />
                </tr>
              </thead>
              <tbody>
                {withholdings.map((row) => (
                  <tr key={row.id} data-qa={`enforcement-withholding-${row.id}`}>
                    <td>{row.id}</td>
                    <td>#{row.employeeId}</td>
                    <td>{row.sourceType} #{row.sourceId}</td>
                    <td>{formatDateRu(row.accrualDate)}</td>
                    <td className={styles.right}>{fmt(row.baseAmountKopecks)}</td>
                    <td className={styles.right}>{fmt(row.withheldAmountKopecks)}</td>
                    <td className={styles.right}>{fmt(row.arrearsAfterKopecks)}</td>
                    <td><Label theme={row.status === 'transferred' ? 'success' : row.status === 'cancelled' ? 'unknown' : 'info'}>{row.statusLabel}</Label></td>
                    <td>
                      {row.status === 'withheld' ? (
                        <Button size="s" view="outlined" onClick={async () => { try { await transfer.mutateAsync(row.id); notifySuccess('Удержание отмечено перечисленным'); } catch (e) { notifyError('Не удалось отметить', errMessage(e)); } }}>Перечислено</Button>
                      ) : null}
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
        <DataPagination page={withholdingsQuery.data} onPageChange={(p, pp) => { setWPage(p); setPerPage(pp); }} />
      </section>

      {createOpen ? <EnforcementDocumentDialog open employeeId={employeeId} onClose={() => setCreateOpen(false)} /> : null}
    </div>
  );
}

/* ===== Отчётность НДФЛ ===== */

export function NdflReportsPanel() {
  const currentYear = new Date().getFullYear();
  const [yearText, setYearText] = useState(String(currentYear));
  const [quarter, setQuarter] = useState('4');
  const [employeeIdText, setEmployeeIdText] = useState('');
  const [tab, setTab] = useState<'6' | '2' | 'exports'>('6');
  const year = parseOptInt(yearText) ?? currentYear;
  const quarterNum = parseOptInt(quarter) ?? 4;
  const employeeId = parseOptInt(employeeIdText);
  const report6 = useNdfl6ReportQuery(year, quarterNum, tab === '6');
  const report2 = useNdfl2ReportQuery(year, employeeId, tab === '2');
  const exportsQuery = usePayrollReportExportsQuery({}, 1, 50, tab === 'exports');
  const export6 = useExport6NdflMutation();
  const export2 = useExport2NdflMutation();

  const makeExport6 = async () => {
    try {
      const created = await export6.mutateAsync({ year, quarter: quarterNum });
      notifySuccess('XML 6-НДФЛ сформирован', created.fileName);
    } catch (e) { notifyError('Не удалось сформировать XML', errMessage(e)); }
  };
  const makeExport2 = async () => {
    try {
      const created = await export2.mutateAsync({ year, employeeId });
      notifySuccess('XML 2-НДФЛ сформирован', created.fileName);
    } catch (e) { notifyError('Не удалось сформировать XML', errMessage(e)); }
  };
  const downloadExport = async (item: Parameters<typeof downloadPayrollReportExport>[0]) => {
    try {
      const { blob, filename } = await downloadPayrollReportExport(item);
      triggerBlobDownload(blob, filename ?? item.fileName);
    } catch (e) { notifyError('Не удалось скачать файл', errMessage(e)); }
  };

  return (
    <div className={styles.panel} data-qa="ndfl-reports-panel">
      <div className={styles.toolbar}>
        <Button view={tab === '6' ? 'action' : 'outlined'} onClick={() => setTab('6')} qa="ndfl-tab-6">6-НДФЛ</Button>
        <Button view={tab === '2' ? 'action' : 'outlined'} onClick={() => setTab('2')} qa="ndfl-tab-2">2-НДФЛ</Button>
        <Button view={tab === 'exports' ? 'action' : 'outlined'} onClick={() => setTab('exports')} qa="ndfl-tab-exports">Выгрузки</Button>
        <TextInput label="Год" value={yearText} onUpdate={setYearText} />
        {tab === '6' ? <TextInput label="Квартал" value={quarter} onUpdate={setQuarter} /> : null}
        {tab === '2' ? <TextInput label="ID сотрудника (необязательно)" value={employeeIdText} onUpdate={setEmployeeIdText} /> : null}
      </div>
      <Text color="secondary">
        Только локальный предпросмотр и выгрузка XML/CSV/JSON для ручной сдачи. Автоматическая отправка в ФНС/СФР/банки отсутствует.
      </Text>

      {tab === '6' ? (
        <section className={styles.section}>
          {report6.isLoading ? <SectionLoader label="Загрузка 6-НДФЛ" /> : report6.isError ? <ErrorState message="Не удалось сформировать предпросмотр 6-НДФЛ" onRetry={() => void report6.refetch()} /> : report6.data ? (
            <>
              <div className={styles.cardHead}>
                <h3 className={styles.sectionTitle}>6-НДФЛ за {report6.data.year} год, {report6.data.quarter} квартал</h3>
                <Button view="action" onClick={() => void makeExport6()} loading={export6.isPending} qa="ndfl-6-export-button">Сформировать XML</Button>
              </div>
              <div className={styles.cardMeta}>
                <span>Доход: {fmt(report6.data.totals.incomeKopecks)}</span>
                <span>Вычеты: {fmt(report6.data.totals.deductionKopecks)}</span>
                <span>База: {fmt(report6.data.totals.taxableBaseKopecks)}</span>
                <span>Налог исчислен: {fmt(report6.data.totals.taxAssessedKopecks)}</span>
                <span>Налог удержан: {fmt(report6.data.totals.taxWithheldKopecks)}</span>
              </div>
              <WarningsList warnings={report6.data.warnings} />
              <div className={styles.tableWrap}>
                <table className={styles.table}>
                  <thead><tr><th>Ставка</th><th className={styles.right}>Доход</th><th className={styles.right}>Вычеты</th><th className={styles.right}>База</th><th className={styles.right}>Налог исчислен</th><th className={styles.right}>Налог удержан</th></tr></thead>
                  <tbody>
                    {report6.data.section1.map((row) => (
                      <tr key={row.rateBps}>
                        <td>{row.rateLabel}</td>
                        <td className={styles.right}>{fmt(row.line020)}</td>
                        <td className={styles.right}>{fmt(row.line030)}</td>
                        <td className={styles.right}>{fmt(row.taxableBaseKopecks)}</td>
                        <td className={styles.right}>{fmt(row.line040)}</td>
                        <td className={styles.right}>{fmt(row.line070)}</td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            </>
          ) : null}
        </section>
      ) : null}

      {tab === '2' ? (
        <section className={styles.section}>
          {report2.isLoading ? <SectionLoader label="Загрузка 2-НДФЛ" /> : report2.isError ? <ErrorState message="Не удалось сформировать список 2-НДФЛ" onRetry={() => void report2.refetch()} /> : report2.data ? (
            <>
              <div className={styles.cardHead}>
                <h3 className={styles.sectionTitle}>2-НДФЛ за {report2.data.year} год</h3>
                <Button view="action" onClick={() => void makeExport2()} loading={export2.isPending} qa="ndfl-2-export-button">Сформировать XML</Button>
              </div>
              <WarningsList warnings={report2.data.warnings} />
              {report2.data.items.length === 0 ? <EmptyState title="Нет данных 2-НДФЛ" description="За выбранный год нет доходов сотрудников" /> : (
                <div className={styles.list}>
                  {report2.data.items.map((item) => (
                    <div key={item.employeeId} className={styles.card} data-qa={`ndfl2-item-${item.employeeId}`}>
                      <div className={styles.cardHead}>
                        <span className={styles.cardTitle}>{item.employeeName}</span>
                        <Label theme={item.ready ? 'success' : 'warning'}>{item.ready ? 'Данные полные' : `Не хватает: ${item.missingFields.join(', ')}`}</Label>
                      </div>
                      <div className={styles.cardMeta}>
                        <span>ИНН: {item.inn ?? '—'}</span>
                        <span>Дата рождения: {item.birthDate ? formatDateRu(item.birthDate) : '—'}</span>
                        <span>Адрес: {item.address ?? '—'}</span>
                        <span>Статус: {item.status}</span>
                        <span>Доход: {fmt(item.totalIncomeKopecks)}</span>
                        <span>База: {fmt(item.totalTaxableBaseKopecks)}</span>
                        <span>Налог: {fmt(item.totalTaxAssessedKopecks)}</span>
                      </div>
                      <WarningsList warnings={item.warnings} />
                    </div>
                  ))}
                </div>
              )}
            </>
          ) : null}
        </section>
      ) : null}

      {tab === 'exports' ? (
        <section className={styles.section}>
          <h3 className={styles.sectionTitle}>Сохранённые выгрузки</h3>
          {exportsQuery.isLoading ? <SectionLoader label="Загрузка выгрузок" /> : exportsQuery.isError ? <ErrorState message="Не удалось загрузить выгрузки" onRetry={() => void exportsQuery.refetch()} /> : (exportsQuery.data?.items.length ?? 0) === 0 ? <EmptyState title="Выгрузок пока нет" description="Сформируйте XML на вкладках 6-НДФЛ или 2-НДФЛ" /> : (
            <div className={styles.tableWrap}>
              <table className={styles.table}>
                <thead><tr><th>ID</th><th>Тип</th><th>Год</th><th>Квартал</th><th>Файл</th><th>Создано</th><th /></tr></thead>
                <tbody>
                  {(exportsQuery.data?.items ?? []).map((item) => (
                    <tr key={item.id} data-qa={`ndfl-export-${item.id}`}>
                      <td>{item.id}</td>
                      <td>{item.reportType}</td>
                      <td>{item.year}</td>
                      <td>{item.quarter ?? '—'}</td>
                      <td>{item.fileName}</td>
                      <td>{formatDateRu(item.createdAt.slice(0, 10))}</td>
                      <td><Button size="s" view="outlined" onClick={() => void downloadExport(item)}>Скачать XML</Button></td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          )}
        </section>
      ) : null}
    </div>
  );
}
