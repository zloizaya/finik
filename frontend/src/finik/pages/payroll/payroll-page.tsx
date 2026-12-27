'use client';

/* eslint-disable react-hooks/set-state-in-effect -- синхронизация вкладки с URL/localStorage и сброс диалога при открытии */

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

import { useCallback, useEffect, useMemo, useState } from 'react';
import { Button, Select, Checkbox } from '@gravity-ui/uikit';
import { Dialog } from '@/finik/shared/ui/app-dialog';
import { Calendar, CircleExclamation } from '@gravity-ui/icons';
import { useCalculatePayrollMutation } from '../../features/payroll/api/payroll-api';
import { PayrollAccrualsPanel } from '../../features/payroll/ui/payroll-accruals-panel';
import { PayrollDebtsPanel } from '../../features/payroll/ui/payroll-debts-panel';
import { PayrollCalendarPanel } from '../../features/payroll/ui/payroll-calendar-panel';
import { PayrollProfilesPanel } from '../../features/payroll/ui/payroll-profiles-panel';
import { EnforcementPanel } from '../../features/payroll/ui/payroll-enforcement-panel';
import { NdflReportsPanel } from '../../features/payroll/ui/payroll-ndfl-panel';
import { PayrollReportPanel } from '../../features/payroll/ui/payroll-report-panel';
import { SickLeavesPanel } from '../../features/payroll/ui/sick-leaves-panel';
import {
  BenefitsPanel,
  SeverancePanel,
  VacationsPanel,
} from '../../features/payroll/ui/stage8-panels';
import {
  PayrollAdjustmentsPanel,
  PayrollPoliciesPanel,
} from '../../features/payroll/ui/payroll-settings-panels';
import {
  humanizePayrollError,
  type PayrollSetupTab,
} from '../../features/payroll/lib/payroll-errors';
import {
  PayrollDisabledHint,
  PayrollField,
  PayrollNotice,
  PayrollTabs,
} from '../../features/payroll/ui/payroll-ui';
import { PERMISSIONS, usePermission } from '../../shared/lib/permissions';
import { useHashFilters } from '../../shared/lib/use-hash-filters';
import { notifyError, notifySuccess } from '../../shared/lib/toasts';
import { ContentCard } from '../../shared/ui';
import payrollStyles from './payroll-page.module.css';
import styles from '../../features/payroll/ui/payroll-ui.module.css';

export type PayrollTab =
  | 'payments'
  | 'adjustments'
  | 'policies'
  | 'calendar'
  | 'profiles'
  | 'sick-leaves'
  | 'vacations'
  | 'benefits'
  | 'severance'
  | 'enforcement'
  | 'tax-reports'
  | 'report'
  | 'debts';

const ALL_TABS: Array<{ id: PayrollTab; label: string }> = [
  { id: 'payments', label: 'Начисления' },
  { id: 'adjustments', label: 'Корректировки' },
  { id: 'policies', label: 'Политики' },
  { id: 'calendar', label: 'Календарь' },
  { id: 'profiles', label: 'Профили' },
  { id: 'sick-leaves', label: 'Больничные' },
  { id: 'vacations', label: 'Отпускные' },
  { id: 'benefits', label: 'Пособия' },
  { id: 'severance', label: 'Увольнение' },
  { id: 'enforcement', label: 'Удержания' },
  { id: 'tax-reports', label: 'Отчётность НДФЛ' },
  { id: 'debts', label: 'Задолженности' },
  { id: 'report', label: 'Отчёт по ФОТ' },
];

const TAB_LABEL = new Map<string, string>(ALL_TABS.map((tab) => [tab.id, tab.label]));
const TAB_IDS = new Set<string>(ALL_TABS.map((tab) => tab.id));
const ACTIVE_TAB_STORAGE_KEY = 'payroll.activeTab';
const DEFAULT_TAB: PayrollTab = 'payments';

interface TabFilters {
  tab: string;
}

const TAB_DEFAULTS: TabFilters = { tab: '' };

function parseTabFilters(params: URLSearchParams): TabFilters {
  return { tab: params.get('tab') ?? '' };
}

function isPayrollTab(value: string): value is PayrollTab {
  return TAB_IDS.has(value);
}

function readStoredTab(): string | null {
  if (typeof window === 'undefined') return null;
  try {
    return window.localStorage.getItem(ACTIVE_TAB_STORAGE_KEY);
  } catch {
    return null;
  }
}

