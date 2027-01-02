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

import { useEffect, useState } from 'react';
import { Button, Label, Table, Text } from '@gravity-ui/uikit';
import type { TableColumnConfig } from '@gravity-ui/uikit';
import { AppTabs as Tabs } from '@/finik/shared/ui/app-tabs';
import type { AppTabItem as TabsItemProps } from '@/finik/shared/ui/app-tabs';
import { ArrowLeft, FileArrowDown, Pencil, TrashBin } from '@gravity-ui/icons';
import {
  CONTRACT_STATUS_LABELS,
  CONTRACT_STATUS_THEMES,
} from '../../entities/contract';
import {
  INVOICE_STATUS_LABELS,
  INVOICE_STATUS_THEMES,
  type Invoice,
} from '../../entities/invoice';
import {
  useActivateContractMutation,
  useContractInvoicesQuery,
  useContractQuery,
  useDeleteContractMutation,
  useTerminateContractMutation,
} from '../../features/contracts/api/contracts-api';
import { ContractFormModal } from '../../features/contracts/ui/contract-form-modal';
import { useModuleEnabled } from '../../features/modules/ui/module-gate';
import { ApiError } from '../../shared/api/http-client';
import { formatDateRu } from '../../shared/lib/date';
import { formatKopecks } from '../../shared/lib/money';
import { notifyError, notifySuccess } from '../../shared/lib/toasts';
import {
  ConfirmDialog,
  ContentCard,
  EmptyState,
  ErrorState,
  PageHeader,
  SectionLoader,
} from '../../shared/ui';
import { useAuthStore } from '../../features/auth/model/auth-store';
import { AuditHistoryTab } from '../../features/audit/ui/audit-history-tab';
import { RoleAwareAttachmentsPanel } from '../../features/attachments/ui/attachments-panel';
import { useDownloadPdfMutation } from '../../features/pdf/api/pdf-api';
import {
  currentContractId,
  navigate,
  navigateToInvoice,
  navigateToCounterparty,
} from '../../app/router';
import styles from './contract-detail-page.module.css';

function Field({ label, value }: { label: string; value: React.ReactNode }) {
  return (
    <div className={styles.field}>
      <span className={styles.fieldLabel}>{label}</span>
      <span className={styles.fieldValue}>{value}</span>
    </div>
  );
}

