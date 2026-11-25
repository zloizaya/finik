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

import { useEffect, useMemo, useState } from 'react';
import { Button, DropdownMenu, Label, Select, Table, Text, TextInput } from '@gravity-ui/uikit';
import type { DropdownMenuItem, TableColumnConfig } from '@gravity-ui/uikit';
import { EllipsisVertical, FileArrowDown, Pencil, Plus, TrashBin } from '@gravity-ui/icons';
import {
  INVOICE_KIND_LABELS,
  INVOICE_STATUS_LABELS,
  INVOICE_STATUS_THEMES,
  type Invoice,
  type InvoiceKind,
  type InvoiceStatus,
} from '../../entities/invoice';
import { isInteractiveRowClick } from '../../shared/lib/table';
import { formatKopecks } from '../../shared/lib/money';
import { formatDateRu } from '../../shared/lib/date';
import { notifyError, notifySuccess } from '../../shared/lib/toasts';
import {
  ConfirmDialog,
  ContentCard,
  DataPagination,
  EmptyState,
  ErrorState,
  LegalEntityName,
  PageHeader,
  SectionLoader,
} from '../../shared/ui';
import { usePageState } from '../../shared/lib/use-pagination';
import {
  useCancelInvoiceMutation,
  useDeleteInvoiceMutation,
  useInvoicesQuery,
  useSendInvoiceMutation,
} from '../../features/invoices/api/invoices-api';
import { InvoiceFormModal } from '../../features/invoices/ui/invoice-form-modal';
import { useLegalEntityNameMap } from '../../features/legal-entity/api/legal-entity-api';
import { useModuleEnabled } from '../../features/modules/ui/module-gate';
import { useProjectNameMap } from '../../features/projects/api/projects-api';
import { InvoicePaymentModal } from '../../features/invoices/ui/invoice-payment-modal';
import { useDownloadPdfMutation } from '../../features/pdf/api/pdf-api';
import { navigateToInvoice } from '../../app/router';
import styles from './invoices-page.module.css';

function RowActions({
  invoice,
  onEdit,
  onDelete,
  onSend,
  onCancel,
  onPayment,
  onDownloadPdf,
  onDownloadAct,
}: {
  invoice: Invoice;
  onEdit: (invoice: Invoice) => void;
  onDelete: (invoice: Invoice) => void;
  onSend: (invoice: Invoice) => void;
  onCancel: (invoice: Invoice) => void;
  onPayment: (invoice: Invoice) => void;
  onDownloadPdf: (invoice: Invoice) => void;
  onDownloadAct: (invoice: Invoice) => void;
}) {
  const items: DropdownMenuItem[] = [];
  if (invoice.status === 'draft') {
    items.push({ action: () => onSend(invoice), text: 'Отправить' });
  }
  if (invoice.outstanding > 0 && invoice.status !== 'draft' && invoice.status !== 'cancelled') {
    items.push({ action: () => onPayment(invoice), text: 'Зарегистрировать платёж' });
  }
  if (invoice.status === 'draft' || invoice.status === 'sent') {
    items.push({ action: () => onCancel(invoice), text: 'Отменить' });
  }
  items.push(
    {
      action: () => onDownloadPdf(invoice),
      text: 'Скачать PDF',
      iconStart: <FileArrowDown width={16} height={16} aria-hidden />,
    },
    {
      action: () => onDownloadAct(invoice),
      text: 'Скачать акт (PDF)',
      iconStart: <FileArrowDown width={16} height={16} aria-hidden />,
    },
    {
      action: () => onEdit(invoice),
      text: 'Изменить',
      iconStart: <Pencil width={16} height={16} aria-hidden />,
    },
    {
      action: () => onDelete(invoice),
      text: 'Удалить',
      theme: 'danger',
      iconStart: <TrashBin width={16} height={16} aria-hidden />,
    },
  );

  return (
    <DropdownMenu
      aria-label={`Действия со счётом ${invoice.number}`}
      items={items}
      switcher={
        <Button view="flat" size="s" qa={`invoice-actions-${invoice.id}`}>
          <Button.Icon>
            <EllipsisVertical width={16} height={16} aria-hidden />
          </Button.Icon>
        </Button>
      }
    />
  );
}

