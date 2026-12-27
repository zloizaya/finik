'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { Button, Select, TextInput, Tooltip } from '@gravity-ui/uikit';
import { ArrowChevronDown, CircleInfo, Pencil } from '@gravity-ui/icons';
import { hashSearchParams } from '../../../app/router';
import { ApiError } from '../../../shared/api/http-client';
import { formatDateTimeRu } from '../../../shared/lib/date';
import { PERMISSIONS, usePermission } from '../../../shared/lib/permissions';
import { minorUnitsToInput, parseRublesInput } from '../../../shared/lib/money';
import { notifyError, notifySuccess } from '../../../shared/lib/toasts';
import {
  useAllEmployeesQuery,
  usePayrollPoliciesQuery,
  usePayrollProfileQuery,
  useUpdatePayrollProfileMutation,
} from '../api/payroll-api';
import type {
  PayrollProfile,
  PayrollProfilePayload,
  TaxResidency,
} from '../../../entities/payroll';
import { ConfirmDialog, ErrorState } from '../../../shared/ui';
import { TableSkeleton } from '../../../shared/ui/data-table';
import {
  EmployeeSearchSelect,
  PayrollBadge,
  PayrollDisabledHint,
  PayrollEmptyState,
  PayrollField,
  PayrollNotice,
} from './payroll-ui';
import styles from './payroll-ui.module.css';

const PROFILE_PARAM = 'profileEmployeeId';
const PROFILE_STORAGE_KEY = 'payroll.profiles.employeeId';

const RESIDENCY_OPTIONS = [
  { value: 'resident', content: 'Резидент РФ' },
  { value: 'non_resident', content: 'Нерезидент' },
];

interface ProfileFormState {
  taxResidency: TaxResidency;
  experienceYears: string;
  experienceMonths: string;
  coefficient: string;
  tariffCode: string;
  deduction: string;
  regionalMrot: string;
  dealKpiPercent: string;
}

interface ProfileErrors {
  years?: string;
  months?: string;
  coefficient?: string;
  deduction?: string;
  mrot?: string;
  dealKpi?: string;
}

function errorMessage(error: unknown): string {
  if (error instanceof ApiError) return error.message;
  return error instanceof Error ? error.message : 'Не удалось выполнить операцию. Повторите попытку.';
}

function coefficientFromBps(bps: number | null): string {
  if (bps === null) return '';
  const whole = Math.floor(bps / 10000);
  const fraction = bps % 10000;
  if (fraction === 0) return `${whole}.0`;
  return `${whole}.${String(fraction).padStart(4, '0').replace(/0+$/, '')}`;
}

function coefficientToBps(value: string): { bps: number | null; error?: string } {
  const trimmed = value.trim().replace(',', '.');
  if (trimmed === '') return { bps: null };
  if (!/^\d+(?:\.\d{1,4})?$/.test(trimmed)) {
    return { bps: null, error: 'Введите коэффициент, например 1.0 или 1.15' };
  }
  const [whole, fraction = ''] = trimmed.split('.');
  const bps = Number(whole) * 10000 + Number((fraction + '0000').slice(0, 4));
  if (!Number.isSafeInteger(bps) || bps < 1 || bps > 100000) {
    return { bps: null, error: 'Коэффициент должен быть от 0.0001 до 10' };
  }
  return { bps };
}

function kpiPercentFromBps(bps: number): string {
  return String(Number((bps / 100).toFixed(2)));
}

function kpiPercentToBps(value: string): { bps: number | null; error?: string } {
  const trimmed = value.trim().replace(',', '.');
  if (trimmed === '' || !/^\d+(?:\.\d{1,2})?$/.test(trimmed)) {
    return { bps: null, error: 'Введите процент KPI от 0 до 100' };
  }
  const numeric = Number(trimmed);
  if (!Number.isFinite(numeric) || numeric < 0 || numeric > 100) {
    return { bps: null, error: 'Введите процент KPI от 0 до 100' };
  }
  return { bps: Math.round(numeric * 100) };
}

