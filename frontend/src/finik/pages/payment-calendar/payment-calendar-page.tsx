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

import { useMemo, useState } from 'react';
import {
  Button,
  Card,
  Icon,
  Label,
  SegmentedRadioGroup,
  Select,
  Text,
  Tooltip,
} from '@gravity-ui/uikit';
import type { SelectOption } from '@gravity-ui/uikit';
import {
  ArrowDownToLine,
  ArrowRotateRight,
  Calendar,
  CircleInfo,
  Pencil,
  Plus,
  TrashBin,
  TriangleExclamation,
} from '@gravity-ui/icons';
import { Chart } from '@gravity-ui/charts';
import type { ChartData } from '@gravity-ui/charts';
import { RangeDatePicker } from '@gravity-ui/date-components';
import type { RangeValue } from '@gravity-ui/date-components';
import type { DateTime } from '@gravity-ui/date-utils';
import { useQueryClient } from '@tanstack/react-query';
import { fromApiDate, isRangeValid, toApiDate } from '../../shared/lib/date';
import { formatKopecks } from '../../shared/lib/money';
import { nextSortOrder, useHashFilters } from '../../shared/lib/use-hash-filters';
import { notifyError, notifySuccess } from '../../shared/lib/toasts';
import { MEDIA_MOBILE, useMediaQuery } from '../../shared/lib/use-media-query';
import {
  ConfirmDialog,
  ContentCard,
  EmptyState,
  ErrorState,
  PageHeader,
  SectionLoader,
} from '../../shared/ui';
import { TableSkeleton } from '../../shared/ui/data-table';
import type {
  PaymentCalendar,
  PaymentCalendarMeta,
  ScheduledPayment,
} from '../../entities/payment';
import {
  useDeleteScheduledPaymentMutation,
  usePaymentCalendarQuery,
  useScheduledPaymentsQuery,
} from '../../features/payment-calendar/api/payment-calendar-api';
import {
  PAYMENT_CALENDAR_DEFAULTS,
  calendarRangeFilename,
  calendarRangeLabel,
  countActivePaymentCalendarFilters,
  detectPreset,
  downloadPaymentCalendarCsv,
  formatCalendarDateLabel,
  formatPaymentCalendarCsv,
  parsePaymentCalendarFilters,
  paymentSearchText,
  presetRange,
  rowHasMovement,
  sortForecastRows,
  toPaymentCalendarQuery,
  walletLabel,
  type ForecastSortField,
  type PaymentCalendarFilters,
  type PaymentCalendarPreset,
} from '../../features/payment-calendar/model/payment-calendar-model';
import { useWalletsQuery } from '../../features/wallets/api/wallet-api';
import { useModuleEnabled } from '../../features/modules/ui/module-gate';
import { useProjectNameMap } from '../../features/projects/api/projects-api';
import { PaymentFormModal } from '../../features/payment-calendar/ui/payment-form-modal';
import { MarkPaidModal } from '../../features/payment-calendar/ui/mark-paid-modal';
import styles from './payment-calendar-page.module.css';

const OPENING_COLOR = '#2563eb';
const GAP_COLOR = 'var(--g-color-text-danger)';

const STATUS_LABELS: Record<string, string> = {
  planned: 'Запланирован',
  partially_paid: 'Частично оплачен',
  paid: 'Оплачен',
  cancelled: 'Отменён',
  overdue: 'Просрочен',
};

const STATUS_THEMES: Record<string, 'normal' | 'success' | 'warning' | 'danger' | 'info'> = {
  planned: 'info',
  partially_paid: 'warning',
  paid: 'success',
  cancelled: 'normal',
  overdue: 'danger',
};

const DIRECTION_LABELS: Record<string, string> = {
  in: 'Входящий',
  out: 'Исходящий',
};

const SORT_LABELS: Record<ForecastSortField, string> = {
  date: 'Дата',
  openingBalance: 'Остаток на начало',
  inflow: 'Поступления',
  outflow: 'Платежи',
  closingBalance: 'Остаток на конец',
};

function compositionText(meta: PaymentCalendarMeta): string {
  const dateLabel = meta.openingBalanceDate
    ? `Остаток на ${formatCalendarDateLabel(meta.openingBalanceDate)}`
    : 'Остаток на начало периода';
  const wallets = meta.wallets.length
    ? meta.wallets
        .map((wallet) => {
          const base =
            wallet.currency !== meta.baseCurrency
              ? ` (${formatKopecks(wallet.balanceBase, meta.baseCurrency)})`
              : '';
          return `${wallet.name}: ${formatKopecks(wallet.balance, wallet.currency)}${base}`;
        })
        .join('; ')
    : 'Нет активных кошельков';
  return `${dateLabel}. Состав: ${wallets}. Валюта: ${meta.baseCurrency}. Прогноз учитывает только открытые плановые платежи выбранного периода.`;
}

