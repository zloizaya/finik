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

import { useState } from 'react';
import { Button, Dialog, Label, Select, Text, TextInput } from '@gravity-ui/uikit';
import { DatePicker } from '@gravity-ui/date-components';
import { Check, CircleInfo, Pencil, Plus, TrashBin, Xmark } from '@gravity-ui/icons';
import { ApiError } from '../../../shared/api/http-client';
import { errorToMessage } from '../../../shared/lib/form';
import { PERMISSIONS, usePermission } from '../../../shared/lib/permissions';
import { notifyError, notifySuccess } from '../../../shared/lib/toasts';
import {
  UI_DATE_FORMAT,
  formatDateRu,
  fromApiDate,
  toApiDate,
  today,
} from '../../../shared/lib/date';
import {
  asKopecks,
  formatKopecks,
  minorUnitsToInput,
  parseRublesInput,
} from '../../../shared/lib/money';
import {
  ConfirmDialog,
  DataPagination,
  ErrorState,
  MoneyInput,
} from '../../../shared/ui';
import { TableSkeleton } from '../../../shared/ui/data-table';
import {
  useAllEmployeesQuery,
  useApproveSickLeaveMutation,
  useCancelSickLeaveMutation,
  useCreateSickLeaveMutation,
  useDeleteSickLeaveMutation,
  usePayrollSickLeavesQuery,
  usePreviewSickLeaveMutation,
  useUpdateSickLeaveMutation,
} from '../api/payroll-api';
import {
  SICK_LEAVE_CAUSE_LABEL,
  type SickLeave,
  type SickLeaveBreakdown,
  type SickLeaveCause,
  type SickLeavePayload,
  type SickLeavePreview,
  type SickLeaveStatus,
} from '../../../entities/payroll';
import { humanizePayrollWarnings } from '../lib/payroll-warnings';
import { PayrollBadge, PayrollEmptyState, EmployeeSearchSelect } from './payroll-ui';
import styles from './sick-leaves.module.css';

const STATUS_OPTIONS = [
  { value: 'all', content: 'Все статусы' },
  { value: 'draft', content: 'Черновик' },
  { value: 'approved', content: 'Утверждён' },
  { value: 'cancelled', content: 'Отменён' },
];

const CAUSE_OPTIONS = [
  { value: 'general_illness', content: SICK_LEAVE_CAUSE_LABEL.general_illness },
  { value: 'work_injury', content: SICK_LEAVE_CAUSE_LABEL.work_injury },
  { value: 'childcare', content: SICK_LEAVE_CAUSE_LABEL.childcare },
  { value: 'other', content: SICK_LEAVE_CAUSE_LABEL.other },
];

const CAUSE_FILTER_OPTIONS = [{ value: 'all', content: 'Все причины' }, ...CAUSE_OPTIONS];

function formatMonthLabel(value: string): string {
  const [year, month] = value.split('-').map(Number);
  if (!Number.isFinite(year) || !Number.isFinite(month) || month < 1 || month > 12) return value;
  const raw = new Intl.DateTimeFormat('ru-RU', { month: 'long', year: 'numeric' }).format(new Date(year, month - 1, 1));
  return raw.charAt(0).toUpperCase() + raw.slice(1);
}

function humanStatusLabel(status: string): string {
  if (status === 'paid') return 'выплачено';
  if (status === 'cancelled') return 'отменено';
  if (status === 'calculated') return 'начислено';
  return 'в работе';
}

function errorMessage(error: unknown): string {
  if (error instanceof ApiError) return error.message;
  return errorToMessage(error);
}

function formatMoney(value: number | null | undefined, currency: string): string {
  if (typeof value !== 'number' || !Number.isFinite(value)) return '—';
  return formatKopecks(asKopecks(Math.trunc(value)), currency);
}

function percent(bps: number | null | undefined): string {
  if (typeof bps !== 'number') return '—';
  const value = bps / 100;
  return `${Number.isInteger(value) ? value : value.toFixed(2)} %`;
}

function toNullableKopecks(value: string, field: string): { value: number | null; error?: string } {
  const trimmed = value.trim();
  if (trimmed === '') return { value: null };
  const parsed = parseRublesInput(trimmed);
  if (parsed === null) {
    return { value: null, error: `Поле «${field}»: введите сумму в рублях, например 1500 или 1500,50` };
  }
  return { value: parsed };
}

function toNullableMonths(value: string): { value: number | null; error?: string } {
  const trimmed = value.trim();
  if (trimmed === '') return { value: null };
  if (!/^\d+$/.test(trimmed)) {
    return { value: null, error: 'Стаж в месяцах должен быть целым неотрицательным числом' };
  }
  const parsed = Number(trimmed);
  if (!Number.isSafeInteger(parsed) || parsed < 0) {
    return { value: null, error: 'Стаж в месяцах должен быть целым неотрицательным числом' };
  }
  return { value: parsed };
}

