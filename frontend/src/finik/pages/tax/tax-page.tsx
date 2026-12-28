'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useEffect, useMemo, useState } from 'react';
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
  useGenerateTaxProfileRulesMutation,
  usePayTaxMutation,
  useTaxCalendarQuery,
  useTaxProfilesQuery,
  useTaxRulesQuery,
  useUpdateTaxRuleMutation,
} from '../../features/tax/api/tax-api';
import { TaxObligationsTable, TaxProfilesTab, TaxRulesTable } from '../../features/tax/ui';
import styles from '../../features/tax/ui/tax-calendar.module.css';

type TaxTab = 'obligations' | 'rules' | 'profiles';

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

function readTaxTab(canViewProfiles: boolean, isAdmin: boolean): TaxTab {
  if (typeof window === 'undefined') return 'obligations';
  const rawHash = window.location.hash.replace(/^#\/?/, '');
  const [path, query = ''] = rawHash.split('?');
  const params = new URLSearchParams(query);
  const value = params.get('tab');
  if (path === 'tax/profiles' && canViewProfiles) return 'profiles';
  if (value === 'profiles' && canViewProfiles) return 'profiles';
  if (value === 'rules' && isAdmin) return 'rules';
  return 'obligations';
}

function writeTaxTab(tab: TaxTab): void {
  if (typeof window === 'undefined') return;
  const nextHash =
    tab === 'obligations'
      ? '#/tax'
      : tab === 'rules'
        ? '#/tax?tab=rules'
        : '#/tax?tab=profiles';
  if (window.location.hash !== nextHash) {
    window.history.replaceState(null, '', nextHash);
  }
}

export function TaxPage() {
  const [year, setYear] = useState(CURRENT_YEAR);
  const [status, setStatus] = useState<TaxObligationStatus | ''>('');
  const [payTarget, setPayTarget] = useState<TaxObligation | null>(null);
  const [payTransactionId, setPayTransactionId] = useState('');
  const [ruleTarget, setRuleTarget] = useState<TaxCalendarRule | null>(null);
  const [ruleDueDay, setRuleDueDay] = useState('');
  const [generateIssue, setGenerateIssue] = useState<{ year: number; reason: string | null } | null>(null);

  const roles = useAuthStore((s) => s.roles);
  const permissions = useAuthStore((s) => s.permissions);
  const isAdmin = roles.includes('admin') || permissions.includes('setting/index');
  const canViewProfiles = isAdmin || permissions.includes('tax-profile/index');

  const [tab, setTab] = useState<TaxTab>(() => readTaxTab(canViewProfiles, isAdmin));

  useEffect(() => {
    const onHashChange = () => setTab(readTaxTab(canViewProfiles, isAdmin));
    window.addEventListener('hashchange', onHashChange);
    return () => window.removeEventListener('hashchange', onHashChange);
  }, [canViewProfiles, isAdmin]);

  const changeTab = (next: TaxTab) => {
    setTab(next);
    writeTaxTab(next);
  };

  const query = useTaxCalendarQuery(year, status);
  const generate = useGenerateTaxCalendarMutation();
  const generateProfileRules = useGenerateTaxProfileRulesMutation();
  const pay = usePayTaxMutation();
  const cancel = useCancelTaxMutation();
  const rules = useTaxRulesQuery(isAdmin);
  const activeProfilesQuery = useTaxProfilesQuery({ status: 'active', page: 1, perPage: 50 }, canViewProfiles);
  const activeProfiles = activeProfilesQuery.data?.items ?? [];
  const updateRule = useUpdateTaxRuleMutation();

  const tabItems = useMemo<TabsItemProps[]>(
    () => [
      { id: 'obligations', title: 'Обязательства' },
      ...(isAdmin ? [{ id: 'rules', title: 'Правила' }] : []),
      ...(canViewProfiles ? [{ id: 'profiles', title: 'Профили' }] : []),
    ],
    [canViewProfiles, isAdmin],
  );
  const currentTab: TaxTab = tabItems.some((item) => item.id === tab) ? tab : 'obligations';

  const handleGenerateRulesByProfile = async () => {
    const profile = activeProfiles[0];
    if (!profile) {
      notifyError('Нет активного налогового профиля', 'Создайте и активируйте профиль.');
      changeTab('profiles');
      return;
    }
    try {
      const result = await generateProfileRules.mutateAsync(profile.id);
      setGenerateIssue(null);
      notifySuccess(
        'Правила по профилю сгенерированы',
        `Создано: ${result.created}, активировано: ${result.activated}, пропущено: ${result.skipped}`,
      );
    } catch (error) {
      notifyError('Не удалось сгенерировать правила', error instanceof Error ? error.message : undefined);
    }
  };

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
    const hasActiveProfile = activeProfiles.length > 0;
    rulesContent = (
      <div className={styles.empty} data-qa="empty-state">
        <span className={styles.emptyIcon}><Pencil width={40} height={40} aria-hidden /></span>
        <Text variant="subheader-2">Правил нет</Text>
        <Text color="secondary">
          {hasActiveProfile
            ? 'Активный налоговый профиль настроен. Сгенерируйте правила по профилю.'
            : 'Настройте налоговый профиль — на его основе будут созданы правила налогового календаря.'}
        </Text>
        <div className={styles.emptyActions}>
          <Button view="outlined" onClick={() => changeTab('profiles')} qa="tax-rules-setup-profile">
            Настроить налоговый профиль
          </Button>
          {hasActiveProfile ? (
            <Button
              view="action"
              loading={generateProfileRules.isPending}
              onClick={() => void handleGenerateRulesByProfile()}
              qa="tax-rules-empty-generate"
            >
              Сгенерировать правила по профилю
            </Button>
          ) : null}
        </div>
      </div>
    );
  } else {
    rulesContent = (
      <>
        {activeProfiles.length > 0 ? (
          <div className={styles.rulesToolbar}>
            <Button
              view="outlined"
              size="m"
              loading={generateProfileRules.isPending}
              onClick={() => void handleGenerateRulesByProfile()}
              qa="tax-rules-generate-by-profile"
            >
              Сгенерировать правила по профилю
            </Button>
          </div>
        ) : null}
        <TaxRulesTable
          rules={rules.data}
          onEdit={handleEditRule}
          editingRuleId={updateRule.isPending ? updateRule.variables?.id : undefined}
        />
      </>
    );
  }

  const issueNeedsProfile = activeProfiles.length === 0 || generateIssue?.reason === 'no_active_profiles';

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
                    setGenerateIssue({ year, reason: result.reason ?? null });
                    notifyError(notification.title, notification.content);
                  } else {
                    setGenerateIssue(null);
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

      {tabItems.length > 1 ? (
        <Tabs
          size="m"
          activeTab={currentTab}
          items={tabItems}
          onSelectTab={(tabId) => changeTab(tabId as TaxTab)}
          qa="tax-tabs"
        />
      ) : null}

      {generateIssue ? (
        <div className={styles.issueCallout} role="alert" data-qa="tax-generate-issue">
          <div className={styles.issueText}>
            <Text variant="subheader-2">Календарь на {generateIssue.year} год не сформирован</Text>
            <Text color="secondary">
              {issueNeedsProfile
                ? 'Создайте и активируйте налоговый профиль, затем сгенерируйте правила по профилю.'
                : 'Нет активных правил налогового календаря. Сгенерируйте правила по активному профилю.'}
            </Text>
          </div>
          <div className={styles.issueActions}>
            <Button
              view="action"
              size="m"
              onClick={() => changeTab('profiles')}
              qa="tax-issue-setup-profile"
            >
              {issueNeedsProfile ? 'Настроить налоговый профиль' : 'Открыть профили'}
            </Button>
            {!issueNeedsProfile && isAdmin ? (
              <Button
                view="outlined"
                size="m"
                loading={generateProfileRules.isPending}
                onClick={() => void handleGenerateRulesByProfile()}
                qa="tax-issue-generate-rules"
              >
                Сгенерировать правила
              </Button>
            ) : null}
            {isAdmin ? (
              <Button
                view="flat"
                size="m"
                onClick={() => changeTab('rules')}
                qa="tax-issue-open-rules"
              >
                Открыть правила
              </Button>
            ) : null}
            <Button view="flat" size="m" onClick={() => setGenerateIssue(null)}>
              Скрыть
            </Button>
          </div>
        </div>
      ) : null}

      {currentTab === 'obligations' ? (
        <ContentCard ariaLabel="Налоговые обязательства" className={styles.card}>
          {obligationsContent}
        </ContentCard>
      ) : null}
      {currentTab === 'rules' ? (
        <ContentCard ariaLabel="Правила календаря" className={styles.card}>
          {rulesContent}
        </ContentCard>
      ) : null}
      {currentTab === 'profiles' ? <TaxProfilesTab /> : null}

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