/** Платёжный календарь: прогноз остатков + реестр плановых платежей. */
export function PaymentCalendarPage() {
  const [filters, updateFilters] = useHashFilters(
    PAYMENT_CALENDAR_DEFAULTS,
    parsePaymentCalendarFilters,
  );
  const queryClient = useQueryClient();
  const walletsQuery = useWalletsQuery();
  const deleteMutation = useDeleteScheduledPaymentMutation();
  const isMobile = useMediaQuery(MEDIA_MOBILE);

  const [creating, setCreating] = useState(false);
  const [editing, setEditing] = useState<ScheduledPayment | null>(null);
  const [markingPaid, setMarkingPaid] = useState<ScheduledPayment | null>(null);
  const [deleting, setDeleting] = useState<ScheduledPayment | null>(null);
  const [refreshing, setRefreshing] = useState(false);
  const [filtersOpen, setFiltersOpen] = useState(false);

  const query = useMemo(() => toPaymentCalendarQuery(filters), [filters]);
  const calendarQuery = usePaymentCalendarQuery(
    query.from,
    query.to,
    query.walletId,
    query.currency,
  );
  const paymentsQuery = useScheduledPaymentsQuery({
    walletId: query.walletId,
    from: query.from,
    to: query.to,
  });
  const paymentsInPeriod = paymentsQuery.data ?? [];
  const outsidePeriodQuery = useScheduledPaymentsQuery(
    { walletId: query.walletId },
    {
      enabled: paymentsQuery.isSuccess && paymentsInPeriod.length === 0,
    },
  );

  const wallets = walletsQuery.data?.items ?? [];
  const activeWallets = wallets.filter((wallet) => wallet.isActive);
  const walletOptions: SelectOption[] = useMemo(
    () => [
      { value: 'all', content: 'Все кошельки' },
      ...activeWallets.map((wallet) => ({
        value: String(wallet.id),
        content: `${wallet.name} · ${wallet.currency}`,
      })),
    ],
    [activeWallets],
  );
  const currencyCodes = useMemo(
    () => Array.from(new Set(activeWallets.map((wallet) => wallet.currency))).sort(),
    [activeWallets],
  );
  const currencyOptions: SelectOption[] = useMemo(
    () => [
      { value: 'base', content: 'Базовая валюта' },
      ...currencyCodes.map((code) => ({ value: code, content: code })),
    ],
    [currencyCodes],
  );

  const periodValue = useMemo<RangeValue<DateTime> | null>(() => {
    const start = fromApiDate(filters.from);
    const end = fromApiDate(filters.to);
    return start && end ? { start, end } : null;
  }, [filters.from, filters.to]);

  const activeFilterCount = countActivePaymentCalendarFilters(filters);
  const activePreset = detectPreset(filters.from, filters.to);
  const rangeValid = isRangeValid(filters.from, filters.to);

  const applyPreset = (preset: PaymentCalendarPreset) => {
    if (preset === 'custom') return;
    updateFilters(presetRange(preset));
  };

  const resetFilters = () => {
    updateFilters(PAYMENT_CALENDAR_DEFAULTS);
    notifySuccess('Фильтры сброшены');
  };

  const refreshAll = async () => {
    setRefreshing(true);
    try {
      await Promise.all([
        queryClient.invalidateQueries({ queryKey: ['payment-calendar'] }),
        queryClient.invalidateQueries({ queryKey: ['scheduled-payments'] }),
        queryClient.invalidateQueries({ queryKey: ['wallet-balance'] }),
        queryClient.invalidateQueries({ queryKey: ['transactions'] }),
      ]);
      const [calendarResult] = await Promise.all([
        calendarQuery.refetch(),
        paymentsQuery.refetch(),
      ]);
      if (calendarResult.error) throw calendarResult.error;
      notifySuccess('Календарь пересчитан');
    } catch (error) {
      notifyError(
        'Не удалось пересчитать календарь',
        error instanceof Error ? error.message : undefined,
      );
    } finally {
      setRefreshing(false);
    }
  };

  const exportCsv = () => {
    const calendar = calendarQuery.data;
    if (!calendar || calendar.rows.length === 0) return;
    const content = formatPaymentCalendarCsv({
      rows: calendar.rows,
      totals: calendar.totals,
      baseCurrency: calendar.meta.baseCurrency,
    });
    const filename = calendarRangeFilename(filters.from, filters.to);
    downloadPaymentCalendarCsv(content, filename);
    notifySuccess('Экспорт CSV', filename);
  };

  const handleDelete = () => {
    if (!deleting) return;
    const target = deleting;
    deleteMutation.mutate(target.id, {
      onSuccess: () => {
        notifySuccess('Платёж удалён', `платёж от ${formatCalendarDateLabel(target.dueDate)}`);
        setDeleting(null);
      },
      onError: (error) => {
        notifyError('Не удалось удалить платёж', error.message);
        setDeleting(null);
      },
    });
  };

  const createButton = (props: { view?: 'action' | 'outlined'; qa?: string } = {}) => (
    <Button
      view={props.view ?? 'action'}
      onClick={() => setCreating(true)}
      qa={props.qa ?? 'payment-calendar-create'}
    >
      <Icon data={Plus} size={16} aria-hidden />
      Создать платёж
    </Button>
  );

  const filtersContent = (
    <div className={styles.filtersGrid} id="payment-calendar-filters-grid">
      <div className={styles.filterField}>
        <span className={styles.filterLabel}>Период</span>
        <SegmentedRadioGroup
          value={activePreset}
          onUpdate={(value) => applyPreset(value as PaymentCalendarPreset)}
          aria-label="Пресеты периода"
          qa="payment-calendar-presets"
        >
          <SegmentedRadioGroup.Option value="month">Месяц</SegmentedRadioGroup.Option>
          <SegmentedRadioGroup.Option value="quarter">Квартал</SegmentedRadioGroup.Option>
          <SegmentedRadioGroup.Option value="year">Год</SegmentedRadioGroup.Option>
          <SegmentedRadioGroup.Option value="custom">Произвольный</SegmentedRadioGroup.Option>
        </SegmentedRadioGroup>
        <div data-qa="payment-calendar-period">
          <RangeDatePicker
            label="Период"
            format="DD.MM.YYYY"
            value={periodValue}
            onUpdate={(value) => {
              if (!value) return;
              const from = toApiDate(value.start);
              const to = toApiDate(value.end);
              if (!isRangeValid(from, to)) return;
              updateFilters({ from, to });
            }}
            validationState={rangeValid ? undefined : 'invalid'}
            errorMessage={rangeValid ? undefined : 'Дата начала позже даты окончания'}
            aria-label="Период прогноза"
          />
        </div>
      </div>

      <div className={styles.filterField}>
        <span className={styles.filterLabel}>Кошелёк</span>
        <Select
          value={[filters.walletId === '' ? 'all' : filters.walletId]}
          options={walletOptions}
          filterable
          filterPlaceholder="Поиск кошелька"
          onUpdate={(value) => {
            const next = value[0] ?? 'all';
            updateFilters({ walletId: next === 'all' ? '' : next });
          }}
          aria-label="Кошелёк"
          qa="payment-calendar-wallet"
        />
      </div>

      {currencyCodes.length > 1 || filters.currency !== '' ? (
        <div className={styles.filterField}>
          <span className={styles.filterLabel}>Валюта</span>
          <Select
            value={[filters.currency === '' ? 'base' : filters.currency]}
            options={currencyOptions}
            onUpdate={(value) => {
              const next = value[0] ?? 'base';
              updateFilters({ currency: next === 'base' ? '' : next });
            }}
            aria-label="Валюта"
            qa="payment-calendar-currency"
          />
        </div>
      ) : null}

      <div className={styles.filterActions}>
        <Button
          view="outlined"
          onClick={resetFilters}
          disabled={activeFilterCount === 0}
          qa="payment-calendar-reset-filters"
        >
          Сбросить фильтры
        </Button>
      </div>
    </div>
  );

  return (
    <div className={styles.page} data-qa="payment-calendar-page">
      <PageHeader
        title="Платёжный календарь"
        subtitle="Прогноз кассовых разрывов по плановым платежам"
        actions={
          <div className={styles.headerActions}>
            <Button
              view="outlined"
              loading={refreshing}
              onClick={() => void refreshAll()}
              qa="payment-calendar-refresh"
            >
              <Icon data={ArrowRotateRight} size={16} aria-hidden />
              Пересчитать
            </Button>
            <Tooltip
              content={
                !calendarQuery.data || calendarQuery.data.rows.length === 0
                  ? 'Нет данных для экспорта'
                  : 'Скачать прогноз в CSV'
              }
            >
              <span
                className={styles.tooltipWrap}
                tabIndex={!calendarQuery.data || calendarQuery.data.rows.length === 0 ? 0 : undefined}
              >
                <Button
                  view="outlined"
                  onClick={exportCsv}
                  disabled={!calendarQuery.data || calendarQuery.data.rows.length === 0}
                  qa="payment-calendar-export"
                >
                  <Icon data={ArrowDownToLine} size={16} aria-hidden />
                  Экспорт
                </Button>
              </span>
            </Tooltip>
            {createButton()}
          </div>
        }
      />

      <Card view="raised" className={styles.filtersCard} qa="payment-calendar-filters">
        <div className={styles.filtersHeader}>
          <div className={styles.filtersTitleRow}>
            <Text as="h2" variant="subheader-2">
              Фильтры
            </Text>
            <Label
              theme={activeFilterCount > 0 ? 'info' : 'normal'}
              size="s"
              qa="payment-calendar-active-filters"
            >
              Активно: {activeFilterCount}
            </Label>
            <Text color="secondary" variant="body-2">
              {calendarRangeLabel(filters.from, filters.to)}
            </Text>
          </div>
          {isMobile ? (
            <Button
              view="flat"
              size="s"
              aria-expanded={filtersOpen}
              aria-controls="payment-calendar-filters-grid"
              onClick={() => setFiltersOpen((open) => !open)}
              qa="payment-calendar-filters-toggle"
            >
              {filtersOpen ? 'Скрыть фильтры' : 'Показать фильтры'}
            </Button>
          ) : null}
        </div>
        {!isMobile || filtersOpen ? filtersContent : null}
      </Card>

      <ForecastSection
        calendarQuery={calendarQuery}
        filters={filters}
        onRefresh={() => void refreshAll()}
        refreshing={refreshing}
        onResetFilters={resetFilters}
      />

      <PaymentsSection
        paymentsQuery={paymentsQuery}
        payments={paymentsInPeriod}
        hasOutsidePeriod={Boolean(outsidePeriodQuery.data && outsidePeriodQuery.data.length > 0)}
        wallets={wallets}
        filters={filters}
        onResetPeriod={() =>
          updateFilters({
            from: PAYMENT_CALENDAR_DEFAULTS.from,
            to: PAYMENT_CALENDAR_DEFAULTS.to,
          })
        }
        onCreate={() => setCreating(true)}
        onEdit={setEditing}
        onMarkPaid={setMarkingPaid}
        onDelete={setDeleting}
      />

      <PaymentFormModal
        open={creating || editing !== null}
        mode={editing ? 'edit' : 'create'}
        payment={editing}
        onClose={() => {
          setCreating(false);
          setEditing(null);
        }}
      />

      <MarkPaidModal payment={markingPaid} onClose={() => setMarkingPaid(null)} />

      <ConfirmDialog
        open={deleting !== null}
        title="Удалить плановый платёж?"
        message={
          <>
            Платёж от {deleting ? formatCalendarDateLabel(deleting.dueDate) : ''} на сумму{' '}
            {deleting ? formatKopecks(deleting.amount, deleting.currency) : ''} будет удалён.
            История транзакций не пострадает.
          </>
        }
        confirmLabel="Удалить"
        danger
        loading={deleteMutation.isPending}
        onConfirm={handleDelete}
        onClose={() => setDeleting(null)}
      />
    </div>
  );
}

