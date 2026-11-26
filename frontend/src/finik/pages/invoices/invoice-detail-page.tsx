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
import { Tabs } from '@gravity-ui/uikit/legacy';
import type { TabsItemProps } from '@gravity-ui/uikit/legacy';
import { ArrowLeft, FileArrowDown, Pencil, Plus, TrashBin } from '@gravity-ui/icons';
import {
  INVOICE_KIND_LABELS,
  INVOICE_STATUS_LABELS,
  INVOICE_STATUS_THEMES,
  type InvoicePayment,
} from '../../entities/invoice';
import {
  useCancelInvoiceMutation,
  useDeleteInvoiceMutation,
  useInvoicePaymentsQuery,
  useInvoiceQuery,
  useSendInvoiceMutation,
} from '../../features/invoices/api/invoices-api';
import { InvoiceFormModal } from '../../features/invoices/ui/invoice-form-modal';
import { InvoicePaymentModal } from '../../features/invoices/ui/invoice-payment-modal';
import { useModuleEnabled } from '../../features/modules/ui/module-gate';
import { useGenerateDocumentMutation } from '../../features/documents/api/documents-api';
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
  currentInvoiceId,
  navigate,
  navigateToContract,
  navigateToCounterparty,
  navigateToDocument,
} from '../../app/router';
import styles from './invoice-detail-page.module.css';

function Field({ label, value }: { label: string; value: React.ReactNode }) {
  return (
    <div className={styles.field}>
      <span className={styles.fieldLabel}>{label}</span>
      <span className={styles.fieldValue}>{value}</span>
    </div>
  );
}