function writeStoredTab(tab: PayrollTab): void {
  if (typeof window === 'undefined') return;
  try {
    window.localStorage.setItem(ACTIVE_TAB_STORAGE_KEY, tab);
  } catch {
    // localStorage may be unavailable — persistence is best-effort.
  }
}

function initialStoredResolution(allowed: PayrollTab[]): { tab: PayrollTab; notice: string | null } {
  const fallback = allowed.includes(DEFAULT_TAB) ? DEFAULT_TAB : (allowed[0] ?? DEFAULT_TAB);
  const stored = readStoredTab();
  if (stored === null || stored === '') {
    return { tab: fallback, notice: null };
  }
  if (!isPayrollTab(stored) || !allowed.includes(stored)) {
    const label = TAB_LABEL.get(stored) ?? 'Сохранённая вкладка';
    const notice = isPayrollTab(stored)
      ? `Сохранённая вкладка «${label}» недоступна — открыт раздел «${TAB_LABEL.get(fallback) ?? 'Начисления'}».`
      : `Сохранённая вкладка не найдена — открыт раздел «${TAB_LABEL.get(fallback) ?? 'Начисления'}».`;
    return { tab: fallback, notice };
  }
  return { tab: stored, notice: null };
}

/** Раздел «Зарплата»: доступные вкладки, сохранение выбора и диалог расчёта ФОТ. */
export function PayrollPage() {
  const canPayments = usePermission(PERMISSIONS.payrollRead);
  const canAdjustments = usePermission(PERMISSIONS.payrollAdjustmentRead);
  const canPolicies = usePermission(PERMISSIONS.payrollPolicyRead);
  const canCalendar = usePermission(PERMISSIONS.payrollCalendarRead);
  const canProfiles = usePermission(PERMISSIONS.payrollProfileRead);
  const canSickLeaves = usePermission(PERMISSIONS.payrollSickLeaveRead);
  const canVacations = usePermission(PERMISSIONS.payrollVacationRead);
  const canBenefits = usePermission(PERMISSIONS.payrollBenefitRead);
  const canSeverance = usePermission(PERMISSIONS.payrollSeveranceRead);
  const canEnforcement = usePermission(PERMISSIONS.payrollEnforcementRead);
  const canTax6 = usePermission(PERMISSIONS.payrollTaxReportRead);
  const canTax2 = usePermission(PERMISSIONS.payrollTaxReport2Read);
  const canReport = usePermission(PERMISSIONS.reportPayroll);
  const canCalculate = usePermission(PERMISSIONS.payrollCalculate);

  const allowedTabs = useMemo<PayrollTab[]>(() => {
    const availability: Record<PayrollTab, boolean> = {
      payments: canPayments,
      debts: canPayments,
      adjustments: canAdjustments,
      policies: canPolicies,
      calendar: canCalendar,
      profiles: canProfiles,
      'sick-leaves': canSickLeaves,
      vacations: canVacations,
      benefits: canBenefits,
      severance: canSeverance,
      enforcement: canEnforcement,
      'tax-reports': canTax6 || canTax2,
      report: canReport,
    };
    return ALL_TABS.filter((tab) => availability[tab.id]).map((tab) => tab.id);
  }, [
    canAdjustments,
    canBenefits,
    canCalendar,
    canEnforcement,
    canPayments,
    canPolicies,
    canProfiles,
    canReport,
    canSeverance,
    canSickLeaves,
    canTax2,
    canTax6,
    canVacations,
  ]);

  const [tabFilters, updateTabFilters] = useHashFilters(TAB_DEFAULTS, parseTabFilters);
  const urlTab = tabFilters.tab;

  const initialResolution = useMemo(() => initialStoredResolution(allowedTabs), []); // eslint-disable-line react-hooks/exhaustive-deps -- computed once on mount from stored preference and current permissions
  const [activeTab, setActiveTab] = useState<PayrollTab>(initialResolution.tab);
  const [notice, setNotice] = useState<string | null>(initialResolution.notice);
  const [denied, setDenied] = useState<{ tab: string; label: string } | null>(null);
  const [calculateOpen, setCalculateOpen] = useState(false);
  const [calculateError, setCalculateError] = useState<{ message: string; setupTab?: PayrollSetupTab } | null>(null);
  const calculateMutation = useCalculatePayrollMutation();

  const fallbackTab: PayrollTab = allowedTabs.includes(DEFAULT_TAB)
    ? DEFAULT_TAB
    : (allowedTabs[0] ?? DEFAULT_TAB);
  const noAccess = allowedTabs.length === 0;
  const showDenied = denied !== null || noAccess;

  useEffect(() => {
    if (urlTab === '') {
      // URL не задаёт вкладку: проверяем, что активная/сохранённая вкладка доступна.
      if (allowedTabs.includes(activeTab)) {
        setDenied(null);
        return;
      }
      const resolved = initialStoredResolution(allowedTabs);
      setActiveTab(resolved.tab);
      setNotice(resolved.notice);
      writeStoredTab(resolved.tab);
      setDenied(null);
      return;
    }

    if (!isPayrollTab(urlTab)) {
      const fallback = allowedTabs.includes(DEFAULT_TAB) ? DEFAULT_TAB : (allowedTabs[0] ?? DEFAULT_TAB);
      setDenied(null);
      setActiveTab(fallback);
      setNotice(`Вкладка не найдена — открыт раздел «${TAB_LABEL.get(fallback) ?? 'Начисления'}».`);
      writeStoredTab(fallback);
      return;
    }

    if (!allowedTabs.includes(urlTab)) {
      setDenied({ tab: urlTab, label: TAB_LABEL.get(urlTab) ?? 'Недоступный раздел' });
      setNotice(null);
      return;
    }

    setDenied(null);
    setNotice(null);
    setActiveTab(urlTab);
    writeStoredTab(urlTab);
    // eslint-disable-next-line react-hooks/exhaustive-deps -- activeTab намеренно не в зависимостях, чтобы не перезаписывать выбор при смене permissions
  }, [urlTab, allowedTabs]);

  const selectTab = useCallback(
    (tab: PayrollTab): void => {
      if (!allowedTabs.includes(tab)) return;
      setDenied(null);
      setNotice(null);
      setActiveTab(tab);
      writeStoredTab(tab);
      updateTabFilters({ tab });
    },
    [allowedTabs, updateTabFilters],
  );

  const handleNavigateTab = useCallback(
    (tab: string, _setupTab?: PayrollSetupTab): void => {
      if (isPayrollTab(tab) && allowedTabs.includes(tab)) {
        selectTab(tab);
      }
    },
    [allowedTabs, selectTab],
  );

  const visibleTabItems = ALL_TABS.filter((tab) => allowedTabs.includes(tab.id)).map((tab) => ({
    id: tab.id,
    label: tab.label,
  }));

  const renderContent = (): React.ReactNode => {
    switch (activeTab) {
      case 'debts':
      return <PayrollDebtsPanel />;
    case 'payments':
        return <PayrollAccrualsPanel onCalculate={() => setCalculateOpen(true)} onNavigateTab={handleNavigateTab} />;
      case 'adjustments':
        return <PayrollAdjustmentsPanel />;
      case 'policies':
        return <PayrollPoliciesPanel />;
      case 'calendar':
        return <PayrollCalendarPanel />;
      case 'profiles':
        return <PayrollProfilesPanel />;
      case 'sick-leaves':
        return <SickLeavesPanel />;
      case 'vacations':
        return <VacationsPanel />;
      case 'benefits':
        return <BenefitsPanel />;
      case 'severance':
        return <SeverancePanel />;
      case 'enforcement':
        return <EnforcementPanel />;
      case 'tax-reports':
        return <NdflReportsPanel />;
      case 'report':
        return <PayrollReportPanel onCalculate={() => setCalculateOpen(true)} />;
      default:
        return null;
    }
  };

  return (
    <div className={`${styles.shell} ${payrollStyles.page}`} data-qa="payroll-page">
      <header className={styles.header} data-qa="payroll-page-header">
        <div className={styles.headerText}>
          <h1 className={styles.title}>Зарплата</h1>
          <p className={styles.subtitle}>
            Начисления ФОТ, налоги, удержания, календарь и отчётность
          </p>
        </div>
        <div className={styles.headerActions}>
          <PayrollDisabledHint
            disabled={!canCalculate}
            reason="Недостаточно прав для расчёта ФОТ. Обратитесь к администратору."
          >
            <Button
              view="action"
              onClick={() => {
                setCalculateError(null);
                setCalculateOpen(true);
              }}
              qa="payroll-calculate-button"
              loading={calculateMutation.isPending}
              disabled={!canCalculate}
            >
              <Button.Icon>
                <Calendar width={16} height={16} aria-hidden />
              </Button.Icon>
              Рассчитать ФОТ
            </Button>
          </PayrollDisabledHint>
        </div>
      </header>

      <PayrollTabs
        items={visibleTabItems}
        activeId={showDenied ? '' : activeTab}
        onChange={(id) => {
          if (isPayrollTab(id)) selectTab(id);
        }}
      />

      {notice ? (
        <PayrollNotice tone="info" role="status" qa="payroll-tab-notice">
          {notice}
        </PayrollNotice>
      ) : null}

      <ContentCard className={payrollStyles.tableCard} ariaLabel="Содержимое раздела «Зарплата»">
        {showDenied ? (
          <div className={styles.stackLg} data-qa="payroll-tab-access-denied">
            <div className={styles.card} role="alert">
              <div className={styles.sectionTitleWrap}>
                <CircleExclamation width={20} height={20} aria-hidden />
                <h2 className={styles.sectionTitle}>Доступ к разделу ограничен</h2>
              </div>
              <p className={styles.muted} style={{ margin: 0 }}>
                {denied
                  ? `Недостаточно прав для раздела «${denied.label}». Обратитесь к администратору или вернитесь к доступному разделу — остальные вкладки остаются доступными.`
                  : 'Недостаточно прав для работы с разделом «Зарплата». Обратитесь к администратору для назначения роли.'}
              </p>
              {denied ? (
                <div className={styles.cardActions}>
                  <Button
                    view="action"
                    onClick={() => selectTab(fallbackTab)}
                    qa="payroll-access-denied-back"
                  >
                    Вернуться к разделу «{TAB_LABEL.get(fallbackTab) ?? 'Начисления'}»
                  </Button>
                </div>
              ) : null}
            </div>
          </div>
        ) : (
          <div
            role="tabpanel"
            id={`payroll-panel-${activeTab}`}
            aria-labelledby={`payroll-tab-${activeTab}`}
            tabIndex={0}
          >
            {renderContent()}
          </div>
        )}
      </ContentCard>

      <PayrollCalculateDialog
        open={calculateOpen}
        loading={calculateMutation.isPending}
        error={calculateError}
        onClose={() => {
          setCalculateOpen(false);
          setCalculateError(null);
        }}
        onOpenSetupTab={(tab) => {
          setCalculateOpen(false);
          setCalculateError(null);
          handleNavigateTab(tab === 'policies' ? 'policies' : 'calendar', tab);
        }}
        onSubmit={async (range) => {
          setCalculateError(null);
          try {
            const result = await calculateMutation.mutateAsync({
              periodStart: range.from,
              periodEnd: range.to,
              considerAbsences: range.considerAbsences,
            });
            notifySuccess(
              'Расчёт ФОТ выполнен',
              `Создано начислений: ${result.created}, пропущено (уже существуют): ${result.skipped}`,
            );
            setCalculateOpen(false);
          } catch (error) {
            const human = humanizePayrollError(error, 'Не удалось рассчитать ФОТ');
            setCalculateError({ message: human.message, setupTab: human.setupTab });
            if (!human.setupTab) {
              notifyError(human.title, human.message);
            }
          }
        }}
      />
    </div>
  );
}

