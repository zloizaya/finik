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

'use client';

import { useRef, useState } from 'react';
import { Button, Flex, Label, Text, Tooltip } from '@gravity-ui/uikit';
import { ArrowDownFromLine, FileText, TrashBin, Xmark } from '@gravity-ui/icons';
import type { Attachment, AttachmentEntityType } from '../../../entities/attachment';
import { formatFileSize, triggerBlobDownload } from '../../../shared/lib/download';
import { formatDateTimeRu } from '../../../shared/lib/date';
import { notifyError, notifySuccess } from '../../../shared/lib/toasts';
import { PERMISSIONS } from '../../../shared/lib/permissions';
import { ConfirmDialog, EmptyState, ErrorState } from '../../../shared/ui';
import { TableSkeleton } from '../../../shared/ui/data-table';
import { useAuthStore } from '../../auth/model/auth-store';
import {
  ATTACHMENT_ACCEPT,
  attachmentErrorMessage,
  downloadAttachment,
  useAttachmentsQuery,
  useDeleteAttachmentMutation,
  useUploadAttachmentMutation,
  validateAttachmentFile,
} from '../api/attachments-api';
import styles from './attachments-panel.module.css';

export interface AttachmentsPanelProps {
  entityType: AttachmentEntityType;
  entityId: number | null;
  /** Роль может грузить/удалять (обратная совместимость). */
  canManage: boolean;
  canUpload?: boolean;
  canDelete?: boolean;
  /** Встроенная панель без внешних отступов (например, внутри вкладки «Документы»). */
  embedded?: boolean;
}

interface UploadError {
  id: string;
  file: File;
  message: string;
  retryable: boolean;
}

function fileTypeLabel(attachment: Attachment): string {
  const dot = attachment.fileName.lastIndexOf('.');
  if (dot !== -1) {
    const extension = attachment.fileName.slice(dot + 1).toUpperCase();
    if (extension.length <= 6) return extension;
  }
  if (attachment.mimeType.includes('/')) {
    return attachment.mimeType.split('/')[1]?.toUpperCase() ?? 'ФАЙЛ';
  }
  return 'ФАЙЛ';
}

function canPreview(attachment: Attachment): boolean {
  const mime = attachment.mimeType.toLowerCase();
  if (mime === 'application/pdf' || mime.startsWith('image/')) return true;
  return /\.(pdf|png|jpe?g|gif|webp)$/i.test(attachment.fileName);
}

