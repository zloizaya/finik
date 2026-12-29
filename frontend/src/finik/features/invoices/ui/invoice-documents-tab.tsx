/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useMemo, useState, type ComponentProps } from 'react';
import { Button, DropdownMenu, Label, Tooltip } from '@gravity-ui/uikit';
import type { DropdownMenuItem } from '@gravity-ui/uikit';
import { FileArrowDown, FileText, Plus } from '@gravity-ui/icons';
import {
  DOCUMENT_KIND_LABELS,
  DOCUMENT_STATUS_LABELS,
  type Document,
  type DocumentKind,
  type DocumentStatus,
} from '../../../entities/document';
import type { Invoice } from '../../../entities/invoice';
import {
  VAT_INVOICE_STATUS_LABELS,
  VAT_INVOICE_STATUS_THEMES,
} from '../../../entities/vat-invoice';
import { formatDateRu } from '../../../shared/lib/date';
import { formatKopecks } from '../../../shared/lib/money';
import { PERMISSIONS, usePermission } from '../../../shared/lib/permissions';
import { notifyError, notifySuccessLink } from '../../../shared/lib/toasts';
import { MAX_PER_PAGE } from '../../../shared/api/pagination';
import { navigateToContract, navigateToDocument } from '../../../app/router';
import { useModuleEnabled } from '../../modules/ui/module-gate';
import { RoleAwareAttachmentsPanel } from '../../attachments/ui/attachments-panel';
import { useGenerateDocumentMutation, useDocumentsQuery } from '../../documents/api/documents-api';
import { useDownloadPdfMutation, type PdfDocumentKind } from '../../pdf/api/pdf-api';
import { useVatInvoicesQuery } from '../api/vat-invoices-api';
import { CreateVatInvoiceDialog } from './create-vat-invoice-dialog';
import styles from './invoice-documents-tab.module.css';

type GuardedButtonProps = ComponentProps<typeof Button> & { disabledReason?: string | null };

function GuardedButton({ disabledReason, disabled, ...rest }: GuardedButtonProps) {
  const button = <Button {...rest} disabled={disabled || Boolean(disabledReason)} />;
  if (!disabledReason) return button;
  return (
    <Tooltip content={disabledReason} disablePortal>
      <span className={styles.disabledWrap} tabIndex={0}>
        {button}
      </span>
    </Tooltip>
  );
}

const DOCUMENT_STATUS_THEMES: Record<
  DocumentStatus,
  'normal' | 'info' | 'success' | 'utility'
> = {
  draft: 'normal',
  ready: 'info',
  signed: 'success',
  archived: 'utility',
};

const GENERATE_KINDS: Array<{ kind: DocumentKind; label: string }> = [
  { kind: 'upd', label: 'УПД' },
  { kind: 'act', label: 'Акт' },
  { kind: 'contract', label: 'Договор' },
];

function errorText(error: unknown, fallback: string): string {
  return error instanceof Error ? error.message : fallback;
}

interface GenerateDocumentMenuProps {
  disabledReason: string | null;
  generatingKind: DocumentKind | null;
  pending: boolean;
  view: 'action' | 'outlined';
  size?: 's' | 'm';
  qa: string;
  onGenerate: (kind: DocumentKind) => void;
}

function GenerateDocumentMenu({
  disabledReason,
  generatingKind,
  pending,
  view,
  size = 's',
  qa,
  onGenerate,
}: GenerateDocumentMenuProps) {
  const busy = pending || generatingKind !== null;
  const disabled = Boolean(disabledReason) || busy;
  const items: DropdownMenuItem[] = GENERATE_KINDS.map((item) => ({
    text: `Сформировать ${item.label.toLowerCase()}`,
    disabled: busy,
    action: () => onGenerate(item.kind),
    qa: `invoice-doc-generate-${item.kind}`,
  }));
  const menu = (
    <DropdownMenu
      items={items}
      disabled={disabled}
      switcher={
        <Button
          view={view}
          size={size}
          loading={generatingKind !== null}
          disabled={disabled}
          qa={qa}
        >
          <Button.Icon>
            <Plus width={14} height={14} aria-hidden />
          </Button.Icon>
          Сформировать документ
        </Button>
      }
    />
  );
  if (!disabledReason) return menu;
  return (
    <Tooltip content={disabledReason} disablePortal>
      <span className={styles.disabledWrap} tabIndex={0}>
        {menu}
      </span>
    </Tooltip>
  );
}

