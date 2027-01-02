'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useEffect, useMemo, useState } from 'react';
import {
  Button,
  Card,
  Checkbox,
  DropdownMenu,
  Icon,
  Label,
  Pagination,
  Select,
  Table,
  Text,
  TextInput,
  Tooltip,
} from '@gravity-ui/uikit';
import type { DropdownMenuItem, TableColumnConfig } from '@gravity-ui/uikit';
import { RangeDatePicker } from '@gravity-ui/date-components';
import type { RangeValue } from '@gravity-ui/date-components';
import { isValid as isDateTimeValid } from '@gravity-ui/date-utils';
import type { DateTime } from '@gravity-ui/date-utils';
import {
  EllipsisVertical,
  Eye,
  FileArrowDown,
  Pencil,
  Plus,
  TrashBin,
  Xmark,
} from '@gravity-ui/icons';
import {
  INVOICE_KIND_LABELS,
  INVOICE_STATUS_LABELS,
  INVOICE_STATUS_THEMES,
  type Invoice,
  type InvoiceKind,
  type InvoiceStatus,
} from '../../entities/invoice';
import { useHashFilters, nextSortOrder } from '../../shared/lib/use-hash-filters';
import { isInteractiveRowClick } from '../../shared/lib/table';
import { formatKopecks } from '../../shared/lib/money';
import { formatDateRu, fromApiDate, isRangeValid, toApiDate, UI_DATE_FORMAT } from '../../shared/lib/date';
import { notifyError, notifySuccess } from '../../shared/lib/toasts';
import { errorToMessage } from '../../shared/lib/form';
import { MEDIA_MOBILE, useMediaQuery } from '../../shared/lib/use-media-query';
import {
  ConfirmDialog,
  ContentCard,
  EmptyState,
  ErrorState,
  PageHeader,
} from '../../shared/ui';
import { SortableHeader, TableSkeleton } from '../../shared/ui/data-table';
import {
  exportInvoicesCsv,
  useBulkDeleteInvoicesMutation,
  useBulkInvoiceStatusMutation,
  useCancelInvoiceMutation,
  useDeleteInvoiceMutation,
  useInvoicesQuery,
  useSendInvoiceMutation,
} from '../../features/invoices/api/invoices-api';
import { InvoiceFormModal } from '../../features/invoices/ui/invoice-form-modal';
import { InvoicePaymentModal } from '../../features/invoices/ui/invoice-payment-modal';
import { useDownloadPdfMutation } from '../../features/pdf/api/pdf-api';
import { useCounterpartiesQuery } from '../../features/counterparties/api/counterparties-api';
import { useAuthStore } from '../../features/auth/model/auth-store';
import { hasRole } from '../../shared/lib/permissions';
import { navigateToInvoice } from '../../app/router';
import {
  INVOICE_LIST_DEFAULTS,
  buildInvoiceFilterChips,
  detectInvoicePreset,
  invoiceFilterCount,
  invoicePresetRange,
  parseInvoiceListState,
  type InvoiceListState,
} from '../../features/invoices/model/invoice-list-model';
import styles from './invoices-page.module.css';

function useRoutePermission(route: string): boolean {
  const roles = useAuthStore((state) => state.roles);
  const permissions = useAuthStore((state) => state.permissions);
  return hasRole({ roles }, 'admin') || permissions.includes(route);
}

const POLICY_OPTIONS = [
  { value: 'all', content: 'Все' },
  { value: 'receivable', content: 'Дебиторка' },
  { value: 'payable', content: 'Кредиторка' },
];

const STATUS_OPTIONS = [
  { value: 'all', content: 'Все статусы' },
  ...Object.entries(INVOICE_STATUS_LABELS).map(([value, content]) => ({ value, content })),
];

function stop(event: React.MouseEvent | React.SyntheticEvent) {
  event.stopPropagation();
}

