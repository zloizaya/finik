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

import { useState } from 'react';
import { Text } from '@gravity-ui/uikit';
import { Dialog } from '@/finik/shared/ui/app-dialog';
import { errorToMessage } from '../../../shared/lib/form';
import { formatFileSize } from '../../../shared/lib/download';
import { notifyError, notifySuccess } from '../../../shared/lib/toasts';
import type { DocumentTemplate, TemplateUploadResult } from '../../../entities/document-template';
import { useReplaceDocumentTemplateFileMutation } from '../api/document-template-api';
import { TemplateFileField, validateTemplateFile } from './template-file-field';
import { TemplateWarnings } from './template-warnings';
import styles from './document-template.module.css';

export interface DocumentTemplateReplaceFileModalProps {
  template: DocumentTemplate | null;
  open: boolean;
  onClose: () => void;
}

/**
 * Замена файла шаблона: `POST /document-templates/{id}/file`.
 *
 * Отдельный эндпоинт, а не PATCH: PHP не заполняет `$_FILES` для PATCH-запросов,
 * поэтому multipart с файлом работает только через POST.
 */
export function DocumentTemplateReplaceFileModal({
  template,
  open,
  onClose,
}: DocumentTemplateReplaceFileModalProps) {
  const replaceMutation = useReplaceDocumentTemplateFileMutation();

  const [file, setFile] = useState<File | null>(null);
  const [fileError, setFileError] = useState<string | null>(null);
  const [uploadResult, setUploadResult] = useState<TemplateUploadResult | null>(null);

  const submit = async () => {
    if (!template) return;
    if (!file) {
      setFileError('Выберите новый файл шаблона');
      return;
    }
    const problem = validateTemplateFile(file);
    if (problem) {
      setFileError(problem);
      return;
    }
    setFileError(null);

    try {
      const result = await replaceMutation.mutateAsync({ id: template.id, file });
      if (result.unknownPlaceholders.length > 0 || result.withoutPlaceholders) {
        setUploadResult(result);
        return;
      }
      notifySuccess('Файл шаблона заменён', result.template.name);
      onClose();
    } catch (error) {
      notifyError('Не удалось заменить файл шаблона', errorToMessage(error));
    }
  };

  return (
    <Dialog open={open} onClose={onClose} qa="document-template-replace-modal">
      <Dialog.Header caption="Заменить файл шаблона" />
      <Dialog.Body>
        {uploadResult ? (
          <TemplateWarnings result={uploadResult} />
        ) : (
          <div className="g-flex g-flex-direction-column g-gap-3">
            <Text>
              Текущий файл: {template?.fileName ?? '—'} ({formatFileSize(template?.size ?? 0)})
            </Text>
            <TemplateFileField
              file={file}
              error={fileError}
              onChange={(next) => {
                setFile(next);
                if (next) setFileError(null);
              }}
              qa="document-template-replace-file"
            />
            <Text color="secondary" className={styles.hint}>
              Поддерживаются DOCX, XLSX, HTML и HTM. Старый файл будет удалён, название и вид
              документа сохранятся.
            </Text>
          </div>
        )}
      </Dialog.Body>
      <Dialog.Footer
        onClickButtonCancel={onClose}
        onClickButtonApply={uploadResult ? onClose : () => void submit()}
        textButtonCancel="Отмена"
        loading={replaceMutation.isPending}
        textButtonApply={uploadResult ? 'Понятно' : 'Заменить'}
        propsButtonApply={{ view: 'action' }}
      />
    </Dialog>
  );
}