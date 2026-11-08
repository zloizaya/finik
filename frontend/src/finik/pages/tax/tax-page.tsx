'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useState } from 'react';
import { Button, Label, Table, Text } from '@gravity-ui/uikit';
import type { TableColumnConfig } from '@gravity-ui/uikit';
import { ContentCard, EmptyState, ErrorState, PageHeader, SectionLoader } from '../../shared/ui';
import { formatDateRu } from '../../shared/lib/date';
import { asKopecks, formatKopecks } from '../../shared/lib/money';
import { notifyError, notifySuccess } from '../../shared/lib/toasts';
import { useAuthStore } from '../../features/auth/model/auth-store';
import { TAX_STATUS_LABELS, type TaxCalendarRule, type TaxObligation, type TaxObligationStatus } from '../../entities/tax-obligation';
import {
  useCancelTaxMutation,
  useGenerateTaxCalendarMutation,
  usePayTaxMutation,
  useTaxCalendarQuery,
  useTaxRulesQuery,
  useUpdateTaxRuleMutation,
} from '../../features/tax/api/tax-api';

const STATUS_OPTIONS: Array<TaxObligationStatus | ''> = ['', 'planned', 'paid', 'overdue', 'cancelled'];

export function TaxPage() {
  const [year, setYear] = useState(new Date().getFullYear());
  const [status, setStatus] = useState<TaxObligationStatus | ''>('');
  const query = useTaxCalendarQuery(year, status);
  const generate = useGenerateTaxCalendarMutation();
  const pay = usePayTaxMutation();
  const cancel = useCancelTaxMutation();
  const isAdmin = useAuthStore((s) => s.grants.settings === true);
  const rules = useTaxRulesQuery(isAdmin);
  const updateRule = useUpdateTaxRuleMutation();

  const ruleColumns: TableColumnConfig<TaxCalendarRule>[] = [
    { id: 'regime', name: 'Режим', template: (rule) => rule.regime },
    { id: 'kind', name: 'Вид', template: (rule) => rule.kind },
    { id: 'periodicity', name: 'Периодичность', template: (rule) => rule.periodicity },
    { id: 'due', name: 'Срок', template: (rule) => `${rule.dueDay}.${rule.dueMonthOffset}` },
    {
      id: 'actions',
      name: '',
      template: (rule) => (
        <Button size="s" view="flat" onClick={() => {
          const raw = window.prompt('День уплаты (1..31)', String(rule.dueDay));
          if (raw === null) return;
          updateRule.mutate({ id: rule.id, dueDay: Number(raw) }, {
            onSuccess: () => notifySuccess('Правило обновлено'),
            onError: (error) => notifyError('Не удалось обновить правило', error.message),
          });
        }}>Изменить</Button>
      ),
    },
  ];

  const columns: TableColumnConfig<TaxObligation>[] = [
    { id: 'kind', name: 'Вид', template: (item) => item.kind },
    { id: 'period', name: 'Период', template: (item) => `${formatDateRu(item.periodStart)} — ${formatDateRu(item.periodEnd)}` },
    { id: 'dueDate', name: 'Срок', template: (item) => formatDateRu(item.dueDate) },
    {
      id: 'amount',
      name: 'Сумма',
      align: 'end',
      template: (item) => item.amount === null ? <Text color="secondary">—</Text> : formatKopecks(asKopecks(item.amount)),
    },
    {
      id: 'status',
      name: 'Статус',
      template: (item) => (
        <Label size="xs" theme={item.status === 'paid' ? 'success' : item.status === 'overdue' ? 'danger' : item.status === 'cancelled' ? 'normal' : 'info'}>
          {TAX_STATUS_LABELS[item.status]}
        </Label>
      ),
    },
    {
      id: 'actions',
      name: '',
      template: (item) => (
        <div style={{ display: 'flex', gap: 8 }}>
          {item.status !== 'paid' && item.status !== 'cancelled' && (
            <>
              <Button
                size="s"
                view="outlined"
                onClick={() => {
                  const raw = window.prompt('ID расходной операции в RUB для оплаты');
                  if (raw === null) return;
                  pay.mutate({ id: item.id, transactionId: Number(raw) }, {
                    onSuccess: () => notifySuccess('Налог отмечен оплаченным'),
                    onError: (error) => notifyError('Не удалось оплатить налог', error.message),
                  });
                }}
              >
                Оплатить
              </Button>
              <Button
                size="s"
                view="flat"
                onClick={() => cancel.mutate(item.id, { onSuccess: () => notifySuccess('Обязательство отменено') })}
              >
                Отменить
              </Button>
            </>
          )}
        </div>
      ),
    },
  ];

  let content: React.ReactNode;
  if (query.isLoading) content = <SectionLoader />;
  else if (query.isError) content = <ErrorState message={query.error.message} onRetry={() => void query.refetch()} />;
  else if (!query.data || query.data.obligations.length === 0) {
    content = <EmptyState title="Обязательств нет" description="Сгенерируйте календарь на год" />;
  } else {
    content = <Table columns={columns} data={query.data.obligations} getRowId={(item) => String(item.id)} width="max" qa="tax-obligations-table" />;
  }

  return (
    <div>
      <PageHeader
        title="Налоговый календарь"
        subtitle="Плановые налоги и сроки уплаты"
        actions={
          <div style={{ display: 'flex', gap: 8, alignItems: 'end' }}>
            <label>
              Год <input type="number" value={year} onChange={(event) => setYear(Number(event.target.value))} />
            </label>
            <label>
              Статус{' '}
              <select value={status} onChange={(event) => setStatus(event.target.value as TaxObligationStatus | '')}>
                {STATUS_OPTIONS.map((item) => <option key={item} value={item}>{item === '' ? 'Все' : TAX_STATUS_LABELS[item]}</option>)}
              </select>
            </label>
            <Button
              view="action"
              loading={generate.isPending}
              onClick={() => generate.mutate(year, {
                onSuccess: (result) => notifySuccess('Календарь сгенерирован', `Создано: ${result.created}`),
                onError: (error) => notifyError('Не удалось сгенерировать календарь', error.message),
              })}
              qa="tax-generate"
            >
              Сгенерировать за год
            </Button>
          </div>
        }
      />
      <ContentCard ariaLabel="Налоговые обязательства">{content}</ContentCard>
      {isAdmin && rules.data && rules.data.length > 0 && (
        <ContentCard ariaLabel="Правила календаря">
          <Table columns={ruleColumns} data={rules.data} getRowId={(rule) => String(rule.id)} width="max" qa="tax-rules-table" />
        </ContentCard>
      )}
    </div>
  );
}