/** Детальный просмотр договора и выставленных по нему счетов. */
export function ContractDetailPage() {
  // re-render on every hash change so the id follows the current address bar
  const [, setTick] = useState(0);
  useEffect(() => {
    const onChange = () => setTick((value) => value + 1);
    window.addEventListener('hashchange', onChange);
    return () => window.removeEventListener('hashchange', onChange);
  }, []);

  const id = currentContractId();

  const invoiceEnabled = useModuleEnabled('invoice');
  const contractQuery = useContractQuery(id);
  const invoicesQuery = useContractInvoicesQuery(id, invoiceEnabled);
  const deleteMutation = useDeleteContractMutation();
  const activateMutation = useActivateContractMutation();
  const terminateMutation = useTerminateContractMutation();

  const [editing, setEditing] = useState(false);
  const counterpartyEnabled = useModuleEnabled('counterparty');
  const contactEnabled = useModuleEnabled('contact');
  const [deleting, setDeleting] = useState(false);
  const [activating, setActivating] = useState(false);
  const [terminating, setTerminating] = useState(false);
  const [activeTab, setActiveTab] = useState('invoices');
  const pdfMutation = useDownloadPdfMutation();

  const contract = contractQuery.data;
  const canViewHistory = useAuthStore((s) => s.grants.settings === true);
  const canEditContract = contract
    ? (contract.counterpartyId !== null && counterpartyEnabled) ||
      (contract.contactId !== null && contactEnabled)
    : false;

  const tabItems: TabsItemProps[] = [
    ...(invoiceEnabled ? [{ id: 'invoices' as const, title: 'Счета' }] : []),
    { id: 'attachments', title: 'Вложения' },
    ...(canViewHistory ? [{ id: 'history' as const, title: 'История' }] : []),
  ];
  const currentTab = tabItems.some((item) => item.id === activeTab) ? activeTab : 'attachments';

  const invoiceColumns: TableColumnConfig<Invoice>[] = [
    {
      id: 'number',
      name: 'Номер',
      template: (invoice) => <span className={styles.number}>{invoice.number}</span>,
    },
    {
      id: 'issuedAt',
      name: 'Дата',
      template: (invoice) => <span className={styles.date}>{formatDateRu(invoice.issuedAt)}</span>,
    },
    {
      id: 'dueAt',
      name: 'Срок оплаты',
      template: (invoice) => (invoice.dueAt ? formatDateRu(invoice.dueAt) : <Text color="secondary">—</Text>),
    },
    {
      id: 'status',
      name: 'Статус',
      template: (invoice) => (
        <Label size="xs" theme={INVOICE_STATUS_THEMES[invoice.status]}>
          {INVOICE_STATUS_LABELS[invoice.status]}
        </Label>
      ),
    },
    {
      id: 'amount',
      name: 'Сумма',
      align: 'end',
      template: (invoice) => <span className={styles.amount}>{formatKopecks(invoice.amount)}</span>,
    },
    {
      id: 'outstanding',
      name: 'Остаток',
      align: 'end',
      template: (invoice) =>
        invoice.outstanding > 0 ? (
          <span className={styles.amount}>{formatKopecks(invoice.outstanding)}</span>
        ) : (
          <Text color="secondary">—</Text>
        ),
    },
  ];

  const handleDelete = () => {
    if (!contract) return;
    const target = contract;
    deleteMutation.mutate(target.id, {
      onSuccess: () => {
        notifySuccess('Договор удалён', target.number);
        setDeleting(false);
        navigate('contracts');
      },
      onError: (error) => {
        notifyError('Не удалось удалить договор', error.message);
        setDeleting(false);
      },
    });
  };

  const handleActivate = () => {
    if (!contract) return;
    const target = contract;
    activateMutation.mutate(target.id, {
      onSuccess: () => {
        notifySuccess('Договор активирован', target.number);
        setActivating(false);
      },
      onError: (error) => {
        notifyError('Не удалось активировать договор', error.message);
        setActivating(false);
      },
    });
  };

  const handleTerminate = () => {
    if (!contract) return;
    const target = contract;
    terminateMutation.mutate(target.id, {
      onSuccess: () => {
        notifySuccess('Договор расторгнут', target.number);
        setTerminating(false);
      },
      onError: (error) => {
        notifyError('Не удалось расторгнуть договор', error.message);
        setTerminating(false);
      },
    });
  };

  let invoicesContent: React.ReactNode;
  if (invoicesQuery.isLoading) {
    invoicesContent = <SectionLoader />;
  } else if (invoicesQuery.isError) {
    invoicesContent = (
      <ErrorState message={invoicesQuery.error.message} onRetry={() => void invoicesQuery.refetch()} />
    );
  } else if (!invoicesQuery.data || invoicesQuery.data.length === 0) {
    invoicesContent = (
      <EmptyState title="Счетов пока нет" description="По этому договору счета не выставлялись" />
    );
  } else {
    invoicesContent = (
      <Table
        columns={invoiceColumns}
        data={invoicesQuery.data}
        onRowClick={(invoice) => navigateToInvoice(invoice.id)}
        getRowId={(invoice) => String(invoice.id)}
        width="max"
        qa="contract-invoices-table"
      />
    );
  }

  let body: React.ReactNode;
  if (id === null) {
    body = (
      <ErrorState message="Некорректный идентификатор договора" onRetry={() => navigate('contracts')} />
    );
  } else if (contractQuery.isLoading) {
    body = <SectionLoader />;
  } else if (contractQuery.isError) {
    body = (
      <ErrorState
        message={
          contractQuery.error instanceof ApiError && contractQuery.error.status === 404
            ? 'Договор не найден'
            : contractQuery.error.message
        }
        onRetry={() => void contractQuery.refetch()}
      />
    );
  } else if (!contract) {
    body = <SectionLoader />;
  } else {
    body = (
      <div className={styles.details}>
        <ContentCard className={styles.fieldsCard} ariaLabel="Реквизиты договора">
          <div className={styles.fieldsGrid}>
            <Field label="Номер" value={contract.number} />
            {contract.counterpartyId !== null ? (
              <Field
                label="Контрагент"
                value={
                  counterpartyEnabled ? (
                    <button
                      type="button"
                      className={styles.link}
                      onClick={() => navigateToCounterparty(contract.counterpartyId as number)}
                    >
                      {contract.counterpartyName ?? `#${contract.counterpartyId}`}
                    </button>
                  ) : (
                    contract.counterpartyName ?? `#${contract.counterpartyId}`
                  )
                }
              />
            ) : null}
            {contract.contactId !== null ? (
              <Field label="Контактное лицо" value={contract.contactName ?? `#${contract.contactId}`} />
            ) : null}
            <Field label="Предмет" value={contract.subject} />
            <Field label="Статус" value={<Label size="m" theme={CONTRACT_STATUS_THEMES[contract.status]}>{CONTRACT_STATUS_LABELS[contract.status]}</Label>} />
            <Field label="Подписан" value={formatDateRu(contract.signedAt)} />
            <Field label="Действует с" value={formatDateRu(contract.validFrom)} />
            <Field
              label="Действует по"
              value={contract.validTo ? formatDateRu(contract.validTo) : <Text color="secondary">бессрочно</Text>}
            />
            <Field
              label="Сумма"
              value={contract.amount === null ? <Text color="secondary">—</Text> : formatKopecks(contract.amount)}
            />
            <Field label="Валюта" value={contract.currency} />
            <Field
              label="Описание"
              value={contract.description ?? <Text color="secondary">—</Text>}
            />
          </div>
        </ContentCard>

        <Tabs
          size="m"
          activeTab={currentTab}
          items={tabItems}
          onSelectTab={(tabId) => setActiveTab(tabId)}
          className={styles.tabs}
          qa="contract-tabs"
        />

        <ContentCard
          className={styles.tableCard}
          ariaLabel={(() => {
            const title = tabItems.find((item) => item.id === currentTab)?.title;
            return typeof title === 'string' ? title : 'Данные';
          })()}
        >
          {currentTab === 'history' && id !== null ? (
            <AuditHistoryTab entityType="contract" entityId={String(id)} />
          ) : null}
          {currentTab === 'attachments' ? <RoleAwareAttachmentsPanel entityType="contract" entityId={id} /> : null}
          {currentTab === 'invoices' ? invoicesContent : null}
        </ContentCard>
      </div>
    );
  }

  const headerActions = (
    <>
      {contract && contract.status !== 'active' ? (
        <Button view="outlined" onClick={() => setActivating(true)} qa="contract-activate-button">
          Активировать
        </Button>
      ) : null}
      {contract && contract.status === 'active' ? (
        <Button view="outlined" onClick={() => setTerminating(true)} qa="contract-terminate-button">
          Расторгнуть
        </Button>
      ) : null}
      {contract ? (
        <>
          <Button
            view="outlined"
            loading={pdfMutation.isPending}
            onClick={() => {
              if (!contract) return;
              pdfMutation.mutate({ kind: 'contract', id: contract.id, number: contract.number, date: contract.signedAt });
            }}
            qa="contract-pdf-button"
          >
            <FileArrowDown width={16} height={16} aria-hidden />
            PDF
          </Button>
          {canEditContract ? (
            <Button view="outlined" onClick={() => setEditing(true)} qa="contract-edit-button">
              <Pencil width={16} height={16} aria-hidden />
              Изменить
            </Button>
          ) : null}
          <Button view="outlined-danger" onClick={() => setDeleting(true)} qa="contract-delete-button">
            <TrashBin width={16} height={16} aria-hidden />
            Удалить
          </Button>
        </>
      ) : null}
      <button type="button" className={styles.back} onClick={() => navigate('contracts')}>
        <ArrowLeft width={16} height={16} aria-hidden />
        К списку
      </button>
    </>
  );

  return (
    <div className={styles.page}>
      <PageHeader
        title={contract ? `Договор ${contract.number}` : 'Договор'}
        subtitle={contract ? contract.subject : 'Детали договора'}
        actions={headerActions}
      />
      {body}

      <ContractFormModal open={editing} contract={contract ?? null} onClose={() => setEditing(false)} />

      <ConfirmDialog
        open={deleting}
        title="Удалить договор?"
        message={<>Договор {contract?.number} будет удалён безвозвратно.</>}
        confirmLabel="Удалить"
        danger
        loading={deleteMutation.isPending}
        onConfirm={handleDelete}
        onClose={() => setDeleting(false)}
      />

      <ConfirmDialog
        open={activating}
        title="Активировать договор?"
        message={<>Договор {contract?.number} перейдёт в статус «Действует».</>}
        confirmLabel="Активировать"
        loading={activateMutation.isPending}
        onConfirm={handleActivate}
        onClose={() => setActivating(false)}
      />

      <ConfirmDialog
        open={terminating}
        title="Расторгнуть договор?"
        message={<>Договор {contract?.number} будет помечен как расторгнутый.</>}
        confirmLabel="Расторгнуть"
        danger
        loading={terminateMutation.isPending}
        onConfirm={handleTerminate}
        onClose={() => setTerminating(false)}
      />
    </div>
  );
}