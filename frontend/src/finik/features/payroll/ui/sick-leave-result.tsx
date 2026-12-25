'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { ReactNode } from 'react';
import { ChevronDown, CircleInfo } from '@gravity-ui/icons';
import type {
  SickLeave,
  SickLeaveBreakdown,
  SickLeavePreview,
} from '../../../entities/payroll';
import { formatDateRu } from '../../../shared/lib/date';
import { asKopecks, formatKopecks } from '../../../shared/lib/money';
import { formatExperienceMonths } from '../lib/sick-leave-form';
import { groupHumanizedPayrollWarnings } from '../lib/payroll-warnings';
import { PayrollBadge, PayrollNotice } from './payroll-ui';
import styles from './sick-leave-result.module.css';

export interface SickLeaveResultData {
  currency: string;
  employerAmount: number | null | undefined;
  sfrAmount: number | null | undefined;
  grossAmount: number | null | undefined;
  ndfl: number | null | undefined;
  ndflEmployer: number | null | undefined;
  ndflSfr: number | null | undefined;
  contributions: number | null | undefined;
  netAmount: number | null | undefined;
  netSfrAmount: number | null | undefined;
  totalNetAmount: number | null | undefined;
  breakdown: SickLeaveBreakdown | null | undefined;
  warnings: string[];
}

export function sickLeaveResultFromPreview(preview: SickLeavePreview): SickLeaveResultData {
  return {
    currency: preview.currency,
    employerAmount: preview.employerAmount,
    sfrAmount: preview.sfrAmount,
    grossAmount: preview.grossAmount,
    ndfl: preview.ndfl,
    ndflEmployer: preview.ndflEmployer,
    ndflSfr: preview.ndflSfr,
    contributions: preview.contributions,
    netAmount: preview.netAmount,
    netSfrAmount: preview.netSfrAmount,
    totalNetAmount: preview.totalNetAmount,
    breakdown: preview.breakdown,
    warnings: preview.warnings,
  };
}

export function sickLeaveResultFromSickLeave(sickLeave: SickLeave): SickLeaveResultData {
  return {
    currency: sickLeave.breakdown?.employee?.currency ?? 'RUB',
    employerAmount: sickLeave.employerAmount,
    sfrAmount: sickLeave.sfrAmount,
    grossAmount: sickLeave.grossAmount,
    ndfl: sickLeave.ndfl,
    ndflEmployer: sickLeave.ndflEmployer,
    ndflSfr: sickLeave.ndflSfr,
    contributions: sickLeave.contributions,
    netAmount: sickLeave.netAmount,
    netSfrAmount: sickLeave.netSfrAmount,
    totalNetAmount: sickLeave.totalNetAmount,
    breakdown: sickLeave.breakdown,
    warnings: sickLeave.warnings,
  };
}

function money(value: number | null | undefined, currency: string): string {
  if (typeof value !== 'number' || !Number.isFinite(value)) return '—';
  return formatKopecks(asKopecks(Math.trunc(value)), currency);
}

function percent(bps: number | null | undefined): string {
  if (typeof bps !== 'number' || !Number.isFinite(bps)) return '—';
  const value = bps / 100;
  return `${Number.isInteger(value) ? value : value.toFixed(2)} %`;
}

export function formatMonthLabel(value: string): string {
  const [year, month] = value.split('-').map(Number);
  if (!Number.isFinite(year) || !Number.isFinite(month) || month < 1 || month > 12) return value;
  const raw = new Intl.DateTimeFormat('ru-RU', { month: 'long', year: 'numeric' }).format(
    new Date(year, month - 1, 1),
  );
  return raw.charAt(0).toUpperCase() + raw.slice(1);
}

function humanStatusLabel(status: string): string {
  if (status === 'paid') return 'выплачено';
  if (status === 'cancelled') return 'отменено';
  if (status === 'calculated') return 'начислено';
  return 'в работе';
}