function initialForm(profile: PayrollProfile): ProfileFormState {
  return {
    taxResidency: profile.taxResidency,
    experienceYears: String(Math.floor(profile.insuranceExperienceMonths / 12)),
    experienceMonths: String(profile.insuranceExperienceMonths % 12),
    coefficient: coefficientFromBps(profile.districtCoefficientBps),
    tariffCode: profile.contributionTariffCode,
    deduction: minorUnitsToInput(profile.monthlyNdflDeduction, 2),
    regionalMrot:
      profile.regionalMrotKopecks === null ? '' : minorUnitsToInput(profile.regionalMrotKopecks, 2),
    dealKpiPercent: kpiPercentFromBps(profile.dealKpiRateBps),
  };
}

function formSnapshot(form: ProfileFormState): string {
  return JSON.stringify(form);
}

function validateYears(value: string): string | undefined {
  const trimmed = value.trim();
  if (trimmed === '' || !/^\d+$/.test(trimmed) || Number(trimmed) > 100) {
    return 'Укажите целое число лет (0–100)';
  }
  return undefined;
}

function validateMonths(value: string): string | undefined {
  const trimmed = value.trim();
  if (trimmed === '' || !/^\d+$/.test(trimmed) || Number(trimmed) > 11) {
    return 'Укажите целое число месяцев (0–11)';
  }
  return undefined;
}

function validateForm(form: ProfileFormState): ProfileErrors {
  const errors: ProfileErrors = {};
  const yearsError = validateYears(form.experienceYears);
  const monthsError = validateMonths(form.experienceMonths);
  if (yearsError) errors.years = yearsError;
  if (monthsError) errors.months = monthsError;
  if (!yearsError && !monthsError) {
    const total = Number(form.experienceYears) * 12 + Number(form.experienceMonths);
    if (total > 1200) errors.years = 'Общий стаж не должен превышать 100 лет (1200 месяцев)';
  }
  const coefficient = coefficientToBps(form.coefficient);
  if (coefficient.error) errors.coefficient = coefficient.error;
  const deduction = form.deduction.trim() === '' ? null : parseRublesInput(form.deduction);
  if (deduction === null) {
    errors.deduction = form.deduction.trim() === ''
      ? 'Укажите сумму вычета (0, если вычета нет)'
      : 'Введите сумму в рублях, например 1400 или 1400,50';
  }
  if (form.regionalMrot.trim() !== '' && parseRublesInput(form.regionalMrot) === null) {
    errors.mrot = 'Введите сумму в рублях, например 27093 или 27093,50';
  }
  const dealKpi = kpiPercentToBps(form.dealKpiPercent);
  if (dealKpi.error) errors.dealKpi = dealKpi.error;
  return errors;
}

function percentFromBps(bps: number): string {
  const value = bps / 100;
  return `${Number.isInteger(value) ? value : value.toFixed(2).replace('.', ',')}%`;
}

