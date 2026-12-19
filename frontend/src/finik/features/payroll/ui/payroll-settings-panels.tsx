'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useState } from 'react';
import { Button, Checkbox, Dialog, Label, Select, Text, TextInput } from '@gravity-ui/uikit';
import { Pencil, Plus, TrashBin } from '@gravity-ui/icons';
import { ApiError } from '../../../shared/api/http-client';
import { errorToMessage } from '../../../shared/lib/form';
import { PERMISSIONS, usePermission } from '../../../shared/lib/permissions';
import { notifyError, notifySuccess } from '../../../shared/lib/toasts';
import { asKopecks, formatKopecks, minorUnitsToInput, parseRublesInput } from '../../../shared/lib/money';
import { formatDateRu, today } from '../../../shared/lib/date';
import { ConfirmDialog, DataPagination, EmptyState, ErrorState, SectionLoader } from '../../../shared/ui';
import {
  useAllEmployeesQuery,
  useCreatePayrollAdjustmentMutation,
  useCreatePayrollPolicyMutation,
  useDeletePayrollAdjustmentMutation,
  usePayrollAdjustmentsQuery,
  usePayrollCalendarQuery,
  usePayrollPoliciesQuery,
  usePayrollProfileQuery,
  useUpdatePayrollAdjustmentMutation,
  useUpdatePayrollCalendarMutation,
  useUpdatePayrollPolicyMutation,
  useUpdatePayrollProfileMutation,
} from '../api/payroll-api';
import type { PayrollAdjustment, PayrollAdjustmentKind, PayrollPolicy, PayrollPolicyConfig } from '../../../entities/payroll';
import type { ProductionCalendarDay } from '../../../entities/payroll';
import styles from './payroll-settings.module.css';

const POLICY_STATUS_OPTIONS = [
  { value: 'active', content: 'Активна' },
  { value: 'archived', content: 'Архив' },
];

const RESIDENCY_OPTIONS = [
  { value: 'resident', content: 'Резидент РФ' },
  { value: 'non_resident', content: 'Нерезидент' },
];

const ADJUSTMENT_KIND_OPTIONS = [
  { value: 'bonus', content: 'Премия' },
  { value: 'deduction', content: 'Удержание' },
  { value: 'other', content: 'Прочее' },
];

const ADJUSTMENT_KIND_LABEL: Record<PayrollAdjustmentKind, string> = {
  bonus: 'Премия',
  deduction: 'Удержание',
  other: 'Прочее',
};

const CURRENT_YEAR = new Date().getFullYear();

function errorMessage(error: unknown): string {
  if (error instanceof ApiError) return error.message;
  return errorToMessage(error);
}

function policyConfigSummary(config: PayrollPolicyConfig): string {
  const brackets = (config.ndflBrackets ?? [])
    .map((bracket) => `${bracket.upToKopecks === null ? 'свыше' : formatKopecks(asKopecks(bracket.upToKopecks))} ${bracket.rateBps / 100}%`)
    .join(', ');
  const tariffs = (config.contributionTariffs ?? [])
    .map((tariff) => `${tariff.code}: ${tariff.withinLimitBps / 100}%/${tariff.aboveLimitBps / 100}%`)
    .join(', ');
  return `НДФЛ: ${brackets || '—'} · взносы: ${tariffs || '—'} · предел базы: ${formatKopecks(asKopecks(config.contributionBaseLimitKopecks ?? 0))}`;
}

/* ===== Политики ФОТ ===== */