function ForecastSection({
  calendarQuery,
  filters,
  onRefresh,
  refreshing,
  onResetFilters,
}: {
  calendarQuery: ReturnType<typeof usePaymentCalendarQuery>;
  filters: PaymentCalendarFilters;
  onRefresh: () => void;
  refreshing: boolean;
  onResetFilters: () => void;
}) {
  const isMobile = useMediaQuery(MEDIA_MOBILE);
  const [sort, setSort] = useState<ForecastSortField>('date');
  const [order, setOrder] = useState<'asc' | 'desc'>('asc');
  const [showAllDays, setShowAllDays] = useState(false);
  const [chartVisible, setChartVisible] = useState(true);
  const [viewMode, setViewMode] = useState<'both' | 'chart' | 'table'>('both');

  const calendar = calendarQuery.data;

  const sortHeader = (field: ForecastSortField) => {
    const next = nextSortOrder(sort, order, field, 'asc');
    setSort(next.sort as ForecastSortField);
    setOrder(next.order);
  };

  let content: React.ReactNode;
  if (calendarQuery.isLoading) {
    content = (
      <div className={styles.loadingStack} role="status" aria-busy="true" aria-label="Загрузка платёжного календаря">
        <div className={styles.kpiGrid}>
          {[0, 1, 2, 3].map((item) => (
            <div key={item} className={styles.kpiSkeleton} />
          ))}
        </div>
        <TableSkeleton rows={5} columns={5} label="Загрузка прогноза" />
      </div>
    );
  } else if (calendarQuery.isError) {
    content = (
      <ErrorState
        message={calendarQuery.error.message}
        onRetry={() => void calendarQuery.refetch()}
      />
    );
  } else if (!calendar || calendar.rows.length === 0) {
    content = (
      <div className={styles.emptyWrap}>
        <EmptyState
          icon={<Icon data={Calendar} size={40} aria-hidden />}
          title="Нет данных за период"
          description="Выберите другой период или сбросьте фильтры — прогноз строится по открытым плановым платежам."
          action={
            countActivePaymentCalendarFilters(filters) > 0 ? (
              <Button view="outlined" onClick={onResetFilters} qa="payment-calendar-empty-reset">
                Сбросить фильтры
              </Button>
            ) : (
              <Button view="outlined" onClick={() => setViewMode('table')}>
                Показать таблицу
              </Button>
            )
          }
        />
      </div>
    );
  } else {
    content = (
      <>
        <ForecastSummary
          calendar={calendar}
          onRefresh={onRefresh}
          refreshing={refreshing}
        />

        <div className={styles.forecastToolbar}>
          <SegmentedRadioGroup
            value={viewMode}
            onUpdate={(value) => setViewMode(value as 'both' | 'chart' | 'table')}
            aria-label="Отображение прогноза"
            qa="payment-calendar-view-mode"
          >
            <SegmentedRadioGroup.Option value="both">График и таблица</SegmentedRadioGroup.Option>
            <SegmentedRadioGroup.Option value="chart">График</SegmentedRadioGroup.Option>
            <SegmentedRadioGroup.Option value="table">Таблица</SegmentedRadioGroup.Option>
          </SegmentedRadioGroup>
        </div>

        {viewMode !== 'table' ? (
          <div className={styles.chartCard} data-qa="payment-calendar-chart-card">
            {isMobile ? (
              <div className={styles.chartToggleRow}>
                <Button
                  view="flat"
                  size="s"
                  aria-expanded={chartVisible}
                  onClick={() => setChartVisible((open) => !open)}
                  qa="payment-calendar-chart-toggle"
                >
                  {chartVisible ? 'Свернуть график' : 'Показать график'}
                </Button>
              </div>
            ) : null}
            {!isMobile || chartVisible ? (
              <PaymentCalendarChart calendar={calendar} />
            ) : null}
          </div>
        ) : null}

        {viewMode !== 'chart' ? (
          <ForecastTable
            calendar={calendar}
            sort={sort}
            order={order}
            onSort={sortHeader}
            showAllDays={showAllDays}
            onShowAllDaysChange={setShowAllDays}
          />
        ) : null}
      </>
    );
  }

  return (
    <ContentCard className={styles.sectionCard} ariaLabel="Прогноз остатков">
      <div className={styles.sectionHeader}>
        <div>
          <Text variant="subheader-2" as="h2">
            Прогноз остатков
          </Text>
          <Text color="secondary" variant="body-2">
            {calendarRangeLabel(filters.from, filters.to)}
          </Text>
        </div>
        <Label theme="info" size="s" qa="payment-calendar-forecast-badge">
          Прогноз
        </Label>
      </div>
      {content}
    </ContentCard>
  );
}

