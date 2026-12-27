'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useState } from 'react';
import { Button, Checkbox, Label, Select, Table, Text, TextInput } from '@gravity-ui/uikit';
import { Dialog } from '@/finik/shared/ui/app-dialog';
import type { TableColumnConfig } from '@gravity-ui/uikit';
import { AppTabs as Tabs } from '@/finik/shared/ui/app-tabs';
import type { AppTabItem as TabsItemProps } from '@/finik/shared/ui/app-tabs';
import { Pencil, Plus, TrashBin } from '@gravity-ui/icons';
import {
  ACCOUNTING_EVENT_TYPE_LABELS,
  ENTRY_STATUS_LABELS,
  ENTRY_STATUS_THEMES,
  type Account,
  type AccountingEntry,
  type AccountingRule,
  type EntryLinePayload,
  type EntryStatus,
  type TrialBalanceRow,
} from '../../entities/accounting';
import { ApiError } from '../../shared/api/http-client';
import { currentMonthRange, formatDateRu } from '../../shared/lib/date';
import { triggerBlobDownload } from '../../shared/lib/download';
import { errorToMessage } from '../../shared/lib/form';
import { asKopecks, formatMinorUnits, parseMinorUnitsInput } from '../../shared/lib/money';
import { notifyConflict, notifyError, notifySuccess } from '../../shared/lib/toasts';
import { usePageState } from '../../shared/lib/use-pagination';
import {
  ContentCard,
  DataPagination,
  ErrorState,
  PageHeader,
  SectionLoader,
} from '../../shared/ui';
import { hasPermission, PERMISSIONS } from '../../shared/lib/permissions';
import { useMeQuery } from '../../features/auth/api/auth-api';
import { useCurrencyCodesQuery } from '../../features/currency/api/currencies-api';
import {
  trialBalanceCsv,
  useAccountingEntriesQuery,
  useAccountingPeriodsQuery,
  useAccountingRulesQuery,
  useAccountsQuery,
  useClosePeriodMutation,
  useCreateEntryMutation,
  usePostEntryMutation,
  useReopenPeriodMutation,
  useReverseEntryMutation,
  useTrialBalanceQuery,
  useUpdateAccountingRuleMutation,
} from '../../features/accounting/api/accounting-api';
import {
  AccountingEmpty,
  AccountDialog,
  AccountsTab,
  DeleteAccountDialog,
} from '../../features/accounting/ui';
import styles from './accounting-page.module.css';

type Tab = 'accounts' | 'entries' | 'trial-balance' | 'rules';

function formatAmount(amount: number, currency: string, codes: { code: string; minorUnits: number }[] | undefined): string {
  const units = codes?.find((code) => code.code === currency)?.minorUnits ?? 2;
  return formatMinorUnits(amount as never, currency, units);
}