export interface SickLeaveBreakdownSummaryProps {
  breakdown: SickLeaveBreakdown | null;
  currency?: string;
  employerAmount?: number | null;
  sfrAmount?: number | null;
  grossAmount?: number | null;
  ndfl?: number | null;
  ndflEmployer?: number | null;
  ndflSfr?: number | null;
  contributions?: number | null;
  netAmount?: number | null;
  netSfrAmount?: number | null;
  totalNetAmount?: number | null;
  warnings?: string[];
}

/** Детали расчёта больничного: работодатель vs информационная доля СФР. */
export function SickLeaveBreakdownSummary({
  breakdown,
  currency = 'RUB',
  employerAmount,
  sfrAmount,
  grossAmount,
  ndfl,
  ndflEmployer,
  ndflSfr,
  contributions,
  netAmount,
  netSfrAmount,
  totalNetAmount,
  warnings,
}: SickLeaveBreakdownSummaryProps) {
  const b = breakdown ?? {};
  const employer = employerAmount ?? b.employerAmount;
  const sfr = sfrAmount ?? b.sfrAmount;
  const gross = grossAmount ?? b.grossAmount;
  const totalNdfl = ndfl ?? b.ndfl;
  const employerNdfl = ndflEmployer ?? b.ndflEmployer;
  const sfrNdfl = ndflSfr ?? b.ndflSfr;
  const contributionAmount = contributions ?? b.contributions;
  const employerNet = netAmount ?? b.netAmount;
  const sfrNet = netSfrAmount ?? b.netSfrAmount;
  const totalNet = totalNetAmount ?? b.totalNetAmount;
  const reference = b.reference;
  const year1 = reference?.year1;
  const year2 = reference?.year2;
  const warningsList = humanizePayrollWarnings((warnings ?? b.warnings ?? []).filter((item): item is string => typeof item === 'string'));
  const months = b.months ?? [];
  const overlappingPayments = b.approval?.overlappingPayments ?? [];

  return (
    <div className={styles.breakdown} data-qa="sick-leave-breakdown">
      <div className={styles.note}>
        <b>Информационно:</b> доля СФР ({formatMoney(sfr, currency)}) не входит в расходы и выплаты
        работодателя. В расчёт ФОТ включается только доля работодателя за первые дни.
      </div>

      <div className={styles.summaryGrid}>
        <div className={styles.metric} data-qa="sick-leave-employer-metric">
          <span className={styles.label}>Работодатель (первые дни)</span>
          <span className={styles.metricValue}>{formatMoney(employer, currency)}</span>
          <span className={styles.hint}>
            К выплате работодателем: {formatMoney(employerNet, currency)}
          </span>
        </div>
        <div className={styles.metric} data-qa="sick-leave-sfr-metric">
          <span className={styles.label}>СФР (информационно)</span>
          <span className={`${styles.metricValue} ${styles.metricMuted}`}>
            {formatMoney(sfr, currency)}
          </span>
          <span className={styles.hint}>К выплате СФР: {formatMoney(sfrNet, currency)}</span>
        </div>
        <div className={styles.metric}>
          <span className={styles.label}>Начислено всего (информационно)</span>
          <span className={`${styles.metricValue} ${styles.metricAccent}`}>
            {formatMoney(gross, currency)}
          </span>
          <span className={styles.hint}>
            К выплате с учётом СФР: {formatMoney(totalNet, currency)}
          </span>
        </div>
        <div className={styles.metric}>
          <span className={styles.label}>НДФЛ</span>
          <span className={styles.metricValue}>{formatMoney(totalNdfl, currency)}</span>
          <span className={styles.hint}>
            Работодатель: {formatMoney(employerNdfl, currency)} · СФР:{' '}
            {formatMoney(sfrNdfl, currency)}
          </span>
        </div>
        <div className={styles.metric}>
          <span className={styles.label}>Страховые взносы</span>
          <span className={styles.metricValue}>{formatMoney(contributionAmount, currency)}</span>
          <span className={styles.hint}>Начисляются только на долю работодателя</span>
        </div>
        <div className={styles.metric}>
          <span className={styles.label}>Дни</span>
          <span className={styles.metricValue}>
            {b.days?.totalCalendarDays ?? '—'} календ. · {b.days?.employerDays ?? '—'} работодатель ·{' '}
            {b.days?.sfrDays ?? '—'} СФР
          </span>
          <span className={styles.hint}>Первые дни оплачивает работодатель</span>
        </div>
      </div>

      <div className={styles.detailsGrid}>
        <div className={styles.detail}>
          <span className={styles.label}>Расчётный период (2 года)</span>
          <span>
            {year1
              ? `${year1.year}: ${formatMoney(year1.earningsKopecks, currency)}${year1.manual ? ' (ручной)' : ''} → ${formatMoney(year1.cappedEarningsKopecks, currency)}${year1.limitKopecks !== null ? ` (лимит ${formatMoney(year1.limitKopecks, currency)})` : ''}`
              : '—'}
          </span>
          <span>
            {year2
              ? `${year2.year}: ${formatMoney(year2.earningsKopecks, currency)}${year2.manual ? ' (ручной)' : ''} → ${formatMoney(year2.cappedEarningsKopecks, currency)}${year2.limitKopecks !== null ? ` (лимит ${formatMoney(year2.limitKopecks, currency)})` : ''}`
              : '—'}
          </span>
        </div>
        <div className={styles.detail}>
          <span className={styles.label}>Средний дневной заработок</span>
          <span>{formatMoney(reference?.averageDailyKopecks, currency)}</span>
          <span className={styles.hint}>
            МРОТ-минимум: {formatMoney(b.mrot?.dailyKopecks, currency)} в день{' '}
            {b.mrot?.applied ? '(применён)' : ''}
          </span>
        </div>
        <div className={styles.detail}>
          <span className={styles.label}>Страховой стаж</span>
          <span>
            {b.experience?.months ?? '—'} мес. ({b.experience?.source === 'manual' ? 'вручную' : 'из профиля'})
          </span>
        </div>
        <div className={styles.detail}>
          <span className={styles.label}>Процент пособия</span>
          <span>
            {percent(b.daily?.rateBps ?? b.experience?.rateBps)}{' '}
            {b.experience?.rateSource === 'cause' ? '(по причине)' : '(по стажу)'}
          </span>
          <span className={styles.hint}>
            Дневное пособие: {formatMoney(b.daily?.benefitKopecks, currency)}
          </span>
        </div>
      </div>

      {months.length > 0 ? (
        <table className={styles.monthsTable} data-qa="sick-leave-months">
          <thead>
            <tr>
              <th>Месяц</th>
              <th>Дни (раб./СФР)</th>
              <th className={styles.right}>Работодатель</th>
              <th className={styles.right}>СФР (инфо)</th>
              <th className={styles.right}>Итого</th>
            </tr>
          </thead>
          <tbody>
            {months.map((month) => (
              <tr key={month.month}>
                <td>
                  {formatMonthLabel(month.month)}{' '}
                  {month.limitApplied ? (
                    <Label size="xs" theme="warning">
                      лимит
                    </Label>
                  ) : null}
                </td>
                <td>
                  {month.employerDays} / {month.sfrDays}
                </td>
                <td className={styles.right}>{formatMoney(month.employerAmount, currency)}</td>
                <td className={styles.right}>{formatMoney(month.sfrAmount, currency)}</td>
                <td className={styles.right}>{formatMoney(month.totalAmount, currency)}</td>
              </tr>
            ))}
          </tbody>
        </table>
      ) : null}

      {overlappingPayments.length > 0 ? (
        <div className={styles.note} data-qa="sick-leave-overlap-info">
          Пересекающиеся начисления ФОТ не пересчитываются автоматически:{' '}
          {overlappingPayments
            .map(
              (payment) =>
                `начисление за ${formatDateRu(payment.periodStart)} — ${formatDateRu(payment.periodEnd)} (${humanStatusLabel(payment.status)})`,
            )
            .join('; ')}
          .
        </div>
      ) : null}

      {warningsList.length > 0 ? (
        <ul className={styles.warnings} data-qa="sick-leave-warnings">
          {warningsList.map((warning) => (
            <li key={warning}>{warning}</li>
          ))}
        </ul>
      ) : null}
    </div>
  );
}