function ForecastSummary({
  calendar,
  onRefresh,
  refreshing,
}: {
  calendar: PaymentCalendar;
  onRefresh: () => void;
  refreshing: boolean;
}) {
  const { totals, meta } = calendar;
  const currency = meta.baseCurrency || 'RUB';
  const mismatch = meta.actualBalance !== totals.openingBalance;
  const openingDate = meta.openingBalanceDate
    ? formatCalendarDateLabel(meta.openingBalanceDate)
    : formatCalendarDateLabel(calendar.rows[0]?.date ?? '');
  const composition = compositionText(meta);

  return (
    <>
      <div className={styles.kpiGrid} data-qa="payment-calendar-summary">
        <Card view="outlined" className={styles.kpiCard} qa="payment-calendar-kpi-opening">
          <div className={styles.kpiLabelRow}>
            <Text color="secondary" variant="body-2">
              Остаток на начало
            </Text>
            <Tooltip content={composition}>
              <span className={styles.infoIcon} tabIndex={0} aria-label="Состав и методология остатка">
                <Icon data={CircleInfo} size={14} aria-hidden />
              </span>
            </Tooltip>
          </div>
          <Text variant="subheader-1" className={styles.kpiValue} qa="payment-calendar-opening-value">
            {formatKopecks(totals.openingBalance, currency)}
          </Text>
          <Text color="secondary" variant="caption-2" qa="payment-calendar-opening-date">
            на {openingDate}
          </Text>
        </Card>

        <Card view="outlined" className={styles.kpiCard} qa="payment-calendar-kpi-inflow">
          <Text color="secondary" variant="body-2">Поступления</Text>
          <Text variant="subheader-1" className={styles.kpiValue} qa="payment-calendar-inflow-value">
            {formatKopecks(totals.totalInflow, currency)}
          </Text>
          <Text color="secondary" variant="caption-2">плановые за период</Text>
        </Card>

        <Card view="outlined" className={styles.kpiCard} qa="payment-calendar-kpi-outflow">
          <Text color="secondary" variant="body-2">Платежи</Text>
          <Text variant="subheader-1" className={styles.kpiValue} qa="payment-calendar-outflow-value">
            {formatKopecks(totals.totalOutflow, currency)}
          </Text>
          <Text color="secondary" variant="caption-2">плановые за период</Text>
        </Card>

        <Card view="outlined" className={styles.kpiCard} qa="payment-calendar-kpi-closing">
          <div className={styles.kpiLabelRow}>
            <Text color="secondary" variant="body-2">Остаток на конец</Text>
            <Tooltip content="Остаток на начало + плановые поступления − плановые платежи. Отрицательное значение — кассовый разрыв.">
              <span className={styles.infoIcon} tabIndex={0} aria-label="Методология прогноза">
                <Icon data={CircleInfo} size={14} aria-hidden />
              </span>
            </Tooltip>
          </div>
          <Text
            variant="subheader-1"
            className={`${styles.kpiValue} ${totals.closingBalance < 0 ? styles.negative : ''}`}
            qa="payment-calendar-closing-value"
          >
            {formatKopecks(totals.closingBalance, currency)}
          </Text>
          <Text color="secondary" variant="caption-2">прогноз на конец периода</Text>
        </Card>
      </div>

      {mismatch ? (
        <div className={styles.warningCallout} role="alert" data-qa="payment-calendar-mismatch-warning">
          <TriangleExclamation width={18} height={18} aria-hidden />
          <div className={styles.calloutText}>
            <strong>Остаток на начало отличается от фактического баланса</strong>
            <span>
              Фактический баланс на {formatCalendarDateLabel(meta.actualBalanceDate) || 'сегодня'}:{' '}
              {formatKopecks(meta.actualBalance, currency)}. Остаток в прогнозе:{' '}
              {formatKopecks(totals.openingBalance, currency)} на {openingDate}.
            </span>
          </div>
          <Button
            view="outlined"
            size="s"
            loading={refreshing}
            onClick={onRefresh}
            qa="payment-calendar-recalculate"
          >
            Пересчитать
          </Button>
        </div>
      ) : null}

      {meta.warnings.length > 0 ? (
        <div className={styles.infoCallout} data-qa="payment-calendar-warnings">
          <CircleInfo width={16} height={16} aria-hidden />
          <Text variant="body-2">
            Не все валюты удалось пересчитать в базовую ({meta.warnings.join(', ')}).
          </Text>
        </div>
      ) : null}
    </>
  );
}