/** Управленческий регистр двойной записи: счета, проводки, обороты, правила. */
export function AccountingPage() {
  const meQuery = useMeQuery(true);
  const subject = meQuery.data;
  const canAccountRead = hasPermission(subject, PERMISSIONS.accountingAccountRead);
  const canAccountCreate = hasPermission(subject, PERMISSIONS.accountingAccountCreate);
  const canAccountUpdate = hasPermission(subject, PERMISSIONS.accountingAccountUpdate);
  const canAccountDelete = hasPermission(subject, PERMISSIONS.accountingAccountDelete);
  const canEntryRead = hasPermission(subject, PERMISSIONS.accountingEntryRead);
  const canEntryCreate = hasPermission(subject, PERMISSIONS.accountingEntryCreate);
  const canEntryPost = hasPermission(subject, PERMISSIONS.accountingEntryPost);
  const canEntryReverse = hasPermission(subject, PERMISSIONS.accountingEntryReverse);
  const canTrialBalanceRead = hasPermission(subject, PERMISSIONS.accountingTrialBalanceRead);
  const canPeriodRead = hasPermission(subject, PERMISSIONS.accountingPeriodRead);
  const canPeriodClose = hasPermission(subject, PERMISSIONS.accountingPeriodClose);
  const canPeriodReopen = hasPermission(subject, PERMISSIONS.accountingPeriodReopen);
  const canRuleRead = hasPermission(subject, PERMISSIONS.accountingRuleRead);
  const canRuleUpdate = hasPermission(subject, PERMISSIONS.accountingRuleUpdate);
  const [activeTab, setActiveTab] = useState<Tab>('accounts');
  const [accountModal, setAccountModal] = useState<{ open: boolean; account: Account | null }>({
    open: false,
    account: null,
  });
  const [deletingAccount, setDeletingAccount] = useState<Account | null>(null);

  if (meQuery.isLoading) return <SectionLoader />;
  if (meQuery.isError) {
    return <ErrorState message={errorToMessage(meQuery.error)} onRetry={() => void meQuery.refetch()} />;
  }

  const tabs: TabsItemProps[] = [
    ...(canAccountRead ? [{ id: 'accounts', title: 'План счетов' }] : []),
    ...(canEntryRead ? [{ id: 'entries', title: 'Проводки' }] : []),
    ...(canTrialBalanceRead ? [{ id: 'trial-balance', title: 'Обороты' }] : []),
    ...(canRuleRead || canPeriodRead ? [{ id: 'rules', title: 'Правила' }] : []),
  ];
  const currentTab = tabs.some((tab) => tab.id === activeTab) ? activeTab : tabs[0]?.id;
  if (currentTab === undefined) {
    return (
      <ErrorState message="Нет RBAC-прав на просмотр бухгалтерии. Обратитесь к администратору." />
    );
  }

  return (
    <div className={styles.page} data-qa="accounting-page">
      <PageHeader
        title="Бухгалтерия"
        subtitle="Управленческий регистр двойной записи: счета, проводки, обороты и правила. Не заменяет РСБУ."
        actions={
          canAccountCreate ? (
            <Button
              view="action"
              qa="accounting-account-create"
              onClick={() => setAccountModal({ open: true, account: null })}
            >
              <Plus width={16} height={16} />
              Новый счёт
            </Button>
          ) : undefined
        }
      />
      <ContentCard className={styles.tabsCard}>
        <Tabs
          className={styles.tabs}
          size="l"
          activeTab={currentTab}
          items={tabs}
          onSelectTab={(tabId) => setActiveTab(tabId as Tab)}
          qa="accounting-tabs"
        />
        <div className={styles.tabBody}>
          {currentTab === 'accounts' ? (
            <AccountsTab
              canUpdate={canAccountUpdate}
              canDelete={canAccountDelete}
              onEdit={(account) => setAccountModal({ open: true, account })}
              onDelete={setDeletingAccount}
            />
          ) : null}
          {currentTab === 'entries' ? (
            <EntriesTab
              canCreate={canEntryCreate}
              canPost={canEntryPost}
              canReverse={canEntryReverse}
            />
          ) : null}
          {currentTab === 'trial-balance' ? <TrialBalanceTab /> : null}
          {currentTab === 'rules' ? (
            <RulesTab
              canRuleRead={canRuleRead}
              canRuleUpdate={canRuleUpdate}
              canPeriodRead={canPeriodRead}
              canPeriodClose={canPeriodClose}
              canPeriodReopen={canPeriodReopen}
            />
          ) : null}
        </div>
      </ContentCard>
      {accountModal.open ? (
        <AccountDialog
          key={accountModal.account?.id ?? 'new'}
          open
          account={accountModal.account}
          onClose={() => setAccountModal({ open: false, account: null })}
        />
      ) : null}
      <DeleteAccountDialog account={deletingAccount} onClose={() => setDeletingAccount(null)} />
    </div>
  );
}

// ---------------------------------------------------------------------------
// Проводки
// ---------------------------------------------------------------------------