function PayrollPolicyModal({
  policy,
  onClose,
}: {
  policy: PayrollPolicy | null;
  onClose: () => void;
}) {
  const createMutation = useCreatePayrollPolicyMutation();
  const updateMutation = useUpdatePayrollPolicyMutation();
  const [name, setName] = useState(policy?.name ?? '');
  const [effectiveFrom, setEffectiveFrom] = useState(policy?.effectiveFrom ?? `${CURRENT_YEAR}-01-01`);
  const [status, setStatus] = useState<'active' | 'archived'>(policy?.status ?? 'active');
  const [configText, setConfigText] = useState(JSON.stringify(policy?.config ?? {}, null, 2));
  const [error, setError] = useState<string | null>(null);

  const save = async (): Promise<void> => {
    setError(null);
    let config: PayrollPolicyConfig;
    try {
      const parsed: unknown = JSON.parse(configText);
      if (typeof parsed !== 'object' || parsed === null || Array.isArray(parsed)) {
        throw new Error('config должен быть JSON-объектом');
      }
      config = parsed as PayrollPolicyConfig;
    } catch (parseError) {
      setError(parseError instanceof Error ? parseError.message : 'Некорректный JSON конфигурации');
      return;
    }
    try {
      if (policy) {
        await updateMutation.mutateAsync({
          id: policy.id,
          payload: { name, effectiveFrom, status, config },
        });
        notifySuccess('Политика сохранена', name);
      } else {
        await createMutation.mutateAsync({ name, effectiveFrom, status, config });
        notifySuccess('Политика создана', name);
      }
      onClose();
    } catch (saveError) {
      setError(errorMessage(saveError));
    }
  };

  const loading = createMutation.isPending || updateMutation.isPending;

  return (
    <Dialog open onClose={onClose} size="l" qa="payroll-policy-dialog">
      <Dialog.Header caption={policy ? 'Изменить политику ФОТ' : 'Новая политика ФОТ'} />
      <Dialog.Body>
        <div className={styles.formStack}>
          <TextInput label="Название" value={name} onUpdate={setName} qa="payroll-policy-name" />
          <div className={styles.grid}>
            <TextInput
              label="Действует с (YYYY-MM-DD)"
              value={effectiveFrom}
              onUpdate={setEffectiveFrom}
              qa="payroll-policy-effective-from"
            />
            <Select
              label="Статус"
              value={[status]}
              options={POLICY_STATUS_OPTIONS}
              onUpdate={(value) => setStatus((value[0] ?? 'active') as 'active' | 'archived')}
              qa="payroll-policy-status"
            />
          </div>
          <div className={styles.field}>
            <span className={styles.label}>Конфигурация (JSON, ставки в базисных пунктах, суммы в копейках)</span>
            <textarea
              className={styles.textarea}
              value={configText}
              onChange={(event) => setConfigText(event.target.value)}
              data-qa="payroll-policy-config"
              spellCheck={false}
            />
            <span className={styles.hint}>
              ndflBrackets[{"{upToKopecks, rateBps}"}], contributionBaseLimitKopecks, contributionTariffs[{"{code, withinLimitBps, aboveLimitBps}"}], mrotKopecks, districtCoefficientBps, nonResidentNdflBps
            </span>
          </div>
          {error ? (
            <p className={styles.error} role="alert">
              {error}
            </p>
          ) : null}
        </div>
      </Dialog.Body>
      <Dialog.Footer
        onClickButtonCancel={onClose}
        onClickButtonApply={() => void save()}
        textButtonCancel="Отмена"
        textButtonApply="Сохранить"
        loading={loading}
        propsButtonApply={{ view: 'action', qa: 'payroll-policy-save' }}
      />
    </Dialog>
  );
}