function IconAction({
  label,
  icon,
  onClick,
  disabled,
  disabledReason,
  qa,
}: {
  label: string;
  icon: typeof Eye;
  onClick: () => void;
  disabled?: boolean;
  disabledReason?: string;
  qa: string;
}) {
  const button = (
    <Button
      view="flat"
      size="s"
      onClick={(event) => {
        event.stopPropagation();
        onClick();
      }}
      disabled={disabled}
      aria-label={label}
      qa={qa}
    >
      <Button.Icon>
        <Icon data={icon} size={16} aria-hidden />
      </Button.Icon>
    </Button>
  );
  return disabled && disabledReason ? (
    <Tooltip content={disabledReason}>
      <span tabIndex={0}>{button}</span>
    </Tooltip>
  ) : (
    <Tooltip content={label}>{button}</Tooltip>
  );
}

function InvoiceRowActions({
  invoice,
  onEdit,
  onDelete,
  onSend,
  onCancel,
  onPayment,
  onDownloadPdf,
  onDownloadAct,
  onOpen,
}: {
  invoice: Invoice;
  onEdit: (invoice: Invoice) => void;
  onDelete: (invoice: Invoice) => void;
  onSend: (invoice: Invoice) => void;
  onCancel: (invoice: Invoice) => void;
  onPayment: (invoice: Invoice) => void;
  onDownloadPdf: (invoice: Invoice) => void;
  onDownloadAct: (invoice: Invoice) => void;
  onOpen: (invoice: Invoice) => void;
}) {
  const canView = useRoutePermission('invoice/view');
  const canEdit = useRoutePermission('invoice/update');
  const canPay = useRoutePermission('invoice/payments');
  const canSend = useRoutePermission('invoice/send');
  const canCancel = useRoutePermission('invoice/cancel');
  const canDelete = useRoutePermission('invoice/delete');
  const canPdf = useRoutePermission('invoice/pdf');
  const canAct = useRoutePermission('invoice/act-pdf');

  const editable = invoice.status !== 'paid' && invoice.status !== 'cancelled';
  const canPayNow = invoice.outstanding > 0 && invoice.status !== 'draft' && invoice.status !== 'cancelled';
  const canSendNow = invoice.status === 'draft';
  const canCancelNow = invoice.status === 'draft' || invoice.status === 'sent';
  const canDeleteNow = invoice.paidAmount === 0;

  const menuItems: DropdownMenuItem[] = [
    {
      action: () => onPayment(invoice),
      text: 'Принять оплату',
      disabled: !canPay || !canPayNow,
    },
    {
      action: () => onSend(invoice),
      text: 'Отправить',
      disabled: !canSend || !canSendNow,
    },
    {
      action: () => onCancel(invoice),
      text: 'Отменить',
      disabled: !canCancel || !canCancelNow,
    },
    {
      action: () => onDownloadAct(invoice),
      text: 'Скачать акт (PDF)',
      disabled: !canAct,
    },
    {
      action: () => onDownloadPdf(invoice),
      text: 'Скачать PDF',
      disabled: !canPdf,
    },
    {
      action: () => onDelete(invoice),
      text: 'Удалить',
      theme: 'danger',
      disabled: !canDelete || !canDeleteNow,
    },
  ];

  return (
    <div className={styles.rowActions} onClick={stop}>
      <IconAction
        label={canView ? 'Открыть' : 'Открыть (нет прав)'}
        icon={Eye}
        onClick={() => onOpen(invoice)}
        disabled={!canView}
        disabledReason="Недостаточно прав для просмотра счёта"
        qa={`invoice-open-${invoice.id}`}
      />
      <IconAction
        label="Редактировать"
        icon={Pencil}
        onClick={() => onEdit(invoice)}
        disabled={!canEdit || !editable}
        disabledReason={!canEdit ? 'Недостаточно прав для редактирования' : 'Оплаченный или отменённый счёт нельзя изменить'}
        qa={`invoice-edit-${invoice.id}`}
      />
      <IconAction
        label="Принять оплату"
        icon={FileArrowDown}
        onClick={() => onPayment(invoice)}
        disabled={!canPay || !canPayNow}
        disabledReason={!canPay ? 'Недостаточно прав для приёма оплаты' : 'Оплата недоступна для этого статуса или счёт полностью оплачен'}
        qa={`invoice-pay-${invoice.id}`}
      />
      <DropdownMenu
        aria-label={`Действия со счётом ${invoice.number}`}
        items={menuItems}
        switcher={
          <Button view="flat" size="s" qa={`invoice-actions-${invoice.id}`}>
            <Button.Icon>
              <Icon data={EllipsisVertical} size={16} aria-hidden />
            </Button.Icon>
          </Button>
        }
      />
    </div>
  );
}

