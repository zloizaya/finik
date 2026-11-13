'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useRef, useState, type DragEvent } from 'react';
import { Button, Card, Icon, Text } from '@gravity-ui/uikit';
import { ArrowDownFromLine, FileText, Plus, TrashBin } from '@gravity-ui/icons';
import type { Attachment, AttachmentEntityType } from '../../../entities/attachment';
import { formatDateTimeRu } from '../../../shared/lib/date';
import { formatFileSize, triggerBlobDownload } from '../../../shared/lib/download';
import { notifyError, notifySuccess } from '../../../shared/lib/toasts';
import { ConfirmDialog, EmptyState, ErrorState, SectionLoader } from '../../../shared/ui';
import {
  ATTACHMENT_ACCEPT,
  attachmentErrorMessage,
  downloadAttachment,
  useDeleteAttachmentMutation,
  useUploadAttachmentMutation,
  validateAttachmentFile,
} from '../../attachments/api/attachments-api';
import styles from './document-detail.module.css';

interface DocumentAttachmentsCardProps {
  entityType: AttachmentEntityType;
  entityId: number;
  attachments: Attachment[];
  loading: boolean;
  error: Error | null;
  canManage: boolean;
  onRetry: () => void;
}

export function DocumentAttachmentsCard({
  entityType,
  entityId,
  attachments,
  loading,
  error,
  canManage,
  onRetry,
}: DocumentAttachmentsCardProps) {
  const upload = useUploadAttachmentMutation();
  const remove = useDeleteAttachmentMutation();
  const inputRef = useRef<HTMLInputElement>(null);
  const [dragActive, setDragActive] = useState(false);
  const [pendingDelete, setPendingDelete] = useState<Attachment | null>(null);

  const hasFiles = attachments.length > 0;

  async function uploadFiles(files: FileList | File[]) {
    for (const file of Array.from(files)) {
      const validationError = validateAttachmentFile(file);
      if (validationError) {
        notifyError('Не удалось загрузить файл', `${file.name}: ${validationError}`);
        continue;
      }
      try {
        await upload.mutateAsync({ entityType, entityId, file });
        notifySuccess('Файл загружен', file.name);
      } catch (uploadError) {
        notifyError('Не удалось загрузить файл', attachmentErrorMessage(uploadError));
      }
    }
  }

  async function confirmDelete() {
    if (!pendingDelete) return;
    try {
      await remove.mutateAsync({ id: pendingDelete.id, entityType, entityId });
      notifySuccess('Файл удалён', pendingDelete.fileName);
      setPendingDelete(null);
    } catch (deleteError) {
      notifyError('Не удалось удалить файл', attachmentErrorMessage(deleteError));
    }
  }

  async function downloadFile(attachment: Attachment) {
    try {
      const { blob, filename } = await downloadAttachment(attachment);
      triggerBlobDownload(blob, filename || attachment.fileName);
    } catch (downloadError) {
      notifyError('Не удалось скачать файл', attachmentErrorMessage(downloadError));
    }
  }

  function handleDrop(event: DragEvent<HTMLDivElement>) {
    event.preventDefault();
    setDragActive(false);
    if (event.dataTransfer.files.length > 0) void uploadFiles(event.dataTransfer.files);
  }

  if (loading) return <SectionLoader />;
  if (error) return <ErrorState message={error.message} onRetry={onRetry} />;

  return (
    <div className={styles.attachments} data-qa="attachments-panel">
      {hasFiles ? (
        attachments.map((attachment) => (
          <Card
            key={attachment.id}
            view="outlined"
            className={styles.fileCard}
            qa="attachment-item"
          >
            <span className={styles.fileIcon} aria-hidden>
              <Icon data={FileText} size={20} />
            </span>
            <div className={styles.fileInfo}>
              <span className={styles.fileName} title={attachment.fileName}>
                {attachment.fileName}
              </span>
              <span className={styles.fileMeta}>
                {formatFileSize(attachment.size)} · {formatDateTimeRu(attachment.createdAt)}
              </span>
            </div>
            <div className={styles.fileActions}>
              <Button view="flat" onClick={() => void downloadFile(attachment)} qa="attachment-download">
                Скачать
              </Button>
              {canManage ? (
                <Button
                  view="flat-danger"
                  onClick={() => setPendingDelete(attachment)}
                  qa="attachment-delete"
                  aria-label={`Удалить ${attachment.fileName}`}
                >
                  <Icon data={TrashBin} size={16} />
                </Button>
              ) : null}
            </div>
          </Card>
        ))
      ) : (
        <EmptyState
          title="Файл не прикреплён"
          description="Загрузите скан или оригинал документа."
        />
      )}

      {canManage ? (
        <>
          {hasFiles ? (
            <div>
              <Button view="outlined" onClick={() => inputRef.current?.click()} loading={upload.isPending}>
                <Button.Icon>
                  <Plus width={16} height={16} aria-hidden />
                </Button.Icon>
                Добавить файл
              </Button>
            </div>
          ) : (
            <div
              className={`${styles.dropzone}${dragActive ? ` ${styles.dropzoneActive}` : ''}`}
              role="button"
              tabIndex={0}
              data-qa="attachments-dropzone"
              onClick={() => inputRef.current?.click()}
              onKeyDown={(event) => {
                if (event.key === 'Enter' || event.key === ' ') {
                  event.preventDefault();
                  inputRef.current?.click();
                }
              }}
              onDragOver={(event) => {
                event.preventDefault();
                setDragActive(true);
              }}
              onDragLeave={() => setDragActive(false)}
              onDrop={handleDrop}
            >
              <Icon data={ArrowDownFromLine} size={24} />
              <Text>Перетащите файл сюда или нажмите, чтобы выбрать</Text>
              <span className={styles.dropzoneHint}>
                До 10 МБ: pdf, изображения, csv, xlsx, docx, zip и другие документы
              </span>
            </div>
          )}
          <input
            ref={inputRef}
            type="file"
            className={styles.hiddenInput}
            accept={ATTACHMENT_ACCEPT}
            multiple
            data-qa="attachments-file-input"
            onChange={(event) => {
              if (event.target.files && event.target.files.length > 0) {
                void uploadFiles(event.target.files);
              }
              event.target.value = '';
            }}
          />
        </>
      ) : null}

      <ConfirmDialog
        open={pendingDelete !== null}
        title="Удалить вложение?"
        message={`Файл «${pendingDelete?.fileName ?? ''}» будет удалён без возможности восстановления.`}
        confirmLabel="Удалить"
        danger
        loading={remove.isPending}
        onConfirm={() => void confirmDelete()}
        onClose={() => setPendingDelete(null)}
      />
    </div>
  );
}