/** Детали больничного листа с разбивкой расчёта. */
export function SickLeaveDetailsModal({
  open,
  sickLeave,
  onClose,
}: {
  open: boolean;
  sickLeave: SickLeave | null;
  onClose: () => void;
}) {
  return (
    <Dialog open={open} onClose={onClose} size="l" qa="sick-leave-details-dialog">
      <Dialog.Header caption="Детали больничного листа" />
      <Dialog.Body>
        {sickLeave ? (
          <div className={styles.formStack}>
            <div className={styles.modalSummary}>
              <div className={styles.field}>
                <span className={styles.label}>Сотрудник</span>
                <span>{sickLeave.employeeName}</span>
              </div>
              <div className={styles.field}>
                <span className={styles.label}>Больничный</span>
                <span>{sickLeave.certificateNumber}</span>
              </div>
              <div className={styles.field}>
                <span className={styles.label}>Статус</span>
                <span>
                  <PayrollBadge
                    tone={sickLeave.status === 'approved' ? 'success' : sickLeave.status === 'draft' ? 'info' : 'neutral'}
                  >
                    {sickLeave.statusLabel}
                  </PayrollBadge>
                </span>
              </div>
              <div className={styles.field}>
                <span className={styles.label}>Период</span>
                <span>
                  {formatDateRu(sickLeave.startDate)} — {formatDateRu(sickLeave.endDate)}
                </span>
              </div>
              <div className={styles.field}>
                <span className={styles.label}>Причина</span>
                <span>{sickLeave.causeLabel}</span>
              </div>
              <div className={styles.field}>
                <span className={styles.label}>Дата выдачи</span>
                <span>{formatDateRu(sickLeave.issueDate)}</span>
              </div>
            </div>
            <SickLeaveBreakdownSummary
              breakdown={sickLeave.breakdown}
              currency="RUB"
              employerAmount={sickLeave.employerAmount}
              sfrAmount={sickLeave.sfrAmount}
              grossAmount={sickLeave.grossAmount}
              ndfl={sickLeave.ndfl}
              ndflEmployer={sickLeave.ndflEmployer}
              ndflSfr={sickLeave.ndflSfr}
              contributions={sickLeave.contributions}
              netAmount={sickLeave.netAmount}
              netSfrAmount={sickLeave.netSfrAmount}
              totalNetAmount={sickLeave.totalNetAmount}
              warnings={sickLeave.warnings}
            />
          </div>
        ) : null}
      </Dialog.Body>
      <Dialog.Footer
        onClickButtonCancel={onClose}
        textButtonCancel="Закрыть"
        propsButtonCancel={{ view: 'action' }}
      />
    </Dialog>
  );
}