/** Список счетов (GET /invoices). */
export function InvoicesPage() {
  const isMobile = useMediaQuery(MEDIA_MOBILE);
  const [state, update] = useHashFilters<InvoiceListState>(
    INVOICE_LIST_DEFAULTS,
    parseInvoiceListState,
  );
  const activeFilterCount = invoiceFilterCount(state);
  const hasActiveFilters = activeFilterCount > 0;

  const [searchInput, setSearchInput] = useState(state.q);
  const [selectedIds, setSelectedIds] = useState<Set<number>>(new Set());

  useEffect(() => {
    const timer = window.setTimeout(() => {
      const nextQuery = searchInput.trim();
      if (nextQuery !== state.q) {
        setSelectedIds(new Set());
        update({ q: nextQuery, page: 1 });
      }
    }, 300);
    return () => window.clearTimeout(timer);
  }, [searchInput, state.q, update]);

  const [filtersOpen, setFiltersOpen] = useState(false);
  const [createOpen, setCreateOpen] = useState(false);
  const [editing, setEditing] = useState<Invoice | null>(null);
  const [deleting, setDeleting] = useState<Invoice | null>(null);
  const [sending, setSending] = useState<Invoice | null>(null);
  const [cancelling, setCancelling] = useState<Invoice | null>(null);
  const [paying, setPaying] = useState<Invoice | null>(null);
  const [bulkDeleteOpen, setBulkDeleteOpen] = useState(false);
  const [exporting, setExporting] = useState(false);

  const invoicesQuery = useInvoicesQuery({
    q: state.q,
    kind: state.kind || null,
    status: state.status || null,
    counterpartyId: state.counterpartyId,
    contractId: null,
    from: state.from || undefined,
    to: state.to || undefined,
    sort: state.sort,
    order: state.order,
    page: state.page,
    perPage: state.perPage,
  });
  const deleteMutation = useDeleteInvoiceMutation();
  const sendMutation = useSendInvoiceMutation();
  const cancelMutation = useCancelInvoiceMutation();
  const bulkStatusMutation = useBulkInvoiceStatusMutation();
  const bulkDeleteMutation = useBulkDeleteInvoicesMutation();
  const pdfMutation = useDownloadPdfMutation();

  const counterpartiesQuery = useCounterpartiesQuery({ page: 1, perPage: 100 });
  const counterpartyOptions = useMemo(
    () => [
      { value: '', content: 'Все контрагенты' },
      ...(counterpartiesQuery.data?.items ?? []).map((item) => ({
        value: String(item.id),
        content: item.name,
      })),
    ],
    [counterpartiesQuery.data],
  );
  const counterpartyName = useMemo(
    () =>
      state.counterpartyId === null
        ? null
        : counterpartiesQuery.data?.items.find((item) => item.id === state.counterpartyId)?.name ?? null,
    [counterpartiesQuery.data, state.counterpartyId],
  );

  const invoices = invoicesQuery.data?.items ?? [];
  const pageIds = invoices.map((item) => item.id);
  const allPageSelected = pageIds.length > 0 && pageIds.every((id) => selectedIds.has(id));
  const somePageSelected = pageIds.some((id) => selectedIds.has(id));

  const updateState = (patch: Partial<InvoiceListState>) => {
    setSelectedIds(new Set());
    update({ ...patch, page: patch.page ?? 1 });
  };

  const resetAll = () => {
    setSearchInput('');
    update({
      q: '',
      kind: '',
      status: '',
      counterpartyId: null,
      from: '',
      to: '',
      page: 1,
    });
    setSelectedIds(new Set());
  };

  const resetAction = hasActiveFilters ? (
    <Button view="outlined" size="m" onClick={resetAll} qa="invoices-reset-empty">
      Сбросить фильтры
    </Button>
  ) : undefined;

  const toggleSelectAll = () => {
    setSelectedIds((current) => {
      const next = new Set(current);
      if (allPageSelected) pageIds.forEach((id) => next.delete(id));
      else pageIds.forEach((id) => next.add(id));
      return next;
    });
  };

  const toggleRow = (id: number) => {
    setSelectedIds((current) => {
      const next = new Set(current);
      if (next.has(id)) next.delete(id);
      else next.add(id);
      return next;
    });
  };

  const rangePickerValue = useMemo<{ start: DateTime; end: DateTime } | null>(() => {
    if (!state.from || !state.to) return null;
    const start = fromApiDate(state.from);
    const end = fromApiDate(state.to);
    return start && end ? { start, end } : null;
  }, [state.from, state.to]);

  const handleRangeUpdate = (value: RangeValue<DateTime> | null) => {
    const start = value?.start && isDateTimeValid(value.start) ? toApiDate(value.start) : null;
    const end = value?.end && isDateTimeValid(value.end) ? toApiDate(value.end) : null;
    if (!start || !end) {
      updateState({ from: '', to: '' });
      return;
    }
    if (!isRangeValid(start, end)) return;
    updateState({ from: start, to: end });
  };

  const handleSort = (field: string) => {
    const next = nextSortOrder(
      state.sort,
      state.order,
      field,
      field === 'issuedAt' || field === 'amount' ? 'desc' : 'asc',
    );
    updateState({ sort: next.sort, order: next.order });
  };

  const sortHeader = (label: string, field: string, align: 'start' | 'end' = 'start') => (
    <SortableHeader
      label={label}
      field={field}
      sort={state.sort}
      order={state.order}
      onSort={handleSort}
      align={align}
    />
  );

  const canCreate = useRoutePermission('invoice/create');
  const canExportRoute = useRoutePermission('invoice/export');
  const canIndexRoute = useRoutePermission('invoice/index');
  const canBulkStatusRoute = useRoutePermission('invoice/bulk-status');
  const canSendRoute = useRoutePermission('invoice/send');
  const canBulkDeleteRoute = useRoutePermission('invoice/bulk-delete');
  const canDeleteRoute = useRoutePermission('invoice/delete');
  const canExport = canExportRoute || canIndexRoute;
  const canBulkStatus = canBulkStatusRoute || canSendRoute;
  const canBulkDelete = canBulkDeleteRoute || canDeleteRoute;

  const handleExport = async (ids?: number[]) => {
    try {
      setExporting(true);
      await exportInvoicesCsv(
        {
          kind: state.kind || null,
          status: state.status || null,
          counterpartyId: state.counterpartyId,
          q: state.q,
          from: state.from || undefined,
          to: state.to || undefined,
          sort: state.sort,
          order: state.order,
        },
        ids,
      );
      notifySuccess('Экспорт CSV', ids && ids.length > 0 ? `Выгружено счетов: ${ids.length}` : 'Файл сформирован');
    } catch (error) {
      notifyError('Не удалось экспортировать счета', errorToMessage(error));
    } finally {
      setExporting(false);
    }
  };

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

  const handleBulkStatus = (status: 'sent' | 'cancelled') => {
    const ids = Array.from(selectedIds);
    if (ids.length === 0) return;
    bulkStatusMutation.mutate(
      { ids, status },
      {
        onSuccess: (result) => {
          if (result.applied > 0) {
            notifySuccess('Статусы обновлены', `Изменено счетов: ${result.applied}${result.skipped ? `, пропущено: ${result.skipped}` : ''}`);
          } else {
            notifyError('Статусы не изменены', result.errors[0]?.message ?? 'Нет подходящих счетов');
          }
          setSelectedIds(new Set());
        },
        onError: (error) => notifyError('Не удалось изменить статусы', errorToMessage(error)),
      },
    );
  };

  const handleBulkDelete = () => {
    const ids = Array.from(selectedIds);
    if (ids.length === 0) return;
    bulkDeleteMutation.mutate(ids, {
      onSuccess: (result) => {
        if (result.deleted > 0) {
          notifySuccess('Счета удалены', `Удалено: ${result.deleted}${result.skipped ? `, пропущено: ${result.skipped}` : ''}`);
        } else {
          notifyError('Счета не удалены', result.errors[0]?.message ?? 'Нет доступных счетов');
        }
        setSelectedIds(new Set());
        setBulkDeleteOpen(false);
      },
      onError: (error) => {
        notifyError('Не удалось удалить счета', errorToMessage(error));
        setBulkDeleteOpen(false);
      },
    });
  };

  const canOpen = useRoutePermission('invoice/view');
  const columns: TableColumnConfig<Invoice>[] = [
    {
      id: 'select',
      name: () => (
        <span onClick={stop}>
          <Checkbox
            checked={allPageSelected}
            indeterminate={somePageSelected && !allPageSelected}
            onUpdate={toggleSelectAll}
            aria-label="Выбрать все счета на странице"
            qa="invoices-select-all"
          />
        </span>
      ),
      width: 44,
      template: (invoice) => (
        <span onClick={stop}>
          <Checkbox
            checked={selectedIds.has(invoice.id)}
            onUpdate={() => toggleRow(invoice.id)}
            aria-label={`Выбрать счёт ${invoice.number}`}
            qa={`invoice-select-${invoice.id}`}
          />
        </span>
      ),
    },
    {
      id: 'number',
      name: () => sortHeader('Номер', 'number'),
      template: (invoice) => (
        <span className={styles.numberCell}>
          <span className={styles.number}>{invoice.number}</span>
          {invoice.description ? <span className={styles.cellMeta}>{invoice.description}</span> : null}
        </span>
      ),
    },
    {
      id: 'issuedAt',
      name: () => sortHeader('Дата', 'issuedAt'),
      template: (invoice) => <span className={styles.date}>{formatDateRu(invoice.issuedAt)}</span>,
    },
    {
      id: 'kind',
      name: 'Направление',
      template: (invoice) => (
        <Label theme={invoice.kind === 'receivable' ? 'info' : 'warning'} size="xs">
          {INVOICE_KIND_LABELS[invoice.kind]}
        </Label>
      ),
    },
    {
      id: 'counterparty',
      name: 'Контрагент',
      template: (invoice) => {
        const primary = invoice.counterpartyName ?? invoice.contactName ?? '—';
        const secondary =
          invoice.counterpartyName !== null && invoice.contactName !== null ? invoice.contactName : null;
        return (
          <Tooltip content={primary}>
            <span className={styles.cellStack} tabIndex={0}>
              <span className={styles.counterpartyPrimary}>{primary}</span>
              {secondary ? <span className={styles.cellMeta}>{secondary}</span> : null}
            </span>
          </Tooltip>
        );
      },
    },
    {
      id: 'amount',
      name: () => sortHeader('Сумма', 'amount', 'end'),
      align: 'end',
      template: (invoice) => (
        <span className={styles.amount}>{formatKopecks(invoice.amount)}</span>
      ),
    },
    {
      id: 'status',
      name: () => sortHeader('Статус', 'status'),
      template: (invoice) => (
        <Label theme={INVOICE_STATUS_THEMES[invoice.status]} size="xs" qa={`invoice-status-${invoice.id}`}>
          {INVOICE_STATUS_LABELS[invoice.status]}
        </Label>
      ),
    },
    {
      id: 'due',
      name: () => sortHeader('Срок оплаты / остаток', 'dueAt', 'end'),
      align: 'end',
      template: (invoice) => (
        <span className={styles.dueCell}>
          <span>{invoice.dueAt ? `до ${formatDateRu(invoice.dueAt)}` : 'Срок не задан'}</span>
          <span className={styles.dueOutstanding}>
            {invoice.outstanding > 0 ? `Остаток: ${formatKopecks(invoice.outstanding)}` : 'Оплачен'}
          </span>
        </span>
      ),
    },
    {
      id: 'actions',
      name: 'Действия',
      align: 'end',
      sticky: 'end',
      template: (invoice) => (
        <InvoiceRowActions
          invoice={invoice}
          onOpen={(target) => navigateToInvoice(target.id)}
          onEdit={setEditing}
          onDelete={setDeleting}
          onSend={setSending}
          onCancel={setCancelling}
          onPayment={setPaying}
          onDownloadPdf={(target) => pdfMutation.mutate({ kind: 'invoice', id: target.id, number: target.number, date: target.issuedAt })}
          onDownloadAct={(target) => pdfMutation.mutate({ kind: 'act', id: target.id, number: target.number, date: target.issuedAt })}
        />
      ),
    },
  ];

  const chipNames = { counterpartyName };
  const chips = buildInvoiceFilterChips(state, chipNames);
  const isEmptyUnfiltered =
    !invoicesQuery.isLoading &&
    !invoicesQuery.isError &&
    invoicesQuery.data?.total === 0 &&
    !hasActiveFilters;
  const hideHeaderCreate = isEmptyUnfiltered;

  let content: React.ReactNode;
  if (invoicesQuery.isLoading) {
    content = <TableSkeleton rows={6} columns={7} label="Загрузка счетов" />;
  } else if (invoicesQuery.isError) {
    content = (
      <ErrorState message={errorToMessage(invoicesQuery.error)} onRetry={() => void invoicesQuery.refetch()} />
    );
  } else if (invoices.length === 0) {
    content = hasActiveFilters ? (
      <EmptyState
        title="Ничего не найдено"
        description="По выбранным фильтрам счетов нет. Измените условия поиска или сбросьте фильтры."
        action={resetAction}
      />
    ) : (
      <EmptyState
        title="Счетов пока нет"
        description="Создайте первый счёт на дебиторку или кредиторку."
        action={
          canCreate ? (
            <Button view="action" size="m" onClick={() => setCreateOpen(true)} qa="invoices-empty-create">
              <Button.Icon><Icon data={Plus} size={16} aria-hidden /></Button.Icon>
              Новый счёт
            </Button>
          ) : undefined
        }
      />
    );
  } else if (isMobile) {
    content = (
      <div className={styles.mobileCards} data-qa="invoices-cards">
        {invoices.map((invoice) => (
          <Card key={invoice.id} view="raised" className={styles.mobileCard}>
            <div className={styles.mobileCardHead}>
              <span className={styles.number}>{invoice.number}</span>
              <div className={styles.mobileBadges}>
                <Label theme={invoice.kind === 'receivable' ? 'info' : 'warning'} size="xs">
                  {INVOICE_KIND_LABELS[invoice.kind]}
                </Label>
                <Label theme={INVOICE_STATUS_THEMES[invoice.status]} size="xs" qa={`invoice-mobile-status-${invoice.id}`}>
                  {INVOICE_STATUS_LABELS[invoice.status]}
                </Label>
              </div>
            </div>
            <div className={styles.mobileRow}>
              <span>Контрагент</span>
              <span>{invoice.counterpartyName ?? invoice.contactName ?? '—'}</span>
            </div>
            <div className={styles.mobileRow}>
              <span>Дата</span>
              <span>{formatDateRu(invoice.issuedAt)}</span>
            </div>
            <div className={styles.mobileRow}>
              <span>Сумма</span>
              <span className={styles.amount}>{formatKopecks(invoice.amount)}</span>
            </div>
            <div className={styles.mobileRow}>
              <span>Срок / остаток</span>
              <span>
                {invoice.dueAt ? formatDateRu(invoice.dueAt) : '—'}
                {invoice.outstanding > 0 ? ` · ${formatKopecks(invoice.outstanding)}` : ' · оплачен'}
              </span>
            </div>
            <div className={styles.mobileActions}>
              <InvoiceRowActions
                invoice={invoice}
                onOpen={(target) => navigateToInvoice(target.id)}
                onEdit={setEditing}
                onDelete={setDeleting}
                onSend={setSending}
                onCancel={setCancelling}
                onPayment={setPaying}
                onDownloadPdf={(target) => pdfMutation.mutate({ kind: 'invoice', id: target.id, number: target.number, date: target.issuedAt })}
                onDownloadAct={(target) => pdfMutation.mutate({ kind: 'act', id: target.id, number: target.number, date: target.issuedAt })}
              />
            </div>
          </Card>
        ))}
      </div>
    );
  } else {
    content = (
      <div className={styles.tableScroll} data-qa="invoices-table-scroll">
        <Table
          columns={columns}
          data={invoices}
          className={styles.table}
          onRowClick={(invoice, _index, event) => {
            if (!isInteractiveRowClick(event) && canOpen) navigateToInvoice(invoice.id);
          }}
          getRowId={(invoice) => String(invoice.id)}
          width="max"
          qa="invoices-table"
        />
      </div>
    );
  }

  const pageData = invoicesQuery.data;
  const start = pageData ? (pageData.page - 1) * pageData.perPage + 1 : 0;
  const end = pageData ? Math.min(pageData.page * pageData.perPage, pageData.total) : 0;
  const showPagination = Boolean(pageData && pageData.total > pageData.perPage && pageData.pages > 1);

  const periodPreset = detectInvoicePreset(state.from, state.to);

  return (
    <div className={styles.page}>
      <PageHeader
        title="Счета"
        subtitle="Счета на оплату: дебиторка и кредиторка"
        actions={
          <div className={styles.headerActions}>
            {canExport ? (
              <Button view="outlined" size="m" loading={exporting} onClick={() => void handleExport()} qa="invoices-export">
                Экспорт
              </Button>
            ) : null}
            <Button
              view="outlined"
              size="m"
              onClick={() => {
                window.location.hash = '#/settings?tab=numbering';
              }}
              qa="invoices-numbering-link"
            >
              Настройки нумерации
            </Button>
            {canCreate && !hideHeaderCreate ? (
              <Button view="action" size="m" onClick={() => setCreateOpen(true)} qa="invoice-create-button">
                <Button.Icon><Icon data={Plus} size={16} aria-hidden /></Button.Icon>
                Новый счёт
              </Button>
            ) : null}
          </div>
        }
      />

      <Card view="raised" className={styles.filtersCard} qa="invoices-filters">
        <div className={styles.filtersHeader}>
          <div className={styles.filtersTitleRow}>
            <Text as="h2" variant="subheader-2">Фильтры</Text>
            <Label theme={activeFilterCount > 0 ? 'info' : 'normal'} size="s" qa="invoices-active-count">
              Активно: {activeFilterCount}
            </Label>
          </div>
          <div className={styles.filtersHeaderActions}>
            {isMobile ? (
              <Button view="flat" size="s" onClick={() => setFiltersOpen((open) => !open)} aria-expanded={filtersOpen} qa="invoices-filters-toggle">
                {filtersOpen ? 'Скрыть фильтры' : 'Показать фильтры'}
              </Button>
            ) : null}
            <Tooltip content={hasActiveFilters ? 'Сбросить все фильтры' : 'Все фильтры уже сброшены'}>
              <span tabIndex={hasActiveFilters ? undefined : 0}>
                <Button view="flat" size="s" onClick={resetAll} disabled={!hasActiveFilters} qa="invoices-reset-filters">
                  Сбросить все
                </Button>
              </span>
            </Tooltip>
          </div>
        </div>

        {chips.length > 0 ? (
          <div className={styles.chips} data-qa="invoices-chips">
            {chips.map((chip) => (
              <Button
                key={chip.key}
                view="flat"
                size="s"
                className={styles.chip}
                onClick={() => {
                  if (chip.key === 'q') setSearchInput('');
                  update({ ...chip.patch, page: 1 });
                }}
                aria-label={`Убрать фильтр: ${chip.label}`}
                qa={`invoices-chip-${chip.key}`}
              >
                <span>{chip.label}</span>
                <Icon data={Xmark} size={12} aria-hidden />
              </Button>
            ))}
          </div>
        ) : null}

        <div className={isMobile && !filtersOpen ? `${styles.filtersGrid} ${styles.filtersGridHidden}` : styles.filtersGrid}>
          <div className={styles.filterField}>
            <span className={styles.filterLabel}>Поиск</span>
            <TextInput
              placeholder="Номер, контрагент или описание"
              value={searchInput}
              onUpdate={setSearchInput}
              hasClear
              qa="invoice-search"
            />
          </div>
          <div className={styles.filterField}>
            <span className={styles.filterLabel}>Направление</span>
            <Select
              width="max"
              value={[state.kind || 'all']}
              options={POLICY_OPTIONS}
              onUpdate={(values) => {
                const next = values[0] ?? 'all';
                updateState({ kind: next === 'all' ? '' : (next as InvoiceKind) });
              }}
              qa="invoice-kind-select"
            />
          </div>
          <div className={styles.filterField}>
            <span className={styles.filterLabel}>Статус</span>
            <Select
              width="max"
              value={[state.status || 'all']}
              options={STATUS_OPTIONS}
              onUpdate={(values) => {
                const next = values[0] ?? 'all';
                updateState({ status: next === 'all' ? '' : (next as InvoiceStatus) });
              }}
              qa="invoice-status-select"
            />
          </div>
          <div className={styles.filterField}>
            <span className={styles.filterLabel}>Контрагент</span>
            <Select
              width="max"
              filterable
              value={[state.counterpartyId === null ? '' : String(state.counterpartyId)]}
              options={counterpartyOptions}
              onUpdate={(values) => {
                const next = values[0] ?? '';
                updateState({ counterpartyId: next === '' ? null : Number(next) });
              }}
              qa="invoice-counterparty-select"
            />
          </div>
          <div className={styles.filterField}>
            <span className={styles.filterLabel}>Период</span>
            <div className={styles.presetGroup} data-qa="invoice-period-presets">
              {(['month', 'quarter', 'year'] as const).map((preset) => (
                <Button
                  key={preset}
                  view="flat"
                  size="s"
                  className={periodPreset === preset ? `${styles.presetButton} ${styles.presetActive}` : styles.presetButton}
                  onClick={() => updateState(invoicePresetRange(preset))}
                  qa={`invoice-preset-${preset}`}
                >
                  {preset === 'month' ? 'Месяц' : preset === 'quarter' ? 'Квартал' : 'Год'}
                </Button>
              ))}
            </div>
            <RangeDatePicker
              value={rangePickerValue}
              onUpdate={handleRangeUpdate}
              format={UI_DATE_FORMAT}
              aria-label="Период"
            />
          </div>
        </div>
      </Card>

      {selectedIds.size > 0 ? (
        <Card view="raised" className={styles.bulkBar} qa="invoices-bulk-bar">
          <Text variant="body-2">Выбрано: {selectedIds.size}</Text>
          <div className={styles.bulkActions}>
            {canBulkStatus ? (
              <DropdownMenu
                aria-label="Изменить статус выбранных счетов"
                items={[
                  { action: () => handleBulkStatus('sent'), text: 'Отправить' },
                  { action: () => handleBulkStatus('cancelled'), text: 'Отменить' },
                ]}
                switcher={
                  <Button view="outlined" size="s" qa="invoices-bulk-status">
                    Изменить статус
                  </Button>
                }
              />
            ) : null}
            {canExport ? (
              <Button view="outlined" size="s" onClick={() => void handleExport(Array.from(selectedIds))} qa="invoices-bulk-export">
                Экспорт выбранных
              </Button>
            ) : null}
            {canBulkDelete ? (
              <Button view="outlined-danger" size="s" onClick={() => setBulkDeleteOpen(true)} qa="invoices-bulk-delete">
                <Button.Icon><Icon data={TrashBin} size={16} aria-hidden /></Button.Icon>
                Удалить
              </Button>
            ) : null}
          </div>
        </Card>
      ) : null}

      <ContentCard className={styles.tableCard} ariaLabel="Список счетов">
        {content}
        {showPagination && pageData ? (
          <div className={styles.paginationFooter} data-qa="invoices-pagination">
            <span className={styles.paginationRange}>
              Показано {start}–{end} из {pageData.total}
            </span>
            <Pagination
              page={pageData.page}
              pageSize={pageData.perPage}
              total={pageData.total}
              pageSizeOptions={[20, 50, 100, 200]}
              onUpdate={(page, perPage) => update({ page, perPage })}
              size="m"
            />
          </div>
        ) : null}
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
      <ConfirmDialog
        open={bulkDeleteOpen}
        title="Удалить выбранные счета?"
        message={<>Будет удалено счетов: {selectedIds.size}. Счета с платежами будут пропущены.</>}
        confirmLabel="Удалить"
        danger
        loading={bulkDeleteMutation.isPending}
        onConfirm={handleBulkDelete}
        onClose={() => setBulkDeleteOpen(false)}
        qa="invoices-bulk-delete-confirm"
      />
    </div>
  );
}
