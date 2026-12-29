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

import { useEffect, useState, type ComponentProps, type KeyboardEvent, type ReactNode } from 'react';
import { Button, DropdownMenu, Label, Skeleton, Text, Tooltip } from '@gravity-ui/uikit';
import type { DropdownMenuItem } from '@gravity-ui/uikit';
import {
  ArrowLeft,
  Copy,
  EllipsisVertical,
  FileArrowDown,
  FileText,
  Pencil,
  Plus,
} from '@gravity-ui/icons';
import {
  INVOICE_KIND_LABELS,
  INVOICE_STATUS_LABELS,
  INVOICE_STATUS_THEMES,
  type InvoiceStatus,
} from '../../entities/invoice';
import { ApiError } from '../../shared/api/http-client';
import { formatDateRu, formatDateTimeRu, today } from '../../shared/lib/date';
import { useHashFilters } from '../../shared/lib/use-hash-filters';
import { PERMISSIONS, usePermission } from '../../shared/lib/permissions';
import { notifyError, notifySuccess, notifySuccessLink } from '../../shared/lib/toasts';
import {
  ConfirmDialog,
  ContentCard,
  EmptyState,
  ErrorState,
  LegalEntityName,
} from '../../shared/ui';
import { TableSkeleton } from '../../shared/ui/data-table';
import { AuditHistoryTab } from '../../features/audit/ui/audit-history-tab';
import { RoleAwareAttachmentsPanel } from '../../features/attachments/ui/attachments-panel';
import { useGenerateDocumentMutation } from '../../features/documents/api/documents-api';
import {
  useCancelInvoiceMutation,
  useDeleteInvoiceMutation,
  useInvoiceQuery,
  useSendInvoiceMutation,
} from '../../features/invoices/api/invoices-api';
import {
  INVOICE_TAB_DEFAULTS,
  DEFAULT_INVOICE_DETAIL_TAB,
  canEditInvoice,
  invoiceHeaderActionGate,
  invoiceOverdueDays,
  invoiceTabsForPermissions,
  isInvoiceOverdue,
  parseInvoiceTabFilters,
  tabTitle,
  type InvoiceDetailTab,
  type InvoicePermissionSet,
} from '../../features/invoices/model/invoice-detail-model';
import { InvoiceDocumentsTab } from '../../features/invoices/ui/invoice-documents-tab';
import { InvoiceFormModal } from '../../features/invoices/ui/invoice-form-modal';
import { InvoicePaymentModal } from '../../features/invoices/ui/invoice-payment-modal';
import { InvoicePaymentsTab } from '../../features/invoices/ui/invoice-payments-tab';
import { InvoicePositionsTab } from '../../features/invoices/ui/invoice-positions-tab';
import { InvoiceSummary } from '../../features/invoices/ui/invoice-summary';
import { useModuleEnabled } from '../../features/modules/ui/module-gate';
import { useDownloadPdfMutation } from '../../features/pdf/api/pdf-api';
import { useProjectNameMap } from '../../features/projects/api/projects-api';
import {
  currentInvoiceId,
  navigate,
  navigateToContract,
  navigateToCounterparty,
  navigateToDeal,
  navigateToProject,
} from '../../app/router';
import styles from './invoice-detail-page.module.css';

function CopyButton({ text, label, qa }: { text: string; label: string; qa?: string }) {
  const handleCopy = async () => {
    try {
      if (typeof navigator === 'undefined' || !navigator.clipboard) {
        throw new Error('Clipboard unavailable');
      }
      await navigator.clipboard.writeText(text);
      notifySuccess('Скопировано', text);
    } catch {
      notifyError('Не удалось скопировать', text);
    }
  };

  return (
    <Tooltip content={label} disablePortal>
      <Button
        type="button"
        view="flat"
        size="s"
        aria-label={label}
        onClick={() => void handleCopy()}
        qa={qa}
      >
        <Button.Icon>
          <Copy width={14} height={14} aria-hidden />
        </Button.Icon>
      </Button>
    </Tooltip>
  );
}

function EllipsisText({ text }: { text: string }) {
  return (
    <Tooltip content={text} disablePortal>
      <span className={styles.ellipsisText} title={text}>
        {text}
      </span>
    </Tooltip>
  );
}

