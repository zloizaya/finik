'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { Text } from '@gravity-ui/uikit';
import { Dialog } from '@/finik/shared/ui/app-dialog';
import type { PayrollBreakdown, PayrollPayment } from '../../../entities/employee';
import { asKopecks, formatKopecks } from '../../../shared/lib/money';
import { formatDateRu } from '../../../shared/lib/date';
import { PayrollBadge, PayrollNotice } from './payroll-ui';
import { humanizePayrollWarning } from '../lib/payroll-warnings';
import { payrollDisplayPayableAmount, usePayrollAmountDisplayMode } from '../lib/amount-display';
import styles from './payroll-details-modal.module.css';

function percent(bps: number | undefined): string {
  if (bps === undefined) return '—';
  const value = bps / 100;
  return `${Number.isInteger(value) ? value : value.toFixed(2).replace('.', ',')} %`;
}

function kopecks(value: number | undefined | null, currency: string): string {
  if (value === null || value === undefined) return '—';
  return formatKopecks(asKopecks(value), currency);
}

function formatDateTime(value: string): string {
  const date = new Date(value);
  if (Number.isNaN(date.getTime())) return value;
  return new Intl.DateTimeFormat('ru-RU', {
    day: '2-digit',
    month: '2-digit',
    year: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
  }).format(date);
}

function tariffLabel(code: string | undefined): string {
  if (!code || code === 'default') return 'Базовый тариф';
  return `Тариф «${code}»`;
}

function ndflModeLabel(mode: string | undefined): string {
  if (mode === 'non_resident_flat') return 'Нерезидент (плоская ставка)';
  if (mode === 'legacy_flat') return 'Упрощённый расчёт 13 %';
  return 'Прогрессивная ставка (нарастающий итог)';
}

