'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useState } from 'react';
import type { ReactNode } from 'react';
import { Button, Select, Text, TextInput } from '@gravity-ui/uikit';
import type { SelectOption } from '@gravity-ui/uikit';
import { AppTabs as Tabs } from '@/finik/shared/ui/app-tabs';
import type { AppTabItem as TabsItemProps } from '@/finik/shared/ui/app-tabs';
import { Calendar, Pencil } from '@gravity-ui/icons';
import { ContentCard, ErrorState, PageHeader, SectionLoader } from '../../shared/ui';
import { AppDialog } from '../../shared/ui/app-dialog';
import { notifyError, notifySuccess } from '../../shared/lib/toasts';
import { taxCalendarGenerateNotification } from '../../features/tax/model/tax-calendar-generate-message';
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
import { TaxObligationsTable, TaxRulesTable } from '../../features/tax/ui';
import styles from '../../features/tax/ui/tax-calendar.module.css';

type TaxTab = 'obligations' | 'rules';

const CURRENT_YEAR = new Date().getFullYear();

const YEAR_OPTIONS: SelectOption[] = Array.from({ length: 7 }, (_, index) => {
  const value = CURRENT_YEAR - 2 + index;
  return { value: String(value), content: String(value) };
});

const STATUS_OPTIONS: SelectOption[] = [
  { value: '', content: 'Все' },
  { value: 'overdue', content: TAX_STATUS_LABELS.overdue },
  { value: 'planned', content: TAX_STATUS_LABELS.planned },
  { value: 'paid', content: TAX_STATUS_LABELS.paid },
  { value: 'cancelled', content: TAX_STATUS_LABELS.cancelled },
];

const TAB_ITEMS: TabsItemProps[] = [
  { id: 'obligations', title: 'Обязательства' },
  { id: 'rules', title: 'Правила' },
];

