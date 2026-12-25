'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useMemo, useState, type ReactNode } from 'react';
import { Button, Checkbox, Select, TextInput } from '@gravity-ui/uikit';
import {
  ArrowChevronDown,
  ArrowDownToLine,
  CircleInfo,
  Clock,
  Pencil,
} from '@gravity-ui/icons';
import { ApiError } from '../../../shared/api/http-client';
import { formatDateRu } from '../../../shared/lib/date';
import { PERMISSIONS, usePermission } from '../../../shared/lib/permissions';
import { notifyError, notifySuccess } from '../../../shared/lib/toasts';
import { humanizePayrollError } from '../lib/payroll-errors';
import { triggerBlobDownload } from '../../../shared/lib/download';
import {
  downloadPayrollReportExport,
  useAllEmployeesQuery,
  useExport2NdflMutation,
  useExport6NdflMutation,
  useNdfl2ReportQuery,
  useNdfl6ReportQuery,
  usePayrollReportExportsQuery,
  useRecalculatePayrollMutation,
} from '../api/payroll-api';
import type {
  Ndfl2Item,
  PayrollReportExport,
} from '../../../entities/payroll';
import { ConfirmDialog, ErrorState } from '../../../shared/ui';
import { TableSkeleton } from '../../../shared/ui/data-table';
import {
  EmployeeSearchSelect,
  EmptyValue,
  MoneyOrEmpty,
  PayrollBadge,
  PayrollEmptyState,
  PayrollField,
  PayrollNotice,
  PayrollTable,
} from './payroll-ui';
import {
  buildNdflIssuesSummary,
  filterProblemGroups,
  mapNdflIssues,
  missingFieldsToIssues,
  type NdflEmployeeGroup,
  type NdflIssue,
} from '../lib/ndfl-issues';
import styles from './payroll-ui.module.css';

type NdflSubtab = '6' | '2' | 'exports';

const NDFL_SUBTABS: Array<{ id: NdflSubtab; label: string }> = [
  { id: '6', label: '6-НДФЛ' },
  { id: '2', label: '2-НДФЛ' },
  { id: 'exports', label: 'Выгрузки' },
];

const EMPLOYEE_STATUS_LABELS: Record<string, string> = {
  active: 'Работает',
  on_leave: 'В отпуске',
  terminated: 'Уволен',
};

function formatMonthYear(isoDateTime: string): string {
  const date = new Date(isoDateTime);
  if (Number.isNaN(date.getTime())) return formatDateRu(isoDateTime.slice(0, 10));
  return new Intl.DateTimeFormat('ru-RU', {
    day: '2-digit',
    month: '2-digit',
    year: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
  }).format(date);
}

function formatFileSize(size: number): string {
  if (!Number.isFinite(size) || size <= 0) return '0 Б';
  if (size < 1024) return `${size} Б`;
  if (size < 1024 * 1024) {
    return `${(size / 1024).toFixed(1).replace('.', ',')} КБ`;
  }
  return `${(size / (1024 * 1024)).toFixed(1).replace('.', ',')} МБ`;
}

function exportTypeLabel(reportType: string): string {
  if (reportType === '6-ndfl') return '6-НДФЛ';
  if (reportType === '2-ndfl') return '2-НДФЛ';
  return 'Выгрузка НДФЛ';
}

function navigateToPayroll(tab: string, params: Record<string, string> = {}): void {
  if (typeof window === 'undefined') return;
  const current = window.location.hash || '#/payroll';
  const base = current.split('?')[0] || '#/payroll';
  const search = new URLSearchParams(current.split('?')[1] ?? '');
  search.set('tab', tab);
  for (const [key, value] of Object.entries(params)) {
    search.set(key, value);
  }
  window.history.replaceState(null, '', `${base}?${search.toString()}`);
  window.dispatchEvent(new HashChangeEvent('hashchange'));
}

function incompleteExportMessage(error: unknown): string {
  if (error instanceof ApiError && error.details['code'] === 'ndfl_employee_data_incomplete') {
    const rawEmployees = error.details['employees'];
    const employees = Array.isArray(rawEmployees) ? rawEmployees : [];
    const parts: string[] = [];
    for (const rawEmployee of employees) {
      if (rawEmployee === null || typeof rawEmployee !== 'object') continue;
      const record = rawEmployee as Record<string, unknown>;
      const name = typeof record['employeeName'] === 'string' ? record['employeeName'] : 'Сотрудник';
      const rawMissing = record['missingFields'];
      const missing = Array.isArray(rawMissing)
        ? rawMissing.filter((field): field is string => typeof field === 'string')
        : [];
      const titles = missingFieldsToIssues(missing, null).map((issue) => issue.title);
      parts.push(`${name} — ${titles.join(', ') || 'проверьте обязательные данные'}`);
    }
    if (parts.length > 0) {
      return `Выгрузка невозможна: не хватает обязательных данных. ${parts.join('; ')}.`;
    }
    return 'Выгрузка невозможна: не хватает обязательных данных сотрудников. Проверьте карточки сотрудников и повторите попытку.';
  }
  return error instanceof Error ? error.message : 'Не удалось выполнить операцию. Повторите попытку.';
}