function PaymentCalendarChart({ calendar }: { calendar: PaymentCalendar }) {
  const chartData = useMemo<ChartData | null>(() => {
    if (calendar.rows.length === 0) return null;
    const rowsByDate = new Map(calendar.rows.map((row) => [row.date, row]));
    const categories = calendar.rows.map((row) => formatCalendarDateLabel(row.date));
    const data = calendar.rows.map((row) => ({
      x: formatCalendarDateLabel(row.date),
      y: row.closingBalance / 100,
    }));
    const gapData = calendar.rows
      .filter((row) => row.closingBalance < 0)
      .map((row) => ({
        x: formatCalendarDateLabel(row.date),
        y: row.closingBalance / 100,
      }));

    const seriesData: ChartData['series']['data'] = [
      {
        type: 'line',
        name: 'Остаток',
        color: OPENING_COLOR,
        data,
      },
    ];
    if (gapData.length > 0) {
      seriesData.push({
        type: 'scatter',
        name: 'Кассовый разрыв',
        color: GAP_COLOR,
        data: gapData,
      });
    }

    return {
      xAxis: {
        type: 'category',
        categories,
      },
      yAxis: [
        {
          title: { text: 'Остаток, ₽' },
        },
      ],
      legend: { enabled: true },
      series: { data: seriesData },
      tooltip: {
        enabled: true,
        renderer: ({ hovered }) => {
          const point = hovered[0]?.data as { x?: string } | undefined;
          const x = String(point?.x ?? '');
          const row = Array.from(rowsByDate.values()).find(
            (candidate) => formatCalendarDateLabel(candidate.date) === x,
          );
          if (!row) return null;
          return (
            <div className={styles.chartTooltip} data-qa="payment-calendar-chart-tooltip">
              <div className={styles.chartTooltipTitle}>{formatCalendarDateLabel(row.date)}</div>
              <div>Остаток на начало: {formatKopecks(row.openingBalance, calendar.meta.baseCurrency)}</div>
              <div>Поступления: {formatKopecks(row.inflow, calendar.meta.baseCurrency)}</div>
              <div>Платежи: {formatKopecks(row.outflow, calendar.meta.baseCurrency)}</div>
              <div>Остаток на конец: {formatKopecks(row.closingBalance, calendar.meta.baseCurrency)}</div>
            </div>
          );
        },
      },
    };
  }, [calendar]);

  if (!chartData) return null;

  return (
    <div
      className={styles.chartContainer}
      data-qa="payment-calendar-chart"
      role="img"
      aria-label="График остатка по дням. Отрицательные значения отмечены кассовым разрывом."
    >
      <Chart data={chartData} lang="ru" />
    </div>
  );
}

