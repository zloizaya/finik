'use client';

import { useMemo, useState } from 'react';
import { Button, Label, Select, Tooltip } from '@gravity-ui/uikit';
import { ArrowUpFromLine } from '@gravity-ui/icons';
import {
  DOCUMENT_KIND_LABELS,
  DOCUMENT_STATUS_LABELS,
  type Document,
} from '../../../entities/document';
import type { Invoice } from '../../../entities/invoice';
import { dealDocumentTemplateId } from '../../../entities/deal';
import { errorToMessage } from '../../../shared/lib/form';
import { formatDateRu } from '../../../shared/lib/date';
import { triggerBlobDownload } from '../../../shared/lib/download';
import { notifyError, notifySuccess } from '../../../shared/lib/toasts';
import { MEDIA_MOBILE, useMediaQuery } from '../../../shared/lib/use-media-query';
import { ErrorState } from '../../../shared/ui';
import { TableSkeleton } from '../../../shared/ui/data-table';
import { useDownloadDealDocxMutation } from '../api/deals-api';
import { useDownloadPdfMutation } from '../../pdf/api/pdf-api';
import { InvoiceDocumentsTab } from '../../invoices/ui/invoice-documents-tab';
import styles from './deal-detail.module.css';

export type DealFeedDocument = Document & { type?: 'document' };

interface DealDocumentsTabProps {
  dealId: number;
  invoices: Invoice[];
  documents: DealFeedDocument[];
  feedLoading: boolean;
  feedError: unknown;
  onRetry: () => void;
  canManage: boolean;
  uploading: boolean;
  uploadError: string | null;
  onUploadClick: () => void;
}

function documentStatusTheme(status: Document['status']) {
  switch (status) {
    case 'signed':
      return 'success';
    case 'ready':
      return 'info';
    case 'archived':
      return 'warning';
    default:
      return 'normal';
  }
}