function KpiCard({
  label,
  value,
  hint,
  badge,
  accent = false,
  muted = false,
  wide = false,
  qa,
}: {
  label: string;
  value: ReactNode;
  hint?: ReactNode;
  badge?: ReactNode;
  accent?: boolean;
  muted?: boolean;
  wide?: boolean;
  qa?: string;
}) {
  return (
    <div
      className={`${styles.kpiCard} ${wide ? styles.kpiCardWide : ''}`}
      data-qa={qa}
    >
      <div className={styles.kpiHeader}>
        <span className={styles.kpiLabel}>{label}</span>
        {badge}
      </div>
      <span
        className={`${styles.kpiValue} ${accent ? styles.kpiValueAccent : ''} ${muted ? styles.kpiValueMuted : ''}`}
      >
        {value}
      </span>
      {hint ? <span className={styles.kpiHint}>{hint}</span> : null}
    </div>
  );
}

function BreakdownRow({
  label,
  value,
  meta,
  hint,
}: {
  label: string;
  value: ReactNode;
  meta?: ReactNode;
  hint?: ReactNode;
}) {
  return (
    <div className={styles.breakdownRow}>
      <dt className={styles.breakdownLabel}>{label}</dt>
      <dd className={styles.breakdownValue}>
        <span className={styles.breakdownValueMain}>
          {value}
          {meta ? <span className={styles.breakdownMeta}>{meta}</span> : null}
        </span>
        {hint ? <span className={styles.breakdownHint}>{hint}</span> : null}
      </dd>
    </div>
  );
}

/** Сворачиваемый блок человеческих замечаний (дедупликация и группировка). */
export function SickLeaveWarnings({ warnings }: { warnings: string[] }) {
  const groups = groupHumanizedPayrollWarnings(warnings);
  if (groups.length === 0) return null;
  const total = groups.reduce((sum, group) => sum + group.warnings.length, 0);
  return (
    <details className={styles.warnings} open data-qa="sick-leave-warnings">
      <summary className={styles.warningsSummary}>
        <span className={styles.warningsSummaryMain}>
          <CircleInfo width={16} height={16} aria-hidden />
          <span>Замечания к расчёту</span>
          <span className={styles.warningsCount}>{total}</span>
        </span>
        <ChevronDown width={16} height={16} aria-hidden className={styles.warningsChevron} />
      </summary>
      <div className={styles.warningsBody}>
        {groups.map((group) => (
          <div key={group.group} className={styles.warningGroup} data-qa={`sick-leave-warnings-${group.group}`}>
            <span className={styles.warningGroupTitle}>{group.label}</span>
            <ul className={styles.warningList}>
              {group.warnings.map((warning) => (
                <li key={warning}>{warning}</li>
              ))}
            </ul>
          </div>
        ))}
      </div>
    </details>
  );
}

/** Скелетон загрузки результата расчёта. */
export function SickLeaveResultSkeleton() {
  return (
    <div
      className={styles.skeleton}
      role="status"
      aria-busy="true"
      aria-label="Загрузка расчёта больничного"
      data-qa="sick-leave-result-skeleton"
    >
      <div className={styles.skeletonGrid} aria-hidden>
        {Array.from({ length: 4 }, (_, index) => (
          <span key={index} className={styles.skeletonCard} />
        ))}
      </div>
      <span className={styles.skeletonLine} aria-hidden />
      <span className={styles.skeletonLine} aria-hidden />
      <span className={styles.skeletonLineShort} aria-hidden />
    </div>
  );
}