export function PayrollPoliciesPanel() {
  const query = usePayrollPoliciesQuery();
  const canCreate = usePermission(PERMISSIONS.payrollPolicyCreate);
  const canUpdate = usePermission(PERMISSIONS.payrollPolicyUpdate);
  const [modal, setModal] = useState<{ open: boolean; policy: PayrollPolicy | null }>({
    open: false,
    policy: null,
  });

  if (query.isLoading) return <SectionLoader />;
  if (query.isError) {
    return <ErrorState message="Не удалось загрузить политики ФОТ" onRetry={() => void query.refetch()} />;
  }
  const policies = query.data ?? [];
  return (
    <div className={styles.panel}>
      <div className={styles.toolbar}>
        <Text color="secondary">
          Эффективные политики: прогрессивный НДФЛ, тарифы и предельная база взносов. Выбирается последняя активная с датой начала не позже конца периода.
        </Text>
        <span className={styles.spacer} />
        {canCreate ? (
          <Button view="action" onClick={() => setModal({ open: true, policy: null })} qa="payroll-policy-create">
            <Button.Icon>
              <Plus width={16} height={16} />
            </Button.Icon>
            Новая политика
          </Button>
        ) : null}
      </div>
      {policies.length === 0 ? (
        <EmptyState
          title="Политик пока нет"
          description="Создайте политику ФОТ, чтобы расчёт начислений стал доступен"
          action={
            canCreate ? (
              <Button view="action" onClick={() => setModal({ open: true, policy: null })}>
                Новая политика
              </Button>
            ) : undefined
          }
        />
      ) : (
        <div className={styles.list}>
          {policies.map((policy) => (
            <div key={policy.id} className={styles.card} data-qa={`payroll-policy-${policy.id}`}>
              <div className={styles.cardHeader}>
                <div className={styles.cardTitle}>
                  <span>{policy.name}</span>
                  <Label theme={policy.status === 'active' ? 'success' : 'normal'} size="xs">
                    {policy.status === 'active' ? 'активна' : 'архив'}
                  </Label>
                </div>
                {canUpdate ? (
                  <Button
                    view="flat"
                    size="s"
                    onClick={() => setModal({ open: true, policy })}
                    aria-label={`Изменить политику «${policy.name}»`}
                    qa={`payroll-policy-edit-${policy.id}`}
                  >
                    <Pencil width={16} height={16} />
                  </Button>
                ) : null}
              </div>
              <div className={styles.meta}>
                <span>с {policy.effectiveFrom}</span>
                <span>{policyConfigSummary(policy.config)}</span>
              </div>
            </div>
          ))}
        </div>
      )}
      {modal.open ? (
        <PayrollPolicyModal
          key={modal.policy?.id ?? 'new'}
          policy={modal.policy}
          onClose={() => setModal({ open: false, policy: null })}
        />
      ) : null}
    </div>
  );
}

/* ===== Производственный календарь ===== */