function EntriesTab({
  canCreate,
  canPost,
  canReverse,
}: {
  canCreate: boolean;
  canPost: boolean;
  canReverse: boolean;
}) {
  const range = currentMonthRange();
  const page = usePageState(50);
  const accountsQuery = useAccountsQuery();
  const currencyCodesQuery = useCurrencyCodesQuery();
  const [from, setFrom] = useState(range.from);
  const [to, setTo] = useState(range.to);
  const [status, setStatus] = useState<EntryStatus | ''>('');
  const [createOpen, setCreateOpen] = useState(false);
  const query = useAccountingEntriesQuery({
    from,
    to,
    status: status === '' ? null : status,
    page: page.page,
    perPage: page.perPage,
  });
  const postMutation = usePostEntryMutation();
  const reverseMutation = useReverseEntryMutation();

  const act = async (entry: AccountingEntry, action: 'post' | 'reverse') => {
    try {
      if (action === 'post') await postMutation.mutateAsync(entry.id);
      else await reverseMutation.mutateAsync(entry.id);
      notifySuccess(action === 'post' ? 'Проводка проведена' : 'Сторно создано');
    } catch (error) {
      if (error instanceof ApiError && error.status === 409) notifyConflict(error.message);
      else notifyError('Не удалось изменить проводку', errorToMessage(error));
    }
  };

  const columns: TableColumnConfig<AccountingEntry>[] = [
    { id: 'date', name: 'Дата', template: (entry) => formatDateRu(entry.entryDate) },
    {
      id: 'description',
      name: 'Проводка',
      width: '34%',
      template: (entry) => (
        <div className={styles.linesCell}>
          <span>{entry.description ?? ACCOUNTING_EVENT_TYPE_LABELS[entry.eventType] ?? entry.eventType}</span>
          {entry.lines.map((line) => (
            <span key={line.id}>
              {line.accountCode ?? line.accountId}: Дт {formatAmount(line.debit, line.currency, currencyCodesQuery.data)} / Кт{' '}
              {formatAmount(line.credit, line.currency, currencyCodesQuery.data)}
            </span>
          ))}
        </div>
      ),
    },
    {
      id: 'status',
      name: 'Статус',
      template: (entry) => (
        <Label size="xs" theme={ENTRY_STATUS_THEMES[entry.status]}>
          {ENTRY_STATUS_LABELS[entry.status]}
        </Label>
      ),
    },
    ...(canPost || canReverse
      ? [
          {
            id: 'actions',
            name: '',
            align: 'end' as const,
            template: (entry: AccountingEntry) => (
              <div className={styles.toolbar} style={{ margin: 0 }}>
                {canPost && entry.status === 'draft' ? (
                  <Button view="flat" size="s" onClick={() => void act(entry, 'post')} loading={postMutation.isPending}>
                    Провести
                  </Button>
                ) : null}
                {canReverse && entry.status === 'posted' ? (
                  <Button view="flat-danger" size="s" onClick={() => void act(entry, 'reverse')} loading={reverseMutation.isPending}>
                    Сторно
                  </Button>
                ) : null}
              </div>
            ),
          },
        ]
      : []),
  ];

  return (
    <div>
      <div className={styles.toolbar}>
        <div style={{ width: 150 }}>
          <TextInput label="С даты" value={from} onUpdate={(value) => { setFrom(value); page.reset(); }} />
        </div>
        <div style={{ width: 150 }}>
          <TextInput label="По дату" value={to} onUpdate={(value) => { setTo(value); page.reset(); }} />
        </div>
        <div style={{ width: 180 }}>
          <Select
            label="Статус"
            width="max"
            value={status === '' ? [] : [status]}
            onUpdate={(values) => {
              setStatus((values[0] as EntryStatus) ?? '');
              page.reset();
            }}
            placeholder="Все"
          >
            {(Object.keys(ENTRY_STATUS_LABELS) as EntryStatus[]).map((value) => (
              <Select.Option key={value} value={value}>
                {ENTRY_STATUS_LABELS[value]}
              </Select.Option>
            ))}
          </Select>
        </div>
        <span className={styles.toolbarSpacer} />
        {canCreate ? (
          <Button view="action" onClick={() => setCreateOpen(true)} qa="accounting-entry-create">
            <Plus width={16} height={16} />
            Ручная проводка
          </Button>
        ) : null}
      </div>

      {query.isLoading ? (
        <SectionLoader />
      ) : query.isError ? (
        <ErrorState message={errorToMessage(query.error)} onRetry={() => void query.refetch()} />
      ) : (query.data?.items.length ?? 0) === 0 ? (
        <AccountingEmpty title="Проводок за период нет" description="За выбранный период проводок не найдено." />
      ) : (
        <Table
          className={styles.dataTable}
          width="max"
          data={query.data?.items ?? []}
          columns={columns}
          getRowId={(entry) => String(entry.id)}
          qa="accounting-entries-table"
        />
      )}
      <DataPagination page={query.data} onPageChange={page.onPageChange} />

      <ManualEntryDialog
        open={canCreate && createOpen}
        accounts={accountsQuery.data ?? []}
        currencyCodes={currencyCodesQuery.data ?? []}
        onClose={() => setCreateOpen(false)}
      />
    </div>
  );
}