function ProfileEditor({
  employeeId,
  profile,
  canUpdate,
  savedAt,
  onSaved,
  onDirtyChange,
}: {
  employeeId: number;
  profile: PayrollProfile;
  canUpdate: boolean;
  savedAt: string | null;
  onSaved: (savedAt: string) => void;
  onDirtyChange: (dirty: boolean) => void;
}) {
  const updateMutation = useUpdatePayrollProfileMutation();
  const policiesQuery = usePayrollPoliciesQuery();
  const [form, setForm] = useState<ProfileFormState>(() => initialForm(profile));
  const [snapshot, setSnapshot] = useState(() => formSnapshot(initialForm(profile)));
  const [errors, setErrors] = useState<ProfileErrors>({});
  const [serverError, setServerError] = useState<string | null>(null);
  const [openSections, setOpenSections] = useState<Record<string, boolean>>({
    tax: true,
    contributions: true,
    coefficients: true,
    deductions: true,
    kpi: true,
  });
  const profileVersionRef = useRef(
    `${profile.employeeId}|${profile.updatedAt ?? ''}|${profile.isDefault ? '1' : '0'}|${profile.createdAt}`,
  );

  useEffect(() => {
    const version = `${profile.employeeId}|${profile.updatedAt ?? ''}|${profile.isDefault ? '1' : '0'}|${profile.createdAt}`;
    if (version === profileVersionRef.current) return;
    profileVersionRef.current = version;
    const initial = initialForm(profile);
    setForm(initial);
    setSnapshot(formSnapshot(initial));
    setErrors({});
    setServerError(null);
  }, [profile]);

  const dirty = formSnapshot(form) !== snapshot;
  useEffect(() => {
    onDirtyChange(dirty);
  }, [dirty, onDirtyChange]);

  useEffect(() => {
    if (!dirty || !canUpdate) return;
    const handler = (event: BeforeUnloadEvent) => {
      event.preventDefault();
      event.returnValue = '';
    };
    window.addEventListener('beforeunload', handler);
    return () => window.removeEventListener('beforeunload', handler);
  }, [dirty, canUpdate]);

  const tariffs = useMemo(() => {
    const map = new Map<string, { code: string; withinLimitBps: number; aboveLimitBps: number }>();
    for (const policy of policiesQuery.data ?? []) {
      for (const tariff of policy.config.contributionTariffs ?? []) {
        if (!map.has(tariff.code)) {
          map.set(tariff.code, tariff);
        }
      }
    }
    return [...map.values()];
  }, [policiesQuery.data]);

  const tariffOptions = useMemo(() => {
    const options = tariffs.map((tariff) => ({
      value: tariff.code,
      content: `${tariff.code} · ${percentFromBps(tariff.withinLimitBps)} в пределах базы / ${percentFromBps(tariff.aboveLimitBps)} сверх`,
    }));
    if (form.tariffCode !== '' && !options.some((option) => option.value === form.tariffCode)) {
      options.unshift({ value: form.tariffCode, content: form.tariffCode });
    }
    return options;
  }, [form.tariffCode, tariffs]);

  const updateField = <K extends keyof ProfileFormState>(key: K, value: ProfileFormState[K]): void => {
    setForm((previous) => ({ ...previous, [key]: value }));
    const errorKey =
      key === 'experienceYears'
        ? 'years'
        : key === 'experienceMonths'
          ? 'months'
          : key === 'coefficient'
            ? 'coefficient'
            : key === 'deduction'
              ? 'deduction'
              : key === 'regionalMrot'
                ? 'mrot'
                : key === 'dealKpiPercent'
                  ? 'dealKpi'
                  : null;
    if (errorKey) {
      setErrors((previous) => ({ ...previous, [errorKey]: undefined }));
    }
    setServerError(null);
  };

  const validateFieldOnBlur = (field: 'years' | 'months' | 'coefficient' | 'deduction' | 'mrot' | 'dealKpi'): void => {
    const all = validateForm(form);
    setErrors((previous) => ({ ...previous, [field]: all[field] }));
  };

  const allErrors = validateForm(form);
  const hasErrors = Object.values(allErrors).some(Boolean);
  const visibleErrors = errors;

  const save = async (): Promise<void> => {
    const validation = validateForm(form);
    setErrors(validation);
    if (Object.values(validation).some(Boolean)) return;
    const deductionKopecks = parseRublesInput(form.deduction);
    const mrotKopecks = form.regionalMrot.trim() === '' ? null : parseRublesInput(form.regionalMrot);
    const coefficient = coefficientToBps(form.coefficient);
    const dealKpi = kpiPercentToBps(form.dealKpiPercent);
    if (deductionKopecks === null) return;
    if (coefficient.bps === null && coefficient.error) return;
    if (dealKpi.bps === null) return;
    const payload: PayrollProfilePayload = {
      taxResidency: form.taxResidency,
      insuranceExperienceMonths: Number(form.experienceYears) * 12 + Number(form.experienceMonths),
      districtCoefficientBps: coefficient.bps,
      contributionTariffCode: form.tariffCode.trim(),
      monthlyNdflDeduction: deductionKopecks,
      regionalMrotKopecks: mrotKopecks,
      dealKpiRateBps: dealKpi.bps,
    };
    try {
      await updateMutation.mutateAsync({ employeeId, payload });
      const saved = new Date();
      const formatted = saved.toLocaleTimeString('ru-RU', { hour: '2-digit', minute: '2-digit' });
      setSnapshot(formSnapshot(form));
      onSaved(formatted);
      notifySuccess('Профиль сохранён', profile.employeeName);
    } catch (error) {
      setServerError(errorMessage(error));
      notifyError('Не удалось сохранить профиль', errorMessage(error));
    }
  };

  const scrollTo = (id: string): void => {
    const key = id.replace('profile-section-', '');
    setOpenSections((previous) => ({ ...previous, [key]: true }));
    window.setTimeout(() => {
      document.getElementById(id)?.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }, 0);
  };

  const fieldTooltip = canUpdate ? undefined : 'Только чтение: недостаточно прав для изменения профиля';

  return (
    <div className={styles.stackLg} data-qa="payroll-profile-editor">
      <div className={styles.card}>
        <div className={styles.cardHeader}>
          <div className={styles.stack}>
            <div className={styles.sectionTitleWrap}>
              <h3 className={styles.cardTitle}>{profile.employeeName}</h3>
              {profile.isDefault ? (
                <PayrollBadge tone="info">Профиль по умолчанию</PayrollBadge>
              ) : (
                <PayrollBadge tone="success">Сохранённый профиль</PayrollBadge>
              )}
            </div>
            <span className={styles.hint}>
              {profile.isDefault
                ? 'Профиль не сохранён — используются значения по умолчанию (резидент, тариф default, вычет 0).'
                : profile.updatedAt
                  ? `Последнее изменение: ${formatDateTimeRu(profile.updatedAt.replace('T', ' ').slice(0, 16))}`
                  : 'Профиль настроен индивидуально.'}
            </span>
          </div>
          <div className={styles.cardActions}>
            {dirty ? (
              <PayrollBadge tone="warning">Есть несохранённые изменения</PayrollBadge>
            ) : savedAt ? (
              <PayrollBadge tone="success">Сохранено в {savedAt}</PayrollBadge>
            ) : (
              <PayrollBadge tone="neutral">Нет изменений</PayrollBadge>
            )}
          </div>
        </div>

        {!canUpdate ? (
          <PayrollNotice tone="info">
            Режим только чтения: у вас нет прав на изменение налогового профиля сотрудника.
          </PayrollNotice>
        ) : null}
        {serverError ? (
          <PayrollNotice tone="danger" role="alert">
            {serverError}
          </PayrollNotice>
        ) : null}
      </div>

      <nav className={styles.anchorNav} aria-label="Разделы профиля">
        {[
          ['profile-section-tax', 'Налоговый статус'],
          ['profile-section-contributions', 'Взносы и тарифы'],
          ['profile-section-coefficients', 'Районные коэффициенты и МРОТ'],
          ['profile-section-kpi', 'KPI и мотивация'],
          ['profile-section-deductions', 'Вычеты'],
        ].map(([id, label]) => (
          <button
            key={id}
            type="button"
            className={styles.anchorLink}
            onClick={() => scrollTo(id)}
            style={{ border: 0, background: 'transparent', cursor: 'pointer', font: 'inherit' }}
          >
            {label}
          </button>
        ))}
      </nav>

      <Tooltip content={fieldTooltip} disabled={canUpdate}>
        <div className={styles.accordion}>
          <section id="profile-section-tax" className={styles.accordionItem} data-section="tax">
            <div className={styles.accordionHeader}>
              <button
                type="button"
                className={styles.accordionButton}
                aria-expanded={openSections.tax}
                aria-controls="profile-section-tax-body"
                onClick={() => setOpenSections((previous) => ({ ...previous, tax: !previous.tax }))}
              >
                Налоговый статус
                <ArrowChevronDown
                  width={16}
                  height={16}
                  aria-hidden
                  className={`${styles.accordionChevron} ${openSections.tax ? styles.accordionChevronOpen : ''}`}
                />
              </button>
            </div>
            {openSections.tax ? (
              <div id="profile-section-tax-body" className={styles.accordionBody}>
                <PayrollField
                  label="Налоговое резидентство"
                  htmlFor="profile-tax-residency"
                  hint="Резидент РФ — прогрессивная ставка НДФЛ; нерезидент — плоская ставка из политики ФОТ."
                >
                  <Select
                    id="profile-tax-residency"
                    width="max"
                    value={[form.taxResidency]}
                    options={RESIDENCY_OPTIONS}
                    disabled={!canUpdate}
                    onUpdate={(value) =>
                      updateField('taxResidency', (value[0] ?? 'resident') as TaxResidency)
                    }
                    qa="payroll-profile-residency"
                  />
                </PayrollField>
              </div>
            ) : null}
          </section>

          <section id="profile-section-contributions" className={styles.accordionItem} data-section="contributions">
            <div className={styles.accordionHeader}>
              <button
                type="button"
                className={styles.accordionButton}
                aria-expanded={openSections.contributions}
                aria-controls="profile-section-contributions-body"
                onClick={() =>
                  setOpenSections((previous) => ({ ...previous, contributions: !previous.contributions }))
                }
              >
                Взносы и тарифы
                <ArrowChevronDown
                  width={16}
                  height={16}
                  aria-hidden
                  className={`${styles.accordionChevron} ${openSections.contributions ? styles.accordionChevronOpen : ''}`}
                />
              </button>
            </div>
            {openSections.contributions ? (
              <div id="profile-section-contributions-body" className={styles.accordionBody}>
                <div className={styles.grid2}>
                  <PayrollField
                    label="Страховой стаж: лет"
                    htmlFor="profile-experience-years"
                    error={visibleErrors.years}
                    hint="Влияет на процент оплаты больничного"
                  >
                    <TextInput
                      id="profile-experience-years"
                      value={form.experienceYears}
                      onUpdate={(value) => updateField('experienceYears', value)}
                      onBlur={() => validateFieldOnBlur('years')}
                      disabled={!canUpdate}
                      controlProps={{ inputMode: 'numeric' }}
                      validationState={visibleErrors.years ? 'invalid' : undefined}
                      qa="payroll-profile-experience-years"
                    />
                  </PayrollField>
                  <PayrollField
                    label="Страховой стаж: месяцев"
                    htmlFor="profile-experience-months"
                    error={visibleErrors.months}
                    hint="От 0 до 11; полный стаж: лет × 12 + месяцев"
                  >
                    <TextInput
                      id="profile-experience-months"
                      value={form.experienceMonths}
                      onUpdate={(value) => updateField('experienceMonths', value)}
                      onBlur={() => validateFieldOnBlur('months')}
                      disabled={!canUpdate}
                      controlProps={{ inputMode: 'numeric' }}
                      validationState={visibleErrors.months ? 'invalid' : undefined}
                      qa="payroll-profile-experience-months"
                    />
                  </PayrollField>
                </div>
                <PayrollField
                  label="Тариф страховых взносов"
                  htmlFor="profile-tariff-code"
                  hint="Тариф выбирается из справочника политик ФОТ. Если код не найден в политике, применяется тариф default."
                >
                  <Select
                    id="profile-tariff-code"
                    width="max"
                    value={form.tariffCode === '' ? [] : [form.tariffCode]}
                    options={tariffOptions}
                    loading={policiesQuery.isLoading}
                    disabled={!canUpdate}
                    onUpdate={(value) => updateField('tariffCode', value[0] ?? 'default')}
                    qa="payroll-profile-tariff"
                  />
                </PayrollField>
              </div>
            ) : null}
          </section>

          <section id="profile-section-coefficients" className={styles.accordionItem} data-section="coefficients">
            <div className={styles.accordionHeader}>
              <button
                type="button"
                className={styles.accordionButton}
                aria-expanded={openSections.coefficients}
                aria-controls="profile-section-coefficients-body"
                onClick={() =>
                  setOpenSections((previous) => ({ ...previous, coefficients: !previous.coefficients }))
                }
              >
                Районные коэффициенты и МРОТ
                <ArrowChevronDown
                  width={16}
                  height={16}
                  aria-hidden
                  className={`${styles.accordionChevron} ${openSections.coefficients ? styles.accordionChevronOpen : ''}`}
                />
              </button>
            </div>
            {openSections.coefficients ? (
              <div id="profile-section-coefficients-body" className={styles.accordionBody}>
                <div className={styles.grid2}>
                  <PayrollField
                    label="Районный коэффициент"
                    htmlFor="profile-coefficient"
                    error={visibleErrors.coefficient}
                    hint="Множитель: 1.0 — без коэффициента, 1.15 — +15 %; пусто — значение по умолчанию"
                  >
                    <TextInput
                      id="profile-coefficient"
                      value={form.coefficient}
                      onUpdate={(value) => updateField('coefficient', value)}
                      onBlur={() => validateFieldOnBlur('coefficient')}
                      disabled={!canUpdate}
                      placeholder="1.0"
                      controlProps={{ inputMode: 'decimal' }}
                      validationState={visibleErrors.coefficient ? 'invalid' : undefined}
                      qa="payroll-profile-coefficient"
                    />
                  </PayrollField>
                  <PayrollField
                    label="Региональный МРОТ"
                    htmlFor="profile-mrot"
                    error={visibleErrors.mrot}
                    hint="Необязательно. Пусто — используется федеральный МРОТ из политики ФОТ."
                  >
                    <TextInput
                      id="profile-mrot"
                      value={form.regionalMrot}
                      onUpdate={(value) => updateField('regionalMrot', value)}
                      onBlur={() => validateFieldOnBlur('mrot')}
                      disabled={!canUpdate}
                      placeholder="Например, 27 093,00"
                      endContent={<span aria-hidden>₽</span>}
                      controlProps={{ inputMode: 'decimal', style: { textAlign: 'right' } }}
                      validationState={visibleErrors.mrot ? 'invalid' : undefined}
                      qa="payroll-profile-mrot"
                    />
                  </PayrollField>
                </div>
              </div>
            ) : null}
          </section>

          <section id="profile-section-kpi" className={styles.accordionItem} data-section="kpi">
            <div className={styles.accordionHeader}>
              <button
                type="button"
                className={styles.accordionButton}
                aria-expanded={openSections.kpi}
                aria-controls="profile-section-kpi-body"
                onClick={() => setOpenSections((previous) => ({ ...previous, kpi: !previous.kpi }))}
              >
                KPI и мотивация
                <ArrowChevronDown
                  width={16}
                  height={16}
                  aria-hidden
                  className={`${styles.accordionChevron} ${openSections.kpi ? styles.accordionChevronOpen : ''}`}
                />
              </button>
            </div>
            {openSections.kpi ? (
              <div id="profile-section-kpi-body" className={styles.accordionBody}>
                <PayrollField
                  label="Процент от сделок, %"
                  htmlFor="profile-deal-kpi"
                  error={visibleErrors.dealKpi}
                  hint="0 — KPI выключен; 5 — 5 % от суммы won-сделок месяца. Учитываются сделки, где ответственный — привязанный пользователь сотрудника."
                >
                  <TextInput
                    id="profile-deal-kpi"
                    value={form.dealKpiPercent}
                    onUpdate={(value) => updateField('dealKpiPercent', value)}
                    onBlur={() => validateFieldOnBlur('dealKpi')}
                    disabled={!canUpdate}
                    placeholder="0"
                    endContent={<span aria-hidden>%</span>}
                    controlProps={{ inputMode: 'decimal', style: { textAlign: 'right' } }}
                    validationState={visibleErrors.dealKpi ? 'invalid' : undefined}
                    qa="payroll-profile-deal-kpi"
                  />
                </PayrollField>
              </div>
            ) : null}
          </section>

          <section id="profile-section-deductions" className={styles.accordionItem} data-section="deductions">
            <div className={styles.accordionHeader}>
              <button
                type="button"
                className={styles.accordionButton}
                aria-expanded={openSections.deductions}
                aria-controls="profile-section-deductions-body"
                onClick={() =>
                  setOpenSections((previous) => ({ ...previous, deductions: !previous.deductions }))
                }
              >
                Вычеты
                <ArrowChevronDown
                  width={16}
                  height={16}
                  aria-hidden
                  className={`${styles.accordionChevron} ${openSections.deductions ? styles.accordionChevronOpen : ''}`}
                />
              </button>
            </div>
            {openSections.deductions ? (
              <div id="profile-section-deductions-body" className={styles.accordionBody}>
                <PayrollField
                  label="Ежемесячный вычет по НДФЛ"
                  htmlFor="profile-deduction"
                  error={visibleErrors.deduction}
                  hint="Сумма стандартного/социального вычета за месяц в рублях. Укажите 0, если вычета нет."
                >
                  <TextInput
                    id="profile-deduction"
                    value={form.deduction}
                    onUpdate={(value) => updateField('deduction', value)}
                    onBlur={() => validateFieldOnBlur('deduction')}
                    disabled={!canUpdate}
                    placeholder="0,00"
                    endContent={<span aria-hidden>₽</span>}
                    controlProps={{ inputMode: 'decimal', style: { textAlign: 'right' } }}
                    validationState={visibleErrors.deduction ? 'invalid' : undefined}
                    qa="payroll-profile-deduction"
                  />
                </PayrollField>
              </div>
            ) : null}
          </section>
        </div>
      </Tooltip>

      <div className={styles.cardActions}>
        <PayrollDisabledHint
          disabled={!canUpdate}
          reason="Недостаточно прав: изменение профиля доступно только пользователям с правом payroll/profile/update"
        >
          <Button
            view="action"
            loading={updateMutation.isPending}
            disabled={!canUpdate || !dirty || hasErrors}
            onClick={() => void save()}
            qa="payroll-profile-save"
          >
            <Button.Icon>
              <Pencil width={16} height={16} aria-hidden />
            </Button.Icon>
            Сохранить профиль
          </Button>
        </PayrollDisabledHint>
        {dirty && canUpdate ? (
          <span className={styles.hint}>Сохраните изменения перед переходом к другому сотруднику.</span>
        ) : null}
      </div>
    </div>
  );
}