export function TaxPage() {
  const [year, setYear] = useState(CURRENT_YEAR);
  const [status, setStatus] = useState<TaxObligationStatus | ''>('');
  const [tab, setTab] = useState<TaxTab>('obligations');
  const [payTarget, setPayTarget] = useState<TaxObligation | null>(null);
  const [payTransactionId, setPayTransactionId] = useState('');
  const [ruleTarget, setRuleTarget] = useState<TaxCalendarRule | null>(null);
  const [ruleDueDay, setRuleDueDay] = useState('');

  const query = useTaxCalendarQuery(year, status);
  const generate = useGenerateTaxCalendarMutation();
  const pay = usePayTaxMutation();
  const cancel = useCancelTaxMutation();
  const isAdmin = useAuthStore((s) => s.grants.settings === true);
  const rules = useTaxRulesQuery(isAdmin);
  const updateRule = useUpdateTaxRuleMutation();

  const handlePay = (item: TaxObligation) => {
    setPayTransactionId('');
    setPayTarget(item);
  };

  const submitPay = () => {
    if (!payTarget) return;
    const transactionId = Number(payTransactionId.trim());
    if (!Number.isInteger(transactionId) || transactionId <= 0) {
      notifyError('Некорректный ID операции', 'Введите целое положительное число.');
      return;
    }
    const item = payTarget;
    setPayTarget(null);
    pay.mutate({ id: item.id, transactionId }, {
      onSuccess: () => notifySuccess('Налог отмечен оплаченным'),
      onError: (error) => notifyError('Не удалось оплатить налог', error.message),
    });
  };

  const handleCancel = (item: TaxObligation) => {
    cancel.mutate(item.id, {
      onSuccess: () => notifySuccess('Обязательство отменено'),
      onError: (error) => notifyError('Не удалось отменить обязательство', error.message),
    });
  };

  const handleEditRule = (rule: TaxCalendarRule) => {
    setRuleDueDay(String(rule.dueDay));
    setRuleTarget(rule);
  };

  const submitRule = () => {
    if (!ruleTarget) return;
    const dueDay = Number(ruleDueDay.trim());
    if (!Number.isInteger(dueDay) || dueDay < 1 || dueDay > 31) {
      notifyError('Некорректный день уплаты', 'Введите число от 1 до 31.');
      return;
    }
    const rule = ruleTarget;
    setRuleTarget(null);
    updateRule.mutate({ id: rule.id, dueDay }, {
      onSuccess: () => notifySuccess('Правило обновлено'),
      onError: (error) => notifyError('Не удалось обновить правило', error.message),
    });
  };

  let obligationsContent: ReactNode;
  if (query.isLoading) {
    obligationsContent = <SectionLoader />;
  } else if (query.isError) {
    obligationsContent = <ErrorState message={query.error.message} onRetry={() => void query.refetch()} />;
  } else if (!query.data || query.data.obligations.length === 0) {
    obligationsContent = (
      <div className={styles.empty} data-qa="empty-state">
        <span className={styles.emptyIcon}><Calendar width={40} height={40} aria-hidden /></span>
        <Text variant="subheader-2">Обязательств нет</Text>
        <Text color="secondary">Сгенерируйте календарь на год</Text>
      </div>
    );
  } else {
    obligationsContent = (
      <TaxObligationsTable
        obligations={query.data.obligations}
        onPay={handlePay}
        onCancel={handleCancel}
        payPendingId={pay.isPending ? pay.variables?.id : undefined}
        cancelPendingId={cancel.isPending ? cancel.variables : undefined}
      />
    );
  }

  let rulesContent: ReactNode;
  if (rules.isLoading) {
    rulesContent = <SectionLoader />;
  } else if (rules.isError) {
    rulesContent = <ErrorState message={rules.error.message} onRetry={() => void rules.refetch()} />;
  } else if (!rules.data || rules.data.length === 0) {
    rulesContent = (
      <div className={styles.empty} data-qa="empty-state">
        <span className={styles.emptyIcon}><Pencil width={40} height={40} aria-hidden /></span>
        <Text variant="subheader-2">Правил нет</Text>
        <Text color="secondary">Правила появятся после настройки налогового профиля</Text>
      </div>
    );
  } else {
    rulesContent = (
      <TaxRulesTable
        rules={rules.data}
        onEdit={handleEditRule}
        editingRuleId={updateRule.isPending ? updateRule.variables?.id : undefined}
      />
    );
  }

  return (
    <div className={styles.page}>
      <PageHeader
        title="Налоговый календарь"
        subtitle="Плановые налоги и сроки уплаты"
        actions={
          <div className={styles.headerControls}>
            <Select
              label="Год"
              width={120}
              value={[String(year)]}
              options={YEAR_OPTIONS}
              onUpdate={(value) => {
                const nextYear = Number(value[0]);
                if (Number.isInteger(nextYear)) setYear(nextYear);
              }}
              qa="tax-year"
            />
            <Select
              label="Статус"
              width={180}
              value={[status]}
              options={STATUS_OPTIONS}
              onUpdate={(value) => setStatus((value[0] ?? '') as TaxObligationStatus | '')}
              qa="tax-status"
            />
            <Button
              view="action"
              loading={generate.isPending}
              onClick={() => generate.mutate(year, {
                onSuccess: (result) => {
                  const notification = taxCalendarGenerateNotification(result);
                  if (notification.tone === 'error') {
                    notifyError(notification.title, notification.content);
                  } else {
                    notifySuccess(notification.title, notification.content);
                  }
                },
                onError: (error) => notifyError('Не удалось сгенерировать календарь', error.message),
              })}
              qa="tax-generate"
            >
              Сгенерировать на год
            </Button>
          </div>
        }
      />

      {isAdmin ? (
        <Tabs
          size="m"
          activeTab={tab}
          items={TAB_ITEMS}
          onSelectTab={(tabId) => setTab(tabId as TaxTab)}
          qa="tax-tabs"
        />
      ) : null}

      {tab === 'obligations' ? (
        <ContentCard ariaLabel="Налоговые обязательства" className={styles.card}>
          {obligationsContent}
        </ContentCard>
      ) : (
        <ContentCard ariaLabel="Правила календаря" className={styles.card}>
          {rulesContent}
        </ContentCard>
      )}

      <AppDialog
        open={payTarget !== null}
        onClose={() => setPayTarget(null)}
        title="Оплата налога"
        size="s"
        qa="tax-pay-dialog"
        footer={
          <>
            <Button type="button" view="normal" size="l" width="max" onClick={() => setPayTarget(null)}>
              Отмена
            </Button>
            <Button type="button" view="action" size="l" width="max" onClick={submitPay}>
              Оплатить
            </Button>
          </>
        }
      >
        <TextInput
          label="ID расходной операции в RUB для оплаты"
          value={payTransactionId}
          onUpdate={setPayTransactionId}
          qa="tax-pay-transaction-id"
          autoFocus
        />
      </AppDialog>

      <AppDialog
        open={ruleTarget !== null}
        onClose={() => setRuleTarget(null)}
        title="День уплаты"
        size="s"
        qa="tax-rule-dialog"
        footer={
          <>
            <Button type="button" view="normal" size="l" width="max" onClick={() => setRuleTarget(null)}>
              Отмена
            </Button>
            <Button type="button" view="action" size="l" width="max" onClick={submitRule}>
              Сохранить
            </Button>
          </>
        }
      >
        <TextInput
          label="День уплаты (1..31)"
          value={ruleDueDay}
          onUpdate={setRuleDueDay}
          qa="tax-rule-due-day"
          autoFocus
        />
      </AppDialog>
    </div>
  );
}