function ManualEntryDialog({
  open,
  accounts,
  currencyCodes,
  onClose,
}: {
  open: boolean;
  accounts: Account[];
  currencyCodes: { code: string; minorUnits: number }[];
  onClose: () => void;
}) {
  const createMutation = useCreateEntryMutation();
  const [entryDate, setEntryDate] = useState(currentMonthRange().to);
  const [description, setDescription] = useState('Ручная проводка');
  const [currency, setCurrency] = useState(currencyCodes[0]?.code ?? 'RUB');
  const [lines, setLines] = useState<Array<{ accountId: string; debit: string; credit: string }>>([
    { accountId: '', debit: '', credit: '' },
    { accountId: '', debit: '', credit: '' },
  ]);

  const scale = currencyCodes.find((code) => code.code === currency)?.minorUnits ?? 2;

  const save = async () => {
    const payloadLines: EntryLinePayload[] = [];
    for (const line of lines) {
      const accountId = Number(line.accountId);
      const debit = line.debit === '' ? asKopecks(0) : parseMinorUnitsInput(line.debit, scale);
      const credit = line.credit === '' ? asKopecks(0) : parseMinorUnitsInput(line.credit, scale);
      if (!Number.isInteger(accountId) || accountId <= 0 || debit === null || credit === null) {
        notifyError('Проверьте строки', 'Укажите счёт и корректные суммы');
        return;
      }
      payloadLines.push({ accountId, debit, credit, currency });
    }
    if (payloadLines.length < 2) {
      notifyError('Нужно минимум две строки');
      return;
    }
    try {
      await createMutation.mutateAsync({ entryDate, description, lines: payloadLines });
      notifySuccess('Черновик проводки создан');
      onClose();
      setLines([
        { accountId: '', debit: '', credit: '' },
        { accountId: '', debit: '', credit: '' },
      ]);
    } catch (error) {
      notifyError('Не удалось создать проводку', errorToMessage(error));
    }
  };

  return (
    <Dialog open={open} onClose={onClose} size="l" qa="accounting-entry-dialog">
      <Dialog.Header caption="Ручная проводка" />
      <Dialog.Body>
        <div className={styles.formGrid}>
          <TextInput label="Дата" value={entryDate} onUpdate={setEntryDate} placeholder="YYYY-MM-DD" />
          <Select
            label="Валюта"
            width="max"
            value={[currency]}
            onUpdate={(values) => setCurrency(values[0] ?? 'RUB')}
          >
            {currencyCodes.map((code) => (
              <Select.Option key={code.code} value={code.code}>
                {code.code}
              </Select.Option>
            ))}
          </Select>
          <div className={styles.span2}>
            <TextInput label="Описание" value={description} onUpdate={setDescription} />
          </div>
          <div className={styles.span2}>
            <Text className={styles.hint}>Дебет и кредит должны быть равны. Суммы — в единицах валюты.</Text>
            <div className={styles.lines}>
              {lines.map((line, index) => (
                <div key={index} className={styles.lineRow}>
                  <Select
                    label="Счёт"
                    width="max"
                    filterable
                    value={line.accountId === '' ? [] : [line.accountId]}
                    onUpdate={(values) => {
                      const next = [...lines];
                      next[index] = { ...line, accountId: values[0] ?? '' };
                      setLines(next);
                    }}
                  >
                    {accounts
                      .filter((account) => account.isActive)
                      .map((account) => (
                        <Select.Option key={account.id} value={String(account.id)}>
                          {account.code} — {account.name}
                        </Select.Option>
                      ))}
                  </Select>
                  <TextInput
                    label="Дебет"
                    value={line.debit}
                    onUpdate={(value) => {
                      const next = [...lines];
                      next[index] = { ...line, debit: value };
                      setLines(next);
                    }}
                    placeholder="0,00"
                  />
                  <TextInput
                    label="Кредит"
                    value={line.credit}
                    onUpdate={(value) => {
                      const next = [...lines];
                      next[index] = { ...line, credit: value };
                      setLines(next);
                    }}
                    placeholder="0,00"
                  />
                  <Button
                    view="flat-danger"
                    onClick={() => setLines(lines.filter((_, i) => i !== index))}
                    disabled={lines.length <= 2}
                    aria-label="Удалить строку"
                  >
                    <TrashBin width={16} height={16} />
                  </Button>
                </div>
              ))}
            </div>
            <div className={styles.toolbar}>
              <Button view="outlined" size="s" onClick={() => setLines([...lines, { accountId: '', debit: '', credit: '' }])}>
                <Plus width={14} height={14} />
                Строка
              </Button>
            </div>
          </div>
        </div>
      </Dialog.Body>
      <Dialog.Footer
        onClickButtonCancel={onClose}
        textButtonCancel="Отмена"
        textButtonApply="Создать"
        onClickButtonApply={() => void save()}
        propsButtonApply={{ loading: createMutation.isPending }}
      />
    </Dialog>
  );
}