function ForecastTable({
  calendar,
  sort,
  order,
  onSort,
  showAllDays,
  onShowAllDaysChange,
}: {
  calendar: PaymentCalendar;
  sort: ForecastSortField;
  order: 'asc' | 'desc';
  onSort: (field: ForecastSortField) => void;
  showAllDays: boolean;
  onShowAllDaysChange: (value: boolean) => void;
}) {
  const { rows, totals, meta } = calendar;
  const currency = meta.baseCurrency || 'RUB';
  const hasAnyMovement = rows.some(rowHasMovement);
  const effectiveShowAll = showAllDays || !hasAnyMovement;
  const sorted = useMemo(() => sortForecastRows(rows, sort, order), [rows, sort, order]);
  const visibleRows = effectiveShowAll ? sorted : sorted.filter(rowHasMovement);

  const sortCell = (field: ForecastSortField, alignEnd = false) => {
    const active = sort === field;
    return (
      <th
        scope="col"
        className={alignEnd ? styles.numericCell : undefined}
        aria-sort={active ? (order === 'asc' ? 'ascending' : 'descending') : 'none'}
      >
        <button
          type="button"
          className={styles.sortButton}
          onClick={() => onSort(field)}
          aria-label={`${SORT_LABELS[field]}: сортировка`}
        >
          {SORT_LABELS[field]}
          <span aria-hidden="true">{active ? (order === 'asc' ? ' ↑' : ' ↓') : ' ↕'}</span>
        </button>
      </th>
    );
  };

  return (
    <div className={styles.tableSection} data-qa="payment-calendar-table-section">
      <div className={styles.tableHeader}>
        <Text variant="subheader-3" as="h3">
          По дням
        </Text>
        <label className={styles.checkboxLabel}>
          <input
            type="checkbox"
            checked={effectiveShowAll}
            disabled={!hasAnyMovement && effectiveShowAll}
            onChange={(event) => onShowAllDaysChange(event.target.checked)}
            data-qa="payment-calendar-show-all-days"
          />
          Показать все дни
        </label>
      </div>

      {visibleRows.length === 0 ? (
        <div className={styles.tableEmpty} data-qa="payment-calendar-table-empty">
          <EmptyState
            icon={<Icon data={Calendar} size={40} aria-hidden />}
            title="Движений за период нет"
            description="Плановых поступлений и платежей нет. Остаток сохраняется на прежнем уровне."
            action={
              <Button view="outlined" onClick={() => onShowAllDaysChange(true)} qa="payment-calendar-show-all-empty">
                Показать все дни
              </Button>
            }
          />
        </div>
      ) : (
        <div className={styles.tableWrap}>
          <table className={styles.forecastTable}>
            <thead>
              <tr>
                {sortCell('date')}
                {sortCell('openingBalance', true)}
                {sortCell('inflow', true)}
                {sortCell('outflow', true)}
                {sortCell('closingBalance', true)}
              </tr>
            </thead>
            <tbody>
              {visibleRows.map((row) => (
                <tr key={row.date} data-qa={`payment-calendar-day-${row.date}`}>
                  <td>{formatCalendarDateLabel(row.date)}</td>
                  <td className={styles.numericCell}>{formatKopecks(row.openingBalance, currency)}</td>
                  <td className={styles.numericCell}>{formatKopecks(row.inflow, currency)}</td>
                  <td className={styles.numericCell}>{formatKopecks(row.outflow, currency)}</td>
                  <td className={`${styles.numericCell} ${row.closingBalance < 0 ? styles.negative : ''}`}>
                    {formatKopecks(row.closingBalance, currency)}
                  </td>
                </tr>
              ))}
            </tbody>
            <tfoot>
              <tr className={styles.totalRow} data-qa="payment-calendar-total-row">
                <td>Итого за период</td>
                <td className={styles.numericCell}>{formatKopecks(totals.openingBalance, currency)}</td>
                <td className={styles.numericCell}>{formatKopecks(totals.totalInflow, currency)}</td>
                <td className={styles.numericCell}>{formatKopecks(totals.totalOutflow, currency)}</td>
                <td className={`${styles.numericCell} ${totals.closingBalance < 0 ? styles.negative : ''}`}>
                  {formatKopecks(totals.closingBalance, currency)}
                </td>
              </tr>
            </tfoot>
          </table>
        </div>
      )}
    </div>
  );
}