interface SickLeaveFormState {
  employeeId: string;
  certificateNumber: string;
  issueDate: string;
  startDate: string;
  endDate: string;
  cause: SickLeaveCause;
  manualYear1: string;
  manualYear2: string;
  experienceOverride: string;
}

function initialState(sickLeave: SickLeave | null, defaultEmployeeId?: number | null): SickLeaveFormState {
  return {
    employeeId:
      sickLeave?.employeeId !== undefined
        ? String(sickLeave.employeeId)
        : defaultEmployeeId
          ? String(defaultEmployeeId)
          : '',
    certificateNumber: sickLeave?.certificateNumber ?? '',
    issueDate: sickLeave?.issueDate ?? today(),
    startDate: sickLeave?.startDate ?? today(),
    endDate: sickLeave?.endDate ?? today(),
    cause: sickLeave?.cause ?? 'general_illness',
    manualYear1:
      sickLeave?.manualEarningsYear1Kopecks !== null && sickLeave?.manualEarningsYear1Kopecks !== undefined
        ? minorUnitsToInput(sickLeave.manualEarningsYear1Kopecks, 2)
        : '',
    manualYear2:
      sickLeave?.manualEarningsYear2Kopecks !== null && sickLeave?.manualEarningsYear2Kopecks !== undefined
        ? minorUnitsToInput(sickLeave.manualEarningsYear2Kopecks, 2)
        : '',
    experienceOverride:
      sickLeave?.insuranceExperienceMonthsOverride !== null &&
      sickLeave?.insuranceExperienceMonthsOverride !== undefined
        ? String(sickLeave.insuranceExperienceMonthsOverride)
        : '',
  };
}