function pad(value: number): string {
  return String(value).padStart(2, '0');
}

function monthName(monthIndex: number): string {
  const raw = new Intl.DateTimeFormat('ru-RU', { month: 'long' }).format(new Date(2026, monthIndex, 1));
  return raw.charAt(0).toUpperCase() + raw.slice(1);
}

function rangeForMonth(year: number, monthIndex: number): { from: string; to: string } {
  const lastDay = new Date(year, monthIndex + 1, 0).getDate();
  return {
    from: `${year}-${pad(monthIndex + 1)}-01`,
    to: `${year}-${pad(monthIndex + 1)}-${pad(lastDay)}`,
  };
}

/** Диалог массового расчёта ФОТ за календарный месяц. */
function PayrollCalculateDialog({
  open,
  loading,
  error,
  onClose,
  onOpenSetupTab,
  onSubmit,
}: {
  open: boolean;
  loading: boolean;
  error: { message: string; setupTab?: PayrollSetupTab } | null;
  onClose: () => void;
  onOpenSetupTab: (tab: PayrollSetupTab) => void;
  onSubmit: (range: { from: string; to: string; considerAbsences: boolean }) => Promise<void>;
}) {
  const now = new Date();
  const [year, setYear] = useState(now.getFullYear());
  const [month, setMonth] = useState(now.getMonth());
  const [considerAbsences, setConsiderAbsences] = useState(true);
  const [fieldError, setFieldError] = useState<string | null>(null);

  useEffect(() => {
    if (!open) return;
    const current = new Date();
    setYear(current.getFullYear());
    setMonth(current.getMonth());
    setConsiderAbsences(true);
    setFieldError(null);
  }, [open]);

  const currentYear = now.getFullYear();
  const yearOptions = Array.from({ length: 9 }, (_, index) => currentYear - 3 + index).map((value) => ({
    value: String(value),
    content: String(value),
  }));
  if (!yearOptions.some((option) => option.value === String(year))) {
    yearOptions.push({ value: String(year), content: String(year) });
  }
  const monthOptions = Array.from({ length: 12 }, (_, index) => ({
    value: String(index),
    content: monthName(index),
  }));

  const submit = (): void => {
    if (!Number.isInteger(year) || year < 1900 || year > 2200) {
      setFieldError('Укажите корректный год');
      return;
    }
    if (!Number.isInteger(month) || month < 0 || month > 11) {
      setFieldError('Укажите корректный месяц');
      return;
    }
    setFieldError(null);
    void onSubmit({ ...rangeForMonth(year, month), considerAbsences });
  };

  return (
    <Dialog open={open} onClose={onClose} qa="payroll-calculate-dialog" size="m">
      <Dialog.Header caption="Рассчитать ФОТ за месяц" />
      <Dialog.Body>
        <div className={styles.formStack}>
          <PayrollNotice tone="info">
            Будут созданы начисления всем работавшим в месяце сотрудникам. Начисления, которые уже существуют за
            этот месяц, будут пропущены без дублирования.
          </PayrollNotice>
          <div className={styles.grid2}>
            <PayrollField label="Месяц расчёта" htmlFor="payroll-calc-month" required>
              <Select
                id="payroll-calc-month"
                width="max"
                value={[String(month)]}
                options={monthOptions}
                onUpdate={(value) => setMonth(Number(value[0] ?? month))}
                qa="payroll-calc-month"
              />
            </PayrollField>
            <PayrollField label="Год" htmlFor="payroll-calc-year" required>
              <Select
                id="payroll-calc-year"
                width="max"
                value={[String(year)]}
                options={yearOptions}
                onUpdate={(value) => setYear(Number(value[0] ?? year))}
                qa="payroll-calc-year"
              />
            </PayrollField>
          </div>
          <span className={styles.hint}>
            Период расчёта: 01.{pad(month + 1)}.{year} — {pad(new Date(year, month + 1, 0).getDate())}.
            {pad(month + 1)}.{year}. Для расчёта нужны действующая политика ФОТ и производственный календарь.
          </span>
          <div className={styles.stack} style={{ gap: 6 }}>
            <Checkbox
              checked={considerAbsences}
              onUpdate={(checked) => setConsiderAbsences(checked)}
              content="Учитывать отсутствия и больничные"
              qa="payroll-calc-consider-absences"
            />
            <span className={styles.hint}>
              Если выключить, оклад не будет уменьшаться на дни отсутствий и больничных; пособие по
              больничному остаётся отдельным начислением.
            </span>
          </div>
          {fieldError ? (
            <p className={styles.fieldError} role="alert">
              {fieldError}
            </p>
          ) : null}
          {error ? (
            <PayrollNotice tone="danger" role="alert">
              <div className={styles.stack} style={{ gap: 8 }}>
                <span>{error.message}</span>
                {error.setupTab ? (
                  <div>
                    <Button
                      view="outlined"
                      size="s"
                      onClick={() => onOpenSetupTab(error.setupTab as PayrollSetupTab)}
                    >
                      {error.setupTab === 'policies' ? 'Открыть политики' : 'Открыть календарь'}
                    </Button>
                  </div>
                ) : null}
              </div>
            </PayrollNotice>
          ) : null}
        </div>
      </Dialog.Body>
      <Dialog.Footer
        onClickButtonCancel={onClose}
        onClickButtonApply={submit}
        textButtonCancel="Отмена"
        textButtonApply="Рассчитать"
        loading={loading}
        propsButtonApply={{ view: 'action', qa: 'payroll-calculate-submit' }}
      />
    </Dialog>
  );
}