function breakdownSection(breakdown: PayrollBreakdown, currency: string) {
  const days = breakdown.days;
  const ndfl = breakdown.ndfl;
  const contributions = breakdown.contributions;
  const warnings = (breakdown.warnings ?? []).filter((warning): warning is string => typeof warning === 'string');
  const salaryIsNetSemantics = breakdown.salarySemantics === 'net';
  const adjustedMonthlyKopecks = salaryIsNetSemantics
    ? (breakdown.salary?.adjustedMonthlyNetKopecks ??
      breakdown.districtCoefficient?.adjustedMonthlyNetKopecks ??
      breakdown.salary?.adjustedMonthlyKopecks ??
      breakdown.districtCoefficient?.adjustedMonthlyKopecks ??
      breakdown.salary?.adjustedMonthlyGrossKopecks ??
      breakdown.districtCoefficient?.adjustedMonthlyGrossKopecks ??
      breakdown.salarySource?.baseMonthlyKopecks)
    : (breakdown.salary?.adjustedMonthlyGrossKopecks ??
      breakdown.districtCoefficient?.adjustedMonthlyGrossKopecks ??
      breakdown.salary?.adjustedMonthlyKopecks ??
      breakdown.districtCoefficient?.adjustedMonthlyKopecks ??
      breakdown.salarySource?.baseMonthlyKopecks);
  return (
    <div className={styles.sections}>
      {breakdown.absenceAccounting === 'ignore' ? (
        <PayrollNotice
          tone="info"
          title="Отсутствия и больничные не уменьшают оклад"
          qa="payroll-details-absence-accounting"
        >
          Оклад рассчитан за полный рабочий месяц без вычета дней отсутствий и больничного.
          Пособие по больничному листу, если оно есть, начислено отдельной строкой.
        </PayrollNotice>
      ) : null}
      {breakdown.legacy ? (
        <PayrollNotice tone="warning" title="Устаревший расчёт">
          Начисление рассчитано по старым правилам без снимка прогрессивного НДФЛ и страховых взносов.
          Пересчитайте его, чтобы увидеть детализацию.
        </PayrollNotice>
      ) : null}

      <section className={styles.section}>
        <h4 className={styles.sectionTitle}>Период и политика</h4>
        <div className={styles.grid}>
          <div>
            <span className={styles.label}>Политика ФОТ</span>
            <span>{breakdown.policy?.name ?? '—'}</span>
          </div>
          <div>
            <span className={styles.label}>Действует с</span>
            <span>{breakdown.policy?.effectiveFrom ? formatDateRu(breakdown.policy.effectiveFrom) : '—'}</span>
          </div>
          <div>
            <span className={styles.label}>Рабочих дней в месяце</span>
            <span>{days?.totalWorkingDaysInMonth ?? '—'}</span>
          </div>
          <div>
            <span className={styles.label}>Отработано / отсутствия</span>
            <span>
              {days?.workedWorkingDays ?? '—'} / {days?.absentWorkingDays ?? '—'}
            </span>
          </div>
          <div>
            <span className={styles.label}>Период работы в месяце</span>
            <span>
              {days?.employmentStart && days?.employmentEnd
                ? `${formatDateRu(days.employmentStart)} — ${formatDateRu(days.employmentEnd)}`
                : '—'}
            </span>
          </div>
          <div>
            <span className={styles.label}>Районный коэффициент (множитель)</span>
            <span>
              {breakdown.districtCoefficient?.bps !== undefined
                ? `× ${(breakdown.districtCoefficient.bps / 10000).toFixed(2).replace('.', ',')} · ${
                    breakdown.districtCoefficient.source === 'profile' ? 'из профиля сотрудника' : 'из политики ФОТ'
                  }`
                : '—'}
            </span>
          </div>
        </div>
      </section>

      <section className={styles.section}>
        <h4 className={styles.sectionTitle}>Оклад и начисления</h4>
        <div className={styles.grid}>
          <div>
            <span className={styles.label}>Источник оклада</span>
            <span>
              {breakdown.salarySource?.type === 'contract'
                ? `Трудовые договоры (${breakdown.salarySource.contracts?.length ?? 0})`
                : 'Оклад из карточки сотрудника'}
            </span>
          </div>
          <div>
            <span className={styles.label}>
              {salaryIsNetSemantics ? 'Базовый оклад (на руки)' : 'Базовый оклад (гросс)'}
            </span>
            <span>{kopecks(breakdown.salarySource?.baseMonthlyKopecks ?? breakdown.salary?.baseMonthlyKopecks, currency)}</span>
          </div>
          <div>
            <span className={styles.label}>
              {salaryIsNetSemantics ? 'Оклад с районным коэффициентом (на руки)' : 'Оклад с районным коэффициентом (гросс)'}
            </span>
            <span>{kopecks(adjustedMonthlyKopecks, currency)}</span>
          </div>
        </div>
        {(breakdown.districtCoefficient?.bps ?? 0) > 20000 ? (
          <PayrollNotice tone="warning" title="Проверьте районный коэффициент" qa="payroll-details-coefficient-warning">
            Указан множитель {((breakdown.districtCoefficient?.bps ?? 0) / 10000).toFixed(2).replace('.', ',')} (более 2,00).
            Коэффициент задаётся множителем: 1,15 — это +15 %, 1,30 — +30 %.
          </PayrollNotice>
        ) : null}
        {breakdown.salarySource?.type === 'contract' ? (
          <PayrollNotice tone="info" title="Оклад берётся из трудовых договоров">
            Изменение оклада в карточке сотрудника синхронизирует оклад активного основного
            договора. Дополнительные договоры учитываются отдельно.
          </PayrollNotice>
        ) : null}
        {breakdown.salarySource?.contracts?.length ? (
          <ul className={styles.list}>
            {breakdown.salarySource.contracts.map((contract) => (
              <li key={`${contract.number}-${contract.type}`}>
                Договор {contract.number} · {contract.type} · {kopecks(contract.salaryKopecks, currency)}
              </li>
            ))}
          </ul>
        ) : null}
        {breakdown.lines?.length ? (
          <table className={styles.table}>
            <thead>
              <tr>
                <th>Начисление</th>
                <th className={styles.right}>Сумма</th>
                <th>Облагается НДФЛ</th>
                <th>Входит в базу взносов</th>
              </tr>
            </thead>
            <tbody>
              {breakdown.lines.map((line, index) => (
                <tr key={`${line.code}-${index}`}>
                  <td>
                    {line.title}
                    {line.comment ? <span className={styles.muted}> · {line.comment}</span> : null}
                  </td>
                  <td className={styles.right}>{kopecks(line.amount, currency)}</td>
                  <td>{line.taxable ? 'Да' : 'Нет'}</td>
                  <td>{line.contributionBase ? 'Да' : 'Нет'}</td>
                </tr>
              ))}
            </tbody>
          </table>
        ) : null}
      </section>
        {breakdown.dealKpi ? (
        <section className={styles.section} data-qa="payroll-details-deal-kpi">
          <h4 className={styles.sectionTitle}>KPI от сделок</h4>
          {breakdown.dealKpi.unavailable ? (
            <PayrollNotice tone="warning" title="KPI от сделок недоступен">
              Модуль сделок/CRM отключён или недоступен — KPI не начислен, оклад рассчитан без KPI.
            </PayrollNotice>
          ) : null}
          {breakdown.dealKpi.noUserLink ? (
            <PayrollNotice tone="warning" title="Сотрудник не привязан к пользователю">
              Чтобы начислять KPI от сделок, привяжите сотрудника к пользователю системы.
            </PayrollNotice>
          ) : null}
          <div className={styles.grid}>
            <div>
              <span className={styles.label}>Процент KPI</span>
              <span>
                {breakdown.dealKpi.rateBps !== undefined
                  ? `${(breakdown.dealKpi.rateBps / 100).toFixed(2).replace('.', ',')} %`
                  : '—'}
              </span>
            </div>
            <div>
              <span className={styles.label}>Won-сделок в периоде</span>
              <span>{breakdown.dealKpi.dealsCount ?? breakdown.dealKpi.deals?.length ?? 0}</span>
            </div>
            <div>
              <span className={styles.label}>Сумма won-сделок (в валюте сотрудника)</span>
              <span>{kopecks(breakdown.dealKpi.dealsTotalKopecks, currency)}</span>
            </div>
            <div>
              <span className={styles.label}>Начислено KPI</span>
              <span>{kopecks(breakdown.dealKpi.amountKopecks, currency)}</span>
            </div>
          </div>
          {breakdown.dealKpi.deals?.length ? (
            <table className={styles.table}>
              <thead>
                <tr>
                  <th>Сделка</th>
                  <th>Закрыта</th>
                  <th className={styles.right}>Сумма сделки</th>
                  <th className={styles.right}>В валюте сотрудника</th>
                </tr>
              </thead>
              <tbody>
                {breakdown.dealKpi.deals.map((deal) => (
                  <tr key={deal.dealId}>
                    <td>{deal.title}</td>
                    <td>{deal.closedAt ? formatDateRu(deal.closedAt.slice(0, 10)) : '—'}</td>
                    <td className={styles.right}>
                      {formatKopecks(asKopecks(deal.amountKopecks), deal.currency)}
                    </td>
                    <td className={styles.right}>
                      {deal.convertedAmountKopecks === null
                        ? 'курс не найден'
                        : kopecks(deal.convertedAmountKopecks, currency)}
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          ) : null}
        </section>
      ) : null}

      {breakdown.sickLeaves?.length ? (
          <section className={styles.section}>
            <h4 className={styles.sectionTitle}>Больничные</h4>
            <ul className={styles.list}>
              {breakdown.sickLeaves.map((item, index) => (
                <li key={`${item.sickLeaveId ?? index}-${index}`}>
                  {item.certificateNumber ?? 'Больничный лист'} ·{' '}
                  {item.startDate ? formatDateRu(item.startDate) : '—'} — {item.endDate ? formatDateRu(item.endDate) : '—'}
                  {' · '}работодатель: {item.employerDays ?? 0} дн. / СФР: {item.sfrDays ?? 0} дн.
                  {' · '}{kopecks(item.employerAmount ?? 0, currency)} / {kopecks(item.sfrAmount ?? 0, currency)}
                </li>
              ))}
            </ul>
            {(breakdown.sfrInformational?.amount ?? 0) > 0 ? (
              <p className={styles.muted}>
                Справочно: часть пособия, оплачиваемая СФР ({kopecks(breakdown.sfrInformational?.amount ?? 0, currency)}),
                не входит в расходы и выплаты работодателя.
              </p>
            ) : null}
          </section>
        ) : null}


      {breakdown.absences?.length ? (
        <section className={styles.section}>
          <h4 className={styles.sectionTitle}>Отсутствия</h4>
          <ul className={styles.list}>
            {breakdown.absences.map((absence, index) => (
              <li key={`${absence.startDate}-${index}`}>
                {absence.typeName ?? 'Отсутствие'} ·{' '}
                {absence.startDate ? formatDateRu(absence.startDate) : '—'} —{' '}
                {absence.endDate ? formatDateRu(absence.endDate) : '—'} · рабочих дней:{' '}
                {absence.workingDays ?? 0}
              </li>
            ))}
          </ul>
        </section>
      ) : null}

      <section className={styles.section}>
        <h4 className={styles.sectionTitle}>НДФЛ</h4>
        <div className={styles.grid}>
          <div>
            <span className={styles.label}>Режим расчёта</span>
            <span>{ndflModeLabel(ndfl?.mode)}</span>
          </div>
          <div>
            <span className={styles.label}>Вычет в месяц</span>
            <span>{kopecks(ndfl?.monthlyDeductionKopecks, currency)}</span>
          </div>
          <div>
            <span className={styles.label}>Налоговая база месяца</span>
            <span>{kopecks(ndfl?.monthlyTaxableIncome, currency)}</span>
          </div>
          <div>
            <span className={styles.label}>База нарастающим итогом</span>
            <span>{kopecks(ndfl?.cumulativeTaxableBase, currency)}</span>
          </div>
          <div>
            <span className={styles.label}>Исчислено с начала года</span>
            <span>{kopecks(ndfl?.taxCumulative, currency)}</span>
          </div>
          <div>
            <span className={styles.label}>Ранее удержано / удержано</span>
            <span>
              {kopecks(ndfl?.priorWithheld, currency)} / {kopecks(ndfl?.withheld, currency)}
            </span>
          </div>
        </div>
        {ndfl?.brackets?.length ? (
          <table className={styles.table}>
            <thead>
              <tr>
                <th>Порог базы</th>
                <th>Ставка</th>
                <th className={styles.right}>База в диапазоне</th>
                <th className={styles.right}>Налог</th>
              </tr>
            </thead>
            <tbody>
              {ndfl.brackets.map((bracket, index) => (
                <tr key={index}>
                  <td>
                    {bracket.upToKopecks === null
                      ? 'Свыше'
                      : `До ${formatKopecks(asKopecks(bracket.upToKopecks), currency)}`}
                  </td>
                  <td>{percent(bracket.rateBps)}</td>
                  <td className={styles.right}>{kopecks(bracket.taxableInBracket, currency)}</td>
                  <td className={styles.right}>{kopecks(bracket.tax, currency)}</td>
                </tr>
              ))}
            </tbody>
          </table>
        ) : null}
      </section>

      <section className={styles.section}>
        <h4 className={styles.sectionTitle}>Страховые взносы</h4>
        <div className={styles.grid}>
          <div>
            <span className={styles.label}>Тариф</span>
            <span>{tariffLabel(contributions?.tariffCode)}</span>
          </div>
          <div>
            <span className={styles.label}>Ставка в пределах / сверх лимита</span>
            <span>
              {percent(contributions?.withinLimitBps)} / {percent(contributions?.aboveLimitBps)}
            </span>
          </div>
          <div>
            <span className={styles.label}>Предельная база</span>
            <span>{kopecks(contributions?.limitKopecks, currency)}</span>
          </div>
          <div>
            <span className={styles.label}>База месяца / с начала года</span>
            <span>
              {kopecks(contributions?.base, currency)} / {kopecks(contributions?.baseYtd, currency)}
            </span>
          </div>
          <div>
            <span className={styles.label}>В пределах / сверх лимита</span>
            <span>
              {kopecks(contributions?.withinLimitBase, currency)} /{' '}
              {kopecks(contributions?.aboveLimitBase, currency)}
            </span>
          </div>
          <div>
            <span className={styles.label}>Начислено / ранее</span>
            <span>
              {kopecks(contributions?.withheld, currency)} /{' '}
              {kopecks(contributions?.priorContributions, currency)}
            </span>
          </div>
        </div>
      </section>

      {warnings.length > 0 ? (
        <section className={styles.section}>
          <h4 className={styles.sectionTitle}>Замечания</h4>
          <ul className={styles.warnings}>
            {warnings.map((warning, index) => (
              <li key={`${warning}-${index}`}>{humanizePayrollWarning(warning)}</li>
            ))}
          </ul>
        </section>
      ) : null}
    </div>
  );
}

function staleReasonLabel(reason?: string | null): string {
  switch (reason) {
    case 'legacy':
      return 'Расчёт создан по устаревшей схеме.';
    case 'net_semantics':
      return 'Расчёт выполнен по старой модели оклада «на руки».';
    case 'salary_changed':
      return 'Оклад изменён после расчёта — начисление устарело.';
    default:
      return 'Требуется пересчёт с актуальным окладом.';
  }
}

export function PayrollDetailsModal({
  open,
  payment,
  onClose,
}: {
  open: boolean;
  payment: PayrollPayment | null;
  onClose: () => void;
}) {
  const displayMode = usePayrollAmountDisplayMode();
  return (
    <Dialog open={open} onClose={onClose} size="l" qa="payroll-details-dialog">
      <Dialog.Header caption="Детали расчёта" />
      <Dialog.Body>
        {!payment ? null : (
          <div className={styles.root}>
            <div className={styles.summary}>
              <div>
                <span className={styles.label}>Сотрудник</span>
                <span className={styles.strong}>{payment.employeeName}</span>
              </div>
              <div>
                <span className={styles.label}>Период</span>
                <span>
                  {formatDateRu(payment.periodStart)} — {formatDateRu(payment.periodEnd)}
                </span>
              </div>
              <div>
                <span className={styles.label}>Начислено (гросс)</span>
                <span>{formatKopecks(payment.grossAmount, payment.currency)}</span>
              </div>
              <div>
                <span className={styles.label}>НДФЛ</span>
                <span>{formatKopecks(payment.ndfl, payment.currency)}</span>
              </div>
              <div>
                <span className={styles.label}>Взносы</span>
                <span>{formatKopecks(payment.contributions, payment.currency)}</span>
              </div>
              <div>
                <span className={styles.label}>К выплате ({displayMode})</span>
                <span className={styles.strong}>
                  {formatKopecks(payrollDisplayPayableAmount(payment, displayMode), payment.currency)}
                </span>
              </div>
              {payment.deductionAmount && payment.deductionAmount > 0 ? (
                <div>
                  <span className={styles.label}>Удержания по исполнительным документам</span>
                  <span>{formatKopecks(payment.deductionAmount, payment.currency)}</span>
                </div>
              ) : null}
              {payment.recalculatedAt ? (
                <div>
                  <span className={styles.label}>Последний пересчёт</span>
                  <span>{formatDateTime(payment.recalculatedAt)}</span>
                </div>
              ) : null}
            </div>
            {payment.salaryStale || payment.salaryStaleReason ? (
                <div className={styles.section} data-qa="payroll-details-stale">
                  <PayrollNotice tone="warning" title="Оклад изменён — требуется пересчёт">
                    <div>{staleReasonLabel(payment.salaryStaleReason)}</div>
                    {payment.currentSalaryBaseMonthlyKopecks != null ? (
                      <div>
                        Текущий оклад (гросс):{' '}
                        {formatKopecks(asKopecks(payment.currentSalaryBaseMonthlyKopecks), payment.currency)}
                      </div>
                    ) : null}
                    {payment.usedSalaryBaseMonthlyKopecks != null ? (
                      <div>
                        Оклад в расчёте (гросс):{' '}
                        {formatKopecks(asKopecks(payment.usedSalaryBaseMonthlyKopecks), payment.currency)}
                      </div>
                    ) : null}
                    <div>
                      Источник оклада:{' '}
                      {payment.breakdown?.salarySource?.type === 'contract'
                        ? 'Трудовые договоры'
                        : 'Оклад из карточки сотрудника'}
                    </div>
                    {payment.breakdown?.days?.workedWorkingDays != null &&
                    payment.breakdown?.days?.totalWorkingDaysInMonth != null ? (
                      <div>
                        Отработано дней: {payment.breakdown.days.workedWorkingDays} из{' '}
                        {payment.breakdown.days.totalWorkingDaysInMonth}
                      </div>
                    ) : null}
                    <div>
                      Дата расчёта: {
                        payment.breakdown?.calculatedAt || payment.recalculatedAt
                          ? formatDateTime(payment.breakdown?.calculatedAt ?? payment.recalculatedAt ?? '')
                          : '—'
                      }
                    </div>
                  </PayrollNotice>
                </div>
              ) : null}
              <div className={styles.section}>
              <div className={styles.sectionHeaderRow}>
                <span className={styles.label}>Статус</span>
                <PayrollBadge
                  tone={payment.status === 'paid' ? 'success' : payment.status === 'cancelled' ? 'neutral' : 'info'}
                >
                  {payment.status === 'paid'
                    ? 'Выплачено'
                    : payment.status === 'cancelled'
                      ? 'Отменено'
                      : 'Начислено'}
                </PayrollBadge>
              </div>
            </div>
            {payment.breakdown ? (
              breakdownSection(payment.breakdown, payment.currency)
            ) : (
              <Text color="secondary">
                Устаревшее начисление: детализация расчёта отсутствует — начисление создано до внедрения
                статутного расчёта. Выполните перерасчёт, чтобы получить полную расшифровку.
              </Text>
            )}
          </div>
        )}
      </Dialog.Body>
      <Dialog.Footer
        onClickButtonCancel={onClose}
        textButtonCancel="Закрыть"
        propsButtonCancel={{ view: 'action' }}
      />
    </Dialog>
  );
}
