'use client';

import { useMemo, useState } from 'react';
import type { ComponentProps } from 'react';
import { Button, DropdownMenu, Label, Tooltip } from '@gravity-ui/uikit';
import type { DropdownMenuItem } from '@gravity-ui/uikit';
import { FileText, Plus } from '@gravity-ui/icons';
import {
  DOCUMENT_KIND_LABELS,
  DOCUMENT_STATUS_LABELS,
  type Document,
  type DocumentKind,
  type DocumentStatus,
} from '../../../entities/document';
import type { Invoice } from '../../../entities/invoice';
import {
  VAT_INVOICE_KIND_LABELS,
  VAT_INVOICE_STATUS_LABELS,
  VAT_INVOICE_STATUS_THEMES,
  type VatInvoice,
} from '../../../entities/vat-invoice';
import { formatDateRu } from '../../../shared/lib/date';
import { formatKopecks } from '../../../shared/lib/money';
import { PERMISSIONS, usePermission } from '../../../shared/lib/permissions';
import { notifyError, notifySuccessLink } from '../../../shared/lib/toasts';
import { MAX_PER_PAGE } from '../../../shared/api/pagination';
import { navigateToDocument } from '../../../app/router';
import { useModuleEnabled } from '../../modules/ui/module-gate';
import { RoleAwareAttachmentsPanel } from '../../attachments/ui/attachments-panel';
import { useGenerateDocumentMutation, useDocumentsQuery } from '../../documents/api/documents-api';
import { useDownloadPdfMutation, type PdfDocumentKind } from '../../pdf/api/pdf-api';
import { useVatInvoicesQuery } from '../api/vat-invoices-api';
import { AppDialog, ConfirmDialog } from '../../../shared/ui/app-dialog';
import { CreateVatInvoiceDialog } from './create-vat-invoice-dialog';
import styles from './invoice-documents-tab.module.css';

type GuardedButtonProps = ComponentProps<typeof Button> & {
  disabledReason?: string;
};

function GuardedButton({ disabledReason, disabled, ...props }: GuardedButtonProps) {
  const button = (
    <Button {...props} disabled={disabled || Boolean(disabledReason)} />
  );

  if (!disabledReason) {
    return button;
  }

  return (
    <Tooltip content={disabledReason}>
      <span className={styles.disabledWrap}>{button}</span>
    </Tooltip>
  );
}

const DOCUMENT_STATUS_THEMES: Record<DocumentStatus, 'normal' | 'info' | 'success' | 'utility'> = {
  draft: 'normal',
  ready: 'info',
  signed: 'success',
  archived: 'utility',
};

const DOCUMENT_GENERATE_KINDS: Array<{ kind: DocumentKind; label: string; lowerLabel: string }> = [
  { kind: 'invoice', label: 'Счёт', lowerLabel: 'счёт' },
  { kind: 'act', label: 'Акт', lowerLabel: 'акт' },
  { kind: 'upd', label: 'УПД', lowerLabel: 'УПД' },
  { kind: 'contract', label: 'Договор', lowerLabel: 'договор' },
];

const VAT_MENU_LABEL = 'Счёт-фактура';

function errorText(error: unknown, fallback: string): string {
  if (error && typeof error === 'object' && 'message' in error) {
    const message = (error as { message?: unknown }).message;
    if (typeof message === 'string' && message.trim() !== '') {
      return message;
    }
  }

  return fallback;
}

interface GenerateDocumentMenuProps {
  items: DropdownMenuItem[];
  disabledReason?: string;
  pending: boolean;
  view?: ComponentProps<typeof Button>['view'];
  size?: ComponentProps<typeof Button>['size'];
  qa: string;
}

function GenerateDocumentMenu({
  items,
  disabledReason,
  pending,
  view = 'action',
  size = 'm',
  qa,
}: GenerateDocumentMenuProps) {
  const switcher = (
    <Button
      view={view}
      size={size}
      loading={pending}
      disabled={Boolean(disabledReason) || pending || items.length === 0}
      qa={qa}
    >
      <Button.Icon>
        <Plus width={16} height={16} aria-hidden />
      </Button.Icon>
      Сформировать документ
    </Button>
  );

  return (
    <DropdownMenu
      items={items}
      switcher={
        disabledReason ? (
          <Tooltip content={disabledReason}>
            <span className={styles.disabledWrap}>{switcher}</span>
          </Tooltip>
        ) : (
          switcher
        )
      }
    />
  );
}