// ---------------------------------------------------------------------------
// Обороты
// ---------------------------------------------------------------------------

function TrialBalanceTab() {
  const range = currentMonthRange();
  const [from, setFrom] = useState(range.from);
  const [to, setTo] = useState(range.to);
  const [currency, setCurrency] = useState('');
  const currencyCodesQuery = useCurrencyCodesQuery();
  const query = useTrialBalanceQuery(from, to, currency === '' ? null : currency);

  const columns: TableColumnConfig<TrialBalanceRow>[] = [
    { id: 'code', name: 'Код', template: (row) => <span className={styles.mono}>{row.code}</span> },
    { id: 'name', name: 'Счёт', template: (row) => row.name },
    { id: 'currency', name: 'Валюта', template: (row) => row.currency },
    {
      id: 'opening',
      name: 'Остаток на начало',
      align: 'end',
      template: (row) => (
        <div className={styles.linesCell}>
          <span>Дт {formatAmount(row.openingDebit, row.currency, currencyCodesQuery.data)}</span>
          <span>Кт {formatAmount(row.openingCredit, row.currency, currencyCodesQuery.data)}</span>
        </div>
      ),
    },
    {
      id: 'turnover',
      name: 'Обороты',
      align: 'end',
      template: (row) => (
        <div className={styles.linesCell}>
          <span>Дт {formatAmount(row.turnoverDebit, row.currency, currencyCodesQuery.data)}</span>
          <span>Кт {formatAmount(row.turnoverCredit, row.currency, currencyCodesQuery.data)}</span>
        </div>
      ),
    },
    {
      id: 'closing',
      name: 'Остаток на конец',
      align: 'end',
      template: (row) => (
        <div className={styles.linesCell}>
          <span>Дт {formatAmount(row.closingDebit, row.currency, currencyCodesQuery.data)}</span>
          <span>Кт {formatAmount(row.closingCredit, row.currency, currencyCodesQuery.data)}</span>
        </div>
      ),
    },
  ];

  const exportCsv = () => {
    if (!query.data) return;
    triggerBlobDownload(
      new Blob([trialBalanceCsv(query.data)], { type: 'text/csv;charset=utf-8' }),
      `trial-balance-${from}-${to}.csv`,
    );
  };

  return (
    <div>
      <div className={styles.toolbar}>
        <div style={{ width: 150 }}>
          <TextInput label="С даты" value={from} onUpdate={setFrom} />
        </div>
        <div style={{ width: 150 }}>
          <TextInput label="По дату" value={to} onUpdate={setTo} />
        </div>
        <div style={{ width: 160 }}>
          <Select
            label="Валюта"
            width="max"
            value={currency === '' ? [] : [currency]}
            onUpdate={(values) => setCurrency(values[0] ?? '')}
            placeholder="Все"
          >
            {(currencyCodesQuery.data ?? []).map((code) => (
              <Select.Option key={code.code} value={code.code}>
                {code.code}
              </Select.Option>
            ))}
          </Select>
        </div>
        <span className={styles.toolbarSpacer} />
        <Button view="outlined" onClick={exportCsv} disabled={!query.data} qa="accounting-trial-balance-csv">
          Экспорт CSV
        </Button>
      </div>

      {query.isLoading ? (
        <SectionLoader />
      ) : query.isError ? (
        <ErrorState message={errorToMessage(query.error)} onRetry={() => void query.refetch()} />
      ) : (
        <>
          {query.data ? (
            <div className={styles.totals}>
              <span>Оборот Дт: {formatAmount(query.data.totals.turnoverDebit, query.data.currency ?? 'RUB', currencyCodesQuery.data)}</span>
              <span>Оборот Кт: {formatAmount(query.data.totals.turnoverCredit, query.data.currency ?? 'RUB', currencyCodesQuery.data)}</span>
              <span>Конечный Дт: {formatAmount(query.data.totals.closingDebit, query.data.currency ?? 'RUB', currencyCodesQuery.data)}</span>
              <span>Конечный Кт: {formatAmount(query.data.totals.closingCredit, query.data.currency ?? 'RUB', currencyCodesQuery.data)}</span>
            </div>
          ) : null}
          {(query.data?.items.length ?? 0) === 0 ? (
            <AccountingEmpty title="Оборотов за период нет" description="Измените период или проверьте наличие проводок." />
          ) : (
            <Table
              className={styles.dataTable}
              width="max"
              data={query.data?.items ?? []}
              columns={columns}
              getRowId={(row) => `${row.accountId}-${row.currency}`}
              qa="accounting-trial-balance-table"
            />
          )}
        </>
      )}
    </div>
  );
}