/** Список счетов (GET /invoices). */
export function InvoicesPage() {
  const projectEnabled = useModuleEnabled('project');
  const [kind, setKind] = useState<InvoiceKind | null>(null);
  const [status, setStatus] = useState<InvoiceStatus | null>(null);
  const [search, setSearch] = useState('');
  const [createOpen, setCreateOpen] = useState(false);
  const [editing, setEditing] = useState<Invoice | null>(null);
  const [deleting, setDeleting] = useState<Invoice | null>(null);
  const [sending, setSending] = useState<Invoice | null>(null);
  const [cancelling, setCancelling] = useState<Invoice | null>(null);
  const [paying, setPaying] = useState<Invoice | null>(null);
  const paging = usePageState();
  const resetPaging = paging.reset;

  useEffect(() => {
    resetPaging();
  }, [kind, status, resetPaging]);

  const invoicesQuery = useInvoicesQuery({
    kind,
    status,
    counterpartyId: null,
    contractId: null,
    ...paging.params,
  });
  const deleteMutation = useDeleteInvoiceMutation();
  const pdfMutation = useDownloadPdfMutation();
  const sendMutation = useSendInvoiceMutation();
  const cancelMutation = useCancelInvoiceMutation();
  const projectNames = useProjectNameMap(
    (invoicesQuery.data?.items ?? [])
      .map((invoice) => invoice.projectId)
      .filter((id): id is number => id !== null),
    projectEnabled,
  );
  const legalEntityNames = useLegalEntityNameMap(
    (invoicesQuery.data?.items ?? [])
      .map((invoice) => invoice.legalEntityId)
      .filter((id): id is number => id !== null),
  );

  /** Поиск по текущей странице: сортировка по дате идёт по данным страницы. */
  const visibleInvoices = useMemo(() => {
    const all = invoicesQuery.data?.items ?? [];
    const query = search.trim().toLowerCase();
    const filtered = query
      ? all.filter(
          (invoice) =>
            invoice.number.toLowerCase().includes(query) ||
            (invoice.counterpartyName ?? '').toLowerCase().includes(query) ||
            (invoice.contactName ?? '').toLowerCase().includes(query) ||
            (invoice.description ?? '').toLowerCase().includes(query),
        )
      : all;
    return [...filtered].sort((a, b) => (a.issuedAt === b.issuedAt ? b.id - a.id : a.issuedAt < b.issuedAt ? 1 : -1));
  }, [invoicesQuery.data, search]);

  const projectColumn: TableColumnConfig<Invoice> = {
    id: 'project',
    name: 'Проект',
    className: styles.hideMedium,
    template: (invoice) =>
      invoice.projectId !== null
        ? (projectNames.get(invoice.projectId) ?? `#${invoice.projectId}`)
        : '—',
  };

  const columns: TableColumnConfig<Invoice>[] = [
    { id: 'number', name: 'Номер', template: (invoice) => <span className={styles.number}>{invoice.number}</span> },
    {
      id: 'counterparty',
      name: 'Контрагент',
      template: (invoice) => {
        const primary = invoice.counterpartyName ?? invoice.contactName ?? '—';
        const secondary =
          invoice.counterpartyName !== null && invoice.contactName !== null
            ? invoice.contactName
            : null;
        return (
          <span className={styles.cellStack}>
            <span>{primary}</span>
            {secondary !== null ? <span className={styles.cellMeta}>{secondary}</span> : null}
          </span>
        );
      },
    },
    ...(projectEnabled ? [projectColumn] : []),
    {
      id: 'kind',
      name: 'Направление',
      template: (invoice) => <Label size="xs" theme={invoice.kind === 'receivable' ? 'info' : 'warning'}>{INVOICE_KIND_LABELS[invoice.kind]}</Label>,
    },
    {
      id: 'status',
      name: 'Статус',
      template: (invoice) => (
        <Label size="xs" theme={INVOICE_STATUS_THEMES[invoice.status]} qa={`invoice-status-${invoice.id}`}>
          {INVOICE_STATUS_LABELS[invoice.status]}
        </Label>
      ),
    },
    { id: 'issuedAt', name: 'Дата', template: (invoice) => <span className={styles.date}>{formatDateRu(invoice.issuedAt)}</span> },
    { id: 'dueAt', name: 'Срок', template: (invoice) => (invoice.dueAt ? formatDateRu(invoice.dueAt) : <Text color="secondary">—</Text>) },
    {
      id: 'legalEntityId',
      name: 'Юрлицо',
      className: styles.hideMedium,
      template: (invoice) => (
        <LegalEntityName
          legalEntityId={invoice.legalEntityId}
          name={
            invoice.legalEntityId === null
              ? null
              : legalEntityNames.get(invoice.legalEntityId)
          }
        />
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
    {
      id: 'actions',
      name: '',
      align: 'end',
      sticky: 'end',
      template: (invoice) => (
        <RowActions
          invoice={invoice}
          onEdit={setEditing}
          onDelete={setDeleting}
          onSend={setSending}
          onCancel={setCancelling}
          onPayment={setPaying}
          onDownloadPdf={(target) => pdfMutation.mutate({ kind: 'invoice', id: target.id, number: target.number })}
          onDownloadAct={(target) => pdfMutation.mutate({ kind: 'act', id: target.id, number: target.number })}
        />
      ),
    },
  ];

  const handleDelete = () => {
    if (!deleting) return;
    const target = deleting;
    deleteMutation.mutate(target.id, {
      onSuccess: () => {
        notifySuccess('Счёт удалён', target.number);
        setDeleting(null);
      },
      onError: (error) => {
        notifyError('Не удалось удалить счёт', error.message);
        setDeleting(null);
      },
    });
  };

  const handleSend = () => {
    if (!sending) return;
    const target = sending;
    sendMutation.mutate(target.id, {
      onSuccess: () => {
        notifySuccess('Счёт отправлен', target.number);
        setSending(null);
      },
      onError: (error) => {
        notifyError('Не удалось отправить счёт', error.message);
        setSending(null);
      },
    });
  };

  const handleCancel = () => {
    if (!cancelling) return;
    const target = cancelling;
    cancelMutation.mutate(target.id, {
      onSuccess: () => {
        notifySuccess('Счёт отменён', target.number);
        setCancelling(null);
      },
      onError: (error) => {
        notifyError('Не удалось отменить счёт', error.message);
        setCancelling(null);
      },
    });
  };

  const hasActiveFilters = kind !== null || status !== null || search.trim() !== '';

  let content: React.ReactNode;
  if (invoicesQuery.isLoading) {
    content = <SectionLoader />;
  } else if (invoicesQuery.isError) {
    content = <ErrorState message={invoicesQuery.error.message} onRetry={() => void invoicesQuery.refetch()} />;
  } else if (visibleInvoices.length === 0) {
    content = hasActiveFilters ? (
      <EmptyState title="Ничего не найдено" description="Попробуйте изменить фильтры" />
    ) : (
      <EmptyState
        title="Счетов пока нет"
        description="Создайте счёт на дебиторку или кредиторку"
        action={
          <Button view="action" onClick={() => setCreateOpen(true)}>
            <Plus width={16} height={16} aria-hidden />
            Новый счёт
          </Button>
        }
      />
    );
  } else {
    content = (
      <>
        <div className={styles.tableScroll}>
          <Table
            columns={columns}
            data={visibleInvoices}
            className={styles.table}
            onRowClick={(invoice, _index, event) => {
              // Клик по «…» всплывает до строки — иначе меню уводит на карточку.
              if (!isInteractiveRowClick(event)) navigateToInvoice(invoice.id);
            }}
            getRowId={(invoice) => String(invoice.id)}
            width="max"
            qa="invoices-table"
          />
        </div>
        <div className={styles.tableFooter}>
          <DataPagination page={invoicesQuery.data} onPageChange={paging.onPageChange} />
        </div>
      </>
    );
  }

  return (
    <div className={styles.page}>
      <PageHeader title="Счета" subtitle="Счета на оплату: дебиторка и кредиторка" />

      <div className={styles.toolbar} role="group" aria-label="Фильтры и действия">
        <div className={styles.searchField}>
          <TextInput
            label="Поиск"
            placeholder="Номер или контрагент"
            value={search}
            onUpdate={setSearch}
            hasClear
            qa="invoice-search"
          />
        </div>

        <div className={styles.kindField}>
          <Select
            label="Направление"
            width="max"
            value={[kind ?? 'all']}
            options={[
              { value: 'all', content: 'Все' },
              { value: 'receivable', content: 'Дебиторка' },
              { value: 'payable', content: 'Кредиторка' },
            ]}
            onUpdate={(value) => {
              const next = value[0] ?? 'all';
              setKind(next === 'all' ? null : (next as InvoiceKind));
            }}
            qa="invoice-kind-select"
          />
        </div>

        <div className={styles.statusField}>
          <Select
            label="Статус"
            width="max"
            value={[status ?? 'all']}
            options={[
              { value: 'all', content: 'Все статусы' },
              { value: 'draft', content: 'Черновик' },
              { value: 'sent', content: 'Отправлен' },
              { value: 'partially_paid', content: 'Частично оплачен' },
              { value: 'paid', content: 'Оплачен' },
              { value: 'overdue', content: 'Просрочен' },
              { value: 'cancelled', content: 'Отменён' },
            ]}
            onUpdate={(value) => {
              const next = value[0] ?? 'all';
              setStatus(next === 'all' ? null : (next as InvoiceStatus));
            }}
            qa="invoice-status-select"
          />
        </div>

        <Button
          className={styles.createButton}
          view="action"
          onClick={() => setCreateOpen(true)}
          qa="invoice-create-button"
        >
          <Plus width={16} height={16} aria-hidden />
          Новый счёт
        </Button>
      </div>

      <ContentCard className={styles.tableCard} ariaLabel="Список счетов">
        {content}
      </ContentCard>

      <InvoiceFormModal open={createOpen} invoice={null} onClose={() => setCreateOpen(false)} />
      <InvoiceFormModal open={editing !== null} invoice={editing} onClose={() => setEditing(null)} />
      <InvoicePaymentModal open={paying !== null} invoice={paying} onClose={() => setPaying(null)} />

      <ConfirmDialog
        open={deleting !== null}
        title="Удалить счёт?"
        message={<>Счёт {deleting?.number} будет удалён безвозвратно.</>}
        confirmLabel="Удалить"
        danger
        loading={deleteMutation.isPending}
        onConfirm={handleDelete}
        onClose={() => setDeleting(null)}
      />

      <ConfirmDialog
        open={sending !== null}
        title="Отправить счёт?"
        message={<>Счёт {sending?.number} перейдёт в статус «Отправлен».</>}
        confirmLabel="Отправить"
        loading={sendMutation.isPending}
        onConfirm={handleSend}
        onClose={() => setSending(null)}
      />

      <ConfirmDialog
        open={cancelling !== null}
        title="Отменить счёт?"
        message={<>Счёт {cancelling?.number} будет отменён.</>}
        confirmLabel="Отменить"
        danger
        loading={cancelMutation.isPending}
        onConfirm={handleCancel}
        onClose={() => setCancelling(null)}
      />
    </div>
  );
}