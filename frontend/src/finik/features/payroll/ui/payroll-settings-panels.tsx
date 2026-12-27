'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useMemo, useState } from 'react';
import { Button, Checkbox, Select, TextInput } from '@gravity-ui/uikit';
import { Dialog } from '@/finik/shared/ui/app-dialog';
import { DatePicker } from '@gravity-ui/date-components';
import { Pencil, Plus, TrashBin } from '@gravity-ui/icons';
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
import { nextSortOrder, type SortOrder } from '../../../shared/lib/use-hash-filters';
import {
  ConfirmDialog,
  DataPagination,
  ErrorState,
} from '../../../shared/ui';
import { TableSkeleton } from '../../../shared/ui/data-table';
import {
  useAllEmployeesQuery,
  useCreatePayrollAdjustmentMutation,
  useCreatePayrollPolicyMutation,
  useDeletePayrollAdjustmentMutation,
  usePayrollAdjustmentsQuery,
  usePayrollPoliciesQuery,
  useUpdatePayrollAdjustmentMutation,
  useUpdatePayrollPolicyMutation,
} from '../api/payroll-api';
import type {
  PayrollAdjustment,
  PayrollAdjustmentKind,
  PayrollPolicy,
  PayrollPolicyConfig,
  PayrollPolicyStatus,
} from '../../../entities/payroll';
import { humanizePayrollError } from '../lib/payroll-errors';
import {
  EmployeeSearchSelect,
  MoneyOrEmpty,
  PayrollBadge,
  PayrollDisabledHint,
  PayrollEmptyState,
  PayrollField,
  PayrollNotice,
  PayrollTable,
  type PayrollColumn,
} from './payroll-ui';
import styles from './payroll-ui.module.css';