export function InvoiceDocumentsTab({ invoice }: { invoice: Invoice }) {
  const canInvoicePdf = usePermission(PERMISSIONS.invoicePdf);
  const canActPdf = usePermission(PERMISSIONS.invoiceActPdf);
  const canViewContract = usePermission(PERMISSIONS.contractView);
  const canContractPdf = usePermission(PERMISSIONS.contractPdf);
  const canViewDocuments = usePermission(PERMISSIONS.documentIndex);
  const canViewDocument = usePermission(PERMISSIONS.documentView);
  const canDocumentPdf = usePermission(PERMISSIONS.documentPdf);
  const canGenerateDocument = usePermission(PERMISSIONS.documentGenerate);
  const canViewVat = usePermission(PERMISSIONS.vatInvoiceIndex);
  const canCreateVat = usePermission(PERMISSIONS.vatInvoiceCreate);
  const canVatPdf = usePermission(PERMISSIONS.vatInvoicePdf);
  const documentModuleEnabled = useModuleEnabled('document');
  const contractModuleEnabled = useModuleEnabled('contract');
  const vatModuleEnabled = useModuleEnabled('vat');

  const docsEnabled = canViewDocuments && documentModuleEnabled;
  const docsByQuery = useDocumentsQuery(
    { q: invoice.number, perPage: MAX_PER_PAGE },
    { enabled: docsEnabled, silentForbidden: true },
  );
  const docsByContract = useDocumentsQuery(
    { contractId: invoice.contractId, q: '', perPage: MAX_PER_PAGE },
    { enabled: docsEnabled && invoice.contractId !== null, silentForbidden: true },
  );
  const vatEnabled = canViewVat && vatModuleEnabled;
  const vatQuery = useVatInvoicesQuery(
    { counterpartyId: invoice.counterpartyId, perPage: MAX_PER_PAGE },
    { enabled: vatEnabled, silentForbidden: true },
  );

  const pdfMutation = useDownloadPdfMutation();
  const generateMutation = useGenerateDocumentMutation();
  const [generatingKind, setGeneratingKind] = useState<DocumentKind | null>(null);
  const [vatDialogOpen, setVatDialogOpen] = useState(false);

  const documents = useMemo(() => {
    const map = new Map<number, Document>();
    for (const list of [docsByQuery.data?.items ?? [], docsByContract.data?.items ?? []]) {
      for (const document of list) {
        const linked =
          document.invoiceId === invoice.id ||
          (document.sourceEntityType === 'invoice' && document.sourceEntityId === invoice.id);
        if (linked) map.set(document.id, document);
      }
    }
    return [...map.values()].sort((left, right) => left.id - right.id);
  }, [docsByQuery.data, docsByContract.data, invoice.id]);

  const linkedVatInvoices = useMemo(
    () =>
      [...(vatQuery.data?.items ?? [])]
        .filter((item) => item.invoiceId === invoice.id)
        .sort((left, right) => left.id - right.id),
    [vatQuery.data, invoice.id],
  );

  const documentsLoading =
    docsEnabled &&
    ((docsByQuery.isLoading) ||
      (invoice.contractId !== null && docsByContract.isLoading));
  const documentsError =
    docsEnabled && docsByQuery.isError
      ? docsByQuery.error
      : docsEnabled && invoice.contractId !== null && docsByContract.isError
        ? docsByContract.error
        : null;

  const successLink = {
    label: 'Документы счёта',
    href: `#/invoices/${invoice.id}?tab=documents`,
  };

  const downloadInvoicePdf = () => {
    pdfMutation.mutate({
      kind: 'invoice',
      id: invoice.id,
      number: invoice.number,
      successLink,
    });
  };

  const downloadActPdf = () => {
    pdfMutation.mutate({
      kind: 'act',
      id: invoice.id,
      number: invoice.number,
      successLink,
    });
  };

  const downloadDocumentPdf = (document: Document) => {
    pdfMutation.mutate({
      kind: 'document',
      id: document.id,
      number: document.number,
      successLink,
    });
  };

  const downloadVatPdf = (vatId: number, number: string) => {
    pdfMutation.mutate({
      kind: 'vat-invoice',
      id: vatId,
      number,
      successLink,
    });
  };

  const downloadContractPdf = () => {
    if (invoice.contractId === null) return;
    pdfMutation.mutate({
      kind: 'contract',
      id: invoice.contractId,
      number: `contract-${invoice.contractId}`,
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
        `Документ ${document.number}`,
        { label: 'Открыть документ', href: `#/documents/${document.id}` },
      );
    } catch (error) {
      notifyError(
        'Не удалось сформировать документ',
        errorText(error, 'Повторите попытку позже.'),
      );
    } finally {
      setGeneratingKind(null);
    }
  };

  const templateRequired = pdfMutation.data?.result === 'template-required';

  const generateDisabledReason = !documentModuleEnabled
    ? 'Модуль документов отключён'
    : !canGenerateDocument
      ? 'Недостаточно прав для формирования документов'
      : null;

  const documentLoading = (kind: PdfDocumentKind, id?: number) =>
    pdfMutation.isPending &&
    pdfMutation.variables?.kind === kind &&
    pdfMutation.variables?.id === id;

  const documentsEmpty =
    documentModuleEnabled &&
    canViewDocuments &&
    !documentsLoading &&
    !documentsError &&
    documents.length === 0;

  return (
    <div className={styles.tab} data-qa="invoice-documents-tab">
      {templateRequired ? (
        <div className={styles.warningBanner} role="alert" data-qa="invoice-template-required">
          <span>Для печати не выбран шаблон документа.</span>
          <a className={styles.link} href="#/settings?tab=templates">
            Открыть шаблоны документов
          </a>
        </div>
      ) : null}

      <section className={styles.section} aria-labelledby="invoice-print-title">
        <div className={styles.sectionHeader}>
          <h2 id="invoice-print-title" className={styles.sectionTitle}>
            Печатные формы
          </h2>
          <a className={styles.link} href="#/settings?tab=templates">
            Шаблоны документов
          </a>
        </div>
        <div className={styles.printList}>
          <div className={styles.printRow}>
            <span className={styles.fileIcon} aria-hidden>
              <FileText width={20} height={20} />
            </span>
            <div className={styles.printInfo}>
              <span className={styles.rowTitle}>Счёт {invoice.number} (PDF)</span>
              <span className={styles.rowMeta}>Печатная форма счёта на оплату</span>
            </div>
            <GuardedButton
              view="outlined"
              size="m"
              loading={documentLoading('invoice', invoice.id)}
              disabledReason={
                canInvoicePdf ? null : 'Недостаточно прав для скачивания PDF счёта'
              }
              onClick={downloadInvoicePdf}
              qa="invoice-doc-invoice-pdf"
            >
              <FileArrowDown width={16} height={16} aria-hidden />
              Скачать PDF
            </GuardedButton>
          </div>
          <div className={styles.printRow}>
            <span className={styles.fileIcon} aria-hidden>
              <FileText width={20} height={20} />
            </span>
            <div className={styles.printInfo}>
              <span className={styles.rowTitle}>Акт выполненных работ (PDF)</span>
              <span className={styles.rowMeta}>Печатная форма акта по счёту</span>
            </div>
            <GuardedButton
              view="outlined"
              size="m"
              loading={documentLoading('act', invoice.id)}
              disabledReason={
                canActPdf ? null : 'Недостаточно прав для скачивания PDF акта'
              }
              onClick={downloadActPdf}
              qa="invoice-doc-act-pdf"
            >
              <FileArrowDown width={16} height={16} aria-hidden />
              Скачать PDF
            </GuardedButton>
          </div>
          {invoice.contractId !== null ? (
            <div className={styles.printRow} data-qa="invoice-doc-contract-row">
              <span className={styles.fileIcon} aria-hidden>
                <FileText width={20} height={20} />
              </span>
              <div className={styles.printInfo}>
                <span className={styles.rowTitle}>Договор № {invoice.contractId}</span>
                <span className={styles.rowMeta}>Связанный договор по счёту</span>
              </div>
              <div className={styles.rowActions}>
                <GuardedButton
                  view="flat"
                  size="m"
                  disabledReason={
                    !contractModuleEnabled
                      ? 'Модуль договоров отключён'
                      : canViewContract
                        ? null
                        : 'Недостаточно прав для просмотра договора'
                  }
                  onClick={() => navigateToContract(invoice.contractId as number)}
                  qa="invoice-doc-contract-open"
                >
                  Открыть
                </GuardedButton>
                <GuardedButton
                  view="outlined"
                  size="m"
                  loading={documentLoading('contract', invoice.contractId)}
                  disabledReason={
                    !contractModuleEnabled
                      ? 'Модуль договоров отключён'
                      : canContractPdf
                        ? null
                        : 'Недостаточно прав для скачивания PDF договора'
                  }
                  onClick={downloadContractPdf}
                  qa="invoice-doc-contract-pdf"
                >
                  <FileArrowDown width={16} height={16} aria-hidden />
                  Скачать PDF
                </GuardedButton>
              </div>
            </div>
          ) : null}
        </div>
      </section>

      <section className={styles.section} aria-labelledby="invoice-generated-title">
        <div className={styles.sectionHeader}>
          <div className={styles.sectionHeading}>
            <h2 id="invoice-generated-title" className={styles.sectionTitle}>
              Сформированные документы
            </h2>
            <p className={styles.sectionDescription}>
              УПД, акты и договоры, сформированные из счёта. Их можно открыть в реестре
              документов или скачать в PDF.
            </p>
          </div>
          {!documentsEmpty ? (
            <GenerateDocumentMenu
              view="outlined"
              size="s"
              disabledReason={generateDisabledReason}
              generatingKind={generatingKind}
              pending={generateMutation.isPending}
              onGenerate={(kind) => void generateDocument(kind)}
              qa="invoice-doc-generate-menu"
            />
          ) : null}
        </div>

        {!documentModuleEnabled ? (
          <div className={styles.note}>Модуль документов отключён.</div>
        ) : !canViewDocuments ? (
          <div className={styles.note}>Нет доступа к реестру документов.</div>
        ) : documentsLoading ? (
          <div className={styles.skeletonWrap}>
            <div className={styles.skeletonRow} aria-hidden />
            <div className={styles.skeletonRow} aria-hidden />
            <span className={styles.srOnly} role="status">
              Загрузка документов
            </span>
          </div>
        ) : documentsError ? (
          <div className={styles.inlineError} role="alert">
            <span>Не удалось загрузить документы: {documentsError.message}</span>
            <Button
              view="outlined"
              size="s"
              onClick={() => {
                void docsByQuery.refetch();
                if (invoice.contractId !== null) void docsByContract.refetch();
              }}
            >
              Повторить
            </Button>
          </div>
        ) : documents.length === 0 ? (
          <div className={styles.emptyPanel} role="status" data-qa="invoice-documents-empty">
            <span className={styles.emptyIcon} aria-hidden>
              <FileText width={28} height={28} />
            </span>
            <h3 className={styles.emptyTitle}>Документы ещё не сформированы</h3>
            <p className={styles.emptyDescription}>
              УПД, акт или договор можно сформировать из счёта — созданный документ появится в
              реестре и будет привязан к счёту.
            </p>
            <GenerateDocumentMenu
              view="action"
              size="m"
              disabledReason={generateDisabledReason}
              generatingKind={generatingKind}
              pending={generateMutation.isPending}
              onGenerate={(kind) => void generateDocument(kind)}
              qa="invoice-documents-empty-generate"
            />
          </div>
        ) : (
          <div className={styles.tableScroll}>
            <table className={styles.table} data-qa="invoice-documents-table">
              <caption className={styles.srOnly}>Документы по счёту</caption>
              <thead>
                <tr>
                  <th scope="col">Документ</th>
                  <th scope="col">Вид</th>
                  <th scope="col">Дата</th>
                  <th scope="col">Статус</th>
                  <th scope="col" className={styles.colActions}>
                    Действия
                  </th>
                </tr>
              </thead>
              <tbody>
                {documents.map((document) => (
                  <tr key={document.id} data-qa={`invoice-document-row-${document.id}`}>
                    <td>
                      <div className={styles.docCell}>
                        <span className={styles.rowTitle}>{document.number}</span>
                        {document.title ? (
                          <span className={styles.rowMeta}>{document.title}</span>
                        ) : null}
                      </div>
                    </td>
                    <td>{document.kindLabel || DOCUMENT_KIND_LABELS[document.kind]}</td>
                    <td className={styles.date}>{formatDateRu(document.issuedAt)}</td>
                    <td>
                      <Label size="xs" theme={DOCUMENT_STATUS_THEMES[document.status] ?? 'normal'}>
                        {document.statusLabel || DOCUMENT_STATUS_LABELS[document.status]}
                      </Label>
                    </td>
                    <td className={styles.colActions}>
                      <div className={styles.rowActions}>
                        <GuardedButton
                          view="flat"
                          size="s"
                          disabledReason={
                            canViewDocument ? null : 'Недостаточно прав для просмотра документа'
                          }
                          onClick={() => navigateToDocument(document.id)}
                          qa={`invoice-doc-open-${document.id}`}
                        >
                          Открыть
                        </GuardedButton>
                        <GuardedButton
                          view="flat"
                          size="s"
                          loading={documentLoading('document', document.id)}
                          disabledReason={
                            canDocumentPdf ? null : 'Недостаточно прав для скачивания PDF документа'
                          }
                          onClick={() => downloadDocumentPdf(document)}
                          qa={`invoice-doc-pdf-${document.id}`}
                        >
                          Скачать PDF
                        </GuardedButton>
                      </div>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
      </section>

      {vatModuleEnabled ? (
        <section className={styles.section} aria-labelledby="invoice-vat-title">
          <div className={styles.sectionHeader}>
            <h2 id="invoice-vat-title" className={styles.sectionTitle}>
              Счета-фактуры
            </h2>
            <GuardedButton
              view="outlined"
              size="s"
              disabledReason={
                !canCreateVat ? 'Недостаточно прав для создания счёта-фактуры' : null
              }
              disabled={invoice.counterpartyId === null && invoice.contactId === null}
              onClick={() => setVatDialogOpen(true)}
              qa="invoice-vat-create-button"
            >
              <Plus width={14} height={14} aria-hidden />
              Создать счёт-фактуру
            </GuardedButton>
          </div>

          {!canViewVat ? (
            <div className={styles.note}>Нет доступа к счетам-фактурам.</div>
          ) : vatQuery.isLoading ? (
            <div className={styles.skeletonWrap}>
              <div className={styles.skeletonRow} aria-hidden />
              <div className={styles.skeletonRow} aria-hidden />
              <span className={styles.srOnly} role="status">
                Загрузка счетов-фактур
              </span>
            </div>
          ) : vatQuery.isError ? (
            <div className={styles.inlineError} role="alert">
              <span>Не удалось загрузить счета-фактуры: {vatQuery.error.message}</span>
              <Button view="outlined" size="s" onClick={() => void vatQuery.refetch()}>
                Повторить
              </Button>
            </div>
          ) : linkedVatInvoices.length === 0 ? (
            <div className={styles.emptyInline} data-qa="invoice-vat-empty">
              Связанных счетов-фактур пока нет.
              {canCreateVat ? ' Создайте счёт-фактуру по этому счёту.' : null}
            </div>
          ) : (
            <div className={styles.tableScroll}>
              <table className={styles.table} data-qa="invoice-vat-table">
                <caption className={styles.srOnly}>Счета-фактуры по счёту</caption>
                <thead>
                  <tr>
                    <th scope="col">Номер</th>
                    <th scope="col">Дата</th>
                    <th scope="col">Статус</th>
                    <th scope="col" className={styles.numeric}>
                      Сумма с НДС
                    </th>
                    <th scope="col" className={styles.colActions}>
                      Действия
                    </th>
                  </tr>
                </thead>
                <tbody>
                  {linkedVatInvoices.map((vat) => (
                    <tr key={vat.id} data-qa={`invoice-vat-row-${vat.id}`}>
                      <td className={styles.rowTitle}>{vat.number}</td>
                      <td className={styles.date}>{formatDateRu(vat.issuedAt)}</td>
                      <td>
                        <Label size="xs" theme={VAT_INVOICE_STATUS_THEMES[vat.status]}>
                          {VAT_INVOICE_STATUS_LABELS[vat.status]}
                        </Label>
                      </td>
                      <td className={`${styles.numeric} ${styles.amount}`}>
                        {formatKopecks(vat.grossAmount)}
                      </td>
                      <td className={styles.colActions}>
                        <GuardedButton
                          view="flat"
                          size="s"
                          loading={documentLoading('vat-invoice', vat.id)}
                          disabledReason={
                            canVatPdf ? null : 'Недостаточно прав для скачивания PDF счёта-фактуры'
                          }
                          onClick={() => downloadVatPdf(vat.id, vat.number)}
                          qa={`invoice-vat-pdf-${vat.id}`}
                        >
                          Скачать PDF
                        </GuardedButton>
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          )}
        </section>
      ) : null}

      <section
        className={styles.section}
        aria-labelledby="invoice-uploads-title"
        data-qa="invoice-uploads-section"
      >
        <div className={styles.sectionHeader}>
          <div className={styles.sectionHeading}>
            <h2 id="invoice-uploads-title" className={styles.sectionTitle}>
              Загруженные файлы
            </h2>
            <p className={styles.sectionDescription}>
              Сканы, договоры, счета-фактуры и другие файлы, загруженные вручную. Перетащите
              файлы в область загрузки или выберите их на устройстве.
            </p>
          </div>
        </div>
        <RoleAwareAttachmentsPanel entityType="invoice" entityId={invoice.id} embedded />
      </section>

      <CreateVatInvoiceDialog
        open={vatDialogOpen}
        invoice={invoice}
        onClose={() => setVatDialogOpen(false)}
      />
    </div>
  );
}
