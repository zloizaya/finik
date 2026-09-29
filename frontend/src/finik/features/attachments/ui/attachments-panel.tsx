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
import { Button, Flex, Text } from '@gravity-ui/uikit';
import { ArrowDownFromLine, FileText, TrashBin } from '@gravity-ui/icons';
import type { Attachment, AttachmentEntityType } from '../../../entities/attachment';
import { formatFileSize, triggerBlobDownload } from '../../../shared/lib/download';
import { formatDateTimeRu } from '../../../shared/lib/date';
import { notifyError, notifySuccess } from '../../../shared/lib/toasts';
import { ConfirmDialog, EmptyState, ErrorState, SectionLoader } from '../../../shared/ui';
import { useMeQuery } from '../../auth/api/auth-api';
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
  /** Роль может грузить/удалять (RBAC: admin + manager; accountant — только просмотр). */
  canManage: boolean;
}

/** Панель вложений документа: drag-n-drop загрузка, список, скачивание, удаление. */
export function AttachmentsPanel({ entityType, entityId, canManage }: AttachmentsPanelProps) {
  const attachmentsQuery = useAttachmentsQuery(entityType, entityId);
  const uploadMutation = useUploadAttachmentMutation();
  const deleteMutation = useDeleteAttachmentMutation();
  const inputRef = useRef<HTMLInputElement>(null);
  const [dragActive, setDragActive] = useState(false);
  const [pendingDelete, setPendingDelete] = useState<Attachment | null>(null);

  const entityIdValue = entityId ?? 0;

  const upload = async (files: FileList | File[]) => {
    for (const file of Array.from(files)) {
      const problem = validateAttachmentFile(file);
      if (problem) {
        notifyError(`Файл «${file.name}» не загружен`, problem);
        continue;
      }
      try {
        await uploadMutation.mutateAsync({ entityType, entityId: entityIdValue, file });
        notifySuccess(`Файл «${file.name}» загружен`);
      } catch (error) {
        notifyError(`Файл «${file.name}» не загружен`, attachmentErrorMessage(error));
      }
    }
  };

  const download = async (attachment: Attachment) => {
    try {
      const { blob, filename } = await downloadAttachment(attachment);
      triggerBlobDownload(blob, filename);
    } catch (error) {
      notifyError('Не удалось скачать вложение', attachmentErrorMessage(error));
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

  return (
    <Flex direction="column" gap={2} qa="attachments-panel">
      {canManage ? (
        <>
          <div
            className={`${styles.dropzone} ${dragActive ? styles.dropzoneActive : ''}`}
            onDragOver={(event) => {
              event.preventDefault();
              setDragActive(true);
            }}
            onDragLeave={() => setDragActive(false)}
            onDrop={(event) => {
              event.preventDefault();
              setDragActive(false);
              if (event.dataTransfer.files.length > 0) {
                void upload(event.dataTransfer.files);
              }
            }}
            onClick={() => inputRef.current?.click()}
            role="button"
            tabIndex={0}
            onKeyDown={(event) => {
              if (event.key === 'Enter' || event.key === ' ') inputRef.current?.click();
            }}
            data-qa="attachments-dropzone"
          >
            <ArrowDownFromLine width={24} height={24} aria-hidden />
            <Text>Перетащите файл сюда или нажмите, чтобы выбрать</Text>
            <Text className={styles.dropzoneHint}>До 10 МБ: pdf, изображения, csv, xlsx, docx, zip и другие документы</Text>
            <input
              ref={inputRef}
              type="file"
              className={styles.hiddenInput}
              accept={ATTACHMENT_ACCEPT}
              multiple
              onChange={(event) => {
                if (event.target.files && event.target.files.length > 0) {
                  void upload(event.target.files);
                }
                event.target.value = '';
              }}
              data-qa="attachments-file-input"
            />
          </div>
          {uploadMutation.isPending ? <SectionLoader /> : null}
        </>
      ) : null}

      {attachmentsQuery.isPending ? <SectionLoader /> : null}
      {attachmentsQuery.isError ? (
        <ErrorState message="Не удалось загрузить список вложений" onRetry={() => void attachmentsQuery.refetch()} />
      ) : null}

      {attachmentsQuery.isSuccess && attachmentsQuery.data.length === 0 ? (
        <EmptyState title="Вложений пока нет" description="Загрузите договор, счёт-фактуру или скан документа" />
      ) : null}

      {attachmentsQuery.isSuccess && attachmentsQuery.data.length > 0 ? (
        <Flex direction="column" gap={1} data-qa="attachments-list">
          {attachmentsQuery.data.map((attachment) => (
            <div key={attachment.id} className={styles.item} data-qa="attachment-item">
              <FileText width={18} height={18} aria-hidden />
              <div className={styles.itemInfo}>
                <span className={styles.itemName}>{attachment.fileName}</span>
                <span className={styles.itemMeta}>
                  {formatFileSize(attachment.size)} · {formatDateTimeRu(attachment.createdAt)}
                </span>
              </div>
              <Button view="flat" size="s" onClick={() => void download(attachment)} qa="attachment-download">
                Скачать
              </Button>
              {canManage ? (
                <Button
                  view="flat"
                  size="s"
                  onClick={() => setPendingDelete(attachment)}
                  qa="attachment-delete"
                  aria-label={`Удалить ${attachment.fileName}`}
                >
                  <TrashBin width={16} height={16} aria-hidden />
                </Button>
              ) : null}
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

/** Панель вложений с проверкой прав по роли текущего пользователя (admin/manager — загрузка). */
export function RoleAwareAttachmentsPanel(props: Omit<AttachmentsPanelProps, 'canManage'>) {
  const meQuery = useMeQuery(true);
  const roles = meQuery.data?.roles ?? [];
  const canManage = roles.includes('admin') || roles.includes('manager');

  return <AttachmentsPanel {...props} canManage={canManage} />;
}
