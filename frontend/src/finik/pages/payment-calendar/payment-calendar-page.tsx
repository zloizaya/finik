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
import { Button, Label, Select, Text } from '@gravity-ui/uikit';
import type { SelectOption } from '@gravity-ui/uikit';
import { Pencil, Plus, TrashBin } from '@gravity-ui/icons';
import { Chart } from '@gravity-ui/charts';
import type { ChartData } from '@gravity-ui/charts';
import { RangeDatePicker } from '@gravity-ui/date-components';
import type { RangeValue } from '@gravity-ui/date-components';
import { dateTime, type DateTime } from '@gravity-ui/date-utils';
import { formatDateRu, fromApiDate, toApiDate, today } from '../../shared/lib/date';
import { formatKopecks } from '../../shared/lib/money';
import { notifyError, notifySuccess } from '../../shared/lib/toasts';
import {
  ConfirmDialog,
  ContentCard,
  EmptyState,
  ErrorState,
  FilterBar,
  PageHeader,
  SectionLoader,
} from '../../shared/ui';
import type { ScheduledPayment } from '../../entities/payment';
import {
  useDeleteScheduledPaymentMutation,
  usePaymentCalendarQuery,
  useScheduledPaymentsQuery,
} from '../../features/payment-calendar/api/payment-calendar-api';
import { useWalletsQuery } from '../../features/wallets/api/wallet-api';
import { useModuleEnabled } from '../../features/modules/ui/module-gate';
import { useProjectNameMap } from '../../features/projects/api/projects-api';
import { PaymentFormModal } from '../../features/payment-calendar/ui/payment-form-modal';
import { MarkPaidModal } from '../../features/payment-calendar/ui/mark-paid-modal';
import styles from './payment-calendar-page.module.css';

const OPENING_COLOR = '#2563eb'; // брендовый синий Finik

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

function defaultRange(): { from: string; to: string } {
  const start = dateTime({ input: today(), format: 'YYYY-MM-DD' }).startOf('month');
  return {
    from: start.format('YYYY-MM-DD'),
    to: start.endOf('month').format('YYYY-MM-DD'),
  };
}