const POLICY_STATUS_OPTIONS = [
  { value: 'active', content: 'Активна' },
  { value: 'archived', content: 'Архив' },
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

function errorMessage(error: unknown): string {
  if (error instanceof ApiError) return error.message;
  return errorToMessage(error);
}

function percentLabel(bps: number): string {
  const value = bps / 100;
  return `${Number.isInteger(value) ? value : value.toFixed(2).replace('.', ',')} %`;
}

function rateBpsToInput(bps: number): string {
  return minorUnitsToInput(asKopecks(bps), 2);
}

function inputToRateBps(value: string): number | null {
  const parsed = parseRublesInput(value);
  return parsed === null ? null : Number(parsed);
}

function coefficientFromBps(bps: number | undefined): string {
  if (bps === undefined) return '1.0';
  const whole = Math.floor(bps / 10000);
  const fraction = bps % 10000;
  if (fraction === 0) return `${whole}.0`;
  return `${whole}.${String(fraction).padStart(4, '0').replace(/0+$/, '')}`;
}

function coefficientToBps(value: string): number | null {
  const trimmed = value.trim().replace(',', '.');
  if (trimmed === '') return 10000;
  if (!/^\d+(?:\.\d{1,4})?$/.test(trimmed)) return null;
  const [whole, fraction = ''] = trimmed.split('.');
  const bps = Number(whole) * 10000 + Number((fraction + '0000').slice(0, 4));
  return bps >= 1 && bps <= 100000 ? bps : null;
}

function policyConfigSummary(config: PayrollPolicyConfig): { ndfl: string; tariffs: string; limits: string } {
  const brackets = (config.ndflBrackets ?? [])
    .map((bracket) =>
      bracket.upToKopecks === null
        ? `свыше — ${percentLabel(bracket.rateBps)}`
        : `до ${formatKopecks(asKopecks(bracket.upToKopecks))} — ${percentLabel(bracket.rateBps)}`,
    )
    .join('; ');
  const tariffs = (config.contributionTariffs ?? [])
    .map(
      (tariff) =>
        `${tariff.code === 'default' ? 'Базовый тариф' : `Тариф «${tariff.code}»`}: ${percentLabel(tariff.withinLimitBps)} / ${percentLabel(tariff.aboveLimitBps)}`,
    )
    .join('; ');
  const limit = `Предельная база: ${formatKopecks(asKopecks(config.contributionBaseLimitKopecks ?? 0))}`;
  const mrot = config.mrotKopecks
    ? ` · МРОТ: ${formatKopecks(asKopecks(config.mrotKopecks))}`
    : '';
  return { ndfl: brackets || '—', tariffs: tariffs || '—', limits: `${limit}${mrot}` };
}

/* ===== Политики ФОТ ===== */

interface TariffRow {
  code: string;
  within: string;
  above: string;
}

interface BracketRow {
  upTo: string;
  rate: string;
}

function defaultPolicyConfig(): PayrollPolicyConfig {
  return {
    ndflBrackets: [
      { upToKopecks: 240_000_000, rateBps: 1300 },
      { upToKopecks: null, rateBps: 1300 },
    ],
    contributionBaseLimitKopecks: 0,
    contributionTariffs: [{ code: 'default', withinLimitBps: 3000, aboveLimitBps: 1510 }],
    mrotKopecks: 0,
    districtCoefficientBps: 10000,
    nonResidentNdflBps: 3000,
  };
}

function PayrollPolicyModal({
  policy,
  onClose,
}: {
  policy: PayrollPolicy | null;
  onClose: () => void;
}) {
  const createMutation = useCreatePayrollPolicyMutation();
  const updateMutation = useUpdatePayrollPolicyMutation();
  const baseConfig = useMemo(() => policy?.config ?? defaultPolicyConfig(), [policy?.config]);
  const [name, setName] = useState(policy?.name ?? '');
  const [effectiveFrom, setEffectiveFrom] = useState(policy?.effectiveFrom ?? `${new Date().getFullYear()}-01-01`);
  const [status, setStatus] = useState<PayrollPolicyStatus>(policy?.status ?? 'active');
  const [limit, setLimit] = useState(minorUnitsToInput(asKopecks(baseConfig.contributionBaseLimitKopecks ?? 0), 2));
  const [mrot, setMrot] = useState(minorUnitsToInput(asKopecks(baseConfig.mrotKopecks ?? 0), 2));
  const [coefficient, setCoefficient] = useState(coefficientFromBps(baseConfig.districtCoefficientBps));
  const [nonResidentRate, setNonResidentRate] = useState(rateBpsToInput(baseConfig.nonResidentNdflBps ?? 3000));
  const [brackets, setBrackets] = useState<BracketRow[]>(() =>
    (baseConfig.ndflBrackets ?? []).map((bracket) => ({
      upTo: bracket.upToKopecks === null ? '' : minorUnitsToInput(asKopecks(bracket.upToKopecks), 2),
      rate: rateBpsToInput(bracket.rateBps),
    })),
  );
  const [tariffs, setTariffs] = useState<TariffRow[]>(() =>
    (baseConfig.contributionTariffs ?? []).map((tariff) => ({
      code: tariff.code,
      within: rateBpsToInput(tariff.withinLimitBps),
      above: rateBpsToInput(tariff.aboveLimitBps),
    })),
  );
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [serverError, setServerError] = useState<string | null>(null);

  const save = async (): Promise<void> => {
    setServerError(null);
    const nextErrors: Record<string, string> = {};
    if (name.trim() === '') nextErrors.name = 'Укажите название политики';
    if (effectiveFrom === '') nextErrors.effectiveFrom = 'Укажите дату начала действия';
    if (brackets.length === 0) nextErrors.brackets = 'Добавьте хотя бы один диапазон НДФЛ';
    const lastBracket = brackets[brackets.length - 1];
    if (lastBracket && lastBracket.upTo.trim() !== '') {
      nextErrors.brackets = 'Последний диапазон НДФЛ должен быть «свыше» (пустой порог)';
    }
    const normalizedBrackets: PayrollPolicyConfig['ndflBrackets'] = [];
    for (const [index, bracket] of brackets.entries()) {
      const rate = inputToRateBps(bracket.rate);
      if (rate === null) {
        nextErrors[`bracket-${index}`] = 'Введите ставку в процентах, например 13 или 15,1';
        continue;
      }
      let upTo: number | null = null;
      if (bracket.upTo.trim() !== '') {
        const parsed = parseRublesInput(bracket.upTo);
        if (parsed === null) {
          nextErrors[`bracket-${index}`] = 'Введите порог дохода в рублях или оставьте пустым для «свыше»';
          continue;
        }
        upTo = Number(parsed);
      }
      normalizedBrackets.push({ upToKopecks: upTo, rateBps: rate });
    }
    const limitKopecks = parseRublesInput(limit);
    if (limitKopecks === null) nextErrors.limit = 'Введите сумму в рублях, например 2 225 000';
    const mrotKopecks = mrot.trim() === '' ? 0 : parseRublesInput(mrot);
    if (mrotKopecks === null) nextErrors.mrot = 'Введите сумму МРОТ в рублях';
    const coefficientBps = coefficientToBps(coefficient);
    if (coefficientBps === null) {
      nextErrors.coefficient = 'Введите коэффициент, например 1.0 или 1.15';
    }
    const nonResidentBps = inputToRateBps(nonResidentRate);
    if (nonResidentBps === null) {
      nextErrors.nonResident = 'Введите ставку нерезидента в процентах, например 30';
    }
    if (tariffs.length === 0) nextErrors.tariffs = 'Добавьте хотя бы один тариф взносов';
    const normalizedTariffs: PayrollPolicyConfig['contributionTariffs'] = [];
    for (const [index, tariff] of tariffs.entries()) {
      if (tariff.code.trim() === '') {
        nextErrors[`tariff-${index}`] = 'Укажите код тарифа';
        continue;
      }
      const within = inputToRateBps(tariff.within);
      const above = inputToRateBps(tariff.above);
      if (within === null || above === null) {
        nextErrors[`tariff-${index}`] = 'Введите ставки в процентах, например 30 и 15,1';
        continue;
      }
      normalizedTariffs.push({
        code: tariff.code.trim(),
        withinLimitBps: within,
        aboveLimitBps: above,
      });
    }
    setErrors(nextErrors);
    if (Object.keys(nextErrors).length > 0) return;

    const config: PayrollPolicyConfig = {
      ...baseConfig,
      ndflBrackets: normalizedBrackets,
      contributionBaseLimitKopecks: Number(limitKopecks),
      contributionTariffs: normalizedTariffs,
      mrotKopecks: Number(mrotKopecks),
      districtCoefficientBps: coefficientBps ?? 10000,
      nonResidentNdflBps: nonResidentBps ?? 3000,
    };
    try {
      if (policy) {
        await updateMutation.mutateAsync({
          id: policy.id,
          payload: { name: name.trim(), effectiveFrom, status, config },
        });
        notifySuccess('Политика сохранена', name.trim());
      } else {
        await createMutation.mutateAsync({
          name: name.trim(),
          effectiveFrom,
          status,
          config,
        });
        notifySuccess('Политика создана', name.trim());
      }
      onClose();
    } catch (error) {
      setServerError(errorMessage(error));
    }
  };

  const loading = createMutation.isPending || updateMutation.isPending;

  return (
    <Dialog open onClose={onClose} size="l" qa="payroll-policy-dialog">
      <Dialog.Header caption={policy ? 'Изменить политику ФОТ' : 'Новая политика ФОТ'} />
      <Dialog.Body>
        <div className={styles.formStack}>
          {serverError ? (
            <PayrollNotice tone="danger" role="alert">
              {serverError}
            </PayrollNotice>
          ) : null}
          <div className={styles.grid3}>
            <PayrollField label="Название" htmlFor="policy-name" error={errors.name} required>
              <TextInput
                id="policy-name"
                value={name}
                onUpdate={setName}
                placeholder="Например, Политика ФОТ 2026"
                validationState={errors.name ? 'invalid' : undefined}
                qa="payroll-policy-name"
              />
            </PayrollField>
            <PayrollField label="Действует с" htmlFor="policy-effective" error={errors.effectiveFrom} required>
              <DatePicker
                format={UI_DATE_FORMAT}
                value={fromApiDate(effectiveFrom)}
                onUpdate={(value) => {
                  if (value) setEffectiveFrom(toApiDate(value));
                }}
              />
            </PayrollField>
            <PayrollField label="Статус" htmlFor="policy-status">
              <Select
                id="policy-status"
                width="max"
                value={[status]}
                options={POLICY_STATUS_OPTIONS}
                onUpdate={(value) => setStatus((value[0] ?? 'active') as PayrollPolicyStatus)}
                qa="payroll-policy-status"
              />
            </PayrollField>
          </div>

          <section className={styles.section}>
            <h4 className={styles.cardTitle}>Ставки НДФЛ</h4>
            <span className={styles.hint}>
              Прогрессивная шкала: укажите порог дохода и ставку. Последний диапазон оставьте без порога — «свыше».
            </span>
            {errors.brackets ? (
              <p className={styles.fieldError} role="alert">
                {errors.brackets}
              </p>
            ) : null}
            {brackets.map((bracket, index) => (
              <div key={index} className={styles.grid3}>
                <PayrollField
                  label="Доход до"
                  htmlFor={`policy-bracket-upto-${index}`}
                  hint="Пусто — без верхнего ограничения (свыше)"
                  error={errors[`bracket-${index}`]}
                >
                  <TextInput
                    id={`policy-bracket-upto-${index}`}
                    value={bracket.upTo}
                    onUpdate={(value) =>
                      setBrackets((previous) =>
                        previous.map((row, rowIndex) => (rowIndex === index ? { ...row, upTo: value } : row)),
                      )
                    }
                    endContent={<span aria-hidden>₽</span>}
                    controlProps={{ inputMode: 'decimal', style: { textAlign: 'right' } }}
                    qa={`payroll-policy-bracket-upto-${index}`}
                  />
                </PayrollField>
                <PayrollField label="Ставка" htmlFor={`policy-bracket-rate-${index}`} error={errors[`bracket-${index}`]}>
                  <TextInput
                    id={`policy-bracket-rate-${index}`}
                    value={bracket.rate}
                    onUpdate={(value) =>
                      setBrackets((previous) =>
                        previous.map((row, rowIndex) => (rowIndex === index ? { ...row, rate: value } : row)),
                      )
                    }
                    endContent={<span aria-hidden>%</span>}
                    controlProps={{ inputMode: 'decimal', style: { textAlign: 'right' } }}
                    qa={`payroll-policy-bracket-rate-${index}`}
                  />
                </PayrollField>
                <div className={styles.field} style={{ justifyContent: 'flex-end' }}>
                  <Button
                    view="flat"
                    size="s"
                    onClick={() => setBrackets((previous) => previous.filter((_, rowIndex) => rowIndex !== index))}
                    disabled={brackets.length <= 1}
                    aria-label="Удалить диапазон"
                  >
                    <TrashBin width={14} height={14} aria-hidden />
                  </Button>
                </div>
              </div>
            ))}
            <div>
              <Button
                view="outlined"
                size="s"
                onClick={() => setBrackets((previous) => [...previous, { upTo: '', rate: '13,00' }])}
              >
                <Button.Icon>
                  <Plus width={14} height={14} aria-hidden />
                </Button.Icon>
                Добавить диапазон
              </Button>
            </div>
          </section>

          <section className={styles.section}>
            <h4 className={styles.cardTitle}>Взносы и лимиты</h4>
            <div className={styles.grid3}>
              <PayrollField
                label="Предельная база взносов"
                htmlFor="policy-limit"
                error={errors.limit}
                hint="Сумма доходов с начала года, после которой применяется ставка сверх лимита"
                required
              >
                <TextInput
                  id="policy-limit"
                  value={limit}
                  onUpdate={setLimit}
                  endContent={<span aria-hidden>₽</span>}
                  controlProps={{ inputMode: 'decimal', style: { textAlign: 'right' } }}
                  validationState={errors.limit ? 'invalid' : undefined}
                />
              </PayrollField>
              <PayrollField label="МРОТ" htmlFor="policy-mrot" error={errors.mrot} hint="Федеральный МРОТ на год">
                <TextInput
                  id="policy-mrot"
                  value={mrot}
                  onUpdate={setMrot}
                  endContent={<span aria-hidden>₽</span>}
                  controlProps={{ inputMode: 'decimal', style: { textAlign: 'right' } }}
                  validationState={errors.mrot ? 'invalid' : undefined}
                />
              </PayrollField>
              <PayrollField
                label="Районный коэффициент"
                htmlFor="policy-coefficient"
                error={errors.coefficient}
                hint="Множитель: 1.0 — без коэффициента, 1.15 — +15 %, 1.30 — +30 %"
              >
                <TextInput
                  id="policy-coefficient"
                  value={coefficient}
                  onUpdate={setCoefficient}
                  controlProps={{ inputMode: 'decimal' }}
                  validationState={errors.coefficient ? 'invalid' : undefined}
                />
              </PayrollField>
            </div>
            <PayrollField
              label="Ставка НДФЛ для нерезидентов"
              htmlFor="policy-nonresident"
              error={errors.nonResident}
              hint="Плоская ставка для сотрудников-нерезидентов"
            >
              <TextInput
                id="policy-nonresident"
                value={nonResidentRate}
                onUpdate={setNonResidentRate}
                endContent={<span aria-hidden>%</span>}
                controlProps={{ inputMode: 'decimal', style: { textAlign: 'right' } }}
                validationState={errors.nonResident ? 'invalid' : undefined}
              />
            </PayrollField>
            <span className={styles.fieldLabel}>Тарифы страховых взносов</span>
            {errors.tariffs ? (
              <p className={styles.fieldError} role="alert">
                {errors.tariffs}
              </p>
            ) : null}
            {tariffs.map((tariff, index) => (
              <div key={index} className={styles.grid3}>
                <PayrollField label="Код тарифа" htmlFor={`policy-tariff-code-${index}`} error={errors[`tariff-${index}`]}>
                  <TextInput
                    id={`policy-tariff-code-${index}`}
                    value={tariff.code}
                    onUpdate={(value) =>
                      setTariffs((previous) =>
                        previous.map((row, rowIndex) => (rowIndex === index ? { ...row, code: value } : row)),
                      )
                    }
                    placeholder="default"
                    qa={`payroll-policy-tariff-code-${index}`}
                  />
                </PayrollField>
                <PayrollField label="В пределах базы" htmlFor={`policy-tariff-within-${index}`} error={errors[`tariff-${index}`]}>
                  <TextInput
                    id={`policy-tariff-within-${index}`}
                    value={tariff.within}
                    onUpdate={(value) =>
                      setTariffs((previous) =>
                        previous.map((row, rowIndex) => (rowIndex === index ? { ...row, within: value } : row)),
                      )
                    }
                    endContent={<span aria-hidden>%</span>}
                    controlProps={{ inputMode: 'decimal', style: { textAlign: 'right' } }}
                  />
                </PayrollField>
                <PayrollField label="Сверх лимита" htmlFor={`policy-tariff-above-${index}`} error={errors[`tariff-${index}`]}>
                  <div className={styles.cardActions}>
                    <TextInput
                      id={`policy-tariff-above-${index}`}
                      value={tariff.above}
                      onUpdate={(value) =>
                        setTariffs((previous) =>
                          previous.map((row, rowIndex) => (rowIndex === index ? { ...row, above: value } : row)),
                        )
                      }
                      endContent={<span aria-hidden>%</span>}
                      controlProps={{ inputMode: 'decimal', style: { textAlign: 'right' } }}
                    />
                    {tariffs.length > 1 ? (
                      <Button
                        view="flat"
                        size="s"
                        onClick={() => setTariffs((previous) => previous.filter((_, rowIndex) => rowIndex !== index))}
                        aria-label="Удалить тариф"
                      >
                        <TrashBin width={14} height={14} aria-hidden />
                      </Button>
                    ) : null}
                  </div>
                </PayrollField>
              </div>
            ))}
            <div>
              <Button
                view="outlined"
                size="s"
                onClick={() =>
                  setTariffs((previous) => [...previous, { code: '', within: '30,00', above: '15,10' }])
                }
              >
                <Button.Icon>
                  <Plus width={14} height={14} aria-hidden />
                </Button.Icon>
                Добавить тариф
              </Button>
            </div>
          </section>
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

  if (query.isLoading) {
    return <TableSkeleton rows={5} columns={3} label="Загрузка политик ФОТ" />;
  }
  if (query.isError) {
    return (
      <ErrorState
        message="Не удалось загрузить политики ФОТ. Проверьте соединение и повторите попытку."
        onRetry={() => void query.refetch()}
      />
    );
  }
  const policies = query.data ?? [];
  const readOnly = !canCreate && !canUpdate;

  return (
    <div className={styles.panel} data-qa="payroll-policies-panel">
      <div className={styles.sectionHeader}>
        <div className={styles.stack} style={{ gap: 2 }}>
          <h2 className={styles.sectionTitle}>Политики ФОТ</h2>
          <span className={styles.hint}>
            Прогрессивный НДФЛ, тарифы и предельная база взносов. Для расчёта выбирается последняя активная
            политика с датой начала не позже конца периода начисления.
          </span>
        </div>
        <PayrollDisabledHint
          disabled={!canCreate}
          reason="Только чтение: создание политик доступно администратору"
        >
          <Button
            view="action"
            onClick={() => setModal({ open: true, policy: null })}
            disabled={!canCreate}
            qa="payroll-policy-create"
          >
            <Button.Icon>
              <Plus width={16} height={16} aria-hidden />
            </Button.Icon>
            Новая политика
          </Button>
        </PayrollDisabledHint>
      </div>

      {readOnly ? (
        <PayrollNotice tone="info">
          Режим только чтения: у вас нет прав на изменение политик ФОТ. Обратитесь к администратору.
        </PayrollNotice>
      ) : null}

      {policies.length === 0 ? (
        <PayrollEmptyState
          title="Политик пока нет"
          description="Создайте политику ФОТ, чтобы расчёт начислений и налогов стал доступен."
          action={
            canCreate ? (
              <Button view="action" onClick={() => setModal({ open: true, policy: null })}>
                Новая политика
              </Button>
            ) : undefined
          }
          qa="payroll-policies-empty"
        />
      ) : (
        <div className={styles.list}>
          {policies.map((policy) => {
            const summary = policyConfigSummary(policy.config);
            return (
              <article key={policy.id} className={styles.card} data-qa={`payroll-policy-${policy.id}`}>
                <div className={styles.cardHeader}>
                  <div className={styles.sectionTitleWrap}>
                    <h3 className={styles.cardTitle}>{policy.name}</h3>
                    <PayrollBadge tone={policy.status === 'active' ? 'success' : 'neutral'}>
                      {policy.status === 'active' ? 'Активна' : 'Архив'}
                    </PayrollBadge>
                  </div>
                  <PayrollDisabledHint
                    disabled={!canUpdate}
                    reason="Только чтение: изменение политик доступно администратору"
                  >
                    <Button
                      view="flat"
                      size="s"
                      onClick={() => setModal({ open: true, policy })}
                      disabled={!canUpdate}
                      aria-label={`Изменить политику «${policy.name}»`}
                      qa={`payroll-policy-edit-${policy.id}`}
                    >
                      <Pencil width={16} height={16} aria-hidden />
                    </Button>
                  </PayrollDisabledHint>
                </div>
                <div className={styles.meta}>
                  <span>Действует с {formatDateRu(policy.effectiveFrom)}</span>
                  <span>{summary.ndfl}</span>
                  <span>{summary.tariffs}</span>
                  <span>{summary.limits}</span>
                </div>
              </article>
            );
          })}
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
  const [amount, setAmount] = useState(adjustment ? minorUnitsToInput(adjustment.amount, 2) : '');
  const [taxable, setTaxable] = useState(adjustment?.taxable ?? true);
  const [contributionBase, setContributionBase] = useState(adjustment?.contributionBase ?? true);
  const [comment, setComment] = useState(adjustment?.comment ?? '');
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [serverError, setServerError] = useState<string | null>(null);

  const validate = (): Record<string, string> => {
    const next: Record<string, string> = {};
    if (!employeeId) next.employee = 'Выберите сотрудника';
    if (!period) next.period = 'Укажите дату периода';
    const amountKopecks = parseRublesInput(amount);
    if (amount.trim() === '') next.amount = 'Укажите сумму корректировки';
    else if (amountKopecks === null || amountKopecks <= 0) {
      next.amount = 'Введите положительную сумму в рублях, например 5000 или 5000,50';
    }
    return next;
  };

  const save = async (): Promise<void> => {
    setServerError(null);
    const validation = validate();
    setErrors(validation);
    if (Object.keys(validation).length > 0) return;
    const amountKopecks = parseRublesInput(amount);
    if (amountKopecks === null) return;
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
    } catch (error) {
      const human = humanizePayrollError(error, 'Не удалось сохранить корректировку');
      setServerError(human.message);
    }
  };

  return (
    <Dialog open onClose={onClose} size="m" qa="payroll-adjustment-dialog">
      <Dialog.Header caption={adjustment ? 'Изменить корректировку' : 'Новая корректировка'} />
      <Dialog.Body>
        <div className={styles.formStack}>
          {serverError ? (
            <PayrollNotice tone="danger" role="alert">
              {serverError}
            </PayrollNotice>
          ) : null}
          <PayrollField label="Сотрудник" htmlFor="adjustment-employee" error={errors.employee} required>
            <EmployeeSearchSelect
              id="adjustment-employee"
              employees={employeesQuery.data ?? []}
              value={employeeId}
              onChange={(value) => {
                setEmployeeId(value);
                setErrors((previous) => ({ ...previous, employee: '' }));
              }}
              errorMessage={errors.employee}
              qa="payroll-adjustment-employee"
            />
          </PayrollField>
          <div className={styles.grid2}>
            <PayrollField
              label="Период"
              htmlFor="adjustment-period"
              error={errors.period}
              hint="Дата, к месяцу которой относится корректировка"
              required
            >
              <DatePicker
                format={UI_DATE_FORMAT}
                value={fromApiDate(period)}
                onUpdate={(value) => {
                  if (value) setPeriod(toApiDate(value));
                }}
              />
            </PayrollField>
            <PayrollField label="Вид корректировки" htmlFor="adjustment-kind" required>
              <Select
                id="adjustment-kind"
                width="max"
                value={[kind]}
                options={ADJUSTMENT_KIND_OPTIONS}
                onUpdate={(value) => setKind((value[0] ?? 'bonus') as PayrollAdjustmentKind)}
                qa="payroll-adjustment-kind"
              />
            </PayrollField>
          </div>
          <PayrollField label="Сумма" htmlFor="adjustment-amount" error={errors.amount} required>
            <TextInput
              id="adjustment-amount"
              value={amount}
              onUpdate={(value) => {
                setAmount(value);
                setErrors((previous) => ({ ...previous, amount: '' }));
              }}
              placeholder="Например, 5 000,00"
              endContent={<span aria-hidden>₽</span>}
              controlProps={{ inputMode: 'decimal', style: { textAlign: 'right' } }}
              validationState={errors.amount ? 'invalid' : undefined}
              qa="payroll-adjustment-amount"
            />
          </PayrollField>
          <div className={styles.stack} style={{ gap: 6 }}>
            <Checkbox checked={taxable} onUpdate={setTaxable} content="Облагается НДФЛ" />
            <Checkbox
              checked={contributionBase}
              onUpdate={setContributionBase}
              content="Входит в базу страховых взносов"
            />
            <span className={styles.hint}>
              Снимите флажок, если выплата не облагается налогом или не входит в базу взносов.
            </span>
          </div>
          <PayrollField
            label="Комментарий"
            htmlFor="adjustment-comment"
            hint="Необязательно; например, основание премии или удержания"
          >
            <TextInput
              id="adjustment-comment"
              value={comment}
              onUpdate={setComment}
              controlProps={{ maxLength: 2000 }}
              qa="payroll-adjustment-comment"
            />
          </PayrollField>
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
  const [perPage, setPerPage] = useState(20);
  const [sort, setSort] = useState('period');
  const [order, setOrder] = useState<SortOrder>('desc');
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
    perPage,
  );

  const filterCount = (employeeId !== 'all' ? 1 : 0) + (kind !== 'all' ? 1 : 0);
  const resetFilters = (): void => {
    setEmployeeId('all');
    setKind('all');
    setPage(1);
  };

  const deleteAdjustment = async (adjustment: PayrollAdjustment): Promise<void> => {
    try {
      await deleteMutation.mutateAsync(adjustment.id);
      notifySuccess('Корректировка удалена', adjustment.employeeName ?? '');
      setDeleting(null);
    } catch (error) {
      const human = humanizePayrollError(error, 'Не удалось удалить корректировку');
      notifyError(human.title, human.message);
    }
  };

  const changeSort = (field: string): void => {
    const next = nextSortOrder(sort, order, field, field === 'employee' ? 'asc' : 'desc');
    setSort(next.sort);
    setOrder(next.order);
  };

  const sortedItems = useMemo(() => {
    const items = query.data?.items ?? [];
    const factor = order === 'asc' ? 1 : -1;
    return [...items].sort((left, right) => {
      let result = 0;
      if (sort === 'employee') {
        result = (left.employeeName ?? '').localeCompare(right.employeeName ?? '', 'ru');
      } else if (sort === 'amount') {
        result = left.amount - right.amount;
      } else if (sort === 'kind') {
        result = left.kind.localeCompare(right.kind);
      } else {
        result = left.period.localeCompare(right.period);
      }
      return result === 0 ? left.id - right.id : result * factor;
    });
  }, [order, query.data?.items, sort]);

  const columns: Array<PayrollColumn<PayrollAdjustment>> = [
    {
      key: 'employee',
      label: 'Сотрудник',
      sortField: 'employee',
      render: (row) => <span className={styles.strong}>{row.employeeName ?? 'Сотрудник'}</span>,
    },
    {
      key: 'period',
      label: 'Период',
      sortField: 'period',
      render: (row) => formatDateRu(row.period),
    },
    {
      key: 'kind',
      label: 'Вид',
      sortField: 'kind',
      render: (row) => ADJUSTMENT_KIND_LABEL[row.kind],
    },
    {
      key: 'amount',
      label: 'Сумма',
      align: 'end',
      sortField: 'amount',
      render: (row) => <MoneyOrEmpty value={row.amount} />,
    },
    {
      key: 'taxable',
      label: 'НДФЛ',
      render: (row) => (row.taxable ? 'Облагается' : 'Не облагается'),
    },
    {
      key: 'contributionBase',
      label: 'Взносы',
      render: (row) => (row.contributionBase ? 'Входит в базу' : 'Не входит в базу'),
    },
    {
      key: 'comment',
      label: 'Комментарий',
      render: (row) => row.comment ?? '—',
    },
    {
      key: 'actions',
      label: 'Действия',
      align: 'end',
      render: (row) => (
        <div className={styles.actions}>
          <PayrollDisabledHint disabled={!canUpdate} reason="Недостаточно прав для изменения корректировки">
            <Button
              view="flat"
              size="s"
              onClick={() => setModal({ open: true, adjustment: row })}
              disabled={!canUpdate}
              aria-label={`Изменить корректировку для ${row.employeeName ?? 'сотрудника'}`}
            >
              <Pencil width={16} height={16} aria-hidden />
            </Button>
          </PayrollDisabledHint>
          <PayrollDisabledHint disabled={!canDelete} reason="Недостаточно прав для удаления корректировки">
            <Button
              view="flat"
              size="s"
              onClick={() => setDeleting(row)}
              disabled={!canDelete}
              aria-label={`Удалить корректировку для ${row.employeeName ?? 'сотрудника'}`}
            >
              <TrashBin width={16} height={16} aria-hidden />
            </Button>
          </PayrollDisabledHint>
        </div>
      ),
    },
  ];

  return (
    <div className={styles.panel} data-qa="payroll-adjustments-panel">
      <div className={styles.sectionHeader}>
        <div className={styles.stack} style={{ gap: 2 }}>
          <h2 className={styles.sectionTitle}>Корректировки ФОТ</h2>
          <span className={styles.hint}>
            Премии, удержания и разовые выплаты, которые учитываются в расчёте начислений за месяц периода.
          </span>
        </div>
        <PayrollDisabledHint disabled={!canCreate} reason="Недостаточно прав для создания корректировки">
          <Button
            view="action"
            disabled={!canCreate}
            onClick={() => setModal({ open: true, adjustment: null })}
            qa="payroll-adjustment-create"
          >
            <Button.Icon>
              <Plus width={16} height={16} aria-hidden />
            </Button.Icon>
            Новая корректировка
          </Button>
        </PayrollDisabledHint>
      </div>

      <div className={styles.toolbar}>
        <EmployeeSearchSelect
          employees={employeesQuery.data ?? []}
          value={employeeId}
          onChange={(value) => {
            setEmployeeId(value || 'all');
            setPage(1);
          }}
          includeAll
          label="Сотрудник"
          width={300}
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
        {filterCount > 0 ? (
          <Button view="flat" onClick={resetFilters} qa="payroll-adjustment-reset-filters">
            Сбросить фильтры
          </Button>
        ) : null}
      </div>

      {query.isLoading ? (
        <TableSkeleton rows={5} columns={6} label="Загрузка корректировок ФОТ" />
      ) : query.isError ? (
        <ErrorState
          message="Не удалось загрузить корректировки. Проверьте соединение и повторите попытку."
          onRetry={() => void query.refetch()}
        />
      ) : !query.data || query.data.items.length === 0 ? (
        <PayrollEmptyState
          title={filterCount > 0 ? 'Корректировки не найдены' : 'Корректировок пока нет'}
          description={
            filterCount > 0
              ? 'Измените фильтры или сбросьте их, чтобы увидеть все корректировки.'
              : 'Добавьте премию или удержание за месяц, чтобы включить их в расчёт начислений.'
          }
          action={
            filterCount > 0 ? (
              <Button view="outlined" onClick={resetFilters}>
                Сбросить фильтры
              </Button>
            ) : canCreate ? (
              <Button view="action" onClick={() => setModal({ open: true, adjustment: null })}>
                Новая корректировка
              </Button>
            ) : undefined
          }
          qa="payroll-adjustments-empty"
        />
      ) : (
        <>
          <PayrollTable
            columns={columns}
            rows={sortedItems}
            rowKey={(row) => row.id}
            sort={sort}
            order={order}
            onSort={changeSort}
            ariaLabel="Корректировки ФОТ"
            qa="payroll-adjustments-table"
            mobileCard={(row) => (
              <div className={styles.card}>
                <div className={styles.cardHeader}>
                  <div className={styles.stack} style={{ gap: 2 }}>
                    <span className={styles.strong}>{row.employeeName ?? 'Сотрудник'}</span>
                    <span className={styles.hint}>
                      {formatDateRu(row.period)} · {ADJUSTMENT_KIND_LABEL[row.kind]}
                    </span>
                  </div>
                  <span className={styles.strong}>
                    <MoneyOrEmpty value={row.amount} />
                  </span>
                </div>
                <div className={styles.meta}>
                  <span>{row.taxable ? 'Облагается НДФЛ' : 'Не облагается НДФЛ'}</span>
                  <span>{row.contributionBase ? 'Входит в базу взносов' : 'Не входит в базу взносов'}</span>
                  {row.comment ? <span>{row.comment}</span> : null}
                </div>
                <div className={styles.cardActions}>
                  {canUpdate ? (
                    <Button size="s" view="outlined" onClick={() => setModal({ open: true, adjustment: row })}>
                      Изменить
                    </Button>
                  ) : null}
                  {canDelete ? (
                    <Button size="s" view="outlined-danger" onClick={() => setDeleting(row)}>
                      Удалить
                    </Button>
                  ) : null}
                </div>
              </div>
            )}
          />
          <DataPagination
            page={query.data}
            onPageChange={(nextPage, nextPerPage) => {
              setPage(nextPage);
              setPerPage(nextPerPage);
            }}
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
        message={
          <>
            Корректировка для <b>{deleting?.employeeName ?? 'сотрудника'}</b> на сумму{' '}
            <b>{deleting ? formatKopecks(deleting.amount) : '—'}</b> будет удалена. Ранее созданные начисления
            не пересчитываются автоматически — при необходимости пересчитайте их вручную.
          </>
        }
        confirmLabel="Удалить"
        danger
        loading={deleteMutation.isPending}
        onConfirm={() => deleting && void deleteAdjustment(deleting)}
        onClose={() => setDeleting(null)}
      />
    </div>
  );
}