/** Результат расчёта больничного: KPI, детали, месяцы, замечания и пояснение по СФР. */
export function SickLeaveResultView({
  result,
  stale = false,
}: {
  result: SickLeaveResultData;
  stale?: boolean;
}) {
  const currency = result.currency || 'RUB';
  const b = result.breakdown ?? {};
  const employer = result.employerAmount ?? b.employerAmount;
  const sfr = result.sfrAmount ?? b.sfrAmount;
  const gross = result.grossAmount ?? b.grossAmount;
  const totalNdfl = result.ndfl ?? b.ndfl;
  const employerNdfl = result.ndflEmployer ?? b.ndflEmployer;
  const sfrNdfl = result.ndflSfr ?? b.ndflSfr;
  const contributionAmount = result.contributions ?? b.contributions;
  const employerNet = result.netAmount ?? b.netAmount;
  const sfrNet = result.netSfrAmount ?? b.netSfrAmount;
  const totalNet = result.totalNetAmount ?? b.totalNetAmount;
  const reference = b.reference;
  const year1 = reference?.year1;
  const year2 = reference?.year2;
  const months = b.months ?? [];
  const overlappingPayments = b.approval?.overlappingPayments ?? [];
  const warnings = [...(result.warnings ?? []), ...(b.warnings ?? [])].filter(
    (item): item is string => typeof item === 'string',
  );

  const totalDays = b.days?.totalCalendarDays ?? months.reduce((sum, month) => sum + month.calendarDays, 0);
  const employerDays = b.days?.employerDays ?? months.reduce((sum, month) => sum + month.employerDays, 0);
  const sfrDays = b.days?.sfrDays ?? months.reduce((sum, month) => sum + month.sfrDays, 0);

  const monthTotals = months.reduce(
    (acc, month) => ({
      employerDays: acc.employerDays + month.employerDays,
      sfrDays: acc.sfrDays + month.sfrDays,
      employerAmount: acc.employerAmount + month.employerAmount,
      sfrAmount: acc.sfrAmount + month.sfrAmount,
      totalAmount: acc.totalAmount + month.totalAmount,
    }),
    { employerDays: 0, sfrDays: 0, employerAmount: 0, sfrAmount: 0, totalAmount: 0 },
  );

  const experienceMonths = b.experience?.months;
  const rateBps = b.daily?.rateBps ?? b.experience?.rateBps;
  const mrotApplied = b.mrot?.applied === true;

  return (
    <div className={styles.root} data-qa="sick-leave-result">
      {stale ? (
        <PayrollNotice tone="warning" role="status" qa="sick-leave-preview-stale">
          Форма изменена после расчёта — показанный результат может быть неактуален. Нажмите
          «Рассчитать предварительно», чтобы обновить суммы.
        </PayrollNotice>
      ) : null}

      <PayrollNotice tone="info" qa="sick-leave-sfr-info">
        Доля СФР справочная: фонд выплачивает её напрямую сотруднику, она не входит в расходы и
        выплаты работодателя. В расходы работодателя включается только доля за первые дни.
      </PayrollNotice>

      <div className={styles.kpiGrid} aria-label="Ключевые показатели больничного">
        <KpiCard
          label="Начислено всего"
          value={money(gross, currency)}
          hint="До удержания НДФЛ"
          qa="sick-leave-kpi-gross"
        />
        <KpiCard
          label="К выплате сотруднику"
          value={money(totalNet, currency)}
          hint="После НДФЛ, с учётом обеих частей"
          accent
          qa="sick-leave-kpi-net"
        />
        <KpiCard
          label="НДФЛ"
          value={money(totalNdfl, currency)}
          hint={`Работодатель: ${money(employerNdfl, currency)} · СФР: ${money(sfrNdfl, currency)}`}
          qa="sick-leave-kpi-ndfl"
        />
        <KpiCard
          label="Страховые взносы"
          value={money(contributionAmount, currency)}
          hint="Начисляются только на долю работодателя"
          qa="sick-leave-kpi-contributions"
        />
        <KpiCard
          label="Дни: всего / работодатель / СФР"
          value={`${totalDays} / ${employerDays} / ${sfrDays}`}
          hint="Календарные дни больничного"
          wide
          qa="sick-leave-kpi-days"
        />
        <KpiCard
          label="Работодатель (первые дни)"
          value={money(employer, currency)}
          hint={`К выплате работодателем: ${money(employerNet, currency)}`}
          qa="sick-leave-kpi-employer"
        />
        <KpiCard
          label="СФР (информационно)"
          value={money(sfr, currency)}
          hint={`К выплате фондом: ${money(sfrNet, currency)}`}
          badge={
            <span data-qa="sick-leave-sfr-badge">
              <PayrollBadge tone="neutral">справочно</PayrollBadge>
            </span>
          }
          muted
          qa="sick-leave-kpi-sfr"
        />
      </div>

      <section className={styles.section} aria-labelledby="sick-leave-breakdown-title">
        <h3 id="sick-leave-breakdown-title" className={styles.sectionTitle}>
          Детали расчёта
        </h3>
        <dl className={styles.breakdownList} data-qa="sick-leave-breakdown">
          {year1 ? (
            <BreakdownRow
              label={`Доход за ${year1.year} год`}
              value={money(year1.earningsKopecks, currency)}
              meta={year1.manual ? 'ручные данные' : 'начисления'}
              hint={
                year1.limitKopecks !== null && year1.earningsKopecks > year1.cappedEarningsKopecks
                  ? `Учтено с лимитом: ${money(year1.cappedEarningsKopecks, currency)} (лимит ${money(year1.limitKopecks, currency)})`
                  : undefined
              }
            />
          ) : null}
          {year2 ? (
            <BreakdownRow
              label={`Доход за ${year2.year} год`}
              value={money(year2.earningsKopecks, currency)}
              meta={year2.manual ? 'ручные данные' : 'начисления'}
              hint={
                year2.limitKopecks !== null && year2.earningsKopecks > year2.cappedEarningsKopecks
                  ? `Учтено с лимитом: ${money(year2.cappedEarningsKopecks, currency)} (лимит ${money(year2.limitKopecks, currency)})`
                  : undefined
              }
            />
          ) : null}
          {!year1 && !year2 ? (
            <BreakdownRow label="Расчётный период (2 года)" value="—" />
          ) : null}
          <BreakdownRow
            label="Средний дневной заработок"
            value={money(reference?.averageDailyKopecks, currency)}
          />
          <BreakdownRow
            label="МРОТ-минимум"
            value={
              typeof b.mrot?.dailyKopecks === 'number'
                ? `${money(b.mrot.dailyKopecks, currency)} в день`
                : '—'
            }
            meta={b.mrot ? (mrotApplied ? 'применён' : 'не применён') : undefined}
            hint={
              typeof b.mrot?.monthlyKopecks === 'number' && b.mrot.monthlyKopecks > 0
                ? `В месяц: ${money(b.mrot.monthlyKopecks, currency)}`
                : undefined
            }
          />
          <BreakdownRow
            label="Процент пособия"
            value={percent(rateBps)}
            meta={b.experience?.rateSource === 'cause' ? 'по причине' : 'по стажу'}
          />
          <BreakdownRow
            label="Дневное пособие"
            value={money(b.daily?.benefitKopecks, currency)}
          />
          <BreakdownRow
            label="Страховой стаж"
            value={
              typeof experienceMonths === 'number'
                ? `${experienceMonths} мес. (${formatExperienceMonths(experienceMonths)})`
                : '—'
            }
            meta={
              b.experience
                ? b.experience.source === 'manual'
                  ? 'вручную'
                  : 'из профиля'
                : undefined
            }
          />
        </dl>
      </section>

      {months.length > 0 ? (
        <section className={styles.section} aria-labelledby="sick-leave-months-title" data-qa="sick-leave-months">
          <h3 id="sick-leave-months-title" className={styles.sectionTitle}>
            По месяцам
          </h3>
          <div className={styles.monthsScroll}>
            <table className={styles.monthsTable} data-qa="sick-leave-months-table">
              <caption className={styles.srOnly}>Распределение пособия по месяцам</caption>
              <thead>
                <tr>
                  <th scope="col">Месяц</th>
                  <th scope="col">Дни (раб./СФР)</th>
                  <th scope="col" className={styles.right}>Работодатель</th>
                  <th scope="col" className={styles.right}>СФР (инфо)</th>
                  <th scope="col" className={styles.right}>Итого</th>
                </tr>
              </thead>
              <tbody>
                {months.map((month) => (
                  <tr key={month.month}>
                    <th scope="row">
                      {formatMonthLabel(month.month)}{' '}
                      {month.limitApplied ? (
                        <span className={styles.limitTag}>лимит</span>
                      ) : null}
                    </th>
                    <td>
                      {month.employerDays} / {month.sfrDays}
                    </td>
                    <td className={styles.right}>{money(month.employerAmount, currency)}</td>
                    <td className={styles.right}>{money(month.sfrAmount, currency)}</td>
                    <td className={styles.right}>{money(month.totalAmount, currency)}</td>
                  </tr>
                ))}
              </tbody>
              <tfoot>
                <tr data-qa="sick-leave-months-total">
                  <th scope="row">Итого</th>
                  <td>
                    {monthTotals.employerDays} / {monthTotals.sfrDays}
                  </td>
                  <td className={styles.right}>{money(monthTotals.employerAmount, currency)}</td>
                  <td className={styles.right}>{money(monthTotals.sfrAmount, currency)}</td>
                  <td className={styles.right}>{money(monthTotals.totalAmount, currency)}</td>
                </tr>
              </tfoot>
            </table>
          </div>
          <div
            className={styles.monthsCards}
            role="list"
            aria-label="Пособие по месяцам"
            data-qa="sick-leave-months-cards"
          >
            {months.map((month) => (
              <article
                key={month.month}
                role="listitem"
                className={styles.monthCard}
                data-qa={`sick-leave-month-card-${month.month}`}
              >
                <div className={styles.monthCardHeader}>
                  <span className={styles.monthCardTitle}>{formatMonthLabel(month.month)}</span>
                  {month.limitApplied ? <span className={styles.limitTag}>лимит</span> : null}
                </div>
                <div className={styles.monthCardRow}>
                  <span className={styles.monthCardLabel}>Дни (раб./СФР)</span>
                  <span className={styles.monthCardValue}>
                    {month.employerDays} / {month.sfrDays}
                  </span>
                </div>
                <div className={styles.monthCardRow}>
                  <span className={styles.monthCardLabel}>Работодатель</span>
                  <span className={styles.monthCardValue}>{money(month.employerAmount, currency)}</span>
                </div>
                <div className={styles.monthCardRow}>
                  <span className={styles.monthCardLabel}>СФР (инфо)</span>
                  <span className={styles.monthCardValue}>{money(month.sfrAmount, currency)}</span>
                </div>
                <div className={`${styles.monthCardRow} ${styles.monthCardRowTotal}`}>
                  <span className={styles.monthCardLabel}>Итого</span>
                  <span className={styles.monthCardValue}>{money(month.totalAmount, currency)}</span>
                </div>
              </article>
            ))}
            <article
              role="listitem"
              className={`${styles.monthCard} ${styles.monthCardTotal}`}
              data-qa="sick-leave-month-card-total"
            >
              <div className={styles.monthCardHeader}>
                <span className={styles.monthCardTitle}>Итого</span>
              </div>
              <div className={styles.monthCardRow}>
                <span className={styles.monthCardLabel}>Дни (раб./СФР)</span>
                <span className={styles.monthCardValue}>
                  {monthTotals.employerDays} / {monthTotals.sfrDays}
                </span>
              </div>
              <div className={styles.monthCardRow}>
                <span className={styles.monthCardLabel}>Работодатель</span>
                <span className={styles.monthCardValue}>
                  {money(monthTotals.employerAmount, currency)}
                </span>
              </div>
              <div className={styles.monthCardRow}>
                <span className={styles.monthCardLabel}>СФР (инфо)</span>
                <span className={styles.monthCardValue}>{money(monthTotals.sfrAmount, currency)}</span>
              </div>
              <div className={styles.monthCardRow}>
                <span className={styles.monthCardLabel}>Итого</span>
                <span className={styles.monthCardValue}>{money(monthTotals.totalAmount, currency)}</span>
              </div>
            </article>
          </div>
        </section>
      ) : null}

      {overlappingPayments.length > 0 ? (
        <div className={styles.overlap} data-qa="sick-leave-overlap-info">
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

      <SickLeaveWarnings warnings={warnings} />
    </div>
  );
}