export function PayrollCalendarPanel() {
  const [year, setYear] = useState(CURRENT_YEAR);
  const query = usePayrollCalendarQuery(year);
  const updateMutation = useUpdatePayrollCalendarMutation();
  const canUpdate = usePermission(PERMISSIONS.payrollCalendarUpdate);
  const [editOpen, setEditOpen] = useState(false);
  const [daysText, setDaysText] = useState('[]');
  const [error, setError] = useState<string | null>(null);

  const yearOptions = Array.from({ length: 7 }, (_, index) => {
    const value = CURRENT_YEAR - 3 + index;
    return { value: String(value), content: String(value) };
  });

  const openEditor = (): void => {
    setDaysText(JSON.stringify(query.data?.days ?? [], null, 2));
    setError(null);
    setEditOpen(true);
  };

  const save = async (): Promise<void> => {
    setError(null);
    let parsed: unknown;
    try {
      parsed = JSON.parse(daysText);
    } catch {
      setError('Некорректный JSON');
      return;
    }
    if (!Array.isArray(parsed)) {
      setError('Ожидается JSON-массив дней');
      return;
    }
    const days: ProductionCalendarDay[] = [];
    for (const item of parsed) {
      if (
        typeof item !== 'object' ||
        item === null ||
        typeof (item as { date?: unknown }).date !== 'string' ||
        typeof (item as { isWorking?: unknown }).isWorking !== 'boolean'
      ) {
        setError('Каждый день: {date: "YYYY-MM-DD", isWorking: boolean, note: string|null}');
        return;
      }
      const note = (item as { note?: unknown }).note;
      days.push({
        date: (item as { date: string }).date,
        isWorking: (item as { isWorking: boolean }).isWorking,
        note: typeof note === 'string' ? note : null,
      });
    }
    try {
      await updateMutation.mutateAsync({ year, days });
      notifySuccess('Календарь сохранён', String(year));
      setEditOpen(false);
    } catch (saveError) {
      setError(errorMessage(saveError));
    }
  };

  return (
    <div className={styles.panel}>
      <div className={styles.toolbar}>
        <Select
          label="Год"
          width={140}
          value={[String(year)]}
          options={yearOptions}
          onUpdate={(value) => setYear(Number(value[0] ?? CURRENT_YEAR))}
          qa="payroll-calendar-year"
        />
        {query.data ? (
          <div className={styles.summary}>
            <span>Дней: {query.data.totalDays}</span>
            <span>Рабочих: {query.data.workingDays}</span>
          </div>
        ) : null}
        <span className={styles.spacer} />
        {canUpdate ? (
          <Button view="action" onClick={openEditor} qa="payroll-calendar-edit">
            <Button.Icon>
              <Pencil width={16} height={16} />
            </Button.Icon>
            Редактировать календарь
          </Button>
        ) : null}
      </div>
      {query.isLoading ? (
        <SectionLoader />
      ) : query.isError ? (
        <ErrorState message="Не удалось загрузить календарь" onRetry={() => void query.refetch()} />
      ) : !query.data || query.data.days.length === 0 ? (
        <EmptyState
          title="Календарь не заполнен"
          description="Без производственного календаря за год расчёт RUB-начислений возвращает 422 production_calendar_missing"
          action={
            canUpdate ? (
              <Button view="action" onClick={openEditor}>
                Заполнить календарь
              </Button>
            ) : undefined
          }
        />
      ) : (
        <div className={styles.scroll}>
          <table className={styles.table} data-qa="payroll-calendar-table">
            <thead>
              <tr>
                <th>Дата</th>
                <th>Тип</th>
                <th>Примечание</th>
              </tr>
            </thead>
            <tbody>
              {query.data.days.map((day) => (
                <tr key={day.date}>
                  <td className={styles.mono}>{day.date}</td>
                  <td>
                    <Label theme={day.isWorking ? 'success' : 'normal'} size="xs">
                      {day.isWorking ? 'рабочий' : 'выходной'}
                    </Label>
                  </td>
                  <td className={styles.muted}>{day.note ?? '—'}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}

      <Dialog open={editOpen} onClose={() => setEditOpen(false)} size="l" qa="payroll-calendar-dialog">
        <Dialog.Header caption={`Календарь на ${year} год`} />
        <Dialog.Body>
          <div className={styles.formStack}>
            <Text color="secondary">
              Массив дней года: date (YYYY-MM-DD), isWorking (bool), note (string|null). Сохранение заменяет календарь года целиком.
            </Text>
            <textarea
              className={styles.textarea}
              value={daysText}
              onChange={(event) => setDaysText(event.target.value)}
              data-qa="payroll-calendar-json"
              spellCheck={false}
            />
            {error ? (
              <p className={styles.error} role="alert">
                {error}
              </p>
            ) : null}
          </div>
        </Dialog.Body>
        <Dialog.Footer
          onClickButtonCancel={() => setEditOpen(false)}
          onClickButtonApply={() => void save()}
          textButtonCancel="Отмена"
          textButtonApply="Сохранить"
          loading={updateMutation.isPending}
          propsButtonApply={{ view: 'action', qa: 'payroll-calendar-save' }}
        />
      </Dialog>
    </div>
  );
}

/* ===== Профили сотрудников ===== */

function PayrollProfileForm({
  employeeId,
  profile,
  canUpdate,
}: {
  employeeId: number;
  profile: NonNullable<ReturnType<typeof usePayrollProfileQuery>['data']>;
  canUpdate: boolean;
}) {
  const updateMutation = useUpdatePayrollProfileMutation();
  const [taxResidency, setTaxResidency] = useState(profile.taxResidency);
  const [experience, setExperience] = useState(String(profile.insuranceExperienceMonths));
  const [coefficient, setCoefficient] = useState(
    profile.districtCoefficientBps === null ? '' : String(profile.districtCoefficientBps),
  );
  const [tariffCode, setTariffCode] = useState(profile.contributionTariffCode);
  const [deduction, setDeduction] = useState(minorUnitsToInput(profile.monthlyNdflDeduction, 2));
  const [regionalMrot, setRegionalMrot] = useState(
    profile.regionalMrotKopecks === null ? '' : minorUnitsToInput(profile.regionalMrotKopecks, 2),
  );
  const [error, setError] = useState<string | null>(null);

  const save = async (): Promise<void> => {
    setError(null);
    const deductionKopecks = parseRublesInput(deduction);
    if (deductionKopecks === null) {
      setError('Некорректный размер ежемесячного вычета');
      return;
    }
    const mrotKopecks = regionalMrot.trim() === '' ? null : parseRublesInput(regionalMrot);
    if (regionalMrot.trim() !== '' && mrotKopecks === null) {
      setError('Некорректный региональный МРОТ');
      return;
    }
    const experienceValue = Number(experience);
    if (!Number.isInteger(experienceValue) || experienceValue < 0) {
      setError('Страховой стаж должен быть целым неотрицательным числом месяцев');
      return;
    }
    const coefficientValue = coefficient.trim() === '' ? null : Number(coefficient);
    if (coefficientValue !== null && (!Number.isInteger(coefficientValue) || coefficientValue < 1)) {
      setError('Районный коэффициент задаётся в базисных пунктах (10000 = 1.0)');
      return;
    }
    try {
      await updateMutation.mutateAsync({
        employeeId,
        payload: {
          taxResidency: taxResidency as 'resident' | 'non_resident',
          insuranceExperienceMonths: experienceValue,
          districtCoefficientBps: coefficientValue,
          contributionTariffCode: tariffCode.trim(),
          monthlyNdflDeduction: deductionKopecks,
          regionalMrotKopecks: mrotKopecks,
        },
      });
      notifySuccess('Профиль сохранён');
    } catch (saveError) {
      setError(errorMessage(saveError));
    }
  };

  return (
    <div className={styles.card}>
      <div className={styles.grid}>
        <div className={styles.field}>
          <span className={styles.label}>Налоговое резидентство</span>
          <Select
            value={[taxResidency]}
            options={RESIDENCY_OPTIONS}
            onUpdate={(value) => setTaxResidency((value[0] ?? 'resident') as 'resident' | 'non_resident')}
            qa="payroll-profile-residency"
          />
        </div>
        <TextInput
          label="Страховой стаж, месяцев"
          value={experience}
          onUpdate={setExperience}
          disabled={!canUpdate}
          qa="payroll-profile-experience"
        />
        <TextInput
          label="Районный коэффициент (bps, 10000 = 1.0; пусто — из политики)"
          value={coefficient}
          onUpdate={setCoefficient}
          disabled={!canUpdate}
          qa="payroll-profile-coefficient"
        />
        <TextInput
          label="Код тарифа взносов"
          value={tariffCode}
          onUpdate={setTariffCode}
          disabled={!canUpdate}
          qa="payroll-profile-tariff"
        />
        <TextInput
          label="Ежемесячный НДФЛ-вычет, ₽"
          value={deduction}
          onUpdate={setDeduction}
          disabled={!canUpdate}
          qa="payroll-profile-deduction"
        />
        <TextInput
          label="Региональный МРОТ, ₽ (необязательно)"
          value={regionalMrot}
          onUpdate={setRegionalMrot}
          disabled={!canUpdate}
          qa="payroll-profile-mrot"
        />
      </div>
      {error ? (
        <p className={styles.error} role="alert">
          {error}
        </p>
      ) : null}
      {canUpdate ? (
        <div className={styles.toolbar}>
          <span className={styles.spacer} />
          <Button
            view="action"
            loading={updateMutation.isPending}
            onClick={() => void save()}
            qa="payroll-profile-save"
          >
            Сохранить профиль
          </Button>
        </div>
      ) : null}
    </div>
  );
}

export function PayrollProfilesPanel() {
  const employeesQuery = useAllEmployeesQuery();
  const canUpdate = usePermission(PERMISSIONS.payrollProfileUpdate);
  const [selectedEmployeeId, setSelectedEmployeeId] = useState<number | null>(null);
  const employees = employeesQuery.data ?? [];
  const employeeId = selectedEmployeeId ?? (employees.length > 0 ? employees[0].id : null);
  const profileQuery = usePayrollProfileQuery(employeeId);

  const employeeOptions = employees.map((employee) => ({
    value: String(employee.id),
    content: `${employee.fullName} · ${employee.position}`,
  }));

  return (
    <div className={styles.panel}>
      <div className={styles.toolbar}>
        <Select
          label="Сотрудник"
          width={320}
          filterable
          value={employeeId === null ? [] : [String(employeeId)]}
          options={employeeOptions}
          onUpdate={(value) => setSelectedEmployeeId(value[0] ? Number(value[0]) : null)}
          qa="payroll-profile-employee"
        />
        {profileQuery.data ? (
          <Label theme={profileQuery.data.isDefault ? 'normal' : 'success'} size="xs">
            {profileQuery.data.isDefault ? 'по умолчанию' : 'сохранён'}
          </Label>
        ) : null}
      </div>

      {employeeId === null ? (
        <EmptyState title="Нет сотрудников" description="Добавьте сотрудника, чтобы настроить налоговый профиль" />
      ) : profileQuery.isLoading ? (
        <SectionLoader />
      ) : profileQuery.isError ? (
        <ErrorState message="Не удалось загрузить профиль" onRetry={() => void profileQuery.refetch()} />
      ) : profileQuery.data ? (
        <PayrollProfileForm
          key={`${employeeId}:${profileQuery.data.updatedAt ?? profileQuery.data.createdAt}:${profileQuery.data.isDefault}`}
          employeeId={employeeId}
          profile={profileQuery.data}
          canUpdate={canUpdate}
        />
      ) : null}
    </div>
  );
}

/* ===== Корректировки ===== */

function PayrollAdjustmentModal({
  adjustment,
  defaultEmployeeId,
  onClose,
}: {
  adjustment: PayrollAdjustment | null;
  defaultEmployeeId: number | null;
  onClose: () => void;
}) {
  const employeesQuery = useAllEmployeesQuery();
  const createMutation = useCreatePayrollAdjustmentMutation();
  const updateMutation = useUpdatePayrollAdjustmentMutation();
  const [employeeId, setEmployeeId] = useState(
    adjustment ? String(adjustment.employeeId) : defaultEmployeeId !== null ? String(defaultEmployeeId) : '',
  );
  const [period, setPeriod] = useState(adjustment?.period ?? today());
  const [kind, setKind] = useState<PayrollAdjustmentKind>(adjustment?.kind ?? 'bonus');
  const [amount, setAmount] = useState(adjustment ? minorUnitsToInput(adjustment.amount, 2) : '0,00');
  const [taxable, setTaxable] = useState(adjustment?.taxable ?? true);
  const [contributionBase, setContributionBase] = useState(adjustment?.contributionBase ?? true);
  const [comment, setComment] = useState(adjustment?.comment ?? '');
  const [error, setError] = useState<string | null>(null);

  const save = async (): Promise<void> => {
    setError(null);
    const amountKopecks = parseRublesInput(amount);
    if (!employeeId) {
      setError('Выберите сотрудника');
      return;
    }
    if (amountKopecks === null || amountKopecks <= 0) {
      setError('Введите положительную сумму');
      return;
    }
    const payload = {
      employeeId: Number(employeeId),
      period,
      kind,
      amount: amountKopecks,
      taxable,
      contributionBase,
      comment: comment.trim() === '' ? null : comment.trim(),
    };
    try {
      if (adjustment) {
        await updateMutation.mutateAsync({ id: adjustment.id, payload });
        notifySuccess('Корректировка сохранена');
      } else {
        await createMutation.mutateAsync(payload);
        notifySuccess('Корректировка создана');
      }
      onClose();
    } catch (saveError) {
      setError(errorMessage(saveError));
    }
  };

  const employeeOptions = (employeesQuery.data ?? []).map((employee) => ({
    value: String(employee.id),
    content: `${employee.fullName} · ${employee.position}`,
  }));

  return (
    <Dialog open onClose={onClose} size="m" qa="payroll-adjustment-dialog">
      <Dialog.Header caption={adjustment ? 'Изменить корректировку' : 'Новая корректировка'} />
      <Dialog.Body>
        <div className={styles.formStack}>
          <Select
            label="Сотрудник"
            filterable
            value={employeeId === '' ? [] : [employeeId]}
            options={employeeOptions}
            onUpdate={(value) => setEmployeeId(value[0] ?? '')}
            qa="payroll-adjustment-employee"
          />
          <div className={styles.grid}>
            <TextInput
              label="Период (YYYY-MM-DD)"
              value={period}
              onUpdate={setPeriod}
              qa="payroll-adjustment-period"
            />
            <Select
              label="Вид"
              value={[kind]}
              options={ADJUSTMENT_KIND_OPTIONS}
              onUpdate={(value) => setKind((value[0] ?? 'bonus') as PayrollAdjustmentKind)}
              qa="payroll-adjustment-kind"
            />
          </div>
          <TextInput
            label="Сумма, ₽"
            value={amount}
            onUpdate={setAmount}
            qa="payroll-adjustment-amount"
          />
          <div className={styles.controls}>
            <Checkbox checked={taxable} onUpdate={setTaxable} content="Облагается НДФЛ" />
            <Checkbox
              checked={contributionBase}
              onUpdate={setContributionBase}
              content="Входит в базу взносов"
            />
          </div>
          <TextInput
            label="Комментарий"
            value={comment}
            onUpdate={setComment}
            qa="payroll-adjustment-comment"
          />
          {error ? (
            <p className={styles.error} role="alert">
              {error}
            </p>
          ) : null}
        </div>
      </Dialog.Body>
      <Dialog.Footer
        onClickButtonCancel={onClose}
        onClickButtonApply={() => void save()}
        textButtonCancel="Отмена"
        textButtonApply="Сохранить"
        loading={createMutation.isPending || updateMutation.isPending}
        propsButtonApply={{ view: 'action', qa: 'payroll-adjustment-save' }}
      />
    </Dialog>
  );
}

export function PayrollAdjustmentsPanel() {
  const employeesQuery = useAllEmployeesQuery();
  const canCreate = usePermission(PERMISSIONS.payrollAdjustmentCreate);
  const canUpdate = usePermission(PERMISSIONS.payrollAdjustmentUpdate);
  const canDelete = usePermission(PERMISSIONS.payrollAdjustmentDelete);
  const [employeeId, setEmployeeId] = useState('all');
  const [kind, setKind] = useState<'all' | PayrollAdjustmentKind>('all');
  const [page, setPage] = useState(1);
  const [modal, setModal] = useState<{ open: boolean; adjustment: PayrollAdjustment | null }>({
    open: false,
    adjustment: null,
  });
  const [deleting, setDeleting] = useState<PayrollAdjustment | null>(null);
  const deleteMutation = useDeletePayrollAdjustmentMutation();

  const query = usePayrollAdjustmentsQuery(
    {
      employeeId: employeeId === 'all' ? null : Number(employeeId),
      kind: kind === 'all' ? null : kind,
    },
    page,
    20,
  );

  const employeeOptions = [
    { value: 'all', content: 'Все сотрудники' },
    ...(employeesQuery.data ?? []).map((employee) => ({
      value: String(employee.id),
      content: `${employee.fullName} · ${employee.position}`,
    })),
  ];

  const deleteAdjustment = async (adjustment: PayrollAdjustment): Promise<void> => {
    try {
      await deleteMutation.mutateAsync(adjustment.id);
      notifySuccess('Корректировка удалена');
      setDeleting(null);
    } catch (error) {
      notifyError('Не удалось удалить корректировку', errorMessage(error));
    }
  };

  return (
    <div className={styles.panel}>
      <div className={styles.toolbar}>
        <Select
          label="Сотрудник"
          width={280}
          filterable
          value={[employeeId]}
          options={employeeOptions}
          onUpdate={(value) => {
            setEmployeeId(value[0] ?? 'all');
            setPage(1);
          }}
          qa="payroll-adjustment-filter-employee"
        />
        <Select
          label="Вид"
          width={180}
          value={[kind]}
          options={[{ value: 'all', content: 'Все виды' }, ...ADJUSTMENT_KIND_OPTIONS]}
          onUpdate={(value) => {
            setKind((value[0] ?? 'all') as 'all' | PayrollAdjustmentKind);
            setPage(1);
          }}
          qa="payroll-adjustment-filter-kind"
        />
        <span className={styles.spacer} />
        {canCreate ? (
          <Button
            view="action"
            onClick={() => setModal({ open: true, adjustment: null })}
            qa="payroll-adjustment-create"
          >
            <Button.Icon>
              <Plus width={16} height={16} />
            </Button.Icon>
            Новая корректировка
          </Button>
        ) : null}
      </div>

      {query.isLoading ? (
        <SectionLoader />
      ) : query.isError ? (
        <ErrorState message="Не удалось загрузить корректировки" onRetry={() => void query.refetch()} />
      ) : !query.data || query.data.items.length === 0 ? (
        <EmptyState
          title="Корректировок нет"
          description="Премии и удержания за месяц включаются в расчёт при наличии периода"
        />
      ) : (
        <>
          <div className={styles.scroll}>
            <table className={styles.table} data-qa="payroll-adjustments-table">
              <thead>
                <tr>
                  <th>Сотрудник</th>
                  <th>Период</th>
                  <th>Вид</th>
                  <th className={styles.right}>Сумма</th>
                  <th>НДФЛ</th>
                  <th>Взносы</th>
                  <th>Комментарий</th>
                  <th />
                </tr>
              </thead>
              <tbody>
                {query.data.items.map((adjustment) => (
                  <tr key={adjustment.id}>
                    <td>{adjustment.employeeName ?? `#${adjustment.employeeId}`}</td>
                    <td>{formatDateRu(adjustment.period)}</td>
                    <td>{ADJUSTMENT_KIND_LABEL[adjustment.kind]}</td>
                    <td className={styles.right}>{formatKopecks(adjustment.amount)}</td>
                    <td>{adjustment.taxable ? 'да' : 'нет'}</td>
                    <td>{adjustment.contributionBase ? 'да' : 'нет'}</td>
                    <td className={styles.muted}>{adjustment.comment ?? '—'}</td>
                    <td>
                      <div className={styles.actions}>
                        {canUpdate ? (
                          <Button
                            view="flat"
                            size="s"
                            onClick={() => setModal({ open: true, adjustment })}
                            aria-label="Изменить корректировку"
                          >
                            <Pencil width={16} height={16} />
                          </Button>
                        ) : null}
                        {canDelete ? (
                          <Button
                            view="flat"
                            size="s"
                            onClick={() => setDeleting(adjustment)}
                            aria-label="Удалить корректировку"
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
          <DataPagination
            page={query.data}
            onPageChange={(nextPage) => setPage(nextPage)}
          />
        </>
      )}

      {modal.open ? (
        <PayrollAdjustmentModal
          key={modal.adjustment?.id ?? 'new'}
          adjustment={modal.adjustment}
          defaultEmployeeId={employeeId === 'all' ? null : Number(employeeId)}
          onClose={() => setModal({ open: false, adjustment: null })}
        />
      ) : null}
      <ConfirmDialog
        open={deleting !== null}
        title="Удалить корректировку?"
        message="Корректировка будет удалена; ранее созданные начисления не пересчитываются автоматически."
        confirmLabel="Удалить"
        danger
        loading={deleteMutation.isPending}
        onConfirm={() => deleting && void deleteAdjustment(deleting)}
        onClose={() => setDeleting(null)}
      />
    </div>
  );
}