function issueActionLabel(issue: NdflIssue): string {
  if (issue.kind === 'legacy') return 'Перерасчитать';
  return 'Исправить';
}

function periodLabel(quarter: number): string {
  return `${quarter} квартал`;
}

/** Отчётность НДФЛ: 6-НДФЛ, 2-НДФЛ, выгрузки, карта проблем и локальный XML. */
export function NdflReportsPanel() {
  const currentYear = new Date().getFullYear();
  const [subtab, setSubtab] = useState<NdflSubtab>('6');
  const [yearText, setYearText] = useState(String(currentYear));
  const [yearError, setYearError] = useState<string | null>(null);
  const [quarter, setQuarter] = useState('4');
  const [employeeFilter, setEmployeeFilter] = useState('all');
  const [onlyProblems, setOnlyProblems] = useState(false);
  const [expandedGroups, setExpandedGroups] = useState<Set<string>>(new Set());
  const [recalcTarget, setRecalcTarget] = useState<NdflIssue | null>(null);
  const [lastResult, setLastResult] = useState<PayrollReportExport | null>(null);

  const parsedYear = Number(yearText.trim());
  const yearValid = /^\d{4}$/.test(yearText.trim()) && parsedYear >= 2000 && parsedYear <= 2200;
  const year = yearValid ? parsedYear : currentYear;
  const quarterNumber = Number(quarter) || 4;
  const selectedEmployeeId = /^\d+$/.test(employeeFilter) ? Number(employeeFilter) : null;

  const employeesQuery = useAllEmployeesQuery();
  const report6 = useNdfl6ReportQuery(year, quarterNumber, subtab === '6' && yearValid);
  const report2 = useNdfl2ReportQuery(year, selectedEmployeeId, yearValid);
  const exportsQuery = usePayrollReportExportsQuery(
    { year: yearValid ? year : undefined },
    1,
    100,
    subtab === 'exports' && yearValid,
  );
  const export6 = useExport6NdflMutation();
  const export2 = useExport2NdflMutation();
  const recalculate = useRecalculatePayrollMutation();
  const canRecalculate = usePermission(PERMISSIONS.payrollRecalculate);

  const issueSummary = useMemo(
    () => buildNdflIssuesSummary(report2.data, report6.data),
    [report2.data, report6.data],
  );
  const visibleGroups = useMemo(
    () => filterProblemGroups(issueSummary, onlyProblems),
    [issueSummary, onlyProblems],
  );

  const employees = employeesQuery.data ?? [];

  const validateYear = (): boolean => {
    if (!yearValid) {
      setYearError('Укажите год от 2000 до 2200, например 2026');
      return false;
    }
    setYearError(null);
    return true;
  };

  const makeExport6 = async (): Promise<void> => {
    if (!validateYear()) return;
    try {
      const created = await export6.mutateAsync({ year, quarter: quarterNumber });
      setLastResult(created);
      notifySuccess('XML 6-НДФЛ сформирован', `${created.fileName} · ${formatFileSize(created.size)}`);
    } catch (error) {
      notifyError('Не удалось сформировать XML 6-НДФЛ', incompleteExportMessage(error));
    }
  };

  const makeExport2 = async (): Promise<void> => {
    if (!validateYear()) return;
    try {
      const created = await export2.mutateAsync({ year, employeeId: selectedEmployeeId });
      setLastResult(created);
      notifySuccess('XML 2-НДФЛ сформирован', `${created.fileName} · ${formatFileSize(created.size)}`);
    } catch (error) {
      notifyError('Не удалось сформировать XML 2-НДФЛ', incompleteExportMessage(error));
    }
  };

  const downloadExport = async (item: PayrollReportExport): Promise<void> => {
    try {
      const { blob, filename } = await downloadPayrollReportExport(item);
      triggerBlobDownload(blob, filename ?? item.fileName);
    } catch (error) {
      notifyError('Не удалось скачать файл', error instanceof Error ? error.message : 'Повторите попытку.');
    }
  };

  const navigateToIssueFix = (issue: NdflIssue): void => {
    if (issue.employeeId !== null) {
      if (issue.action === 'profile') {
        navigateToPayroll('profiles', { profileEmployeeId: String(issue.employeeId) });
        return;
      }
      if (issue.action === 'accrual') {
        navigateToPayroll('payments', { employeeId: String(issue.employeeId) });
        return;
      }
    }
    if (issue.action === 'calendar') {
      navigateToPayroll('calendar');
      return;
    }
    navigateToPayroll('profiles');
  };

  const toggleGroup = (key: string): void => {
    setExpandedGroups((previous) => {
      const next = new Set(previous);
      if (next.has(key)) next.delete(key);
      else next.add(key);
      return next;
    });
  };

  const renderIssueList = (issues: NdflIssue[]): ReactNode => (
    <ul className={styles.issueList}>
      {issues.map((issue) => (
        <li key={`${issue.code}-${issue.employeeId ?? 'none'}-${issue.sourceId ?? ''}`} className={styles.issueItem}>
          <div className={styles.issueText}>
            <span aria-hidden style={{ marginTop: 2 }}>
              {issue.kind === 'legacy' ? (
                <Clock width={16} height={16} />
              ) : (
                <CircleInfo width={16} height={16} />
              )}
            </span>
            <div className={styles.stack} style={{ gap: 2 }}>
              <span className={styles.strong}>{issue.title}</span>
              <span className={styles.hint}>{issue.detail}</span>
            </div>
          </div>
          {issue.kind === 'legacy' ? (
            <Button
              size="s"
              view="outlined"
              disabled={!canRecalculate}
              onClick={() => setRecalcTarget(issue)}
              qa={`ndfl-issue-recalc-${issue.sourceId ?? 'unknown'}`}
            >
              <Button.Icon>
                <Pencil width={14} height={14} aria-hidden />
              </Button.Icon>
              {issueActionLabel(issue)}
            </Button>
          ) : (
            <Button
              size="s"
              view="outlined"
              onClick={() => navigateToIssueFix(issue)}
              qa={`ndfl-issue-fix-${issue.employeeId ?? 'unknown'}`}
            >
              {issueActionLabel(issue)}
            </Button>
          )}
        </li>
      ))}
    </ul>
  );

  const renderIssueSummary = (): ReactNode => (
    <div className={styles.card} data-qa="ndfl-issues-card">
      <div className={styles.cardHeader}>
        <div className={styles.stack} style={{ gap: 2 }}>
          <h3 className={styles.cardTitle}>
            Готово к выгрузке: {issueSummary.readyCount} сотрудников · Требуют внимания: {issueSummary.attentionCount}
          </h3>
          <span className={styles.hint}>
            Замечания сгруппированы по сотрудникам; технические коды скрыты и переведены в понятные действия.
          </span>
        </div>
        <Checkbox
          checked={onlyProblems}
          onUpdate={setOnlyProblems}
          content="Показать только проблемных"
          qa="ndfl-only-problems"
        />
      </div>
      {visibleGroups.length === 0 ? (
        report2.isLoading ? (
          <TableSkeleton rows={2} columns={2} label="Загрузка замечаний НДФЛ" />
        ) : onlyProblems && issueSummary.attentionCount === 0 ? (
          <PayrollNotice tone="success">Проблемных сотрудников нет — все данные готовы к выгрузке.</PayrollNotice>
        ) : null
      ) : (
        <div className={styles.list}>
          {visibleGroups.map((group) => {
            const expanded = expandedGroups.has(group.key) || group.issues.length > 0;
            return (
              <div key={group.key} className={styles.issueCard} data-qa={`ndfl-issue-group-${group.employeeId ?? 'other'}`}>
                <div className={styles.issueHeader}>
                  <div className={styles.stack} style={{ gap: 2 }}>
                    <span className={styles.strong}>{group.employeeName}</span>
                    <span className={styles.hint}>
                      {group.issues.length === 0
                        ? 'Данные полные'
                        : `Требует внимания · замечаний: ${group.issues.length}`}
                    </span>
                  </div>
                  <div className={styles.cardActions}>
                    <PayrollBadge tone={group.issues.length === 0 ? 'success' : 'warning'}>
                      {group.issues.length === 0 ? 'Готов к выгрузке' : 'Требует внимания'}
                    </PayrollBadge>
                    <Button
                      view="flat"
                      size="s"
                      aria-label={`${expanded ? 'Свернуть' : 'Развернуть'} замечания сотрудника ${group.employeeName}`}
                      aria-expanded={expanded}
                      onClick={() => toggleGroup(group.key)}
                    >
                      <ArrowChevronDown
                        width={16}
                        height={16}
                        aria-hidden
                        style={{ transform: expanded ? 'rotate(180deg)' : undefined }}
                      />
                    </Button>
                  </div>
                </div>
                {expanded ? (
                  <div className={styles.issueBody}>
                    {group.issues.length === 0 ? (
                      <span className={styles.hint}>Обязательные данные заполнены, замечаний нет.</span>
                    ) : (
                      renderIssueList(group.issues)
                    )}
                  </div>
                ) : null}
              </div>
            );
          })}
        </div>
      )}
    </div>
  );

  const renderExportResult = (): ReactNode => {
    if (!lastResult) return null;
    return (
      <div className={styles.card} data-qa="ndfl-export-result">
        <div className={styles.cardHeader}>
          <div className={styles.stack} style={{ gap: 2 }}>
            <span className={styles.strong}>Файл сформирован: {lastResult.fileName}</span>
            <span className={styles.hint}>
              Размер: {formatFileSize(lastResult.size)} · Тип: {exportTypeLabel(lastResult.reportType)}
            </span>
          </div>
          <Button
            view="action"
            onClick={() => void downloadExport(lastResult)}
            qa="ndfl-export-result-download"
          >
            <Button.Icon>
              <ArrowDownToLine width={16} height={16} aria-hidden />
            </Button.Icon>
            Скачать
          </Button>
        </div>
      </div>
    );
  };

  const renderSixNdfl = (): ReactNode => {
    if (report6.isLoading) {
      return <TableSkeleton rows={4} columns={6} label="Загрузка предпросмотра 6-НДФЛ" />;
    }
    if (report6.isError) {
      return (
        <ErrorState
          message="Не удалось сформировать предпросмотр 6-НДФЛ. Проверьте соединение и повторите попытку."
          onRetry={() => void report6.refetch()}
        />
      );
    }
    if (!report6.data) return null;
    const data = report6.data;
    const humanWarnings = mapNdflIssues(data.warnings);
    const rateRows = data.section1;
    return (
      <div className={styles.stackLg} data-qa="ndfl-6-content">
        <div className={styles.sectionHeader}>
          <div className={styles.stack} style={{ gap: 2 }}>
            <h3 className={styles.sectionTitle}>
              6-НДФЛ за {data.year} год, {periodLabel(data.quarter)}
            </h3>
            <span className={styles.hint}>
              Период: {formatDateRu(data.periodStart)} — {formatDateRu(data.periodEnd)}
            </span>
          </div>
          <div className={styles.cardActions}>
            <Button
              view="action"
              onClick={() => void makeExport6()}
              loading={export6.isPending}
              qa="ndfl-6-export-button"
            >
              Сформировать XML
            </Button>
          </div>
        </div>
        <div className={styles.kpiGrid}>
          <div className={styles.kpiCard}>
            <span className={styles.kpiLabel}>Доход</span>
            <span className={styles.kpiValue}>
              <MoneyOrEmpty value={data.totals.incomeKopecks} />
            </span>
          </div>
          <div className={styles.kpiCard}>
            <span className={styles.kpiLabel}>Вычеты</span>
            <span className={styles.kpiValue}>
              <MoneyOrEmpty value={data.totals.deductionKopecks} />
            </span>
          </div>
          <div className={styles.kpiCard}>
            <span className={styles.kpiLabel}>База</span>
            <span className={styles.kpiValue}>
              <MoneyOrEmpty value={data.totals.taxableBaseKopecks} />
            </span>
          </div>
          <div className={styles.kpiCard}>
            <span className={styles.kpiLabel}>Налог исчислен</span>
            <span className={styles.kpiValue}>
              <MoneyOrEmpty value={data.totals.taxAssessedKopecks} />
            </span>
          </div>
          <div className={styles.kpiCard}>
            <span className={styles.kpiLabel}>Налог удержан</span>
            <span className={`${styles.kpiValue} ${styles.kpiValueAccent}`}>
              <MoneyOrEmpty value={data.totals.taxWithheldKopecks} />
            </span>
          </div>
        </div>
        {humanWarnings.length > 0 ? (
          <PayrollNotice tone="warning" title="Замечания к предпросмотру">
            {humanWarnings.map((issue) => issue.title).filter((title, index, list) => list.indexOf(title) === index).join(' · ')}
          </PayrollNotice>
        ) : null}
        <PayrollTable
          ariaLabel="Ставки и суммы 6-НДФЛ"
          qa="ndfl-6-rates-table"
          rowKey={(row) => row.rateBps}
          rows={rateRows}
          sort={undefined}
          columns={[
            {
              key: 'rate',
              label: 'Ставка',
              render: (row) => row.rateLabel,
            },
            {
              key: 'income',
              label: 'Доход',
              align: 'end',
              render: (row) => <MoneyOrEmpty value={row.line020} />,
            },
            {
              key: 'deduction',
              label: 'Вычеты',
              align: 'end',
              render: (row) => <MoneyOrEmpty value={row.line030} />,
            },
            {
              key: 'base',
              label: 'База',
              align: 'end',
              render: (row) => <MoneyOrEmpty value={row.taxableBaseKopecks} />,
            },
            {
              key: 'assessed',
              label: 'Налог исчислен',
              align: 'end',
              render: (row) => <MoneyOrEmpty value={row.line040} />,
            },
            {
              key: 'withheld',
              label: 'Налог удержан',
              align: 'end',
              render: (row) => <MoneyOrEmpty value={row.line070} />,
            },
          ]}
          footer={
            <tr>
              <td>Итого</td>
              <td className={styles.right}>
                <MoneyOrEmpty value={data.totals.incomeKopecks} />
              </td>
              <td className={styles.right}>
                <MoneyOrEmpty value={data.totals.deductionKopecks} />
              </td>
              <td className={styles.right}>
                <MoneyOrEmpty value={data.totals.taxableBaseKopecks} />
              </td>
              <td className={styles.right}>
                <MoneyOrEmpty value={data.totals.taxAssessedKopecks} />
              </td>
              <td className={styles.right}>
                <MoneyOrEmpty value={data.totals.taxWithheldKopecks} />
              </td>
            </tr>
          }
          mobileCard={(row) => (
            <div className={styles.card}>
              <div className={styles.cardHeader}>
                <span className={styles.strong}>Ставка {row.rateLabel}</span>
              </div>
              <div className={styles.detailGrid}>
                <div className={styles.metricBox}>
                  <span className={styles.metricLabel}>Доход</span>
                  <span className={styles.metricValue}>
                    <MoneyOrEmpty value={row.line020} />
                  </span>
                </div>
                <div className={styles.metricBox}>
                  <span className={styles.metricLabel}>Вычеты</span>
                  <span className={styles.metricValue}>
                    <MoneyOrEmpty value={row.line030} />
                  </span>
                </div>
                <div className={styles.metricBox}>
                  <span className={styles.metricLabel}>База</span>
                  <span className={styles.metricValue}>
                    <MoneyOrEmpty value={row.taxableBaseKopecks} />
                  </span>
                </div>
                <div className={styles.metricBox}>
                  <span className={styles.metricLabel}>Налог исчислен</span>
                  <span className={styles.metricValue}>
                    <MoneyOrEmpty value={row.line040} />
                  </span>
                </div>
                <div className={styles.metricBox}>
                  <span className={styles.metricLabel}>Налог удержан</span>
                  <span className={styles.metricValue}>
                    <MoneyOrEmpty value={row.line070} />
                  </span>
                </div>
              </div>
            </div>
          )}
        />
        {renderExportResult()}
      </div>
    );
  };

  const renderEmployee2Card = (item: Ndfl2Item, group: NdflEmployeeGroup | undefined): ReactNode => {
    const missing = new Set(item.missingFields);
    const issues = group?.issues ?? [
      ...missingFieldsToIssues(item.missingFields, item.employeeId),
      ...mapNdflIssues(item.warnings, item.employeeId),
    ];
    const statusLabel = EMPLOYEE_STATUS_LABELS[item.status];
    const problemFields: ReactNode[] = [];
    if (missing.has('inn') || !item.inn) {
      problemFields.push(
        <div key="inn" className={styles.problemField} data-qa="ndfl2-problem-inn">
          <span className={styles.problemFieldLabel}>ИНН</span>
          <span className={styles.problemFieldHint}>Не заполнен ИНН — укажите в документе вида «ИНН» карточки сотрудника.</span>
        </div>,
      );
    }
    if (missing.has('birthDate') || !item.birthDate) {
      problemFields.push(
        <div key="birthDate" className={styles.problemField} data-qa="ndfl2-problem-birth-date">
          <span className={styles.problemFieldLabel}>Дата рождения</span>
          <span className={styles.problemFieldHint}>Не указана дата рождения — заполните в карточке сотрудника.</span>
        </div>,
      );
    }
    if (missing.has('address') || !item.address) {
      problemFields.push(
        <div key="address" className={styles.problemField} data-qa="ndfl2-problem-address">
          <span className={styles.problemFieldLabel}>Адрес</span>
          <span className={styles.problemFieldHint}>Не заполнен адрес — укажите адрес регистрации в карточке сотрудника.</span>
        </div>,
      );
    }
    if (missing.has('status') || !statusLabel) {
      problemFields.push(
        <div key="status" className={styles.problemField} data-qa="ndfl2-problem-status">
          <span className={styles.problemFieldLabel}>Статус</span>
          <span className={styles.problemFieldHint}>Не указан статус сотрудника — проверьте карточку сотрудника.</span>
        </div>,
      );
    }

    return (
      <article key={item.employeeId} className={styles.card} data-qa={`ndfl2-item-${item.employeeId}`}>
        <div className={styles.cardHeader}>
          <div className={styles.stack} style={{ gap: 2 }}>
            <h3 className={styles.cardTitle}>{item.employeeName}</h3>
            <span className={styles.hint}>
              {statusLabel ?? 'Статус не указан'} · доходов: {item.entriesCount}
            </span>
          </div>
          <PayrollBadge tone={item.ready && issues.length === 0 ? 'success' : 'warning'}>
            {item.ready && issues.length === 0 ? 'Данные полные' : 'Требует внимания'}
          </PayrollBadge>
        </div>

        <div className={styles.detailGrid}>
          {problemFields.some((node) => (node as { key?: string }).key === 'inn') ? (
            problemFields.find((node) => (node as { key?: string }).key === 'inn')
          ) : (
            <div className={styles.metricBox}>
              <span className={styles.metricLabel}>ИНН</span>
              <span className={styles.metricValue}>{item.inn ?? <EmptyValue />}</span>
            </div>
          )}
          {problemFields.some((node) => (node as { key?: string }).key === 'birthDate') ? (
            problemFields.find((node) => (node as { key?: string }).key === 'birthDate')
          ) : (
            <div className={styles.metricBox}>
              <span className={styles.metricLabel}>Дата рождения</span>
              <span className={styles.metricValue}>
                {item.birthDate ? formatDateRu(item.birthDate) : <EmptyValue />}
              </span>
            </div>
          )}
          {problemFields.some((node) => (node as { key?: string }).key === 'address') ? (
            problemFields.find((node) => (node as { key?: string }).key === 'address')
          ) : (
            <div className={styles.metricBox}>
              <span className={styles.metricLabel}>Адрес</span>
              <span className={styles.metricValue}>{item.address ?? <EmptyValue />}</span>
            </div>
          )}
          {problemFields.some((node) => (node as { key?: string }).key === 'status') ? (
            problemFields.find((node) => (node as { key?: string }).key === 'status')
          ) : (
            <div className={styles.metricBox}>
              <span className={styles.metricLabel}>Статус</span>
              <span className={styles.metricValue}>{statusLabel}</span>
            </div>
          )}
          <div className={styles.metricBox}>
            <span className={styles.metricLabel}>Доход</span>
            <span className={styles.metricValue}>
              <MoneyOrEmpty value={item.totalIncomeKopecks} />
            </span>
          </div>
          <div className={styles.metricBox}>
            <span className={styles.metricLabel}>База</span>
            <span className={styles.metricValue}>
              <MoneyOrEmpty value={item.totalTaxableBaseKopecks} />
            </span>
          </div>
          <div className={styles.metricBox}>
            <span className={styles.metricLabel}>Налог</span>
            <span className={styles.metricValue}>
              <MoneyOrEmpty value={item.totalTaxAssessedKopecks} />
            </span>
          </div>
        </div>

        {missing.has('incomeCodes') ? (
          <PayrollNotice tone="warning">
            Не сформированы коды доходов — проверьте начисления и политику ФОТ.
          </PayrollNotice>
        ) : null}

        {issues.length > 0 ? (
          <div className={styles.stack} data-qa={`ndfl2-issues-${item.employeeId}`}>
            <span className={styles.fieldLabel}>Что нужно исправить</span>
            {renderIssueList(issues)}
          </div>
        ) : null}
      </article>
    );
  };

  const renderTwoNdfl = (): ReactNode => {
    if (report2.isLoading) {
      return <TableSkeleton rows={4} columns={3} label="Загрузка списка 2-НДФЛ" />;
    }
    if (report2.isError) {
      return (
        <ErrorState
          message="Не удалось сформировать список 2-НДФЛ. Проверьте соединение и повторите попытку."
          onRetry={() => void report2.refetch()}
        />
      );
    }
    if (!report2.data) return null;
    const data = report2.data;
    const groupsByKey = new Map(issueSummary.groups.map((group) => [group.employeeId, group]));
    const items = data.items.filter((item) => {
      if (!onlyProblems) return true;
      const group = groupsByKey.get(item.employeeId);
      return !item.ready || (group?.issues.length ?? 0) > 0;
    });

    return (
      <div className={styles.stackLg} data-qa="ndfl-2-content">
        <div className={styles.sectionHeader}>
          <div className={styles.stack} style={{ gap: 2 }}>
            <h3 className={styles.sectionTitle}>2-НДФЛ за {data.year} год</h3>
            <span className={styles.hint}>
              {selectedEmployeeId !== null ? 'Показан выбранный сотрудник' : 'Список сотрудников с доходами за год'}
            </span>
          </div>
          <div className={styles.cardActions}>
            <Button
              view="action"
              onClick={() => void makeExport2()}
              loading={export2.isPending}
              qa="ndfl-2-export-button"
            >
              Сформировать XML
            </Button>
          </div>
        </div>
        {items.length === 0 ? (
          <PayrollEmptyState
            title={onlyProblems ? 'Проблемных сотрудников нет' : 'Нет данных 2-НДФЛ'}
            description={
              onlyProblems
                ? 'Снимите фильтр «Показать только проблемных», чтобы увидеть всех сотрудников.'
                : 'За выбранный год нет доходов сотрудников. Выберите другой год или проверьте начисления.'
            }
            qa="ndfl-2-empty"
          />
        ) : (
          <div className={styles.list}>
            {items.map((item) => renderEmployee2Card(item, groupsByKey.get(item.employeeId)))}
          </div>
        )}
        {renderExportResult()}
      </div>
    );
  };

  const renderExports = (): ReactNode => {
    if (exportsQuery.isLoading) {
      return <TableSkeleton rows={4} columns={5} label="Загрузка выгрузок НДФЛ" />;
    }
    if (exportsQuery.isError) {
      return (
        <ErrorState
          message="Не удалось загрузить реестр выгрузок. Проверьте соединение и повторите попытку."
          onRetry={() => void exportsQuery.refetch()}
        />
      );
    }
    const allItems = exportsQuery.data?.items ?? [];
    const items = allItems.filter((item) => {
      if (item.year !== year) return false;
      if (quarterNumber && item.reportType === '6-ndfl' && item.quarter !== quarterNumber) return false;
      if (selectedEmployeeId !== null && item.employeeId !== selectedEmployeeId) return false;
      return true;
    });
    if (items.length === 0) {
      return (
        <PayrollEmptyState
          title="Сохранённых выгрузок пока нет"
          description="Сформируйте XML на вкладках 6-НДФЛ или 2-НДФЛ — файл появится в этом реестре для повторного скачивания."
          qa="ndfl-exports-empty"
        />
      );
    }
    return (
      <div className={styles.stack}>
        <div className={styles.sectionHeader}>
          <div className={styles.stack} style={{ gap: 2 }}>
            <h3 className={styles.sectionTitle}>Сохранённые выгрузки за {year} год</h3>
            <span className={styles.hint}>
              Показаны файлы с учётом выбранного квартала и сотрудника; повторное скачивание доступно без повторной
              выгрузки.
            </span>
          </div>
        </div>
        <PayrollTable
          ariaLabel="Реестр выгрузок НДФЛ"
          qa="ndfl-exports-table"
          rowKey={(row) => row.id}
          rows={items}
          columns={[
            {
              key: 'type',
              label: 'Тип',
              render: (row) => exportTypeLabel(row.reportType),
            },
            {
              key: 'period',
              label: 'Период',
              render: (row) =>
                row.reportType === '6-ndfl' && row.quarter
                  ? `${row.year}, ${periodLabel(row.quarter)}`
                  : `${row.year} год`,
            },
            {
              key: 'file',
              label: 'Файл',
              render: (row) => (
                <div className={styles.stack} style={{ gap: 2 }}>
                  <span>{row.fileName}</span>
                  <span className={styles.hint}>{formatFileSize(row.size)}</span>
                </div>
              ),
            },
            {
              key: 'created',
              label: 'Создано',
              render: (row) => formatMonthYear(row.createdAt),
            },
            {
              key: 'actions',
              label: 'Действия',
              align: 'end',
              render: (row) => (
                <Button
                  size="s"
                  view="outlined"
                  onClick={() => void downloadExport(row)}
                  qa={`ndfl-export-download-${row.id}`}
                >
                  <Button.Icon>
                    <ArrowDownToLine width={14} height={14} aria-hidden />
                  </Button.Icon>
                  Скачать XML
                </Button>
              ),
            },
          ]}
          mobileCard={(row) => (
            <div className={styles.card} data-qa={`ndfl-export-${row.id}`}>
              <div className={styles.cardHeader}>
                <span className={styles.strong}>{row.fileName}</span>
                <PayrollBadge tone="info">{exportTypeLabel(row.reportType)}</PayrollBadge>
              </div>
              <div className={styles.meta}>
                <span>
                  {row.year}
                  {row.quarter ? `, ${periodLabel(row.quarter)}` : ''}
                </span>
                <span>{formatFileSize(row.size)}</span>
                <span>{formatMonthYear(row.createdAt)}</span>
              </div>
              <Button
                size="s"
                view="outlined"
                onClick={() => void downloadExport(row)}
                qa={`ndfl-export-mobile-download-${row.id}`}
              >
                Скачать XML
              </Button>
            </div>
          )}
        />
      </div>
    );
  };

  return (
    <div className={styles.panel} data-qa="ndfl-reports-panel">
      <PayrollNotice tone="info" qa="ndfl-local-info">
        Только локальный предпросмотр и выгрузка XML/CSV/JSON для ручной сдачи в ФНС/СФР/банки. Автоматическая
        отправка отсутствует.
      </PayrollNotice>

      <div className={styles.subtabs} role="tablist" aria-label="Виды отчётности НДФЛ">
        {NDFL_SUBTABS.map((item) => (
          <button
            key={item.id}
            type="button"
            role="tab"
            id={`ndfl-subtab-${item.id}`}
            aria-selected={subtab === item.id}
            aria-controls={`ndfl-subpanel-${item.id}`}
            className={`${styles.subtab} ${subtab === item.id ? styles.subtabActive : ''}`}
            onClick={() => {
              setSubtab(item.id);
              setLastResult(null);
            }}
            data-qa={`ndfl-tab-${item.id}`}
          >
            {item.label}
          </button>
        ))}
      </div>

      <div className={styles.toolbar}>
        <PayrollField label="Год" htmlFor="ndfl-year" error={yearError}>
          <TextInput
            id="ndfl-year"
            value={yearText}
            onUpdate={(value) => {
              setYearText(value);
              if (yearError) setYearError(null);
            }}
            onBlur={() => validateYear()}
            controlProps={{ inputMode: 'numeric' }}
            validationState={yearError ? 'invalid' : undefined}
            qa="ndfl-year"
          />
        </PayrollField>
        <PayrollField label="Квартал" htmlFor="ndfl-quarter">
          <Select
            id="ndfl-quarter"
            width={160}
            value={[quarter]}
            options={[
              { value: '1', content: '1 квартал' },
              { value: '2', content: '2 квартал' },
              { value: '3', content: '3 квартал' },
              { value: '4', content: '4 квартал' },
            ]}
            onUpdate={(value) => setQuarter(value[0] ?? '4')}
            qa="ndfl-quarter"
          />
        </PayrollField>
        <PayrollField label="Сотрудник" htmlFor="ndfl-employee">
          <EmployeeSearchSelect
            id="ndfl-employee"
            employees={employees}
            value={employeeFilter}
            onChange={setEmployeeFilter}
            includeAll
            label={undefined}
            qa="ndfl-employee-filter"
            width={280}
          />
        </PayrollField>
        <span className={styles.spacer} />
      </div>

      {(subtab === '6' || subtab === '2') && yearValid ? renderIssueSummary() : null}

      <div
        id={`ndfl-subpanel-${subtab}`}
        role="tabpanel"
        aria-labelledby={`ndfl-subtab-${subtab}`}
      >
        {!yearValid ? (
          <PayrollNotice tone="warning" role="alert">
            Укажите корректный год от 2000 до 2200, чтобы построить предпросмотр.
          </PayrollNotice>
        ) : subtab === '6' ? (
          renderSixNdfl()
        ) : subtab === '2' ? (
          renderTwoNdfl()
        ) : (
          renderExports()
        )}
      </div>

      <ConfirmDialog
        open={recalcTarget !== null}
        title="Перерасчитать начисление?"
        message={
          <>
            Устаревшие данные начисления будут пересчитаны по актуальным правилам и попадут в отчёт корректно.
            Если начисление уже выплачено, перерасчёт будет заблокирован — проверьте статус начисления во вкладке
            «Начисления» и при необходимости создайте корректировку.
          </>
        }
        confirmLabel="Перерасчитать"
        loading={recalculate.isPending}
        onClose={() => setRecalcTarget(null)}
        onConfirm={() => {
          const target = recalcTarget;
          const sourceId = target?.sourceId;
          if (!target || sourceId === null || sourceId === undefined) {
            setRecalcTarget(null);
            notifyError('Не удалось перерасчитать', 'Не удалось определить начисление для перерасчёта.');
            return;
          }
          recalculate
            .mutateAsync(sourceId)
            .then(() => {
              notifySuccess('Начисление пересчитано');
              setRecalcTarget(null);
              void report2.refetch();
              void report6.refetch();
            })
            .catch((error: unknown) => {
              setRecalcTarget(null);
              const message =
                error instanceof ApiError && error.status === 409
                  ? 'Начисление уже выплачено или отменено — перерасчёт невозможен. Создайте корректировку или проверьте статус начисления.'
                  : humanizePayrollError(error, 'Не удалось перерасчитать начисление').message;
              notifyError('Не удалось перерасчитать начисление', message);
            });
        }}
      />
    </div>
  );
}