/** Панель вложений документа: drag-n-drop, выбор файлов, список, открытие/скачивание, удаление. */
export function AttachmentsPanel({
  entityType,
  entityId,
  canManage,
  canUpload,
  canDelete,
  embedded = false,
}: AttachmentsPanelProps) {
  const attachmentsQuery = useAttachmentsQuery(entityType, entityId);
  const uploadMutation = useUploadAttachmentMutation();
  const deleteMutation = useDeleteAttachmentMutation();
  const inputRef = useRef<HTMLInputElement>(null);
  const [dragActive, setDragActive] = useState(false);
  const [pendingDelete, setPendingDelete] = useState<Attachment | null>(null);
  const [uploadErrors, setUploadErrors] = useState<UploadError[]>([]);

  const entityIdValue = entityId ?? 0;
  const allowUpload = canUpload ?? canManage;
  const allowDelete = canDelete ?? canManage;

  const uploadFiles = async (files: FileList | File[]) => {
    const list = Array.from(files);
    for (const file of list) {
      const problem = validateAttachmentFile(file);
      if (problem) {
        notifyError(`Файл «${file.name}» не загружен`, problem);
        setUploadErrors((previous) => [
          ...previous,
          {
            id: `${file.name}-${Date.now()}-${Math.random()}`,
            file,
            message: problem,
            retryable: false,
          },
        ]);
        continue;
      }
      try {
        await uploadMutation.mutateAsync({ entityType, entityId: entityIdValue, file });
        notifySuccess(`Файл «${file.name}» загружен`);
        setUploadErrors((previous) => previous.filter((item) => item.file !== file));
      } catch (error) {
        const message = attachmentErrorMessage(error);
        notifyError(`Файл «${file.name}» не загружен`, message);
        setUploadErrors((previous) => [
          ...previous,
          {
            id: `${file.name}-${Date.now()}-${Math.random()}`,
            file,
            message,
            retryable: true,
          },
        ]);
      }
    }
  };

  const download = async (attachment: Attachment) => {
    try {
      const { blob, filename } = await downloadAttachment(attachment);
      triggerBlobDownload(blob, filename);
      notifySuccess('Файл скачан', filename);
    } catch (error) {
      notifyError('Не удалось скачать вложение', attachmentErrorMessage(error));
    }
  };

  const open = async (attachment: Attachment) => {
    try {
      const { blob } = await downloadAttachment(attachment);
      const url = URL.createObjectURL(blob);
      const opened = window.open(url, '_blank', 'noopener,noreferrer');
      if (!opened) {
        triggerBlobDownload(blob, attachment.fileName);
        URL.revokeObjectURL(url);
        return;
      }
      window.setTimeout(() => URL.revokeObjectURL(url), 60_000);
    } catch (error) {
      notifyError('Не удалось открыть вложение', attachmentErrorMessage(error));
    }
  };

  const confirmDelete = async () => {
    if (!pendingDelete) return;
    try {
      await deleteMutation.mutateAsync({ id: pendingDelete.id, entityType, entityId: entityIdValue });
      notifySuccess(`Вложение «${pendingDelete.fileName}» удалено`);
      setPendingDelete(null);
    } catch (error) {
      notifyError('Не удалось удалить вложение', attachmentErrorMessage(error));
    }
  };

  const isEmpty = attachmentsQuery.isSuccess && attachmentsQuery.data.length === 0;

  return (
    <Flex
      direction="column"
      gap={3}
      qa="attachments-panel"
      className={embedded ? `${styles.panel} ${styles.panelEmbedded}` : styles.panel}
    >
      {allowUpload ? (
        <div
          className={dragActive ? `${styles.dropzone} ${styles.dropzoneActive}` : styles.dropzone}
          onDragOver={(event) => {
            event.preventDefault();
            setDragActive(true);
          }}
          onDragLeave={() => setDragActive(false)}
          onDrop={(event) => {
            event.preventDefault();
            setDragActive(false);
            if (event.dataTransfer.files.length > 0) {
              void uploadFiles(event.dataTransfer.files);
            }
          }}
          data-qa="attachments-dropzone"
        >
          <span className={styles.dropIcon} aria-hidden>
            <ArrowDownFromLine width={24} height={24} />
          </span>
          <span className={styles.dropText}>
            <Text variant="body-2">Перетащите файлы сюда</Text>
            <Text variant="caption-2" color="secondary">
              До 10 МБ: pdf, изображения, csv, xlsx, docx, zip и другие документы
            </Text>
          </span>
          <Button
            view={embedded && isEmpty ? 'action' : 'outlined'}
            size="m"
            loading={uploadMutation.isPending}
            onClick={() => inputRef.current?.click()}
            qa="attachments-pick-files"
          >
            Выбрать файлы
          </Button>
          <input
            ref={inputRef}
            type="file"
            className={styles.hiddenInput}
            accept={ATTACHMENT_ACCEPT}
            multiple
            onChange={(event) => {
              if (event.target.files && event.target.files.length > 0) {
                void uploadFiles(event.target.files);
              }
              event.target.value = '';
            }}
            data-qa="attachments-file-input"
          />
        </div>
      ) : (
        <div className={styles.readOnlyHint} role="note">
          Загрузка вложений недоступна для вашей роли. Файлы можно просматривать и скачивать.
        </div>
      )}

      {uploadMutation.isPending ? (
        <div className={styles.uploadStatus} role="status" aria-live="polite">
          Загрузка файлов…
        </div>
      ) : null}

      {uploadErrors.length > 0 ? (
        <div className={styles.uploadErrors} role="alert">
          {uploadErrors.map((item) => (
            <div key={item.id} className={styles.uploadErrorRow}>
              <span className={styles.uploadErrorText}>
                <strong>{item.file.name}</strong>: {item.message}
              </span>
              <span className={styles.uploadErrorActions}>
                {item.retryable ? (
                  <Button
                    view="flat"
                    size="s"
                    onClick={() => {
                      setUploadErrors((previous) =>
                        previous.filter((candidate) => candidate.id !== item.id),
                      );
                      void uploadFiles([item.file]);
                    }}
                    qa="attachment-retry-upload"
                  >
                    Повторить
                  </Button>
                ) : null}
                <Button
                  view="flat"
                  size="s"
                  aria-label={`Скрыть ошибку загрузки ${item.file.name}`}
                  onClick={() =>
                    setUploadErrors((previous) =>
                      previous.filter((candidate) => candidate.id !== item.id),
                    )
                  }
                >
                  <Xmark width={14} height={14} aria-hidden />
                </Button>
              </span>
            </div>
          ))}
        </div>
      ) : null}

      {attachmentsQuery.isLoading ? (
        <TableSkeleton rows={3} columns={4} label="Загрузка вложений" />
      ) : null}
      {attachmentsQuery.isError ? (
        <ErrorState
          message="Не удалось загрузить список вложений"
          onRetry={() => void attachmentsQuery.refetch()}
        />
      ) : null}

      {isEmpty ? (
        <EmptyState
          icon={<FileText width={40} height={40} aria-hidden />}
          title="Вложений пока нет"
          description="Загрузите договор, счёт-фактуру или скан документа — файлы будут доступны из карточки счёта."
          action={
            allowUpload && !embedded ? (
              <Button
                view="outlined"
                onClick={() => inputRef.current?.click()}
                qa="attachments-empty-pick"
              >
                Выбрать файлы
              </Button>
            ) : undefined
          }
        />
      ) : null}

      {attachmentsQuery.isSuccess && attachmentsQuery.data.length > 0 ? (
        <Flex direction="column" gap={2} data-qa="attachments-list">
          {attachmentsQuery.data.map((attachment) => (
            <div key={attachment.id} className={styles.item} data-qa="attachment-item">
              <span className={styles.itemIcon} aria-hidden>
                <FileText width={18} height={18} />
              </span>
              <div className={styles.itemInfo}>
                <span className={styles.itemName} title={attachment.fileName}>
                  {attachment.fileName}
                </span>
                <span className={styles.itemMeta}>
                  <Label size="xs" theme="normal">
                    {fileTypeLabel(attachment)}
                  </Label>
                  <span>{formatFileSize(attachment.size)}</span>
                  <span>{formatDateTimeRu(attachment.createdAt)}</span>
                  <Label size="xs" theme="success">
                    Загружен
                  </Label>
                </span>
              </div>
              <div className={styles.itemActions}>
                {canPreview(attachment) ? (
                  <Tooltip content="Открыть в новой вкладке" disablePortal>
                    <Button
                      view="flat"
                      size="s"
                      onClick={() => void open(attachment)}
                      qa="attachment-open"
                    >
                      Открыть
                    </Button>
                  </Tooltip>
                ) : null}
                <Button
                  view="flat"
                  size="s"
                  onClick={() => void download(attachment)}
                  qa="attachment-download"
                >
                  Скачать
                </Button>
                {allowDelete ? (
                  <Button
                    view="flat-danger"
                    size="s"
                    onClick={() => setPendingDelete(attachment)}
                    qa="attachment-delete"
                    aria-label={`Удалить ${attachment.fileName}`}
                  >
                    <TrashBin width={16} height={16} aria-hidden />
                  </Button>
                ) : null}
              </div>
            </div>
          ))}
        </Flex>
      ) : null}

      <ConfirmDialog
        open={pendingDelete !== null}
        title="Удалить вложение?"
        message={`Файл «${pendingDelete?.fileName ?? ''}» будет удалён без возможности восстановления.`}
        confirmLabel="Удалить"
        danger
        loading={deleteMutation.isPending}
        onConfirm={() => void confirmDelete()}
        onClose={() => setPendingDelete(null)}
      />
    </Flex>
  );
}

/** Панель вложений с проверкой прав по permissions (fallback по роли для старых сессий). */
export function RoleAwareAttachmentsPanel(props: Omit<AttachmentsPanelProps, 'canManage' | 'canUpload' | 'canDelete'>) {
  const roles = useAuthStore((state) => state.roles);
  const permissions = useAuthStore((state) => state.permissions);
  const hasAdmin = roles.includes('admin');
  const hasPermissionList = permissions.length > 0;
  const isManagerLegacy = !hasPermissionList && roles.includes('manager');
  const canUpload =
    hasAdmin ||
    isManagerLegacy ||
    (hasPermissionList && permissions.includes(PERMISSIONS.attachmentCreate));
  const canDelete =
    hasAdmin ||
    isManagerLegacy ||
    (hasPermissionList && permissions.includes(PERMISSIONS.attachmentDelete));

  return (
    <AttachmentsPanel
      {...props}
      canManage={canUpload || canDelete}
      canUpload={canUpload}
      canDelete={canDelete}
    />
  );
}