/** Детальный просмотр счёта и платежей по нему. */
export function InvoiceDetailPage() {
  // re-render on every hash change so the id follows the current address bar
  const [, setTick] = useState(0);
  useEffect(() => {
    const onChange = () => setTick((value) => value + 1);
    window.addEventListener('hashchange', onChange);
    return () => window.removeEventListener('hashchange', onChange);
  }, []);

  const id = currentInvoiceId();
  const documentEnabled = useModuleEnabled('document');
  const counterpartyEnabled = useModuleEnabled('counterparty');
  const contractEnabled = useModuleEnabled('contract');

  const invoiceQuery = useInvoiceQuery(id);
  const paymentsQuery = useInvoicePaymentsQuery(id);
  const deleteMutation = useDeleteInvoiceMutation();
  const sendMutation = useSendInvoiceMutation();
  const cancelMutation = useCancelInvoiceMutation();

  const [editing, setEditing] = useState(false);
  const [deleting, setDeleting] = useState(false);
  const [sending, setSending] = useState(false);
  const [cancelling, setCancelling] = useState(false);
  const [paying, setPaying] = useState(false);
  const [activeTab, setActiveTab] = useState('payments');
  const pdfMutation = useDownloadPdfMutation();
  const generateDocument = useGenerateDocumentMutation();

  const invoice = invoiceQuery.data;
  const canViewHistory = useAuthStore((s) => s.grants.settings === true);

  const tabItems: TabsItemProps[] = [
    { id: 'payments', title: 'Платежи' },
    { id: 'attachments', title: 'Вложения' },
    ...(canViewHistory ? [{ id: 'history' as const, title: 'История' }] : []),
  ];

  const paymentColumns: TableColumnConfig<InvoicePayment>[] = [
    {
      id: 'paidAt',
      name: 'Дата',
      template: (payment) => <span className={styles.date}>{formatDateRu(payment.paidAt)}</span>,
    },
    {
      id: 'amount',
      name: 'Сумма',
      align: 'end',
      template: (payment) => <span className={styles.amount}>{formatKopecks(payment.amount)}</span>,
    },
    {
      id: 'transactionId',
      name: 'Транзакция',
      template: (payment) => <span className={styles.amount}>#{payment.transactionId}</span>,
    },
  ];

  const handleDelete = () => {
    if (!invoice) return;
    const target = invoice;
    deleteMutation.mutate(target.id, {
      onSuccess: () => {
        notifySuccess('Счёт удалён', target.number);
        setDeleting(false);
        navigate('invoices');
      },
      onError: (error) => {
        notifyError('Не удалось удалить счёт', error.message);
        setDeleting(false);
      },
    });
  };

  const handleSend = () => {
    if (!invoice) return;
    const target = invoice;
    sendMutation.mutate(target.id, {
      onSuccess: () => {
        notifySuccess('Счёт отправлен', target.number);
        setSending(false);
      },
      onError: (error) => {
        notifyError('Не удалось отправить счёт', error.message);
        setSending(false);
      },
    });
  };

  const handleCancel = () => {
    if (!invoice) return;
    const target = invoice;
    cancelMutation.mutate(target.id, {
      onSuccess: () => {
        notifySuccess('Счёт отменён', target.number);
        setCancelling(false);
      },
      onError: (error) => {
        notifyError('Не удалось отменить счёт', error.message);
        setCancelling(false);
      },
    });
  };

  const handleGenerateDocument = () => {
    if (!invoice) return;
    generateDocument.mutate(
      { kind: 'upd', sourceEntityType: 'invoice', sourceEntityId: invoice.id },
      {
        onSuccess: (document) => {
          notifySuccess('Документ создан', document.number);
          navigateToDocument(document.id);
        },
        onError: (error) => notifyError('Не удалось создать документ', error.message),
      },
    );
  };

  let paymentsContent: React.ReactNode;
  if (paymentsQuery.isLoading) {
    paymentsContent = <SectionLoader />;
  } else if (paymentsQuery.isError) {
    paymentsContent = (
      <ErrorState message={paymentsQuery.error.message} onRetry={() => void paymentsQuery.refetch()} />
    );
  } else if (!paymentsQuery.data || paymentsQuery.data.length === 0) {
    paymentsContent = (
      <EmptyState title="Платежей пока нет" description="Зарегистрируйте первый платёж по счёту" />
    );
  } else {
    paymentsContent = (
      <Table
        columns={paymentColumns}
        data={paymentsQuery.data}
        getRowId={(payment) => String(payment.id)}
        width="max"
        qa="invoice-payments-table"
      />
    );
  }

  let body: React.ReactNode;
  if (id === null) {
    body = (
      <ErrorState message="Некорректный идентификатор счёта" onRetry={() => navigate('invoices')} />
    );
  } else if (invoiceQuery.isLoading) {
    body = <SectionLoader />;
  } else if (invoiceQuery.isError) {
    body = (
      <ErrorState
        message={
          invoiceQuery.error instanceof ApiError && invoiceQuery.error.status === 404
            ? 'Счёт не найден'
            : invoiceQuery.error.message
        }
        onRetry={() => void invoiceQuery.refetch()}
      />
    );
  } else if (!invoice) {
    body = <SectionLoader />;
  } else {
    const counterpartyId = invoice.counterpartyId;
    body = (
      <div className={styles.details}>
        <ContentCard className={styles.fieldsCard} ariaLabel="Реквизиты счёта">
          <div className={styles.fieldsGrid}>
            <Field label="Номер" value={invoice.number} />
            {counterpartyId !== null ? (
              <Field
                label="Контрагент"
                value={
                  counterpartyEnabled ? (
                    <button
                      type="button"
                      className={styles.link}
                      onClick={() => navigateToCounterparty(counterpartyId)}
                    >
                      {invoice.counterpartyName ?? `#${counterpartyId}`}
                    </button>
                  ) : (
                    invoice.counterpartyName ?? `#${counterpartyId}`
                  )
                }
              />
            ) : null}
            {invoice.contactId !== null ? (
              <Field
                label="Контакт"
                value={invoice.contactName ?? `#${invoice.contactId}`}
              />
            ) : null}
            <Field
              label="Договор"
              value={
                invoice.contractId !== null ? (
                  contractEnabled ? (
                    <button
                      type="button"
                      className={styles.link}
                      onClick={() => navigateToContract(invoice.contractId as number)}
                    >
                      № {invoice.contractId}
                    </button>
                  ) : (
                    `№ ${invoice.contractId}`
                  )
                ) : (
                  <Text color="secondary">—</Text>
                )
              }
            />
            <Field
              label="Направление"
              value={<Label size="m" theme={invoice.kind === 'receivable' ? 'info' : 'warning'}>{INVOICE_KIND_LABELS[invoice.kind]}</Label>}
            />
            <Field label="Статус" value={<Label size="m" theme={INVOICE_STATUS_THEMES[invoice.status]}>{INVOICE_STATUS_LABELS[invoice.status]}</Label>} />
            <Field label="Дата счёта" value={formatDateRu(invoice.issuedAt)} />
            <Field label="Срок оплаты" value={invoice.dueAt ? formatDateRu(invoice.dueAt) : <Text color="secondary">—</Text>} />
            <Field label="Сумма" value={formatKopecks(invoice.amount)} />
            <Field label="Оплачено" value={<span className={styles.paid}>{formatKopecks(invoice.paidAmount)}</span>} />
            <Field
              label="Остаток"
              value={
                invoice.outstanding > 0 ? (
                  <span className={styles.outstanding}>{formatKopecks(invoice.outstanding)}</span>
                ) : (
                  <Text color="secondary">Оплачен полностью</Text>
                )
              }
            />
            <Field label="Валюта" value={invoice.currency} />
            <Field label="Описание" value={invoice.description ?? <Text color="secondary">—</Text>} />
          </div>
        </ContentCard>

        <Tabs
          size="m"
          activeTab={activeTab}
          items={tabItems}
          onSelectTab={(tabId) => setActiveTab(tabId)}
          className={styles.tabs}
          qa="invoice-tabs"
        />

        <ContentCard
          className={styles.tableCard}
          ariaLabel={(() => {
            const title = tabItems.find((item) => item.id === activeTab)?.title;
            return typeof title === 'string' ? title : 'Данные';
          })()}
        >
          {activeTab === 'history' && id !== null ? (
            <AuditHistoryTab entityType="invoice" entityId={String(id)} />
          ) : null}
          {activeTab === 'attachments' ? <RoleAwareAttachmentsPanel entityType="invoice" entityId={id} /> : null}
          {activeTab === 'payments' ? paymentsContent : null}
        </ContentCard>
      </div>
    );
  }

  const headerActions = (
    <>
      {invoice ? (
        <>
          {invoice.status === 'draft' ? (
            <Button view="outlined" onClick={() => setSending(true)} qa="invoice-send-button">
              Отправить
            </Button>
          ) : null}
          {invoice.outstanding > 0 && invoice.status !== 'draft' && invoice.status !== 'cancelled' ? (
            <Button view="action" onClick={() => setPaying(true)} qa="invoice-pay-button">
              <Plus width={16} height={16} aria-hidden />
              Платёж
            </Button>
          ) : null}
          {invoice.status === 'draft' || invoice.status === 'sent' ? (
            <Button view="outlined" onClick={() => setCancelling(true)} qa="invoice-cancel-button">
              Отменить
            </Button>
          ) : null}
          {documentEnabled ? (
            <Button
              view="outlined"
              loading={generateDocument.isPending}
              onClick={handleGenerateDocument}
              qa="invoice-generate-document"
            >
              <FileArrowDown width={16} height={16} aria-hidden />
              Сгенерировать УПД
            </Button>
          ) : null}
          <Button
            view="outlined"
            loading={pdfMutation.isPending}
            onClick={() => {
              if (!invoice) return;
              pdfMutation.mutate({ kind: 'invoice', id: invoice.id, number: invoice.number });
            }}
            qa="invoice-pdf-button"
          >
            <FileArrowDown width={16} height={16} aria-hidden />
            PDF
          </Button>
          <Button
            view="outlined"
            loading={pdfMutation.isPending}
            onClick={() => {
              if (!invoice) return;
              pdfMutation.mutate({ kind: 'act', id: invoice.id, number: invoice.number });
            }}
            qa="invoice-act-pdf-button"
          >
            <FileArrowDown width={16} height={16} aria-hidden />
            Акт PDF
          </Button>
          <Button view="outlined" onClick={() => setEditing(true)} qa="invoice-edit-button">
            <Pencil width={16} height={16} aria-hidden />
            Изменить
          </Button>
          <Button view="outlined-danger" onClick={() => setDeleting(true)} qa="invoice-delete-button">
            <TrashBin width={16} height={16} aria-hidden />
            Удалить
          </Button>
        </>
      ) : null}
      <button type="button" className={styles.back} onClick={() => navigate('invoices')}>
        <ArrowLeft width={16} height={16} aria-hidden />
        К списку
      </button>
    </>
  );

  return (
    <div className={styles.page}>
      <PageHeader
        title={invoice ? `Счёт ${invoice.number}` : 'Счёт'}
        subtitle={invoice ? `${INVOICE_KIND_LABELS[invoice.kind]} · ${invoice.counterpartyName ?? 'контрагент'}` : 'Детали счёта'}
        actions={headerActions}
      />
      {body}

      <InvoiceFormModal open={editing} invoice={invoice ?? null} onClose={() => setEditing(false)} />
      <InvoicePaymentModal open={paying} invoice={invoice ?? null} onClose={() => setPaying(false)} />

      <ConfirmDialog
        open={deleting}
        title="Удалить счёт?"
        message={<>Счёт {invoice?.number} будет удалён безвозвратно.</>}
        confirmLabel="Удалить"
        danger
        loading={deleteMutation.isPending}
        onConfirm={handleDelete}
        onClose={() => setDeleting(false)}
      />

      <ConfirmDialog
        open={sending}
        title="Отправить счёт?"
        message={<>Счёт {invoice?.number} перейдёт в статус «Отправлен».</>}
        confirmLabel="Отправить"
        loading={sendMutation.isPending}
        onConfirm={handleSend}
        onClose={() => setSending(false)}
      />

      <ConfirmDialog
        open={cancelling}
        title="Отменить счёт?"
        message={<>Счёт {invoice?.number} будет отменён.</>}
        confirmLabel="Отменить"
        danger
        loading={cancelMutation.isPending}
        onConfirm={handleCancel}
        onClose={() => setCancelling(false)}
      />
    </div>
  );
}