/** Платёжный календарь: прогноз остатков + реестр плановых платежей. */
export function PaymentCalendarPage() {
  const walletsQuery = useWalletsQuery();
  const deleteMutation = useDeleteScheduledPaymentMutation();

  const [period, setPeriod] = useState<{ from: string; to: string }>(() => defaultRange());
  const [walletId, setWalletId] = useState<number | null>(null);

  const [creating, setCreating] = useState(false);
  const [editing, setEditing] = useState<ScheduledPayment | null>(null);
  const [markingPaid, setMarkingPaid] = useState<ScheduledPayment | null>(null);
  const [deleting, setDeleting] = useState<ScheduledPayment | null>(null);

  const handleDelete = () => {
    if (!deleting) return;
    const target = deleting;
    deleteMutation.mutate(target.id, {
      onSuccess: () => {
        notifySuccess('Платёж удалён', `платёж от ${formatDateRu(target.dueDate)}`);
        setDeleting(null);
      },
      onError: (error) => {
        notifyError('Не удалось удалить платёж', error.message);
        setDeleting(null);
      },
    });
  };

  const periodValue = useMemo<RangeValue<DateTime> | null>(() => {
    const start = fromApiDate(period.from);
    const end = fromApiDate(period.to);
    return start && end ? { start, end } : null;
  }, [period]);

  const walletOptions: SelectOption[] = useMemo(
    () => [
      { value: 'all', content: 'Все кошельки' },
      ...(walletsQuery.data?.items ?? []).map((wallet) => ({ value: String(wallet.id), content: wallet.name })),
    ],
    [walletsQuery.data],
  );

  return (
    <div className={styles.page}>
      <PageHeader
        title="Платёжный календарь"
        subtitle="Прогноз кассовых разрывов по плановым платежам"
        actions={
          <Button view="action" onClick={() => setCreating(true)} qa="payment-calendar-create">
            <Plus width={16} height={16} aria-hidden />
            Создать платёж
          </Button>
        }
      />

      <FilterBar>
        <RangeDatePicker
          label="Период"
          format="DD.MM.YYYY"
          className={styles.stretch}
          value={periodValue}
          onUpdate={(value) => {
            if (!value) return;
            setPeriod({ from: toApiDate(value.start), to: toApiDate(value.end) });
          }}
          aria-label="Период прогноза"
        />
        <Select
          value={[walletId === null ? 'all' : String(walletId)]}
          options={walletOptions}
          onUpdate={(value) => onWalletChange(value, setWalletId)}
          qa="payment-calendar-wallet"
        />
      </FilterBar>

      <ForecastCard from={period.from} to={period.to} walletId={walletId} />
      <PaymentsCard
        walletId={walletId}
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
            Платёж от {deleting ? formatDateRu(deleting.dueDate) : ''} на сумму{' '}
            {deleting ? formatKopecks(deleting.amount) : ''} будет удалён. История транзакций
            не пострадает.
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

function onWalletChange(value: string[], setWalletId: (id: number | null) => void): void {
  setWalletId(value[0] === 'all' ? null : Number(value[0]));
}

/** Прогноз по дням: график остатка + таблица. */
function ForecastCard({ from, to, walletId }: { from: string; to: string; walletId: number | null }) {
  const calendarQuery = usePaymentCalendarQuery(from, to, walletId);

  const chartData = useMemo<ChartData | null>(() => {
    const rows = calendarQuery.data?.rows;
    if (!rows || rows.length === 0) return null;
    return {
      xAxis: {
        type: 'category',
        categories: rows.map((row) => formatDateRu(row.date)),
      },
      legend: { enabled: true },
      series: {
        data: [
          {
            type: 'line',
            name: 'Остаток',
            color: OPENING_COLOR,
            data: rows.map((row) => ({ x: formatDateRu(row.date), y: row.closingBalance / 100 })),
          },
        ],
      },
    };
  }, [calendarQuery.data]);

  let content: React.ReactNode;
  if (calendarQuery.isLoading) {
    content = <SectionLoader />;
  } else if (calendarQuery.isError) {
    content = (
      <ErrorState
        message={calendarQuery.error.message}
        onRetry={() => void calendarQuery.refetch()}
      />
    );
  } else if (!calendarQuery.data || calendarQuery.data.rows.length === 0) {
    content = (
      <EmptyState
        title="Прогноза за период нет"
        description="Добавьте плановые платежи на выбранный период"
      />
    );
  } else {
    const { rows, totals } = calendarQuery.data;
    content = (
      <>
        <div className={styles.totalsRow}>
          <Text variant="caption-1" color="secondary">
            Остаток на начало
          </Text>
          <Text variant="subheader-3">{formatKopecks(totals.openingBalance)}</Text>
          <Text variant="caption-1" color="secondary">
            Поступления
          </Text>
          <Text variant="subheader-3">{formatKopecks(totals.totalInflow)}</Text>
          <Text variant="caption-1" color="secondary">
            Платежи
          </Text>
          <Text variant="subheader-3">{formatKopecks(totals.totalOutflow)}</Text>
          <Text variant="caption-1" color="secondary">
            Остаток на конец
          </Text>
          <Text
            variant="subheader-3"
            className={totals.closingBalance < 0 ? styles.negative : undefined}
          >
            {formatKopecks(totals.closingBalance)}
          </Text>
        </div>
        {chartData ? (
          <div className={styles.chartContainer} data-qa="payment-calendar-chart">
            <Chart data={chartData} lang="ru" />
          </div>
        ) : null}
        <div className={styles.tableWrap}>
          <table className={styles.forecastTable}>
            <thead>
              <tr>
                <th>Дата</th>
                <th>Остаток на начало</th>
                <th>Поступления</th>
                <th>Платежи</th>
                <th>Остаток на конец</th>
              </tr>
            </thead>
            <tbody>
              {rows.map((row) => (
                <tr key={row.date}>
                  <td>{formatDateRu(row.date)}</td>
                  <td>{formatKopecks(row.openingBalance)}</td>
                  <td>{formatKopecks(row.inflow)}</td>
                  <td>{formatKopecks(row.outflow)}</td>
                  <td className={row.closingBalance < 0 ? styles.negative : undefined}>
                    {formatKopecks(row.closingBalance)}
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      </>
    );
  }

  return (
    <ContentCard className={styles.sectionCard} ariaLabel="Прогноз остатков">
      {content}
    </ContentCard>
  );
}

/** Реестр плановых платежей с действиями. */
function PaymentsCard({
  walletId,
  onEdit,
  onMarkPaid,
  onDelete,
}: {
  walletId: number | null;
  onEdit: (payment: ScheduledPayment) => void;
  onMarkPaid: (payment: ScheduledPayment) => void;
  onDelete: (payment: ScheduledPayment) => void;
}) {
  const projectEnabled = useModuleEnabled('project');
  const paymentsQuery = useScheduledPaymentsQuery({ walletId });
  const projectNames = useProjectNameMap(
    (paymentsQuery.data ?? [])
      .map((payment) => payment.projectId)
      .filter((id): id is number => id !== null),
    projectEnabled,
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
  } else {
    const payments = paymentsQuery.data ?? [];
    content =
      payments.length === 0 ? (
        <EmptyState
          title="Платежей нет"
          description="Добавьте плановый платёж, чтобы он участвовал в прогнозе"
        />
      ) : (
        <div className={styles.tableWrap}>
          <table className={styles.forecastTable}>
            <thead>
              <tr>
                <th>Дата</th>
                <th>Направление</th>
                <th>Сумма</th>
                <th>Остаток</th>
                {projectEnabled ? <th>Проект</th> : null}
                <th>Статус</th>
                <th>Описание</th>
                <th />
              </tr>
            </thead>
            <tbody>
              {payments.map((payment) => (
                <tr key={payment.id}>
                  <td>{formatDateRu(payment.dueDate)}</td>
                  <td>{DIRECTION_LABELS[payment.direction] ?? payment.direction}</td>
                  <td>{formatKopecks(payment.amount)}</td>
                  <td>{formatKopecks(payment.outstanding)}</td>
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
                  <td className={styles.descriptionCell}>{payment.description ?? '—'}</td>
                  <td className={styles.actionsCell}>
                    <PaymentRowActions payment={payment} onEdit={onEdit} onMarkPaid={onMarkPaid} onDelete={onDelete} />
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
        <Text variant="subheader-3">Плановые платежи</Text>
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
  const canMark = payment.status === 'planned' || payment.status === 'partially_paid' || payment.status === 'overdue';
  return (
    <div className={styles.rowActions}>
      <Button view="flat" size="s" onClick={() => onEdit(payment)} qa={`scheduled-payment-edit-${payment.id}`}>
        <Pencil width={16} height={16} />
      </Button>
      {canMark ? (
        <Button view="flat" size="s" onClick={() => onMarkPaid(payment)} qa={`scheduled-payment-mark-paid-${payment.id}`}>
          <Text variant="caption-1">Оплатить</Text>
        </Button>
      ) : null}
      <Button
        view="flat"
        size="s"
        onClick={() => onDelete(payment)}
        qa={`scheduled-payment-delete-${payment.id}`}
      >
        <TrashBin width={16} height={16} />
      </Button>
    </div>
  );
}