function DetailField({
  label,
  children,
  copyText,
  copyLabel,
  qa,
}: {
  label: string;
  children: ReactNode;
  copyText?: string;
  copyLabel?: string;
  qa?: string;
}) {
  return (
    <div className={styles.field} data-qa={qa}>
      <dt className={styles.fieldLabel}>{label}</dt>
      <dd className={styles.fieldValue}>
        <span className={styles.fieldValueText}>{children}</span>
        {copyText ? (
          <CopyButton
            text={copyText}
            label={copyLabel ?? `Скопировать поле «${label}»`}
            qa={qa ? `${qa}-copy` : undefined}
          />
        ) : null}
      </dd>
    </div>
  );
}

function GuardedButton({
  disabledReason,
  disabled,
  children,
  ...rest
}: ComponentProps<typeof Button> & { disabledReason?: string | null }) {
  const button = (
    <Button {...rest} disabled={disabled || Boolean(disabledReason)}>
      {children}
    </Button>
  );
  if (!disabledReason) return button;
  return (
    <Tooltip content={disabledReason} disablePortal>
      <span className={styles.disabledWrap} tabIndex={0}>
        {button}
      </span>
    </Tooltip>
  );
}

function statusLabel(status: InvoiceStatus): string {
  return INVOICE_STATUS_LABELS[status];
}

function InvoicePageSkeleton() {
  return (
    <div className={styles.page} role="status" aria-busy="true" aria-label="Загрузка счёта" data-qa="invoice-detail-skeleton">
      <div className={styles.skeletonHeader}>
        <Skeleton height={16} width={180} />
        <div className={styles.titleRow}>
          <Skeleton height={32} width={240} />
          <Skeleton height={24} width={110} />
        </div>
        <Skeleton height={16} width={220} />
      </div>
      <div className={styles.kpiSkeletonGrid}>
        {Array.from({ length: 4 }, (_, index) => (
          <div key={index} className={styles.kpiSkeletonCard}>
            <Skeleton height={14} width="45%" />
            <Skeleton height={24} width="70%" />
            <Skeleton height={12} width="55%" />
          </div>
        ))}
      </div>
      <div className={styles.contentGrid}>
      <ContentCard className={styles.detailsCard}>
        <div className={styles.detailsSkeletonGrid}>
          {Array.from({ length: 8 }, (_, index) => (
            <div key={index} className={styles.detailsSkeletonField}>
              <Skeleton height={12} width={90} />
              <Skeleton height={18} width={150} />
            </div>
          ))}
        </div>
      </ContentCard>
      <div className={styles.tabsColumn}>
        <Skeleton height={40} width={360} />
        <ContentCard className={styles.tabCard}>
          <TableSkeleton rows={5} columns={5} label="Загрузка данных счёта" />
        </ContentCard>
      </div>
      </div>
      <span className={styles.srOnly}>Загрузка счёта</span>
    </div>
  );
}