/** Профили сотрудников: выбор сотрудника, 4 секции, валидация и контроль несохранённых изменений. */
export function PayrollProfilesPanel() {
  const employeesQuery = useAllEmployeesQuery();
  const canUpdate = usePermission(PERMISSIONS.payrollProfileUpdate);
  const initialEmployee = useMemo(() => {
    if (typeof window === 'undefined') return '';
    const fromHash = hashSearchParams(window.location.hash).get(PROFILE_PARAM);
    if (fromHash && /^\d+$/.test(fromHash)) return fromHash;
    const stored = window.localStorage.getItem(PROFILE_STORAGE_KEY);
    return stored && /^\d+$/.test(stored) ? stored : '';
  }, []);
  const [selected, setSelected] = useState<string>(initialEmployee);
  const [pendingSelection, setPendingSelection] = useState<string | null>(null);
  const [dirty, setDirty] = useState(false);
  const [savedAtByEmployee, setSavedAtByEmployee] = useState<Record<number, string>>({});

  useEffect(() => {
    const onHashChange = () => {
      const value = hashSearchParams(window.location.hash).get(PROFILE_PARAM) ?? '';
      if (/^\d+$/.test(value)) setSelected(value);
    };
    window.addEventListener('hashchange', onHashChange);
    return () => window.removeEventListener('hashchange', onHashChange);
  }, []);

  const persistSelection = useCallback((value: string): void => {
    setSelected(value);
    if (typeof window === 'undefined') return;
    if (value) window.localStorage.setItem(PROFILE_STORAGE_KEY, value);
    else window.localStorage.removeItem(PROFILE_STORAGE_KEY);
    const params = new URLSearchParams(hashSearchParams(window.location.hash).toString());
    if (value) params.set(PROFILE_PARAM, value);
    else params.delete(PROFILE_PARAM);
    const base = window.location.hash.split('?')[0] || '#/';
    const hash = params.toString() === '' ? base : `${base}?${params.toString()}`;
    window.history.replaceState(null, '', hash);
    window.dispatchEvent(new HashChangeEvent('hashchange'));
  }, []);

  const requestSelection = (next: string): void => {
    if (next === selected) return;
    if (dirty && selected !== '') {
      setPendingSelection(next);
      return;
    }
    persistSelection(next);
  };

  const employees = useMemo(() => employeesQuery.data ?? [], [employeesQuery.data]);
  const employeeId = selected !== '' && /^\d+$/.test(selected) ? Number(selected) : null;
  const profileQuery = usePayrollProfileQuery(employeeId);
  const selectedEmployee = employees.find((employee) => employee.id === employeeId) ?? null;

  const handleDirtyChange = useCallback((nextDirty: boolean) => {
    setDirty(nextDirty);
  }, []);

  const handleSaved = useCallback((value: number, time: string) => {
    setSavedAtByEmployee((previous) => ({ ...previous, [value]: time }));
  }, []);

  return (
    <div className={styles.panel} data-qa="payroll-profiles-panel">
      <div className={styles.toolbar}>
        <EmployeeSearchSelect
          employees={employees}
          value={selected}
          onChange={requestSelection}
          label="Сотрудник"
          placeholder="Найдите сотрудника по ФИО или должности"
          qa="payroll-profile-employee"
          width={360}
          disabled={employeesQuery.isLoading}
        />
        <span className={styles.hint}>
          Поиск учитывает ФИО и должность. Выбранный сотрудник сохраняется в адресе и локально в браузере.
        </span>
      </div>

      {employeesQuery.isLoading ? (
        <TableSkeleton rows={4} columns={2} label="Загрузка сотрудников" />
      ) : employeesQuery.isError ? (
        <ErrorState
          message="Не удалось загрузить список сотрудников. Проверьте соединение и повторите попытку."
          onRetry={() => void employeesQuery.refetch()}
        />
      ) : employeeId === null ? (
        <PayrollEmptyState
          title="Сотрудник не выбран"
          description="Найдите сотрудника по ФИО или должности в поле выше, чтобы открыть его налоговый профиль."
          qa="payroll-profile-empty"
        />
      ) : profileQuery.isLoading ? (
        <TableSkeleton rows={6} columns={2} label="Загрузка профиля сотрудника" />
      ) : profileQuery.isError ? (
        <ErrorState
          message={
            selectedEmployee
              ? 'Не удалось загрузить профиль сотрудника. Проверьте соединение и повторите попытку.'
              : 'Сотрудник не найден. Выберите другого сотрудника из списка.'
          }
          onRetry={() => void profileQuery.refetch()}
        />
      ) : profileQuery.data ? (
        <ProfileEditor
          key={employeeId}
          employeeId={employeeId}
          profile={profileQuery.data}
          canUpdate={canUpdate}
          savedAt={savedAtByEmployee[employeeId] ?? null}
          onSaved={(time) => handleSaved(employeeId, time)}
          onDirtyChange={handleDirtyChange}
        />
      ) : null}

      <ConfirmDialog
        open={pendingSelection !== null}
        title="Перейти к другому сотруднику?"
        message="У текущего профиля есть несохранённые изменения. Если перейти сейчас, они будут потеряны."
        confirmLabel="Перейти без сохранения"
        cancelLabel="Остаться"
        danger
        onClose={() => setPendingSelection(null)}
        onConfirm={() => {
          const next = pendingSelection;
          setPendingSelection(null);
          if (next !== null) persistSelection(next);
        }}
      />
    </div>
  );
}

export function ProfilesInfoIcon() {
  return (
    <Tooltip content="Профиль влияет на НДФЛ, взносы и стаж сотрудника">
      <span tabIndex={0} aria-label="Справка о профиле">
        <CircleInfo width={16} height={16} aria-hidden />
      </span>
    </Tooltip>
  );
}
