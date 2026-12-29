/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

'use client';

import { forwardRef, useCallback, useImperativeHandle, useRef, useState } from 'react';
import { Button, Flex, Label, Loader, Select, Text } from '@gravity-ui/uikit';
import { ArrowDownFromLine, ArrowRotateRight, FileText, TrashBin } from '@gravity-ui/icons';
import type { Attachment } from '../../../entities/attachment';
import { formatDateTimeRu } from '../../../shared/lib/date';
import { formatFileSize, triggerBlobDownload } from '../../../shared/lib/download';
import { notifyError, notifySuccess } from '../../../shared/lib/toasts';
import { ConfirmDialog, EmptyState, ErrorState, SectionLoader } from '../../../shared/ui';
import {
  STOCK_RECEIPT_ATTACHMENT_ACCEPT,
  STOCK_RECEIPT_DOCUMENT_TYPE_OPTIONS,
  attachmentErrorMessage,
  downloadAttachment,
  stockReceiptDocumentTypeLabel,
  useAttachmentsQuery,
  useDeleteAttachmentMutation,
  useUpdateAttachmentMetaMutation,
  useUploadAttachmentMutation,
  validateStockReceiptAttachmentFile,
  type StockReceiptDocumentType,
} from '../../attachments/api/attachments-api';
import styles from './stock-receipt-files-panel.module.css';

interface PendingReceiptFile {
  key: string;
  file: File;
  documentType: StockReceiptDocumentType;
  status: 'staged' | 'uploading' | 'error';
  error: string | null;
}

export interface StockReceiptFilesPanelHandle {
  /** Загружает отложенные (до сохранения черновика) файлы в созданную приёмку. */
  uploadPending: (receiptId: number) => Promise<{ uploaded: number; failed: number }>;
}

export interface StockReceiptFilesPanelProps {
  receiptId: number | null;
  /** Право загружать/удалять/менять тип документа. */
  canManage: boolean;
  /** Проведённая приёмка или режим только просмотра: только скачивание/просмотр. */
  readOnly: boolean;
}

let pendingFileCounter = 0;

function nextPendingFileKey(): string {
  pendingFileCounter += 1;
  return `stock-receipt-file-${pendingFileCounter}`;
}

function isPreviewable(attachment: Attachment): boolean {
  return attachment.mimeType === 'application/pdf' || attachment.mimeType.startsWith('image/');
}

const DOC_TYPE_SELECT_OPTIONS = STOCK_RECEIPT_DOCUMENT_TYPE_OPTIONS.map((option) => ({
  value: option.value,
  content: option.label,
}));

function normalizeDocumentType(value: unknown): StockReceiptDocumentType {
  return value === 'receipt' || value === 'invoice' || value === 'upd' || value === 'other'
    ? value
    : 'other';
}

/**
 * Блок документов приёмки: drag-n-drop, выбор типа документа, статус загрузки,
 * повтор ошибки, скачивание/просмотр и удаление с подтверждением.
 * Новые файлы до сохранения черновика откладываются и загружаются после POST.
 */
export const StockReceiptFilesPanel = forwardRef<
  StockReceiptFilesPanelHandle,
  StockReceiptFilesPanelProps