function documentPdfKind(document: Document): PdfDocumentKind {
  if (document.kind === 'invoice') {
    return 'invoice';
  }
  if (document.kind === 'act') {
    return 'act';
  }

  return 'document';
}

interface InvoiceDocumentsTabProps {
  invoice: Invoice;
  showUploads?: boolean;
  rootQa?: string;
}

export function InvoiceDocumentsTab({
  invoice,
  showUploads = true,
  rootQa = 'invoice-documents-tab',
}: InvoiceDocumentsTabProps) {
  const canInvoicePdf = usePermission(PERMISSIONS.invoicePdf);
  const canActPdf = usePermission(PERMISSIONS.invoiceActPdf);
  const canViewDocuments = usePermission(PERMISSIONS.documentIndex);
  const canViewDocument = usePermission(PERMISSIONS.documentView);
  const canDocumentPdf = usePermission(PERMISSIONS.documentPdf);
  const canGenerateDocument = usePermission(PERMISSIONS.documentGenerate);
  const canViewVat = usePermission(PERMISSIONS.vatInvoiceIndex);
  const canCreateVat = usePermission(PERMISSIONS.vatInvoiceCreate);
  const canVatPdf = usePermission(PERMISSIONS.vatInvoicePdf);

  const documentModuleEnabled = useModuleEnabled('document');
  const vatModuleEnabled = useModuleEnabled('vat');

  const documentsEnabled = documentModuleEnabled && canViewDocuments;
  const vatEnabled = vatModuleEnabled && canViewVat;

  const docsByQuery = useDocumentsQuery(
    { invoiceId: invoice.id, perPage: MAX_PER_PAGE },
    { enabled: documentsEnabled, silentForbidden: true },
  );
  const docsByContract = useDocumentsQuery(
    { contractId: invoice.contractId, q: '', perPage: MAX_PER_PAGE },
    { enabled: documentsEnabled && invoice.contractId !== null, silentForbidden: true },
  );
  const vatQuery = useVatInvoicesQuery(
    { counterpartyId: invoice.counterpartyId, perPage: MAX_PER_PAGE },
    { enabled: vatEnabled, silentForbidden: true },
  );

  const pdfMutation = useDownloadPdfMutation();
  const generateMutation = useGenerateDocumentMutation();

  const [generatingKind, setGeneratingKind] = useState<DocumentKind | null>(null);
  const [vatDialogOpen, setVatDialogOpen] = useState(false);
  const [vatDetails, setVatDetails] = useState<VatInvoice | null>(null);
  const [regenerateTarget, setRegenerateTarget] = useState<{
    kind: DocumentKind;
    label: string;
  } | null>(null);

  const documents = useMemo(() => {
    const merged = new Map<number, Document>();

    for (const document of [
      ...(docsByQuery.data?.items ?? []),
      ...(docsByContract.data?.items ?? []),
    ]) {
      if (
        document.invoiceId === invoice.id ||
        (document.sourceEntityType === 'invoice' && document.sourceEntityId === invoice.id)
      ) {
        merged.set(document.id, document);
      }
    }

    return Array.from(merged.values()).sort((left, right) => left.id - right.id);
  }, [docsByQuery.data, docsByContract.data, invoice.id]);

  const linkedVatInvoices = useMemo(
    () =>
      (vatQuery.data?.items ?? [])
        .filter((item) => item.invoiceId === invoice.id)
        .sort((left, right) => left.id - right.id),
    [vatQuery.data, invoice.id],
  );

  const rows = useMemo(
    () => [
      ...documents.map((document) => ({ type: 'document' as const, document })),
      ...linkedVatInvoices.map((vatInvoice) => ({ type: 'vat' as const, vatInvoice })),
    ],
    [documents, linkedVatInvoices],
  );

  const documentsLoading =
    documentsEnabled &&
    (docsByQuery.isLoading || (invoice.contractId !== null && docsByContract.isLoading));
  const vatLoading = vatEnabled && vatQuery.isLoading;
  const rowsLoading = documentsLoading || vatLoading;

  const documentsError = documentsEnabled
    ? docsByQuery.error ?? (invoice.contractId !== null ? docsByContract.error : null)
    : null;
  const vatError = vatEnabled ? vatQuery.error : null;

  const documentsGenerateDisabledReason = !documentModuleEnabled
    ? 'Модуль документов отключён'
    : !canGenerateDocument
      ? 'Недостаточно прав для формирования документов'
      : undefined;

  const vatRecipientMissing = invoice.counterpartyId === null && invoice.contactId === null;
  const vatCreateDisabledReason = !canCreateVat
    ? 'Недостаточно прав для создания счёта-фактуры'
    : undefined;
  const vatItemDisabled = Boolean(vatCreateDisabledReason) || vatRecipientMissing;

  const existingDocumentKinds = useMemo(
    () => new Set(documents.map((document) => document.kind)),
    [documents],
  );

  const hasVisibleSources = documentsEnabled || vatEnabled;
  const combinedEmpty =
    hasVisibleSources &&
    !rowsLoading &&
    !documentsError &&
    !vatError &&
    rows.length === 0;

  const successLink = {
    label: 'Документы счёта',
    href: `#/invoices/${invoice.id}?tab=documents`,
  };

  const templateRequired = pdfMutation.data?.result === 'template-required';

  const pdfLoading = (kind: PdfDocumentKind, id: number | undefined) =>
    pdfMutation.isPending && pdfMutation.variables?.kind === kind && pdfMutation.variables?.id === id;

  const downloadInvoicePdf = () => {
    pdfMutation.mutate({
      kind: 'invoice',
      id: invoice.id,
      number: invoice.number,
      date: invoice.issuedAt,
      successLink,
    });
  };

  const downloadActPdf = () => {
    pdfMutation.mutate({
      kind: 'act',
      id: invoice.id,
      number: invoice.number,
      date: invoice.issuedAt,
      successLink,
    });
  };

  const downloadDocumentPdf = (document: Document) => {
    const kind = documentPdfKind(document);
    if (kind === 'invoice') {
      downloadInvoicePdf();
      return;
    }
    if (kind === 'act') {
      downloadActPdf();
      return;
    }

    pdfMutation.mutate({
      kind: 'document',
      id: document.id,
      number: document.kind === 'invoice' ? invoice.number : document.number,
      date: document.kind === 'invoice' ? invoice.issuedAt : document.issuedAt,
      name:
        document.kind === 'invoice'
          ? 'Счет'
          : DOCUMENT_KIND_LABELS[document.kind] ?? undefined,
      successLink,
    });
  };

  const downloadVatPdf = (vatInvoice: VatInvoice) => {
    pdfMutation.mutate({
      kind: 'vat-invoice',
      id: vatInvoice.id,
      number: vatInvoice.number,
      date: vatInvoice.issuedAt,
      successLink,
    });
  };

  const generateDocument = async (kind: DocumentKind) => {
    setGeneratingKind(kind);
    try {
      const document = await generateMutation.mutateAsync({
        kind,
        sourceEntityType: 'invoice',
        sourceEntityId: invoice.id,
      });
      notifySuccessLink(
        `${DOCUMENT_KIND_LABELS[kind]} сформирован`,
        `Документ ${kind === 'invoice' ? invoice.number : document.number}`,
        {
          label: 'Открыть документ',
          href: `#/documents/${document.id}`,
        },
      );
    } catch (error) {
      notifyError('Не удалось сформировать документ', errorText(error, 'Попробуйте ещё раз'));
    } finally {
      setGeneratingKind(null);
    }
  };

  const handleGenerateClick = (kind: DocumentKind, label: string) => {
    if (generatingKind !== null) {
      return;
    }
    if (existingDocumentKinds.has(kind)) {
      setRegenerateTarget({ kind, label });
      return;
    }

    void generateDocument(kind);
  };

  const menuItems: DropdownMenuItem[] = DOCUMENT_GENERATE_KINDS.map((item) => {
    const exists = existingDocumentKinds.has(item.kind);
    const text = `${exists ? 'Сформировать заново' : 'Сформировать'} ${item.lowerLabel}`;

    return {
      text,
      qa: `invoice-doc-generate-${item.kind}`,
      disabled: Boolean(documentsGenerateDisabledReason),
      action: () => {
        if (documentsGenerateDisabledReason) {
          return;
        }
        handleGenerateClick(item.kind, item.label);
      },
    };
  });

  if (vatModuleEnabled) {
    menuItems.push({
      text: 'Создать счёт-фактуру',
      qa: 'invoice-doc-generate-vat-invoice',
      disabled: vatItemDisabled,
      action: () => {
        if (vatItemDisabled) {
          return;
        }
        setVatDialogOpen(true);
      },
    });
  }

  const allMenuItemsDisabled =
    menuItems.length === 0 || menuItems.every((item) => item.disabled === true);
  const menuDisabledReason = allMenuItemsDisabled
    ? documentsGenerateDisabledReason ?? vatCreateDisabledReason
    : undefined;

  const pending = generateMutation.isPending || generatingKind !== null;

  const retryDocuments = () => {
    void docsByQuery.refetch();
    if (invoice.contractId !== null) {
      void docsByContract.refetch();
    }
  };

  const retryVat = () => {
    void vatQuery.refetch();
  };

  const documentPdfDisabledReason = (document: Document): string | undefined => {
    const kind = documentPdfKind(document);
    if (kind === 'invoice') {
      return canInvoicePdf ? undefined : 'Недостаточно прав для скачивания PDF';
    }
    if (kind === 'act') {
      return canActPdf ? undefined : 'Недостаточно прав для скачивания PDF';
    }

    return canDocumentPdf ? undefined : 'Недостаточно прав для скачивания PDF';
  };

  return (
    <div className={styles.tab} data-qa={rootQa}>
      {templateRequired ? (
        <div className={styles.warningBanner} role="status" data-qa="invoice-template-required">
          <span>Для печати не выбран шаблон документа.</span>
          <a className={styles.link} href="#/settings?tab=templates">
            Открыть шаблоны документов
          </a>
        </div>
      ) : null}

      <section className={styles.section} aria-labelledby="invoice-generated-title">
        <div className={styles.sectionHeader}>
          <div className={styles.sectionHeading}>
            <h2 id="invoice-generated-title" className={styles.sectionTitle}>
              Сформированные документы
            </h2>
            <p className={styles.sectionDescription}>
              Счёт, акты, УПД, договоры и счета-фактуры, сформированные из счёта. Их можно
              открыть или скачать в PDF.
            </p>
          </div>
          <div className={styles.sectionHeaderActions}>
            <a
              className={styles.link}
              href="#/settings?tab=templates"
              data-qa="invoice-documents-templates-link"
            >
              Шаблоны документов
            </a>
            {!combinedEmpty ? (
              <GenerateDocumentMenu
                items={menuItems}
                disabledReason={menuDisabledReason}
                pending={pending}
                qa="invoice-doc-generate-menu"
              />
            ) : null}
          </div>
        </div>

        {!documentModuleEnabled ? (
          <p className={styles.note}>Модуль документов отключён.</p>
        ) : !canViewDocuments ? (
          <p className={styles.note}>Нет доступа к реестру документов.</p>
        ) : null}

        {vatModuleEnabled && !canViewVat ? (
          <p className={styles.note}>Нет доступа к счетам-фактурам.</p>
        ) : null}

        {documentsError ? (
          <div className={styles.alert} role="alert" data-qa="invoice-documents-error">
            <span>
              Не удалось загрузить документы:{' '}
              {errorText(documentsError, 'Не удалось загрузить документы')}
            </span>
            <Button view="flat" size="s" onClick={retryDocuments}>
              Повторить
            </Button>
          </div>
        ) : null}

        {vatError ? (
          <div className={styles.alert} role="alert" data-qa="invoice-vat-error">
            <span>
              Не удалось загрузить счета-фактуры:{' '}
              {errorText(vatError, 'Не удалось загрузить счета-фактуры')}
            </span>
            <Button view="flat" size="s" onClick={retryVat}>
              Повторить
            </Button>
          </div>
        ) : null}

        {rowsLoading ? (
          <div className={styles.skeletonWrap}>
            <span className={styles.srOnly}>Загрузка документов</span>
            <div className={styles.skeletonRow} aria-hidden />
            <div className={styles.skeletonRow} aria-hidden />
            <div className={styles.skeletonRow} aria-hidden />
          </div>
        ) : combinedEmpty ? (
          <div className={styles.emptyPanel} data-qa="invoice-documents-empty">
            <FileText width={32} height={32} className={styles.emptyIcon} aria-hidden />
            <div className={styles.emptyTitle}>Документы ещё не сформированы</div>
            <p className={styles.emptyDescription}>
              Счёт, акт, УПД, договор или счёт-фактуру можно сформировать из счёта — созданный
              документ появится в таблице и будет привязан к счёту.
            </p>
            <GenerateDocumentMenu
              items={menuItems}
              disabledReason={menuDisabledReason}
              pending={pending}
              qa="invoice-documents-empty-generate"
            />
          </div>
        ) : rows.length > 0 ? (
          <div className={styles.tableScroll}>
            <table className={styles.table} data-qa="invoice-documents-table">
              <thead>
                <tr>
                  <th>Документ</th>
                  <th>Вид</th>
                  <th>Дата</th>
                  <th>Статус</th>
                  <th className={styles.colActions}>Действия</th>
                </tr>
              </thead>
              <tbody>
                {rows.map((row) => {
                  if (row.type === 'document') {
                    const document = row.document;
                    const pdfKind = documentPdfKind(document);
                    const pdfId = pdfKind === 'document' ? document.id : invoice.id;
                    const pdfBusy = pdfLoading(pdfKind, pdfId);
                    const openDisabledReason = canViewDocument
                      ? undefined
                      : 'Недостаточно прав для просмотра документа';

                    return (
                      <tr
                        key={`document-${document.id}`}
                        data-qa={`invoice-document-row-${document.id}`}
                      >
                        <td data-label="Документ">
                          <div className={styles.docCell}>
                            <span className={styles.rowTitle}>
                {document.kind === 'invoice' ? invoice.number : document.number}
              </span>
                            {document.title ? (
                              <span className={styles.rowMeta}>
                                {document.kind === 'invoice' &&
                                document.title.startsWith('Документ по счёту')
                                  ? `Документ по счёту ${invoice.number}`
                                  : document.title}
                              </span>
                            ) : null}
                          </div>
                        </td>
                        <td data-label="Вид">
                          {document.kindLabel || DOCUMENT_KIND_LABELS[document.kind]}
                        </td>
                        <td data-label="Дата" className={styles.date}>
                          {formatDateRu(document.issuedAt)}
                        </td>
                        <td data-label="Статус">
                          <Label theme={DOCUMENT_STATUS_THEMES[document.status]} size="s">
                            {document.statusLabel || DOCUMENT_STATUS_LABELS[document.status]}
                          </Label>
                        </td>
                        <td data-label="Действия" className={styles.colActions}>
                          <div className={styles.rowActions}>
                            <GuardedButton
                              view="flat"
                              size="s"
                              disabledReason={openDisabledReason}
                              onClick={() => navigateToDocument(document.id)}
                              qa={`invoice-doc-open-${document.id}`}
                            >
                              Открыть
                            </GuardedButton>
                            <GuardedButton
                              view="flat"
                              size="s"
                              disabledReason={documentPdfDisabledReason(document)}
                              loading={pdfBusy}
                              onClick={() => downloadDocumentPdf(document)}
                              qa={`invoice-doc-pdf-${document.id}`}
                            >
                              Скачать PDF
                            </GuardedButton>
                          </div>
                        </td>
                      </tr>
                    );
                  }

                  const vatInvoice = row.vatInvoice;
                  return (
                    <tr key={`vat-${vatInvoice.id}`} data-qa={`invoice-vat-row-${vatInvoice.id}`}>
                      <td data-label="Документ">
                        <div className={styles.docCell}>
                          <span className={styles.rowTitle}>{vatInvoice.number}</span>
                          <span className={styles.rowMeta}>
                            {VAT_INVOICE_KIND_LABELS[vatInvoice.kind]} ·{' '}
                            {formatKopecks(vatInvoice.grossAmount)}
                          </span>
                        </div>
                      </td>
                      <td data-label="Вид">{VAT_MENU_LABEL}</td>
                      <td data-label="Дата" className={styles.date}>
                        {formatDateRu(vatInvoice.issuedAt)}
                      </td>
                      <td data-label="Статус">
                        <Label theme={VAT_INVOICE_STATUS_THEMES[vatInvoice.status]} size="s">
                          {VAT_INVOICE_STATUS_LABELS[vatInvoice.status]}
                        </Label>
                      </td>
                      <td data-label="Действия" className={styles.colActions}>
                        <div className={styles.rowActions}>
                          <Button
                            view="flat"
                            size="s"
                            onClick={() => setVatDetails(vatInvoice)}
                            qa={`invoice-vat-open-${vatInvoice.id}`}
                          >
                            Открыть
                          </Button>
                          <GuardedButton
                            view="flat"
                            size="s"
                            disabledReason={
                              canVatPdf ? undefined : 'Недостаточно прав для скачивания PDF'
                            }
                            loading={pdfLoading('vat-invoice', vatInvoice.id)}
                            onClick={() => downloadVatPdf(vatInvoice)}
                            qa={`invoice-vat-pdf-${vatInvoice.id}`}
                          >
                            Скачать PDF
                          </GuardedButton>
                        </div>
                      </td>
                    </tr>
                  );
                })}
              </tbody>
            </table>
          </div>
        ) : null}
      </section>

      {showUploads ? (
        <section
        className={styles.section}
        aria-labelledby="invoice-uploads-title"
        data-qa="invoice-uploads-section"
      >
        <div className={styles.sectionHeading}>
          <h2 id="invoice-uploads-title" className={styles.sectionTitle}>
            Загруженные файлы
          </h2>
          <p className={styles.sectionDescription}>
            Первичные документы, письма и другие файлы, прикреплённые к счёту.
          </p>
        </div>
        <RoleAwareAttachmentsPanel entityType="invoice" entityId={invoice.id} embedded />
      </section>
      ) : null}

      <CreateVatInvoiceDialog
        open={vatDialogOpen}
        invoice={invoice}
        onClose={() => setVatDialogOpen(false)}
      />

      <AppDialog
        open={vatDetails !== null}
        onClose={() => setVatDetails(null)}
        title={vatDetails ? `Счёт-фактура ${vatDetails.number}` : 'Счёт-фактура'}
        size="m"
        qa="invoice-vat-details-dialog"
        footer={
          <Button view="action" size="l" width="max" onClick={() => setVatDetails(null)}>
            Закрыть
          </Button>
        }
      >
        {vatDetails ? (
          <dl className={styles.vatDetails}>
            <div className={styles.vatDetailsRow}>
              <dt>Вид</dt>
              <dd>{VAT_INVOICE_KIND_LABELS[vatDetails.kind]}</dd>
            </div>
            <div className={styles.vatDetailsRow}>
              <dt>Дата выставления</dt>
              <dd>{formatDateRu(vatDetails.issuedAt)}</dd>
            </div>
            <div className={styles.vatDetailsRow}>
              <dt>Статус</dt>
              <dd>
                <Label theme={VAT_INVOICE_STATUS_THEMES[vatDetails.status]} size="s">
                  {VAT_INVOICE_STATUS_LABELS[vatDetails.status]}
                </Label>
              </dd>
            </div>
            {vatDetails.counterpartyName || vatDetails.contactName ? (
              <div className={styles.vatDetailsRow}>
                <dt>Контрагент</dt>
                <dd>{vatDetails.counterpartyName ?? vatDetails.contactName}</dd>
              </div>
            ) : null}
            <div className={styles.vatDetailsRow}>
              <dt>Сумма без НДС</dt>
              <dd className={styles.numeric}>{formatKopecks(vatDetails.netAmount)}</dd>
            </div>
            <div className={styles.vatDetailsRow}>
              <dt>НДС</dt>
              <dd className={styles.numeric}>
                {vatDetails.vatRate}% · {formatKopecks(vatDetails.vatAmount)}
              </dd>
            </div>
            <div className={styles.vatDetailsRow}>
              <dt>Сумма с НДС</dt>
              <dd className={styles.numeric}>{formatKopecks(vatDetails.grossAmount)}</dd>
            </div>
          </dl>
        ) : null}
      </AppDialog>

      <ConfirmDialog
        open={regenerateTarget !== null}
        title="Сформировать документ заново?"
        message={
          regenerateTarget
            ? `Документ «${regenerateTarget.label}» уже сформирован. Создать новый документ?`
            : ''
        }
        confirmLabel="Сформировать заново"
        cancelLabel="Отмена"
        loading={pending}
        onConfirm={() => {
          const target = regenerateTarget;
          setRegenerateTarget(null);
          if (target) {
            void generateDocument(target.kind);
          }
        }}
        onClose={() => {
          if (!pending) {
            setRegenerateTarget(null);
          }
        }}
        qa="invoice-document-regenerate-dialog"
      />
    </div>
  );
}