// ---------------------------------------------------------------------------
// Правила
// ---------------------------------------------------------------------------

function RulesTab({
  canRuleRead,
  canRuleUpdate,
  canPeriodRead,
  canPeriodClose,
  canPeriodReopen,
}: {
  canRuleRead: boolean;
  canRuleUpdate: boolean;
  canPeriodRead: boolean;
  canPeriodClose: boolean;
  canPeriodReopen: boolean;
}) {
  const rulesQuery = useAccountingRulesQuery({ enabled: canRuleRead });
  const accountsQuery = useAccountsQuery({ enabled: canRuleRead });
  const updateMutation = useUpdateAccountingRuleMutation();
  const periodsQuery = useAccountingPeriodsQuery({ enabled: canPeriodRead });
  const closeMutation = useClosePeriodMutation();
  const reopenMutation = useReopenPeriodMutation();

  const [editing, setEditing] = useState<AccountingRule | null>(null);
  const [form, setForm] = useState({
    debitAccountId: '',
    creditAccountId: '',
    vatAccountId: '',
    vatRatePercent: '20',
    applyVat: false,
    isActive: true,
  });

  const openEdit = (rule: AccountingRule) => {
    setEditing(rule);
    setForm({
      debitAccountId: String(rule.debitAccountId),
      creditAccountId: String(rule.creditAccountId),
      vatAccountId: rule.vatAccountId ? String(rule.vatAccountId) : '',
      vatRatePercent: rule.vatRateBp === null ? '' : String(rule.vatRateBp / 100),
      applyVat: rule.applyVat,
      isActive: rule.isActive,
    });
  };

  const save = async () => {
    if (!editing) return;
    try {
      await updateMutation.mutateAsync({
        id: editing.id,
        payload: {
          debitAccountId: Number(form.debitAccountId),
          creditAccountId: Number(form.creditAccountId),
          vatAccountId: form.vatAccountId === '' ? null : Number(form.vatAccountId),
          vatRateBp: form.vatRatePercent === '' ? null : Math.round(Number(form.vatRatePercent) * 100),
          applyVat: form.applyVat,
          isActive: form.isActive,
        },
      });
      notifySuccess('Правило обновлено');
      setEditing(null);
    } catch (error) {
      notifyError('Не удалось обновить правило', errorToMessage(error));
    }
  };

  const setPeriod = async (id: number, status: 'open' | 'closed') => {
    try {
      if (status === 'closed') await closeMutation.mutateAsync(id);
      else await reopenMutation.mutateAsync(id);
      notifySuccess(status === 'closed' ? 'Период закрыт' : 'Период открыт');
    } catch (error) {
      if (error instanceof ApiError && error.status === 409) notifyConflict(error.message);
      else notifyError('Не удалось изменить период', errorToMessage(error));
    }
  };

  const columns: TableColumnConfig<AccountingRule>[] = [
    { id: 'event', name: 'Событие', template: (rule) => ACCOUNTING_EVENT_TYPE_LABELS[rule.eventType] ?? rule.eventType },
    {
      id: 'accounts',
      name: 'Дт / Кт',
      template: (rule) => `${rule.debitAccount?.code ?? rule.debitAccountId} / ${rule.creditAccount?.code ?? rule.creditAccountId}`,
    },
    {
      id: 'vat',
      name: 'НДС',
      template: (rule) =>
        rule.applyVat
          ? `${rule.vatAccount?.code ?? rule.vatAccountId ?? '—'} · ${(rule.vatRateBp ?? 0) / 100}%`
          : 'выключен',
    },
    {
      id: 'active',
      name: 'Активность',
      template: (rule) => (
        <Label size="xs" theme={rule.isActive ? 'success' : 'normal'}>
          {rule.isActive ? 'активно' : 'выключено'}
        </Label>
      ),
    },
    ...(canRuleUpdate
      ? [
          {
            id: 'actions',
            name: '',
            align: 'end' as const,
            template: (rule: AccountingRule) => (
              <Button view="flat" size="s" onClick={() => openEdit(rule)}>
                <Pencil width={16} height={16} />
              </Button>
            ),
          },
        ]
      : []),
  ];

  if (
    (canRuleRead && (rulesQuery.isLoading || accountsQuery.isLoading)) ||
    (canPeriodRead && periodsQuery.isLoading)
  ) {
    return <SectionLoader />;
  }
  if (canRuleRead && rulesQuery.isError) {
    return <ErrorState message={errorToMessage(rulesQuery.error)} onRetry={() => void rulesQuery.refetch()} />;
  }
  if (canPeriodRead && periodsQuery.isError) {
    return <ErrorState message={errorToMessage(periodsQuery.error)} onRetry={() => void periodsQuery.refetch()} />;
  }

  const periods = periodsQuery.data ?? [];

  return (
    <div>
      {canRuleRead ? (
        <>
          <div className={styles.toolbar}>
            <Text className={styles.hint}>
              Правила применяются к событиям счетов и сделок. По умолчанию проводки по сделкам выключены.
            </Text>
          </div>
          {(rulesQuery.data ?? []).length === 0 ? (
            <AccountingEmpty title="Правил пока нет" description="Правила появятся после настройки проводок." />
          ) : (
            <Table
              className={styles.dataTable}
              width="max"
              data={rulesQuery.data ?? []}
              columns={columns}
              getRowId={(rule) => String(rule.id)}
              qa="accounting-rules-table"
            />
          )}
        </>
      ) : null}

      {canPeriodRead ? (
        <>
          <Text className={styles.hint} style={{ display: 'block', marginTop: 20 }}>
            Периоды
          </Text>
          <Table
            className={styles.dataTable}
            width="max"
            data={periods}
            columns={[
              { id: 'period', name: 'Период', template: (period) => period.period },
              {
                id: 'status',
                name: 'Статус',
                template: (period) => (
                  <Label size="xs" theme={period.status === 'closed' ? 'warning' : 'success'}>
                    {period.status === 'closed' ? 'закрыт' : 'открыт'}
                  </Label>
                ),
              },
              {
                id: 'actions',
                name: '',
                align: 'end',
                template: (period) => {
                  const canToggle =
                    period.status === 'closed' ? canPeriodReopen : canPeriodClose;
                  return canToggle ? (
                    <Button
                      view="flat"
                      size="s"
                      onClick={() => void setPeriod(period.id, period.status === 'closed' ? 'open' : 'closed')}
                      loading={closeMutation.isPending || reopenMutation.isPending}
                    >
                      {period.status === 'closed' ? 'Открыть' : 'Закрыть'}
                    </Button>
                  ) : null;
                },
              },
            ]}
            getRowId={(period) => String(period.id)}
            qa="accounting-periods-table"
          />
        </>
      ) : null}

      <Dialog open={editing !== null} onClose={() => setEditing(null)} size="m" qa="accounting-rule-dialog">
        <Dialog.Header caption={`Правило: ${editing?.eventType ?? ''}`} />
        <Dialog.Body>
          <div className={styles.formGrid}>
            <Select
              label="Счёт Дт"
              width="max"
              value={form.debitAccountId === '' ? [] : [form.debitAccountId]}
              onUpdate={(values) => setForm({ ...form, debitAccountId: values[0] ?? '' })}
            >
              {(accountsQuery.data ?? []).map((account) => (
                <Select.Option key={account.id} value={String(account.id)}>
                  {account.code} — {account.name}
                </Select.Option>
              ))}
            </Select>
            <Select
              label="Счёт Кт"
              width="max"
              value={form.creditAccountId === '' ? [] : [form.creditAccountId]}
              onUpdate={(values) => setForm({ ...form, creditAccountId: values[0] ?? '' })}
            >
              {(accountsQuery.data ?? []).map((account) => (
                <Select.Option key={account.id} value={String(account.id)}>
                  {account.code} — {account.name}
                </Select.Option>
              ))}
            </Select>
            <Select
              label="Счёт НДС"
              width="max"
              value={form.vatAccountId === '' ? [] : [form.vatAccountId]}
              onUpdate={(values) => setForm({ ...form, vatAccountId: values[0] ?? '' })}
              placeholder="Без НДС"
            >
              {(accountsQuery.data ?? []).map((account) => (
                <Select.Option key={account.id} value={String(account.id)}>
                  {account.code} — {account.name}
                </Select.Option>
              ))}
            </Select>
            <TextInput
              label="Ставка НДС, %"
              value={form.vatRatePercent}
              onUpdate={(value) => setForm({ ...form, vatRatePercent: value })}
            />
            <Checkbox
              checked={form.applyVat}
              onUpdate={(checked) => setForm({ ...form, applyVat: checked })}
              content="Применять НДС"
            />
            <Checkbox
              checked={form.isActive}
              onUpdate={(checked) => setForm({ ...form, isActive: checked })}
              content="Правило активно"
            />
          </div>
        </Dialog.Body>
        <Dialog.Footer
          onClickButtonCancel={() => setEditing(null)}
          textButtonCancel="Отмена"
          textButtonApply="Сохранить"
          onClickButtonApply={() => void save()}
          propsButtonApply={{ loading: updateMutation.isPending, disabled: !canRuleUpdate }}
        />
      </Dialog>
    </div>
  );
}