export function DealDocumentsTab({
  dealId,
  invoices,
  documents,
  feedLoading,
  feedError,
  onRetry,
  canManage,
  uploading,
  uploadError,
  onUploadClick,
}: DealDocumentsTabProps) {
  const isMobile = useMediaQuery(MEDIA_MOBILE);
  const pdfMutation = useDownloadPdfMutation();
  const docxMutation = useDownloadDealDocxMutation();
  const [actionError, setActionError] = useState<string | null>(null);
  const [selectedInvoiceId, setSelectedInvoiceId] = useState<number | null>(null);

  const sortedInvoices = useMemo(
    () => [...invoices].sort((left, right) => right.id - left.id),
    [invoices],
  );
  const selectedInvoice =
    sortedInvoices.find((invoice) => invoice.id === selectedInvoiceId) ??
    sortedInvoices[0] ??
    null;

  const handleDocx = async (document: DealFeedDocument) => {
    setActionError(null);
    try {
      const result = await docxMutation.mutateAsync({ dealId, documentId: document.id });
      triggerBlobDownload(result.blob, result.filename);
      notifySuccess('DOCX скачан', result.filename);
    } catch (error) {
      const message = errorToMessage(error);
      setActionError(message);
      notifyError('Не удалось скачать DOCX', message);
    }
  };

  const readOnlyReason = !canManage ? 'Только просмотр: недостаточно прав' : null;

  const actions = (document: DealFeedDocument) => (
    <div className={styles.inlineActions}>
      <Button
        view="flat"
        size="s"
        href={`#/documents/${document.id}`}
        qa={`deal-document-open-item-${document.id}`}
      >
        Открыть
      </Button>
      <Button
        view="flat"
        size="s"
        onClick={() =>
          pdfMutation.mutate({
            kind: 'document',
            id: document.id,
            number: document.number,
            date: document.issuedAt,
            name:
              document.kind === 'invoice'
                ? 'Счет'
                : DOCUMENT_KIND_LABELS[document.kind] ?? undefined,
          })
        }
        qa={`deal-document-pdf-${document.id}`}
      >
        PDF
      </Button>
      {dealDocumentTemplateId(document.extra) !== null ? (
        <Button
          view="flat"
          size="s"
          onClick={() => void handleDocx(document)}
          qa={`deal-document-docx-${document.id}`}
        >
          DOCX
        </Button>
      ) : null}
    </div>
  );

  return (
    <div className={styles.tabContent} data-qa="deal-documents-tab">
      {sortedInvoices.length === 0 ? (
        <div className={styles.inlineAlert} data-qa="deal-documents-no-invoice">
          У сделки пока нет счёта. Создайте счёт во вкладке «Счета», чтобы формировать документы.
        </div>
      ) : (
        <div data-qa="deal-document-invoice-documents-block">
          {sortedInvoices.length > 1 ? (
            <Select
              label="Счёт"
              width="max"
              value={selectedInvoice ? [String(selectedInvoice.id)] : []}
              onUpdate={(values) => {
                const next = Number(values[0]);
                if (Number.isInteger(next) && next > 0) {
                  setSelectedInvoiceId(next);
                }
              }}
              qa="deal-document-invoice-select"
            >
              {sortedInvoices.map((invoice) => (
                <Select.Option key={invoice.id} value={String(invoice.id)}>
                  {invoice.number}
                </Select.Option>
              ))}
            </Select>
          ) : null}
          {selectedInvoice ? (
            <InvoiceDocumentsTab
              invoice={selectedInvoice}
              showUploads={false}
              rootQa="deal-document-invoice-documents"
            />
          ) : null}
        </div>
      )}

      <div className={styles.tabToolbar}>
        <div className={styles.tabToolbarActions}>
          <Tooltip disabled={readOnlyReason === null} content={readOnlyReason}>
            <span className={styles.disabledWrap}>
              <Button
                view="outlined"
                onClick={onUploadClick}
                loading={uploading}
                disabled={!canManage || uploading}
                qa="deal-document-upload"
              >
                <Button.Icon>
                  <ArrowUpFromLine width={16} height={16} aria-hidden />
                </Button.Icon>
                Загрузить документ
              </Button>
            </span>
          </Tooltip>
        </div>
      </div>

      {uploadError ? (
        <div
          className={styles.inlineAlert}
          role="alert"
          data-qa="deal-documents-upload-error"
        >
          {uploadError}
        </div>
      ) : null}
      {actionError ? (
        <div
          className={styles.inlineAlert}
          role="alert"
          data-qa="deal-documents-action-error"
        >
          {actionError}
        </div>
      ) : null}

      {feedLoading && documents.length === 0 ? (
        <TableSkeleton rows={4} columns={5} label="Загрузка документов сделки" />
      ) : feedError && documents.length === 0 ? (
        <ErrorState
          message={`Не удалось загрузить документы сделки: ${errorToMessage(feedError)}`}
          onRetry={onRetry}
        />
      ) : documents.length === 0 ? null : isMobile ? (
        <ul
          className={styles.mobileCards}
          aria-label="Документы сделки"
          data-qa="deal-documents-cards"
        >
          {documents.map((document) => (
            <li
              key={document.id}
              className={styles.mobileCard}
              data-qa={`deal-document-card-${document.id}`}
            >
              <div className={styles.mobileCardHead}>
                <span className={styles.mobileCardTitle}>{documentsTitle(document)}</span>
                <Label size="xs" theme={documentStatusTheme(document.status)}>
                  {DOCUMENT_STATUS_LABELS[document.status] ??
                    document.statusLabel ??
                    document.status}
                </Label>
              </div>
              <div className={styles.mobileCardRows}>
                <div>
                  <span className={styles.cardFieldLabel}>Тип</span>
                  <span>
                    {DOCUMENT_KIND_LABELS[document.kind] ??
                      document.kindLabel ??
                      document.kind}
                  </span>
                </div>
                <div>
                  <span className={styles.cardFieldLabel}>Номер</span>
                  <span>{document.number || 'Без номера'}</span>
                </div>
                <div>
                  <span className={styles.cardFieldLabel}>Дата</span>
                  <span>{document.issuedAt ? formatDateRu(document.issuedAt) : '—'}</span>
                </div>
              </div>
              {actions(document)}
            </li>
          ))}
        </ul>
      ) : (
        <div className={styles.tableScroll}>
          <table className={styles.dataTable} data-qa="deal-documents-table">
            <caption className={styles.srOnly}>Документы сделки</caption>
            <thead>
              <tr>
                <th scope="col">Тип</th>
                <th scope="col">Номер</th>
                <th scope="col">Дата</th>
                <th scope="col">Статус</th>
                <th scope="col" className={styles.colActions}>
                  <span className={styles.srOnly}>Действия</span>
                </th>
              </tr>
            </thead>
            <tbody>
              {documents.map((document) => (
                <tr key={document.id} data-qa={`deal-document-row-${document.id}`}>
                  <td>
                    <div className={styles.strongCell}>
                      {DOCUMENT_KIND_LABELS[document.kind] ??
                        document.kindLabel ??
                        document.kind}
                    </div>
                    {document.title ? (
                      <div className={styles.secondaryText}>{document.title}</div>
                    ) : null}
                  </td>
                  <td className={styles.nowrapCell}>
                    {document.number || (
                      <span className={styles.secondaryText}>Без номера</span>
                    )}
                  </td>
                  <td className={styles.nowrapCell}>
                    {document.issuedAt ? formatDateRu(document.issuedAt) : '—'}
                  </td>
                  <td>
                    <Label size="xs" theme={documentStatusTheme(document.status)}>
                      {DOCUMENT_STATUS_LABELS[document.status] ??
                        document.statusLabel ??
                        document.status}
                    </Label>
                  </td>
                  <td className={styles.colActions}>{actions(document)}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}
    </div>
  );
}

function documentsTitle(document: DealFeedDocument): string {
  return [
    DOCUMENT_KIND_LABELS[document.kind] ?? document.kindLabel ?? document.kind,
    document.number,
    document.title,
  ]
    .filter((part): part is string => Boolean(part))
    .join(' · ');
}