function PaymentsSection({
  paymentsQuery,
  payments,
  hasOutsidePeriod,
  wallets,
  filters,
  onResetPeriod,
  onCreate,
  onEdit,
  onMarkPaid,
  onDelete,
}: {
  paymentsQuery: ReturnType<typeof useScheduledPaymentsQuery>;
  payments: ScheduledPayment[];
  hasOutsidePeriod: boolean;
  wallets: Array<{ id: number; name: string; currency: string; isActive: boolean }>;
  filters: PaymentCalendarFilters;
  onResetPeriod: () => void;
  onCreate: () => void;
  onEdit: (payment: ScheduledPayment) => void;
  onMarkPaid: (payment: ScheduledPayment) => void;
  onDelete: (payment: ScheduledPayment) => void;
}) {
  const projectEnabled = useModuleEnabled('project');
  const projectNames = useProjectNameMap(
    payments.map((payment) => payment.projectId).filter((id): id is number => id !== null),
    projectEnabled,
  );

  const onCreateButton = (qa = 'payment-calendar-payments-create') => (
    <Button view="outlined" onClick={onCreate} qa={qa}>
      <Icon data={Plus} size={16} aria-hidden />
      Создать платёж
    </Button>
  );

  let content: React.ReactNode;
  if (paymentsQuery.isLoading) {
    content = <SectionLoader />;
  } else if (paymentsQuery.isError) {
    content = (
      <ErrorState
        message={paymentsQuery.error.message}
        onRetry={() => void paymentsQuery.refetch()}
      />
    );
  } else if (payments.length === 0) {
    content = (
      <div className={styles.emptyWrap} data-qa="payment-calendar-payments-empty">
        <EmptyState
          icon={<Icon data={Calendar} size={40} aria-hidden />}
          title="Плановых платежей нет"
          description={
            hasOutsidePeriod
              ? `В выбранном периоде (${calendarRangeLabel(filters.from, filters.to)}) платежей нет, но платежи есть в других периодах. Измените период или создайте новый платёж.`
              : 'Добавьте плановый платёж, чтобы он участвовал в прогнозе'
          }
          action={
            <div className={styles.emptyActions}>
              {hasOutsidePeriod ? (
                <Button view="outlined" onClick={onResetPeriod} qa="payment-calendar-payments-reset-period">
                  Вернуться к текущему месяцу
                </Button>
              ) : null}
              {onCreateButton('payment-calendar-payments-empty-create')}
            </div>
          }
        />
      </div>
    );
  } else {
    content = (
      <div className={styles.tableWrap}>
        <table className={styles.forecastTable} data-qa="payment-calendar-payments-table">
          <thead>
            <tr>
              <th>Дата</th>
              <th>Назначение / контрагент</th>
              <th>Направление</th>
              <th className={styles.numericCell}>Сумма</th>
              <th className={styles.numericCell}>Остаток</th>
              {projectEnabled ? <th>Проект</th> : null}
              <th>Статус</th>
              <th>Действия</th>
            </tr>
          </thead>
          <tbody>
            {payments.map((payment) => (
              <tr key={payment.id} data-qa={`scheduled-payment-row-${payment.id}`}>
                <td>{formatCalendarDateLabel(payment.dueDate)}</td>
                <td className={styles.descriptionCell} title={paymentSearchText(payment)}>
                  {payment.description ?? (payment.counterpartyId ? `Контрагент #${payment.counterpartyId}` : '—')}
                </td>
                <td>{DIRECTION_LABELS[payment.direction] ?? payment.direction}</td>
                <td className={styles.numericCell}>{formatKopecks(payment.amount, payment.currency)}</td>
                <td className={styles.numericCell}>{formatKopecks(payment.outstanding, payment.currency)}</td>
                {projectEnabled ? (
                  <td>
                    {payment.projectId !== null
                      ? (projectNames.get(payment.projectId) ?? `#${payment.projectId}`)
                      : '—'}
                  </td>
                ) : null}
                <td>
                  <Label theme={STATUS_THEMES[payment.status] ?? 'normal'} size="xs">
                    {STATUS_LABELS[payment.status] ?? payment.status}
                  </Label>
                </td>
                <td className={styles.actionsCell}>
                  <PaymentRowActions
                    payment={payment}
                    onEdit={onEdit}
                    onMarkPaid={onMarkPaid}
                    onDelete={onDelete}
                  />
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>
    );
  }

  return (
    <ContentCard className={styles.sectionCard} ariaLabel="Плановые платежи">
      <div className={styles.sectionHeader}>
        <div className={styles.cardTitleRow}>
          <Text variant="subheader-2" as="h2">Плановые платежи</Text>
          {payments.length > 0 ? (
            <Label size="xs" theme="clear" qa="payment-calendar-payments-count">
              {payments.length}
            </Label>
          ) : null}
          <Text color="secondary" variant="body-2">
            {calendarRangeLabel(filters.from, filters.to)}
            {filters.walletId !== '' ? ` · ${walletLabel(wallets, filters.walletId)}` : ''}
          </Text>
        </div>
        {payments.length > 0 ? onCreateButton() : null}
      </div>
      {content}
    </ContentCard>
  );
}

function PaymentRowActions({
  payment,
  onEdit,
  onMarkPaid,
  onDelete,
}: {
  payment: ScheduledPayment;
  onEdit: (payment: ScheduledPayment) => void;
  onMarkPaid: (payment: ScheduledPayment) => void;
  onDelete: (payment: ScheduledPayment) => void;
}) {
  const canMark =
    payment.status === 'planned'
    || payment.status === 'partially_paid'
    || payment.status === 'overdue';
  return (
    <div className={styles.rowActions}>
      <Button
        view="flat"
        size="s"
        onClick={() => onEdit(payment)}
        aria-label="Редактировать платёж"
        qa={`scheduled-payment-edit-${payment.id}`}
      >
        <Icon data={Pencil} size={16} aria-hidden />
      </Button>
      {canMark ? (
        <Button
          view="flat"
          size="s"
          onClick={() => onMarkPaid(payment)}
          qa={`scheduled-payment-mark-paid-${payment.id}`}
        >
          Оплатить
        </Button>
      ) : null}
      <Button
        view="flat"
        size="s"
        onClick={() => onDelete(payment)}
        aria-label="Удалить платёж"
        qa={`scheduled-payment-delete-${payment.id}`}
      >
        <Icon data={TrashBin} size={16} aria-hidden />
      </Button>
    </div>
  );
}