/** Создание/изменение черновика больничного с предварительным расчётом. */
export function SickLeaveFormModal({
  open,
  sickLeave,
  defaultEmployeeId,
  onClose,
}: {
  open: boolean;
  sickLeave: SickLeave | null;
  defaultEmployeeId?: number | null;
  onClose: () => void;
}) {
  const isEdit = sickLeave !== null;
  const [form, setForm] = useState<SickLeaveFormState>(() => initialState(sickLeave, defaultEmployeeId));
  const [error, setError] = useState<string | null>(null);
  const [preview, setPreview] = useState<SickLeavePreview | null>(null);
  const employeesQuery = useAllEmployeesQuery(open);
  const previewMutation = usePreviewSickLeaveMutation();
  const createMutation = useCreateSickLeaveMutation();
  const updateMutation = useUpdateSickLeaveMutation();

  const startYear = /^\d{4}-\d{2}-\d{2}$/.test(form.startDate)
    ? Number(form.startDate.slice(0, 4))
    : new Date().getFullYear();
  const referenceYear1 = startYear - 2;
  const referenceYear2 = startYear - 1;

  const payload = (): { data: SickLeavePayload | null; error: string | null } => {
    const employeeId = Number(form.employeeId);
    if (!Number.isInteger(employeeId) || employeeId < 1) {
      return { data: null, error: 'Выберите сотрудника' };
    }
    if (form.certificateNumber.trim() === '') {
      return { data: null, error: 'Укажите номер больничного' };
    }
    if (!form.startDate || !form.endDate || !form.issueDate) {
      return { data: null, error: 'Укажите даты больничного' };
    }
    if (form.endDate < form.startDate) {
      return { data: null, error: 'Дата окончания не может быть раньше даты начала' };
    }
    const manual1 = toNullableKopecks(form.manualYear1, `доход за ${referenceYear1} год`);
    if (manual1.error) return { data: null, error: manual1.error };
    const manual2 = toNullableKopecks(form.manualYear2, `доход за ${referenceYear2} год`);
    if (manual2.error) return { data: null, error: manual2.error };
    const experience = toNullableMonths(form.experienceOverride);
    if (experience.error) return { data: null, error: experience.error };

    return {
      data: {
        employeeId,
        certificateNumber: form.certificateNumber.trim(),
        issueDate: form.issueDate,
        startDate: form.startDate,
        endDate: form.endDate,
        cause: form.cause,
        manualEarningsYear1Kopecks: manual1.value,
        manualEarningsYear2Kopecks: manual2.value,
        insuranceExperienceMonthsOverride: experience.value,
      },
      error: null,
    };
  };

  const runPreview = async (): Promise<void> => {
    setError(null);
    const built = payload();
    if (!built.data) {
      setError(built.error);
      return;
    }
    try {
      const result = await previewMutation.mutateAsync(built.data);
      setPreview(result);
    } catch (previewError) {
      setPreview(null);
      setError(errorMessage(previewError));
    }
  };

  const submit = async (): Promise<void> => {
    setError(null);
    const built = payload();
    if (!built.data) {
      setError(built.error);
      return;
    }
    try {
      if (isEdit && sickLeave) {
        await updateMutation.mutateAsync({ id: sickLeave.id, payload: built.data });
        notifySuccess('Больничный сохранён и пересчитан', sickLeave.certificateNumber);
      } else {
        await createMutation.mutateAsync(built.data);
        notifySuccess('Черновик больничного создан', built.data.certificateNumber);
      }
      onClose();
    } catch (saveError) {
      setError(errorMessage(saveError));
    }
  };

  const busy =
    previewMutation.isPending || createMutation.isPending || updateMutation.isPending;

  return (
    <Dialog open={open} onClose={onClose} size="l" qa="sick-leave-form-dialog">
      <Dialog.Header caption={isEdit ? 'Изменить больничный' : 'Новый больничный'} />
      <Dialog.Body>
        <div className={styles.formStack}>
          <EmployeeSearchSelect
            employees={(employeesQuery.data ?? []).filter((employee) => employee.status !== 'terminated' || employee.id === sickLeave?.employeeId)}
            value={form.employeeId}
            onChange={(value) => setForm((current) => ({ ...current, employeeId: value }))}
            label="Сотрудник"
            qa="sick-leave-employee"
          />
          <div className={styles.grid3}>
            <TextInput
              label="Номер больничного"
              value={form.certificateNumber}
              onUpdate={(value) => setForm((current) => ({ ...current, certificateNumber: value }))}
              qa="sick-leave-certificate"
            />
            <Select
              label="Причина"
              value={[form.cause]}
              options={CAUSE_OPTIONS}
              onUpdate={(value) =>
                setForm((current) => ({ ...current, cause: (value[0] ?? 'general_illness') as SickLeaveCause }))
              }
              qa="sick-leave-cause"
            />
            <div className={styles.field}>
              <span className={styles.label}>Дата выдачи</span>
              <DatePicker
                format={UI_DATE_FORMAT}
                value={fromApiDate(form.issueDate)}
                onUpdate={(value) => {
                  if (value) setForm((current) => ({ ...current, issueDate: toApiDate(value) }));
                }}
                className={styles.dateControl}
              />
            </div>
          </div>
          <div className={styles.grid}>
            <div className={styles.field}>
              <span className={styles.label}>Начало больничного</span>
              <DatePicker
                format={UI_DATE_FORMAT}
                value={fromApiDate(form.startDate)}
                onUpdate={(value) => {
                  if (value) setForm((current) => ({ ...current, startDate: toApiDate(value) }));
                }}
                className={styles.dateControl}
              />
            </div>
            <div className={styles.field}>
              <span className={styles.label}>Окончание больничного</span>
              <DatePicker
                format={UI_DATE_FORMAT}
                value={fromApiDate(form.endDate)}
                onUpdate={(value) => {
                  if (value) setForm((current) => ({ ...current, endDate: toApiDate(value) }));
                }}
                className={styles.dateControl}
              />
            </div>
          </div>

          <Text variant="subheader-2" as="h3" className={styles.sectionTitle}>
            Ручные данные (необязательно)
          </Text>
          <div className={styles.hint}>
            Если данные за расчётные годы отсутствуют в начислениях (например, предыдущий работодатель),
            укажите доход вручную. Ручной доход заменяет автосумму за соответствующий год.
          </div>
          <div className={styles.grid3}>
            <MoneyInput
              label={`Доход за ${referenceYear1} год`}
              value={form.manualYear1}
              onUpdate={(value) => setForm((current) => ({ ...current, manualYear1: value }))}
              formatThousands
              qa="sick-leave-manual-year1"
            />
            <MoneyInput
              label={`Доход за ${referenceYear2} год`}
              value={form.manualYear2}
              onUpdate={(value) => setForm((current) => ({ ...current, manualYear2: value }))}
              formatThousands
              qa="sick-leave-manual-year2"
            />
            <TextInput
              label="Страховой стаж, мес. (ручной)"
              value={form.experienceOverride}
              onUpdate={(value) => setForm((current) => ({ ...current, experienceOverride: value }))}
              qa="sick-leave-experience-override"
            />
          </div>

          <div className={styles.actions}>
            <Button
              view="outlined"
              onClick={() => void runPreview()}
              loading={previewMutation.isPending}
              disabled={busy}
              qa="sick-leave-preview-button"
            >
              Рассчитать предварительно
            </Button>
          </div>

          {error ? (
            <p className={styles.error} role="alert">
              {error}
            </p>
          ) : null}

          {preview ? (
            <div data-qa="sick-leave-preview-result">
              <SickLeaveBreakdownSummary
                breakdown={preview.breakdown}
                currency={preview.currency}
                employerAmount={preview.employerAmount}
                sfrAmount={preview.sfrAmount}
                grossAmount={preview.grossAmount}
                ndfl={preview.ndfl}
                ndflEmployer={preview.ndflEmployer}
                ndflSfr={preview.ndflSfr}
                contributions={preview.contributions}
                netAmount={preview.netAmount}
                netSfrAmount={preview.netSfrAmount}
                totalNetAmount={preview.totalNetAmount}
                warnings={preview.warnings}
              />
            </div>
          ) : null}
        </div>
      </Dialog.Body>
      <Dialog.Footer
        onClickButtonCancel={onClose}
        onClickButtonApply={() => void submit()}
        textButtonCancel="Отмена"
        textButtonApply={isEdit ? 'Сохранить' : 'Создать черновик'}
        loading={createMutation.isPending || updateMutation.isPending}
        propsButtonApply={{ view: 'action', qa: 'sick-leave-submit' }}
      />
    </Dialog>
  );
}

