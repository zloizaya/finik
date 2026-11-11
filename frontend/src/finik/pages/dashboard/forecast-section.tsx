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

import { Card, Disclosure, Flex, Label, Table, Text } from '@gravity-ui/uikit';
import type { TableColumnConfig } from '@gravity-ui/uikit';
import { ErrorState, SectionLoader } from '../../shared/ui';
import { CardLink, SectionHeader } from '../../shared/ui/dashboard';
import { formatKopecks } from '../../shared/lib/money';
import { formatDateRu, today } from '../../shared/lib/date';
import { navigate } from '../../app/router';
import { useCashFlowForecastQuery } from '../../features/reports/api/report-api';
import { useSectionGrant } from './use-section-grant';
import type {
  CashFlowForecast,
  ForecastCulprit,
  ForecastRiskLevel,
} from '../../entities/report';
import styles from './dashboard-page.module.css';

const FORECAST_HORIZON_DAYS = 30;

const RISK_META: Record<ForecastRiskLevel, { label: string; theme: 'success' | 'warning' | 'danger' }> = {
  ok: { label: 'ОК', theme: 'success' },
  warning: { label: 'Риск', theme: 'warning' },
  critical: { label: 'Разрыв', theme: 'danger' },
};

const SOURCE_LABELS: Record<string, string> = {
  fact: 'Факт',
  scheduled_payment: 'Плановый платёж',
  payment_request: 'Заявка на оплату',
  invoice: 'Счёт',
  recurring: 'Регулярный платёж',
};

function overallRisk(forecast: CashFlowForecast): ForecastRiskLevel {
  if (forecast.firstNegativeDate !== null) return 'critical';
  if (forecast.days.some((day) => day.riskLevel === 'warning')) return 'warning';
  return 'ok';
}

function ForecastCulpritsTable({ culprits }: { culprits: ForecastCulprit[] }) {
  if (culprits.length === 0) return null;

  const columns: TableColumnConfig<ForecastCulprit>[] = [
    {
      id: 'date',
      name: 'Дата',
      template: (row) => <Text variant="body-1">{formatDateRu(row.date)}</Text>,
    },
    {
      id: 'source',
      name: 'Событие',
      template: (row) => (
        <Text variant="body-1">{SOURCE_LABELS[row.source] ?? row.source}</Text>
      ),
    },
    {
      id: 'entity',
      name: 'Объект',
      template: (row) => (
        <Text variant="body-1" color="secondary">
          {row.entityType} #{row.entityId}
        </Text>
      ),
    },
    {
      id: 'amount',
      name: 'Сумма',
      align: 'end',
      template: (row) => <span className={styles.amountExpense}>{formatKopecks(row.amount)}</span>,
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

export function ForecastSection({ className }: { className?: string }) {
  const enabled = useSectionGrant('forecast');
  const from = today();
  const query = useCashFlowForecastQuery(from, FORECAST_HORIZON_DAYS, enabled);

  if (!enabled) return null;

  const data = query.data;
  const riskMeta = data ? RISK_META[overallRisk(data)] : null;

  return (
    <Card
      view="outlined"
      className={[styles.card, className].filter(Boolean).join(' ')}
      qa="dashboard-cash-forecast"
    >
      <div className={styles.cardFill} data-qa="dashboard-forecast">
        <Flex direction="column" justifyContent="space-between" gap="3" className={styles.cardFill}>
          <SectionHeader
            title="Прогноз кассовых разрывов"
            caption={`с ${formatDateRu(from)} · ${FORECAST_HORIZON_DAYS} дней`}
            action={
              riskMeta ? (
                <Label size="s" theme={riskMeta.theme} qa="dashboard-forecast-risk">
                  {riskMeta.label}
                </Label>
              ) : undefined
            }
          />

          {query.isLoading ? (
            <SectionLoader />
          ) : query.isError ? (
            <ErrorState
              message={query.error?.message}
              onRetry={() => {
                void query.refetch();
              }}
            />
          ) : !data ? (
            <SectionLoader />
          ) : (
            <>
              <div className={styles.forecastBody}>
                <Text variant="caption-1" color="secondary">
                  Минимальный остаток
                </Text>
                <Text
                  variant="header-1"
                  className={[
                    styles.forecastValue,
                    data.minBalance < 0 ? styles.valueDanger : '',
                  ].filter(Boolean).join(' ')}
                  qa="dashboard-forecast-min-balance"
                >
                  {formatKopecks(data.minBalance)}
                </Text>
                <Text variant="caption-1" color="secondary">
                  на горизонте {FORECAST_HORIZON_DAYS} дней · {data.baseCurrency}
                </Text>
                <Text variant="body-1" qa="dashboard-forecast-first-negative">
                  {data.firstNegativeDate
                    ? `Первый разрыв: ${formatDateRu(data.firstNegativeDate)}`
                    : 'Разрывов не ожидается'}
                </Text>
              </div>

              {data.culprits.length > 0 ? (
                <Disclosure size="m">
                  <Disclosure.Summary>
                    {() => (
                      <Text variant="caption-1" color="secondary">
                        События прогноза ({data.culprits.length})
                      </Text>
                    )}
                  </Disclosure.Summary>
                  <Disclosure.Details>
                    <ForecastCulpritsTable culprits={data.culprits} />
                  </Disclosure.Details>
                </Disclosure>
              ) : null}

              <CardLink onClick={() => navigate('reports')}>Открыть прогноз</CardLink>
            </>
          )}
        </Flex>
      </div>
    </Card>
  );
}