/** Карточка счёта: сводка, реквизиты, позиции со скидками, платежи, документы, вложения и история. */
export function InvoiceDetailPage() {
  // re-render on every hash change so the id and tab follow the address bar
  const [, setTick] = useState(0);
  useEffect(() => {
    const onChange = () => setTick((value) => value + 1);
    window.addEventListener('hashchange', onChange);
    return () => window.removeEventListener('hashchange', onChange);
  }, []);

  const id = currentInvoiceId();
  const [tabFilters, updateTabFilters] = useHashFilters(
    INVOICE_TAB_DEFAULTS,
    parseInvoiceTabFilters,
  );

  const counterpartyEnabled = useModuleEnabled('counterparty');
  const contactEnabled = useModuleEnabled('contact');
  const contractEnabled = useModuleEnabled('contract');
  const projectEnabled = useModuleEnabled('project');
  const dealEnabled = useModuleEnabled('deal');
  const documentEnabled = useModuleEnabled('document');
  const vatEnabled = useModuleEnabled('vat');

  const canUpdate = usePermission(PERMISSIONS.invoiceUpdate);
  const canDelete = usePermission(PERMISSIONS.invoiceDelete);
  const canSend = usePermission(PERMISSIONS.invoiceSend);
  const canCancel = usePermission(PERMISSIONS.invoiceCancel);
  const canPay = usePermission(PERMISSIONS.invoicePayments);
  const canPdf = usePermission(PERMISSIONS.invoicePdf);
  const canActPdf = usePermission(PERMISSIONS.invoiceActPdf);
  const canGenerateDocument = usePermission(PERMISSIONS.documentGenerate);
  const canContractPdf = usePermission(PERMISSIONS.contractPdf);
  const canViewVat = usePermission(PERMISSIONS.vatInvoiceIndex);
  const canReplaceItems = usePermission(PERMISSIONS.invoiceItemReplace);
  const canEditPositions = canUpdate && canReplaceItems;
  const canViewHistory = usePermission(PERMISSIONS.auditHistory);

  const invoiceQuery = useInvoiceQuery(id);
  const invoice = invoiceQuery.data ?? null;

  const projectId = invoice?.projectId ?? null;
  const projectNames = useProjectNameMap(
    projectId !== null ? [projectId] : [],
    projectEnabled && projectId !== null,
  );

  const deleteMutation = useDeleteInvoiceMutation();
  const sendMutation = useSendInvoiceMutation();
  const cancelMutation = useCancelInvoiceMutation();
  const pdfMutation = useDownloadPdfMutation();
  const generateDocumentMutation = useGenerateDocumentMutation();

  const [editing, setEditing] = useState(false);
  const [paying, setPaying] = useState(false);
  const [deleting, setDeleting] = useState(false);
  const [sending, setSending] = useState(false);
  const [cancelling, setCancelling] = useState(false);
  const [descriptionExpandedForId, setDescriptionExpandedForId] = useState<number | null>(null);
  const [positionsDirty, setPositionsDirty] = useState(false);
  const [pendingTab, setPendingTab] = useState<InvoiceDetailTab | null>(null);
  const [pendingLeave, setPendingLeave] = useState(false);

  const visibleTabs = invoiceTabsForPermissions(canViewHistory);
  const requestedTab = tabFilters.tab;
  const activeTab = visibleTabs.includes(requestedTab)
    ? requestedTab
    : DEFAULT_INVOICE_DETAIL_TAB;

  useEffect(() => {
    if (tabFilters.tab !== activeTab) {
      updateTabFilters({ tab: activeTab });
    }
  }, [tabFilters.tab, activeTab, updateTabFilters]);

  const requestTab = (nextTab: InvoiceDetailTab) => {
    if (nextTab === activeTab) return;
    if (positionsDirty && activeTab === 'positions') {
      setPendingTab(nextTab);
      return;
    }
    updateTabFilters({ tab: nextTab });
  };

  const confirmTabSwitch = () => {
    if (!pendingTab) return;
    const nextTab = pendingTab;
    setPendingTab(null);
    setPositionsDirty(false);
    updateTabFilters({ tab: nextTab });
  };

  const requestLeave = () => {
    if (positionsDirty) {
      setPendingLeave(true);
      return;
    }
    navigate('invoices');
  };

  const handleTabKeyDown = (event: KeyboardEvent<HTMLButtonElement>, index: number) => {
    let nextIndex = index;
    if (event.key === 'ArrowRight' || event.key === 'ArrowDown') {
      nextIndex = (index + 1) % visibleTabs.length;
    } else if (event.key === 'ArrowLeft' || event.key === 'ArrowUp') {
      nextIndex = (index - 1 + visibleTabs.length) % visibleTabs.length;
    } else if (event.key === 'Home') {
      nextIndex = 0;
    } else if (event.key === 'End') {
      nextIndex = visibleTabs.length - 1;
    } else {
      return;
    }
    event.preventDefault();
    const nextTab = visibleTabs[nextIndex];
    requestTab(nextTab);
    if (!(positionsDirty && activeTab === 'positions')) {
      document.getElementById(`invoice-tab-${nextTab}`)?.focus();
    }
  };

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
        const message =
          error instanceof ApiError && error.status === 409
            ? 'По счёту есть связанные платежи — удалить его нельзя.'
            : error.message;
        notifyError('Не удалось удалить счёт', message);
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
        const message =
          error instanceof ApiError && error.status === 409
            ? 'Счёт нельзя отменить: уже есть оплата или счёт закрыт.'
            : error.message;
        notifyError('Не удалось отменить счёт', message);
        setCancelling(false);
      },
    });
  };

  const successDocsLink = invoice
    ? { label: 'Документы счёта', href: `#/invoices/${invoice.id}?tab=documents` }
    : undefined;

  const downloadInvoicePdf = () => {
    if (!invoice) return;
    pdfMutation.mutate({
      kind: 'invoice',
      id: invoice.id,
      number: invoice.number,
      ...(successDocsLink ? { successLink: successDocsLink } : {}),
    });
  };

  const downloadActPdf = () => {
    if (!invoice) return;
    pdfMutation.mutate({
      kind: 'act',
      id: invoice.id,
      number: invoice.number,
      ...(successDocsLink ? { successLink: successDocsLink } : {}),
    });
  };

  const downloadContractPdf = () => {
    if (!invoice || invoice.contractId === null) return;
    pdfMutation.mutate({
      kind: 'contract',
      id: invoice.contractId,
      number: `contract-${invoice.contractId}`,
      ...(successDocsLink ? { successLink: successDocsLink } : {}),
    });
  };

  const generateUpd = () => {
    if (!invoice) return;
    generateDocumentMutation.mutate(
      { kind: 'upd', sourceEntityType: 'invoice', sourceEntityId: invoice.id },
      {
        onSuccess: (document) => {
          notifySuccessLink('УПД сформирован', `Документ ${document.number}`, {
            label: 'Открыть документ',
            href: `#/documents/${document.id}`,
          });
        },
        onError: (error) => notifyError('Не удалось сформировать УПД', error.message),
      },
    );
  };

  if (id === null) {
    return (
      <div className={styles.page} data-qa="invoice-detail-page">
        <EmptyState
          icon={<FileText width={40} height={40} aria-hidden />}
          title="Счёт не найден"
          description="Некорректный идентификатор счёта в адресе."
          action={
            <Button view="action" onClick={() => navigate('invoices')}>
              К списку счетов
            </Button>
          }
        />
      </div>
    );
  }

  if (invoiceQuery.isLoading) {
    return <InvoicePageSkeleton />;
  }

  if (invoiceQuery.isError) {
    const notFound = invoiceQuery.error instanceof ApiError && invoiceQuery.error.status === 404;
    if (notFound) {
      return (
        <div className={styles.page} data-qa="invoice-detail-page">
          <EmptyState
            icon={<FileText width={40} height={40} aria-hidden />}
            title="Счёт не найден"
            description="Возможно, счёт был удалён или ссылка устарела."
            action={
              <Button view="action" onClick={() => navigate('invoices')}>
                К списку счетов
              </Button>
            }
          />
        </div>
      );
    }
    return (
      <div className={styles.page} data-qa="invoice-detail-page">
        <ErrorState
          message={`Не удалось загрузить счёт: ${invoiceQuery.error.message}`}
          onRetry={() => void invoiceQuery.refetch()}
        />
      </div>
    );
  }

  if (!invoice) {
    return <InvoicePageSkeleton />;
  }

  const isOverdue = isInvoiceOverdue(invoice);
  const overdueDays = invoiceOverdueDays(invoice, today());
  const permissions: InvoicePermissionSet = {
    update: canUpdate,
    delete: canDelete,
    send: canSend,
    cancel: canCancel,
    pay: canPay,
  };
  const sendGate = invoiceHeaderActionGate(invoice, 'send', permissions);
  const cancelGate = invoiceHeaderActionGate(invoice, 'cancel', permissions);
  const payGate = invoiceHeaderActionGate(invoice, 'pay', permissions);
  const editGate = invoiceHeaderActionGate(invoice, 'edit', permissions);
  const deleteGate = invoiceHeaderActionGate(invoice, 'delete', permissions);

  const hasAnyDocPermission =
    canPdf || canActPdf || canGenerateDocument || canViewVat || canContractPdf;
  const contractItemDisabledReason =
    invoice.contractId === null
      ? 'К счёту не привязан договор'
      : !contractEnabled
        ? 'Модуль договоров отключён'
        : !canContractPdf
          ? 'Недостаточно прав для скачивания PDF договора'
          : null;

  const docMenuItems: DropdownMenuItem[] = [
    {
      text: 'Скачать счёт (PDF)',
      disabled: !canPdf,
      title: canPdf ? undefined : 'Недостаточно прав для скачивания PDF счёта',
      action: downloadInvoicePdf,
      qa: 'invoice-menu-pdf',
    },
    {
      text: 'Скачать акт (PDF)',
      disabled: !canActPdf,
      title: canActPdf ? undefined : 'Недостаточно прав для скачивания PDF акта',
      action: downloadActPdf,
      qa: 'invoice-menu-act',
    },
    {
      text: 'Сформировать УПД',
      disabled: !canGenerateDocument || !documentEnabled,
      title:
        !documentEnabled
          ? 'Модуль документов отключён'
          : !canGenerateDocument
            ? 'Недостаточно прав для формирования документов'
            : undefined,
      action: generateUpd,
      qa: 'invoice-menu-upd',
    },
    {
      text: 'Счёт-фактура',
      disabled: !vatEnabled || !canViewVat,
      title:
        !vatEnabled
          ? 'Модуль НДС отключён'
          : !canViewVat
            ? 'Недостаточно прав для счетов-фактур'
            : undefined,
      action: () => requestTab('documents'),
      qa: 'invoice-menu-vat',
    },
    {
      text: 'Договор',
      disabled: contractItemDisabledReason !== null,
      title: contractItemDisabledReason ?? undefined,
      action: downloadContractPdf,
      qa: 'invoice-menu-contract',
    },
  ];

  const overflowItems: DropdownMenuItem[] = [];
  if (cancelGate.visible) {
    overflowItems.push({
      text: 'Отменить счёт',
      disabled: cancelGate.disabled,
      title: cancelGate.reason ?? undefined,
      action: () => setCancelling(true),
      qa: 'invoice-cancel-button',
    });
  }
  overflowItems.push({
    text: 'Удалить счёт',
    theme: 'danger',
    disabled: deleteGate.disabled,
    title: deleteGate.reason ?? undefined,
    action: () => setDeleting(true),
    qa: 'invoice-delete-button',
  });

  const description = invoice.description?.trim() ?? '';
  const descriptionLong = description.length > 260 || description.split('\n').length > 4;
  const descriptionExpanded = descriptionExpandedForId === invoice.id;

  const counterpartyName =
    invoice.counterpartyName ?? (invoice.counterpartyId !== null ? `#${invoice.counterpartyId}` : '—');
  const contactName =
    invoice.contactName ?? (invoice.contactId !== null ? `#${invoice.contactId}` : '—');
  const projectName =
    invoice.projectId !== null
      ? (projectNames.get(invoice.projectId) ?? `#${invoice.projectId}`)
      : null;
  const departmentName =
    invoice.departmentName ??
    (invoice.departmentId !== null && invoice.departmentId !== undefined
      ? `#${invoice.departmentId}`
      : null);

  return (
    <div className={styles.page} data-qa="invoice-detail-page">
      <nav className={styles.breadcrumbs} aria-label="Хлебные крошки" data-qa="invoice-breadcrumbs">
        <a
          href="#/invoices"
          className={styles.breadcrumbLink}
          onClick={(event) => {
            if (positionsDirty) {
              event.preventDefault();
              requestLeave();
            }
          }}
        >
          Счета
        </a>
        <span className={styles.breadcrumbSeparator} aria-hidden>
          /
        </span>
        <span className={styles.breadcrumbCurrent} aria-current="page">
          Счёт {invoice.number}
        </span>
      </nav>

      <header className={styles.header}>
        <div className={styles.headerText}>
          <div className={styles.titleRow}>
            <h1 className={styles.title}>Счёт {invoice.number}</h1>
            <Label
              size="m"
              theme={INVOICE_STATUS_THEMES[invoice.status]}
              data-qa="invoice-status-badge"
            >
              {statusLabel(invoice.status)}
            </Label>
            <Label size="m" theme={invoice.kind === 'receivable' ? 'info' : 'warning'}>
              {INVOICE_KIND_LABELS[invoice.kind]}
            </Label>
          </div>
          <div className={styles.metaLine}>
            <span>
              {counterpartyName}
              {invoice.contactId !== null && invoice.counterpartyId !== null
                ? ` · ${contactName}`
                : ''}
            </span>
            <span aria-hidden>·</span>
            <span>от {formatDateRu(invoice.issuedAt)}</span>
            {isOverdue ? (
              <>
                <span aria-hidden>·</span>
                <span className={styles.overdueText}>
                  просрочен на {overdueDays} дн.
                </span>
              </>
            ) : null}
          </div>
        </div>

        <div className={styles.actions}>
          <Button
            view="flat"
            onClick={requestLeave}
            qa="invoice-back-button"
          >
            <Button.Icon>
              <ArrowLeft width={16} height={16} aria-hidden />
            </Button.Icon>
            К списку
          </Button>

          {sendGate.visible ? (
            <GuardedButton
              view="outlined"
              disabledReason={sendGate.disabled ? sendGate.reason : null}
              loading={sendMutation.isPending}
              onClick={() => setSending(true)}
              qa="invoice-send-button"
            >
              Отправить
            </GuardedButton>
          ) : null}

          {payGate.visible ? (
            <GuardedButton
              view="action"
              disabledReason={payGate.disabled ? payGate.reason : null}
              onClick={() => setPaying(true)}
              qa="invoice-pay-button"
            >
              <Plus width={16} height={16} aria-hidden />
              Принять оплату
            </GuardedButton>
          ) : null}

          <Tooltip
            content="Недостаточно прав для работы с документами"
            disablePortal
            disabled={hasAnyDocPermission}
          >
            <span className={styles.disabledWrap}>
              <DropdownMenu
                items={docMenuItems}
                disabled={!hasAnyDocPermission}
                switcher={
                  <Button
                    view="outlined"
                    disabled={!hasAnyDocPermission}
                    qa="invoice-documents-button"
                  >
                    <Button.Icon>
                      <FileArrowDown width={16} height={16} aria-hidden />
                    </Button.Icon>
                    Документы
                  </Button>
                }
              />
            </span>
          </Tooltip>

          {editGate.visible ? (
            <GuardedButton
              view="outlined"
              disabledReason={editGate.disabled ? editGate.reason : null}
              onClick={() => setEditing(true)}
              qa="invoice-edit-button"
            >
              <Pencil width={16} height={16} aria-hidden />
              Изменить
            </GuardedButton>
          ) : null}

          <DropdownMenu
            items={overflowItems}
            switcher={
              <Button
                view="flat"
                aria-label="Дополнительные действия со счётом"
                qa="invoice-actions-button"
              >
                <Button.Icon>
                  <EllipsisVertical width={16} height={16} aria-hidden />
                </Button.Icon>
              </Button>
            }
          />
        </div>
      </header>

      <InvoiceSummary invoice={invoice} />

      <div className={styles.contentGrid}>
      <ContentCard className={styles.detailsCard} ariaLabel="Реквизиты счёта">
        <dl className={styles.fieldsGrid}>
          <DetailField
            label="Номер"
            copyText={invoice.number}
            copyLabel="Скопировать номер счёта"
            qa="invoice-detail-number"
          >
            <span className={styles.numberValue}>{invoice.number}</span>
          </DetailField>
          <DetailField
            label="Дата счёта"
            copyText={formatDateRu(invoice.issuedAt)}
            copyLabel="Скопировать дату счёта"
            qa="invoice-detail-issued-at"
          >
            {formatDateRu(invoice.issuedAt)}
          </DetailField>
          <DetailField label="Срок оплаты" qa="invoice-detail-due-at">
            {invoice.dueAt ? (
              <span className={isOverdue ? styles.overdueText : undefined}>
                {formatDateRu(invoice.dueAt)}
                {isOverdue ? ` · просрочено на ${overdueDays} дн.` : ''}
              </span>
            ) : (
              <Text color="secondary">—</Text>
            )}
          </DetailField>
          <DetailField label="Контрагент" qa="invoice-detail-counterparty">
            {invoice.counterpartyId !== null ? (
              counterpartyEnabled ? (
                <button
                  type="button"
                  className={styles.link}
                  onClick={() => navigateToCounterparty(invoice.counterpartyId as number)}
                >
                  <EllipsisText text={counterpartyName} />
                </button>
              ) : (
                <EllipsisText text={counterpartyName} />
              )
            ) : (
              <EllipsisText text={contactEnabled ? contactName : '—'} />
            )}
          </DetailField>
          {invoice.contactId !== null && invoice.counterpartyId !== null ? (
            <DetailField label="Контакт" qa="invoice-detail-contact">
              <EllipsisText text={contactName} />
            </DetailField>
          ) : null}
          <DetailField label="Договор" qa="invoice-detail-contract">
            {invoice.contractId !== null ? (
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
            )}
          </DetailField>
          {invoice.dealId !== null && invoice.dealId !== undefined ? (
            <DetailField label="Сделка" qa="invoice-detail-deal">
              {dealEnabled ? (
                <button
                  type="button"
                  className={styles.link}
                  onClick={() => navigateToDeal(invoice.dealId as number)}
                >
                  Сделка #{invoice.dealId}
                </button>
              ) : (
                `Сделка #${invoice.dealId}`
              )}
            </DetailField>
          ) : null}
          {projectName !== null ? (
            <DetailField label="Проект" qa="invoice-detail-project">
              {projectEnabled && invoice.projectId !== null ? (
                <button
                  type="button"
                  className={styles.link}
                  onClick={() => navigateToProject(invoice.projectId as number)}
                >
                  <EllipsisText text={projectName} />
                </button>
              ) : (
                <EllipsisText text={projectName} />
              )}
            </DetailField>
          ) : null}
          {departmentName !== null ? (
            <DetailField label="Подразделение" qa="invoice-detail-department">
              <EllipsisText text={departmentName} />
            </DetailField>
          ) : null}
          <DetailField label="Юрлицо" qa="invoice-detail-legal-entity">
            <LegalEntityName legalEntityId={invoice.legalEntityId} />
          </DetailField>
          <DetailField label="Валюта" qa="invoice-detail-currency">
            {invoice.currency}
          </DetailField>
          <DetailField label="Направление" qa="invoice-detail-kind">
            <Label size="s" theme={invoice.kind === 'receivable' ? 'info' : 'warning'}>
              {INVOICE_KIND_LABELS[invoice.kind]}
            </Label>
          </DetailField>
          <DetailField label="Статус" qa="invoice-detail-status">
            <Label size="s" theme={INVOICE_STATUS_THEMES[invoice.status]}>
              {statusLabel(invoice.status)}
            </Label>
          </DetailField>
          <DetailField label="Дата создания" qa="invoice-detail-created-at">
            {formatDateTimeRu(invoice.createdAt.replace('T', ' '))}
          </DetailField>
        </dl>
        <div className={styles.descriptionBlock}>
          <span className={styles.fieldLabel}>Описание</span>
          {description ? (
            <>
              <div
                className={
                  descriptionLong && !descriptionExpanded
                    ? `${styles.descriptionText} ${styles.descriptionClamped}`
                    : styles.descriptionText
                }
                data-qa="invoice-description"
              >
                {description}
              </div>
              {descriptionLong ? (
                <Button
                  view="flat"
                  size="s"
                  onClick={() =>
                    setDescriptionExpandedForId(descriptionExpanded ? null : invoice.id)
                  }
                  aria-expanded={descriptionExpanded}
                  qa="invoice-description-toggle"
                >
                  {descriptionExpanded ? 'Свернуть' : 'Показать полностью'}
                </Button>
              ) : null}
            </>
          ) : (
            <Text color="secondary">—</Text>
          )}
        </div>
      </ContentCard>

      <div className={styles.tabsColumn}>
      <div className={styles.tabsWrap}>
        <div
          className={styles.tabs}
          role="tablist"
          aria-label="Разделы счёта"
          data-qa="invoice-tabs"
        >
          {visibleTabs.map((tab, index) => {
            const active = activeTab === tab;
            return (
              <button
                key={tab}
                id={`invoice-tab-${tab}`}
                type="button"
                role="tab"
                aria-selected={active}
                aria-controls={`invoice-panel-${tab}`}
                tabIndex={active ? 0 : -1}
                className={active ? `${styles.tab} ${styles.tabActive}` : styles.tab}
                onClick={() => requestTab(tab)}
                onKeyDown={(event) => handleTabKeyDown(event, index)}
                data-qa={`invoice-tab-${tab}`}
              >
                {tabTitle(tab)}
              </button>
            );
          })}
        </div>
      </div>

      <ContentCard className={styles.tabCard}>
        <div
          key={`${invoice.id}-${activeTab}`}
          id={`invoice-panel-${activeTab}`}
          role="tabpanel"
          aria-labelledby={`invoice-tab-${activeTab}`}
          tabIndex={0}
          className={styles.tabPanel}
        >
          {activeTab === 'positions' ? (
            <InvoicePositionsTab
              invoice={invoice}
              canEdit={canEditPositions && canEditInvoice(invoice)}
              readOnlyReason={
                !canEditPositions
                  ? 'Недостаточно прав для редактирования позиций и скидок счёта.'
                  : 'Оплаченный или отменённый счёт нельзя редактировать.'
              }
              onDirtyChange={setPositionsDirty}
            />
          ) : null}
          {activeTab === 'payments' ? (
            <InvoicePaymentsTab
              invoice={invoice}
              canPay={canPay}
              payDisabledReason="Недостаточно прав для приёма оплаты"
              onPay={() => setPaying(true)}
            />
          ) : null}
          {activeTab === 'documents' ? <InvoiceDocumentsTab invoice={invoice} /> : null}
          {activeTab === 'attachments' ? (
            <RoleAwareAttachmentsPanel entityType="invoice" entityId={invoice.id} />
          ) : null}
          {activeTab === 'history' ? (
            <div className={styles.historyWrap}>
              <AuditHistoryTab entityType="invoice" entityId={String(invoice.id)} />
            </div>
          ) : null}
        </div>
      </ContentCard>
      </div>
      </div>

      <InvoiceFormModal open={editing} invoice={invoice} onClose={() => setEditing(false)} />
      <InvoicePaymentModal open={paying} invoice={invoice} onClose={() => setPaying(false)} />

      <ConfirmDialog
        open={deleting}
        title="Удалить счёт?"
        message={
          <>
            Счёт {invoice.number} будет удалён безвозвратно.
            <br />
            <br />
            Если по счёту есть связанные платежи, удаление будет отклонено. Вложения счёта будут
            удалены, а сформированные документы и счета-фактуры останутся в своих реестрах.
          </>
        }
        confirmLabel="Удалить"
        danger
        loading={deleteMutation.isPending}
        onConfirm={handleDelete}
        onClose={() => setDeleting(false)}
      />

      <ConfirmDialog
        open={sending}
        title="Отправить счёт?"
        message={<>Счёт {invoice.number} перейдёт в статус «Отправлен».</>}
        confirmLabel="Отправить"
        loading={sendMutation.isPending}
        onConfirm={handleSend}
        onClose={() => setSending(false)}
      />

      <ConfirmDialog
        open={cancelling}
        title="Отменить счёт?"
        message={
          <>
            Счёт {invoice.number} будет отменён. Отменить действие нельзя; оплатить отменённый счёт
            невозможно.
          </>
        }
        confirmLabel="Отменить счёт"
        danger
        loading={cancelMutation.isPending}
        onConfirm={handleCancel}
        onClose={() => setCancelling(false)}
      />

      <ConfirmDialog
        open={pendingTab !== null}
        title="Не сохранять изменения?"
        message="В позициях счёта есть несохранённые изменения. При переходе на другую вкладку они будут потеряны."
        confirmLabel="Не сохранять"
        cancelLabel="Остаться"
        danger
        onConfirm={confirmTabSwitch}
        onClose={() => setPendingTab(null)}
        qa="invoice-unsaved-tab-dialog"
      />

      <ConfirmDialog
        open={pendingLeave}
        title="Покинуть карточку счёта?"
        message="В позициях счёта есть несохранённые изменения. Они будут потеряны."
        confirmLabel="Покинуть"
        cancelLabel="Остаться"
        danger
        onConfirm={() => {
          setPendingLeave(false);
          setPositionsDirty(false);
          navigate('invoices');
        }}
        onClose={() => setPendingLeave(false)}
        qa="invoice-unsaved-leave-dialog"
      />
    </div>
  );
}