>(function StockReceiptFilesPanel({ receiptId, canManage, readOnly }, ref) {
  const uploadAllowed = canManage && !readOnly;
  const attachmentsQuery = useAttachmentsQuery('stock-receipt', receiptId);
  const uploadMutation = useUploadAttachmentMutation();
  const deleteMutation = useDeleteAttachmentMutation();
  const updateMetaMutation = useUpdateAttachmentMetaMutation();
  const inputRef = useRef<HTMLInputElement>(null);

  const [dragActive, setDragActive] = useState(false);
  const [validationErrors, setValidationErrors] = useState<string[]>([]);
  const [pending, setPendingState] = useState<PendingReceiptFile[]>([]);
  const pendingRef = useRef<PendingReceiptFile[]>([]);
  const [pendingDelete, setPendingDelete] = useState<Attachment | null>(null);
  const [changingTypeId, setChangingTypeId] = useState<string | null>(null);

  const setPending = useCallback(
    (updater: PendingReceiptFile[] | ((current: PendingReceiptFile[]) => PendingReceiptFile[])) => {
      const next = typeof updater === 'function' ? updater(pendingRef.current) : updater;
      pendingRef.current = next;
      setPendingState(next);
    },
    [],
  );

  const uploadItem = useCallback(
    async (item: PendingReceiptFile, targetReceiptId: number): Promise<boolean> => {
      setPending((current) =>
        current.map((entry) =>
          entry.key === item.key
            ? { ...entry, status: 'uploading', error: null }
            : entry,
        ),
      );
      try {
        await uploadMutation.mutateAsync({
          entityType: 'stock-receipt',
          entityId: targetReceiptId,
          file: item.file,
          meta: { documentType: item.documentType },
        });
        setPending((current) => current.filter((entry) => entry.key !== item.key));
        notifySuccess(`Файл «${item.file.name}» загружен`);
        return true;
      } catch (error) {
        const message = attachmentErrorMessage(error);
        setPending((current) =>
          current.map((entry) =>
            entry.key === item.key
              ? { ...entry, status: 'error', error: message }
              : entry,
          ),
        );
        notifyError(`Файл «${item.file.name}» не загружен`, message);
        return false;
      }
    },
    [setPending, uploadMutation],
  );

  useImperativeHandle(
    ref,
    () => ({
      uploadPending: async (targetReceiptId: number) => {
        const staged = pendingRef.current.filter((entry) => entry.status === 'staged');
        let uploaded = 0;
        let failed = 0;
        for (const item of staged) {
          const ok = await uploadItem(item, targetReceiptId);
          if (ok) uploaded += 1;
          else failed += 1;
        }
        return { uploaded, failed };
      },
    }),
    [uploadItem],
  );

  const queueFiles = useCallback(
    (fileList: FileList | File[]) => {
      const files = Array.from(fileList);
      if (files.length === 0) return;
      const errors: string[] = [];
      const valid: File[] = [];
      for (const file of files) {
        const problem = validateStockReceiptAttachmentFile(file);
        if (problem) {
          errors.push(`${file.name}: ${problem}`);
        } else {
          valid.push(file);
        }
      }
      setValidationErrors(errors);
      if (errors.length > 0) {
        notifyError('Файл не прошёл проверку', errors[0]);
      }
      if (valid.length === 0) return;

      const queued: PendingReceiptFile[] = valid.map((file) => ({
        key: nextPendingFileKey(),
        file,
        documentType: 'receipt',
        status: receiptId === null ? 'staged' : 'uploading',
        error: null,
      }));
      setPending((current) => [...current, ...queued]);

      if (receiptId !== null) {
        for (const item of queued) {
          void uploadItem(item, receiptId);
        }
      }
    },
    [receiptId, setPending, uploadItem],
  );

  const retryPending = (item: PendingReceiptFile) => {
    if (receiptId === null || item.status === 'uploading') return;
    void uploadItem(item, receiptId);
  };

  const removePending = (item: PendingReceiptFile) => {
    if (item.status === 'uploading') return;
    setPending((current) => current.filter((entry) => entry.key !== item.key));
  };

  const changePendingDocType = (key: string, value: string) => {
    setPending((current) =>
      current.map((entry) =>
        entry.key === key
          ? { ...entry, documentType: normalizeDocumentType(value) }
          : entry,
      ),
    );
  };

  const download = async (attachment: Attachment) => {
    try {
      const { blob, filename } = await downloadAttachment(attachment);
      triggerBlobDownload(blob, filename);
    } catch (error) {
      notifyError('Не удалось скачать документ', attachmentErrorMessage(error));
    }
  };

  const openInNewTab = async (attachment: Attachment) => {
    try {
      const { blob } = await downloadAttachment(attachment);
      const url = URL.createObjectURL(blob);
      window.open(url, '_blank', 'noopener,noreferrer');
      window.setTimeout(() => URL.revokeObjectURL(url), 60_000);
    } catch (error) {
      notifyError('Не удалось открыть документ', attachmentErrorMessage(error));
    }
  };

  const confirmDelete = async () => {
    if (!pendingDelete || receiptId === null) return;
    try {
      await deleteMutation.mutateAsync({
        id: pendingDelete.id,
        entityType: 'stock-receipt',
        entityId: receiptId,
      });
      notifySuccess(`Документ «${pendingDelete.fileName}» удалён`);
      setPendingDelete(null);
    } catch (error) {
      notifyError('Не удалось удалить документ', attachmentErrorMessage(error));
    }
  };

  const changeExistingDocType = async (attachment: Attachment, value: string) => {
    if (receiptId === null) return;
    setChangingTypeId(attachment.id);
    try {
      await updateMetaMutation.mutateAsync({
        id: attachment.id,
        entityType: 'stock-receipt',
        entityId: receiptId,
        documentType: normalizeDocumentType(value),
      });
      notifySuccess('Тип документа обновлён', attachment.fileName);
    } catch (error) {
      notifyError('Не удалось изменить тип документа', attachmentErrorMessage(error));
    } finally {
      setChangingTypeId(null);
    }
  };

  const attachments = attachmentsQuery.data ?? [];
  const showStagedHint = receiptId === null && uploadAllowed;

  return (
    <Flex direction="column" gap={3} qa="stock-receipt-files" className={styles.root}>
      {uploadAllowed ? (
        <>
          <div
            className={`${styles.dropzone} ${dragActive ? styles.dropzoneActive : ''}`}
            role="group"
            aria-label="Загрузка документов"
            onDragEnter={(event) => {
              event.preventDefault();
              setDragActive(true);
            }}
            onDragOver={(event) => {
              event.preventDefault();
              event.dataTransfer.dropEffect = 'copy';
              setDragActive(true);
            }}
            onDragLeave={(event) => {
              if (!event.currentTarget.contains(event.relatedTarget as Node | null)) {
                setDragActive(false);
              }
            }}
            onDrop={(event) => {
              event.preventDefault();
              setDragActive(false);
              if (event.dataTransfer.files.length > 0) {
                queueFiles(event.dataTransfer.files);
              }
            }}
            data-qa="stock-receipt-files-dropzone"
          >
            <span className={styles.dropzoneIcon} aria-hidden>
              <ArrowDownFromLine width={28} height={28} />
            </span>
            <Text variant="body-2" className={styles.dropzoneTitle}>
              Перетащите файлы сюда или выберите на компьютере
            </Text>
            <span className={styles.dropzoneHint}>
              PDF, JPG/JPEG, PNG, DOCX, XLSX · до 10 МБ
            </span>
            <Button
              type="button"
              view="outlined"
              onClick={(event) => {
                event.stopPropagation();
                inputRef.current?.click();
              }}
              qa="stock-receipt-files-choose"
            >
              Выбрать файлы
            </Button>
            {showStagedHint ? (
              <Text className={styles.dropzoneHint} data-qa="stock-receipt-files-save-hint">
                Сначала сохраните черновик — файлы загрузятся автоматически.
              </Text>
            ) : null}
            <input
              ref={inputRef}
              type="file"
              className={styles.hiddenInput}
              accept={STOCK_RECEIPT_ATTACHMENT_ACCEPT}
              multiple
              onChange={(event) => {
                if (event.target.files && event.target.files.length > 0) {
                  queueFiles(event.target.files);
                }
                event.target.value = '';
              }}
              data-qa="stock-receipt-file-input"
            />
          </div>
          {validationErrors.length > 0 ? (
            <div className={styles.validationErrors} role="alert" data-qa="stock-receipt-file-errors">
              {validationErrors.map((error) => (
                <Text key={error} color="danger" variant="body-1">
                  {error}
                </Text>
              ))}
            </div>
          ) : null}
        </>
      ) : (
        <Text color="secondary" variant="body-2" data-qa="stock-receipt-files-readonly-hint">
          {readOnly
            ? 'Документы доступны только для просмотра и скачивания.'
            : 'Недостаточно прав для загрузки документов.'}
        </Text>
      )}

      {pending.length > 0 ? (
        <div className={styles.list} data-qa="stock-receipt-pending-files">
          {pending.map((item, index) => (
            <div
              key={item.key}
              className={styles.item}
              data-qa={`stock-receipt-pending-file-${index}`}
            >
              <FileText width={18} height={18} aria-hidden className={styles.itemIcon} />
              <div className={styles.itemInfo}>
                <span className={styles.itemName}>{item.file.name}</span>
                <span className={styles.itemMeta}>{formatFileSize(item.file.size)}</span>
                <span className={styles.itemStatus}>
                  <Label
                    theme={item.status === 'error' ? 'danger' : 'info'}
                    size="s"
                  >
                    {item.status === 'staged'
                      ? 'Ожидает сохранения черновика'
                      : item.status === 'uploading'
                        ? 'Загрузка…'
                        : 'Ошибка загрузки'}
                  </Label>
                  {item.status === 'error' ? (
                    <Text color="danger" variant="body-1" role="alert">
                      {item.error ?? 'Не удалось загрузить файл'}
                    </Text>
                  ) : null}
                </span>
              </div>
              <div className={styles.itemControls}>
                {uploadAllowed ? (
                  <Select
                    size="m"
                    width={220}
                    className={styles.docTypeSelect}
                    value={[item.documentType]}
                    options={DOC_TYPE_SELECT_OPTIONS}
                    onUpdate={(values) =>
                      changePendingDocType(item.key, values[0] ?? 'other')
                    }
                    disabled={item.status === 'uploading'}
                    aria-label="Тип документа"
                    qa={`stock-receipt-pending-file-doctype-${index}`}
                  />
                ) : (
                  <Text color="secondary" variant="body-2">
                    {stockReceiptDocumentTypeLabel(item.documentType)}
                  </Text>
                )}
                <div className={styles.itemActions}>
                  {item.status === 'uploading' ? <Loader size="s" aria-hidden /> : null}
                  {item.status === 'error' && receiptId !== null && uploadAllowed ? (
                    <Button
                      type="button"
                      view="outlined"
                      size="s"
                      onClick={() => retryPending(item)}
                      qa={`stock-receipt-pending-file-retry-${index}`}
                    >
                      <Button.Icon>
                        <ArrowRotateRight width={16} height={16} aria-hidden />
                      </Button.Icon>
                      Повторить
                    </Button>
                  ) : null}
                  {uploadAllowed && item.status !== 'uploading' ? (
                    <Button
                      type="button"
                      view="flat"
                      size="s"
                      onClick={() => removePending(item)}
                      aria-label={`Убрать файл ${item.file.name}`}
                      title="Убрать файл"
                      qa={`stock-receipt-pending-file-remove-${index}`}
                    >
                      <TrashBin width={16} height={16} aria-hidden />
                    </Button>
                  ) : null}
                </div>
              </div>
            </div>
          ))}
        </div>
      ) : null}

      {receiptId !== null ? (
        <>
          {attachmentsQuery.isLoading ? <SectionLoader label="Загрузка документов" /> : null}
          {attachmentsQuery.isError ? (
            <ErrorState
              message="Не удалось загрузить список документов"
              onRetry={() => void attachmentsQuery.refetch()}
            />
          ) : null}
          {attachmentsQuery.isSuccess && attachments.length === 0 ? (
            <EmptyState
              title="Документов пока нет"
              description={
                uploadAllowed
                  ? 'Загрузите товарную накладную, счёт-фактуру, УПД или другой документ'
                  : 'К приёмке не прикреплено документов'
              }
            />
          ) : null}
          {attachmentsQuery.isSuccess && attachments.length > 0 ? (
            <div className={styles.list} data-qa="stock-receipt-files-list">
              {attachments.map((attachment) => {
                const documentType = normalizeDocumentType(attachment.meta?.documentType);
                return (
                  <div
                    key={attachment.id}
                    className={styles.item}
                    data-qa={`stock-receipt-file-${attachment.id}`}
                  >
                    <FileText width={18} height={18} aria-hidden className={styles.itemIcon} />
                    <div className={styles.itemInfo}>
                      <span className={styles.itemName}>{attachment.fileName}</span>
                      <span className={styles.itemMeta}>
                        {formatFileSize(attachment.size)} · {formatDateTimeRu(attachment.createdAt)}
                      </span>
                    </div>
                    <div className={styles.itemControls}>
                      {uploadAllowed ? (
                        <Select
                          size="m"
                          width={220}
                          className={styles.docTypeSelect}
                          value={[documentType]}
                          options={DOC_TYPE_SELECT_OPTIONS}
                          onUpdate={(values) =>
                            void changeExistingDocType(attachment, values[0] ?? 'other')
                          }
                          disabled={changingTypeId === attachment.id}
                          aria-label="Тип документа"
                          qa={`stock-receipt-file-doctype-${attachment.id}`}
                        />
                      ) : (
                        <Text color="secondary" variant="body-2">
                          {stockReceiptDocumentTypeLabel(documentType)}
                        </Text>
                      )}
                      <div className={styles.itemActions}>
                        {isPreviewable(attachment) ? (
                          <Button
                            type="button"
                            view="flat"
                            size="s"
                            onClick={() => void openInNewTab(attachment)}
                            qa="stock-receipt-file-open"
                          >
                            Просмотреть
                          </Button>
                        ) : null}
                        <Button
                          type="button"
                          view="flat"
                          size="s"
                          onClick={() => void download(attachment)}
                          qa="stock-receipt-file-download"
                        >
                          Скачать
                        </Button>
                        {uploadAllowed ? (
                          <Button
                            type="button"
                            view="flat"
                            size="s"
                            onClick={() => setPendingDelete(attachment)}
                            aria-label={`Удалить ${attachment.fileName}`}
                            title="Удалить документ"
                            qa="stock-receipt-file-delete"
                          >
                            <TrashBin width={16} height={16} aria-hidden />
                          </Button>
                        ) : null}
                      </div>
                    </div>
                  </div>
                );
              })}
            </div>
          ) : null}
        </>
      ) : null}

      <ConfirmDialog
        open={pendingDelete !== null}
        title="Удалить документ?"
        message={`Документ «${pendingDelete?.fileName ?? ''}» будет удалён без возможности восстановления.`}
        confirmLabel="Удалить"
        danger
        loading={deleteMutation.isPending}
        onConfirm={() => void confirmDelete()}
        onClose={() => setPendingDelete(null)}
      />
    </Flex>
  );
});