/** Вкладка «Больничные» в ФОТ и блок в карточке сотрудника. */
export function SickLeavesPanel({ employeeId }: { employeeId?: number | null } = {}) {
  const fixedEmployeeId = employeeId ?? null;
  const canRead = usePermission(PERMISSIONS.payrollSickLeaveRead);
  const canCreate = usePermission(PERMISSIONS.payrollSickLeaveCreate);
  const canUpdate = usePermission(PERMISSIONS.payrollSickLeaveUpdate);
  const canDelete = usePermission(PERMISSIONS.payrollSickLeaveDelete);
  const canApprove = usePermission(PERMISSIONS.payrollSickLeaveApprove);
  const canCancel = usePermission(PERMISSIONS.payrollSickLeaveCancel);

  const [employeeFilter, setEmployeeFilter] = useState('all');
  const [statusFilter, setStatusFilter] = useState<'all' | SickLeaveStatus>('all');
  const [causeFilter, setCauseFilter] = useState<'all' | SickLeaveCause>('all');
  const [page, setPage] = useState(1);
  const [formModal, setFormModal] = useState<{ open: boolean; sickLeave: SickLeave | null }>({
    open: false,
    sickLeave: null,
  });
  const [details, setDetails] = useState<SickLeave | null>(null);
  const [approving, setApproving] = useState<SickLeave | null>(null);
  const [cancelling, setCancelling] = useState<SickLeave | null>(null);
  const [deleting, setDeleting] = useState<SickLeave | null>(null);

  const employeesQuery = useAllEmployeesQuery(canCreate && fixedEmployeeId === null);
  const approveMutation = useApproveSickLeaveMutation();
  const cancelMutation = useCancelSickLeaveMutation();
  const deleteMutation = useDeleteSickLeaveMutation();

  const query = usePayrollSickLeavesQuery(
    {
      employeeId:
        fixedEmployeeId !== null
          ? fixedEmployeeId
          : employeeFilter === 'all'
            ? null
            : Number(employeeFilter),
      status: statusFilter === 'all' ? null : statusFilter,
      cause: causeFilter === 'all' ? null : causeFilter,
    },
    page,
    20,
    canRead,
  );

  const employeeOptions = [
    { value: 'all', content: 'Все сотрудники' },
    ...(employeesQuery.data ?? []).map((employee) => ({
      value: String(employee.id),
      content: `${employee.fullName} · ${employee.position}`,
    })),
  ];

  if (!canRead) {
    return (
      <PayrollEmptyState
        title="Недостаточно прав"
        description="Просмотр больничных доступен администратору и бухгалтеру."
        qa="sick-leaves-access-denied"
      />
    );
  }

  const runApprove = async (sickLeave: SickLeave): Promise<void> => {
    try {
      const approved = await approveMutation.mutateAsync(sickLeave.id);
      setApproving(null);
      const warnings = humanizePayrollWarnings(approved.warnings ?? []);
      notifySuccess(
        'Больничный утверждён',
        warnings.length > 0 ? warnings.join('; ') : sickLeave.employeeName,
      );
      if (warnings.length > 0) setDetails(approved);
    } catch (error) {
      setApproving(null);
      notifyError('Не удалось утвердить больничный', errorMessage(error));
    }
  };

  const runCancel = async (sickLeave: SickLeave): Promise<void> => {
    try {
      await cancelMutation.mutateAsync(sickLeave.id);
      setCancelling(null);
      notifySuccess('Больничный отменён', sickLeave.certificateNumber);
    } catch (error) {
      setCancelling(null);
      notifyError('Не удалось отменить больничный', errorMessage(error));
    }
  };

  const runDelete = async (sickLeave: SickLeave): Promise<void> => {
    try {
      await deleteMutation.mutateAsync(sickLeave.id);
      setDeleting(null);
      notifySuccess('Черновик удалён', sickLeave.certificateNumber);
    } catch (error) {
      setDeleting(null);
      notifyError('Не удалось удалить черновик', errorMessage(error));
    }
  };

  return (
    <div className={styles.panel} data-qa="sick-leaves-panel">
      <div className={styles.toolbar}>
        {fixedEmployeeId === null ? (
          <Select
            label="Сотрудник"
            width={260}
            filterable
            value={[employeeFilter]}
            options={employeeOptions}
            onUpdate={(value) => {
              setEmployeeFilter(value[0] ?? 'all');
              setPage(1);
            }}
            qa="sick-leaves-filter-employee"
          />
        ) : null}
        <Select
          label="Статус"
          width={180}
          value={[statusFilter]}
          options={STATUS_OPTIONS}
          onUpdate={(value) => {
            setStatusFilter((value[0] ?? 'all') as 'all' | SickLeaveStatus);
            setPage(1);
          }}
          qa="sick-leaves-filter-status"
        />
        <Select
          label="Причина"
          width={220}
          value={[causeFilter]}
          options={CAUSE_FILTER_OPTIONS}
          onUpdate={(value) => {
            setCauseFilter((value[0] ?? 'all') as 'all' | SickLeaveCause);
            setPage(1);
          }}
          qa="sick-leaves-filter-cause"
        />
        <span className={styles.spacer} />
        {canCreate ? (
          <Button
            view="action"
            onClick={() => setFormModal({ open: true, sickLeave: null })}
            qa="sick-leave-create"
          >
            <Button.Icon>
              <Plus width={16} height={16} />
            </Button.Icon>
            Новый больничный
          </Button>
        ) : null}
      </div>

      {query.isLoading ? (
        <TableSkeleton rows={5} columns={6} label="Загрузка больничных" />
      ) : query.isError ? (
        <ErrorState
          message="Не удалось загрузить больничные. Проверьте соединение и повторите попытку."
          onRetry={() => void query.refetch()}
        />
      ) : !query.data || query.data.items.length === 0 ? (
        <PayrollEmptyState
          title="Больничных нет"
          description={
            fixedEmployeeId !== null
              ? 'У сотрудника пока нет больничных листов'
              : 'Создайте больничный лист, чтобы рассчитать пособие: первые дни оплачивает работодатель, остальные — СФР информационно'
          }
          action={
            canCreate ? (
              <Button view="action" onClick={() => setFormModal({ open: true, sickLeave: null })}>
                <Button.Icon>
                  <Plus />
                </Button.Icon>
                Новый больничный
              </Button>
            ) : undefined
          }
          qa="sick-leaves-empty"
        />
      ) : (
        <>
          <div className={styles.tableScroll}>
            <table className={styles.table} data-qa="sick-leaves-table">
              <thead>
                <tr>
                  <th>Сотрудник</th>
                  <th>Период и причина</th>
                  <th>Статус</th>
                  <th className={styles.right}>Работодатель</th>
                  <th className={styles.right}>СФР (инфо)</th>
                  <th className={styles.right}>НДФЛ</th>
                  <th className={styles.right}>Взносы</th>
                  <th />
                </tr>
              </thead>
              <tbody>
                {query.data.items.map((sickLeave) => (
                  <tr key={sickLeave.id} data-qa={`sick-leave-row-${sickLeave.id}`}>
                    <td>
                      <div>{sickLeave.employeeName}</div>
                      <div className={styles.muted}>{sickLeave.certificateNumber}</div>
                    </td>
                    <td>
                      <div>
                        {formatDateRu(sickLeave.startDate)} — {formatDateRu(sickLeave.endDate)}
                      </div>
                      <div className={styles.muted}>{sickLeave.causeLabel}</div>
                    </td>
                    <td>
                      <PayrollBadge
                        tone={sickLeave.status === 'approved' ? 'success' : sickLeave.status === 'draft' ? 'info' : 'neutral'}
                      >
                        {sickLeave.statusLabel}
                      </PayrollBadge>
                    </td>
                    <td className={styles.right}>
                      {formatKopecks(sickLeave.employerAmount)}
                      <div className={styles.muted}>
                        к выплате {formatKopecks(sickLeave.netAmount)}
                      </div>
                    </td>
                    <td className={styles.right}>
                      <span className={styles.muted}>{formatKopecks(sickLeave.sfrAmount)}</span>
                    </td>
                    <td className={styles.right}>{formatKopecks(sickLeave.ndfl)}</td>
                    <td className={styles.right}>{formatKopecks(sickLeave.contributions)}</td>
                    <td>
                      <div className={styles.actions}>
                        <Button
                          view="flat"
                          size="s"
                          onClick={() => setDetails(sickLeave)}
                          aria-label={`Детали больничного ${sickLeave.certificateNumber}`}
                          qa={`sick-leave-details-${sickLeave.id}`}
                        >
                          <CircleInfo width={16} height={16} />
                        </Button>
                        {sickLeave.status === 'draft' && canUpdate ? (
                          <Button
                            view="flat"
                            size="s"
                            onClick={() => setFormModal({ open: true, sickLeave })}
                            aria-label={`Изменить больничный ${sickLeave.certificateNumber}`}
                          >
                            <Pencil width={16} height={16} />
                          </Button>
                        ) : null}
                        {sickLeave.status === 'draft' && canApprove ? (
                          <Button
                            view="flat"
                            size="s"
                            onClick={() => setApproving(sickLeave)}
                            aria-label={`Утвердить больничный ${sickLeave.certificateNumber}`}
                            qa={`sick-leave-approve-${sickLeave.id}`}
                          >
                            <Check width={16} height={16} />
                          </Button>
                        ) : null}
                        {sickLeave.status !== 'cancelled' && canCancel ? (
                          <Button
                            view="flat"
                            size="s"
                            onClick={() => setCancelling(sickLeave)}
                            aria-label={`Отменить больничный ${sickLeave.certificateNumber}`}
                          >
                            <Xmark width={16} height={16} />
                          </Button>
                        ) : null}
                        {sickLeave.status === 'draft' && canDelete ? (
                          <Button
                            view="flat"
                            size="s"
                            onClick={() => setDeleting(sickLeave)}
                            aria-label={`Удалить больничный ${sickLeave.certificateNumber}`}
                            qa={`sick-leave-delete-${sickLeave.id}`}
                          >
                            <TrashBin width={16} height={16} />
                          </Button>
                        ) : null}
                      </div>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
          <DataPagination page={query.data} onPageChange={(nextPage) => setPage(nextPage)} />
        </>
      )}

      {formModal.open ? (
        <SickLeaveFormModal
          key={formModal.sickLeave?.id ?? `new-${fixedEmployeeId ?? 'all'}`}
          open
          sickLeave={formModal.sickLeave}
          defaultEmployeeId={fixedEmployeeId}
          onClose={() => setFormModal({ open: false, sickLeave: null })}
        />
      ) : null}

      <SickLeaveDetailsModal
        open={details !== null}
        sickLeave={details}
        onClose={() => setDetails(null)}
      />

      <ConfirmDialog
        open={approving !== null}
        title="Утвердить больничный?"
        message={
          <>
            Больничный <b>{approving?.certificateNumber}</b> ({approving?.employeeName}) будет
            утверждён. Если период пересекается с выплаченным начислением ФОТ, оно не будет
            пересчитано — появится предупреждение.
          </>
        }
        confirmLabel="Утвердить"
        loading={approveMutation.isPending}
        onConfirm={() => approving && void runApprove(approving)}
        onClose={() => setApproving(null)}
      />

      <ConfirmDialog
        open={cancelling !== null}
        title="Отменить больничный?"
        message={
          <>
            Больничный <b>{cancelling?.certificateNumber}</b> будет отменён. Утверждённый больничный,
            пересекающий выплаченное начисление, отменить нельзя.
          </>
        }
        confirmLabel="Отменить"
        danger
        loading={cancelMutation.isPending}
        onConfirm={() => cancelling && void runCancel(cancelling)}
        onClose={() => setCancelling(null)}
      />

      <ConfirmDialog
        open={deleting !== null}
        title="Удалить черновик?"
        message={
          <>
            Черновик <b>{deleting?.certificateNumber}</b> будет удалён безвозвратно.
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
