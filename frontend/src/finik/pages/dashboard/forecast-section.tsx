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

import type { ReactNode } from 'react';
import { Label, Table, Text } from '@gravity-ui/uikit';
import type { TableColumnConfig } from '@gravity-ui/uikit';
import { ContentCard, ErrorState, SectionLoader } from '../../shared/ui';
import { formatKopecks } from '../../shared/lib/money';
import { formatDateRu, today } from '../../shared/lib/date';
import { useCashFlowForecastQuery } from '../../features/reports/api/report-api';
import { useSectionGrant } from './use-section-grant';
import type { CashFlowForecast, ForecastCulprit, ForecastRiskLevel } from '../../entities/report';
import styles from './dashboard-page.module.css';

/** Горизонт прогноза на дашборде (POST-эндпоинт не используется, horizon=days). */
const FORECAST_HORIZON_DAYS = 30;

const RISK_META: Record<ForecastRiskLevel, { label: string; theme: 'success' | 'warning' | 'danger' }> = {
  ok: { label: 'ОК', theme: 'success' },
  warning: { label: 'Риск', theme: 'warning' },
  critical: { label: 'Разрыв', theme: 'danger' },
};

/** Человеческие подписи источников событий прогноза. */
const SOURCE_LABELS: Record<string, string> = {
  fact: 'факт операций',
  scheduled_payment: 'плановый платёж',
  payment_request: 'заявка на оплату',
  invoice: 'счёт на оплату',
  recurring: 'регулярный платёж',
};

function overallRisk(forecast: CashFlowForecast): ForecastRiskLevel {
  if (forecast.firstNegativeDate !== null) return 'critical';
  if (forecast.days.some((day) => day.riskLevel === 'warning')) return 'warning';
  return 'ok';
}

function ForecastCulpritsTable({ culprits }: { culprits: ForecastCulprit[] }) {
  if (culprits.length === 0) return null;

  const columns: TableColumnConfig<ForecastCulprit>[] = [
    { id: 'date', name: 'Дата', template: (row) => formatDateRu(row.date) },
    { id: 'source', name: 'Событие', template: (row) => SOURCE_LABELS[row.source] ?? row.source },
    { id: 'entity', name: 'Объект', template: (row) => `${row.entityType} #${row.entityId}` },
    {
      id: 'amount',
      name: 'Сумма',
      align: 'end',
      template: (row) => <span className={row.amount >= 0 ? styles.amountIncome : styles.amountExpense}>{formatKopecks(row.amount)}</span>,
    },
  ];

  return (
    <div className={styles.tableWrapper}>
      <Table
        columns={columns}
        data={culprits.slice(0, 5)}
        getRowId={(row) => `${row.date}-${row.entityType}-${row.entityId}`}
        width="max"
        qa="dashboard-forecast-culprits"
      />
    </div>
  );
}

/**
 * Виджет «Прогноз кассовых разрывов» (N5.2): горизонт 30 дней, общий уровень
 * риска, дата первого разрыва и события, его вызывающие.
 */
export function ForecastSection() {
  const enabled = useSectionGrant('forecast');
  const from = today();
  const query = useCashFlowForecastQuery(from, FORECAST_HORIZON_DAYS, enabled);

  if (!enabled) return null;

  let content: ReactNode;
  if (query.isLoading) {
    content = <SectionLoader />;
  } else if (query.isError) {
    content = (
      <ErrorState message={query.error.message} onRetry={() => void query.refetch()} />
    );
  } else if (!query.data) {
    content = <SectionLoader />;
  } else {
    const forecast = query.data;
    const risk = overallRisk(forecast);
    const riskMeta = RISK_META[risk];
    content = (
      <>
        <div className={styles.statGrid}>
          <div className={styles.arapCard} data-qa="dashboard-forecast-risk">
            <Text variant="caption-1" color="secondary">
              Риск на {FORECAST_HORIZON_DAYS} дней
            </Text>
            <Label size="m" theme={riskMeta.theme}>
              {riskMeta.label}
            </Label>
          </div>
          <div className={styles.arapCard} data-qa="dashboard-forecast-first-negative">
            <Text variant="caption-1" color="secondary">
              Первый разрыв
            </Text>
            <Text
              variant="subheader-3"
              className={forecast.firstNegativeDate !== null ? styles.statValueDanger : styles.statValueSuccess}
            >
              {forecast.firstNegativeDate !== null ? formatDateRu(forecast.firstNegativeDate) : 'не ожидается'}
            </Text>
          </div>
          <div className={styles.arapCard} data-qa="dashboard-forecast-min-balance">
            <Text variant="caption-1" color="secondary">
              Минимальный остаток · {forecast.baseCurrency}
            </Text>
            <Text
              variant="subheader-3"
              className={forecast.minBalance < 0 ? styles.statValueDanger : styles.statValue}
            >
              {formatKopecks(forecast.minBalance)}
            </Text>
          </div>
        </div>
        <ForecastCulpritsTable culprits={forecast.culprits} />
        {forecast.culprits.length === 0 && forecast.firstNegativeDate === null ? (
          <Text variant="body-2" color="secondary">
            На горизонте {FORECAST_HORIZON_DAYS} дней разрывов не ожидается.
          </Text>
        ) : null}
      </>
    );
  }

  return (
    <ContentCard className={styles.sectionCard}>
      <div className={styles.sectionBody} data-qa="dashboard-forecast">
        <div className={styles.sectionHeader}>
          <Text variant="subheader-3">Прогноз кассовых разрывов</Text>
          <Text variant="caption-1" color="secondary">
            с {formatDateRu(from)} · {FORECAST_HORIZON_DAYS} дней
          </Text>
        </div>
        {content}
      </div>
    </ContentCard>
  );
}
