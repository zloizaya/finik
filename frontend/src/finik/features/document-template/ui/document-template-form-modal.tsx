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

import { useEffect, useState } from 'react';
import { useForm } from 'react-hook-form';
import { standardSchemaResolver } from '@hookform/resolvers/standard-schema';
import { z } from 'zod';
import { Checkbox, Select, Text, TextInput } from '@gravity-ui/uikit';
import { Dialog } from '@/finik/shared/ui/app-dialog';
import { ApiError } from '../../../shared/api/http-client';
import { applyServerErrors, errorToMessage } from '../../../shared/lib/form';
import { notifyError, notifySuccess } from '../../../shared/lib/toasts';
import { formatFileSize } from '../../../shared/lib/download';
import type {
  DocumentTemplate,
  DocumentTemplateType,
  TemplateUploadResult,
} from '../../../entities/document-template';
import {
  useCreateDocumentTemplateMutation,
  useUpdateDocumentTemplateMutation,
} from '../api/document-template-api';
import { DOCUMENT_TYPES } from '../document-types';
import {
  MAX_TEMPLATE_SIZE,
  TemplateFileField,
  nameFromFileName,
  validateTemplateFile,
} from './template-file-field';
import { TemplateWarnings } from './template-warnings';
import styles from './document-template.module.css';

const MAX_NAME_LENGTH = 255;

const templateSchema = z.object({
  name: z.string().trim().min(1, 'Укажите название шаблона').max(MAX_NAME_LENGTH, 'Слишком длинное название'),
  documentType: z.enum(
    [
      'invoice',
      'act',
      'contract',
      'vat-invoice',
      'dividend-decision',
      'reconciliation-statement',
      'upd',
      'torg12',
      'ttn',
      'other',
    ],
    {
      message: 'Выберите вид документа',
    },
  ),
  isActive: z.boolean(),
});

type TemplateFormValues = z.infer<typeof templateSchema>;

export interface DocumentTemplateFormModalProps {
  /** Шаблон для редактирования метаданных; null — создание нового. */
  template: DocumentTemplate | null;
  open: boolean;
  onClose: () => void;
}

/**
 * Диалог шаблона документа.
 *
 * Создание — `POST /document-templates` (multipart: файл + название + вид документа).
 * Редактирование — `PATCH /document-templates/{id}` и только метаданные: файл меняется
 * отдельным действием «Заменить файл» (multipart `PATCH` PHP не заполняет).
 */
export function DocumentTemplateFormModal({ template, open, onClose }: DocumentTemplateFormModalProps) {
  const createMutation = useCreateDocumentTemplateMutation();
  const updateMutation = useUpdateDocumentTemplateMutation();

  const [file, setFile] = useState<File | null>(null);
  const [fileError, setFileError] = useState<string | null>(null);
  const [uploadResult, setUploadResult] = useState<TemplateUploadResult | null>(null);

  const isEdit = template !== null;

  const form = useForm<TemplateFormValues>({
    resolver: standardSchemaResolver(templateSchema),
    defaultValues: { name: '', documentType: 'invoice', isActive: true },
  });

  // Компонент перемонтируется по `key` при каждом открытии, поэтому здесь только
  // сброс значений формы RHF (файл и предупреждения начинаются с чистого состояния).
  useEffect(() => {
    if (!open) return;
    form.reset(
      template
        ? {
            name: template.name,
            documentType: (template.documentType as DocumentTemplateType) ?? 'invoice',
            isActive: template.isActive,
          }
        : { name: '', documentType: 'invoice', isActive: true },
    );
  }, [open, template, form]);

  const submit = form.handleSubmit(async (values) => {
    if (isEdit) {
      try {
        if (!template) return;
        await updateMutation.mutateAsync({
          id: template.id,
          payload: {
            name: values.name,
            documentType: values.documentType,
            isActive: values.isActive,
          },
        });
        notifySuccess('Шаблон обновлён', values.name);
        onClose();
      } catch (error) {
        if (error instanceof ApiError && error.isValidationError) {
          applyServerErrors(error, form.setError);
          return;
        }
        notifyError('Не удалось обновить шаблон', errorToMessage(error));
      }
      return;
    }

    if (!file) {
      setFileError('Выберите файл шаблона (DOCX, XLSX или HTML)');
      return;
    }
    const problem = validateTemplateFile(file);
    if (problem) {
      setFileError(problem);
      return;
    }
    setFileError(null);

    try {
      const result = await createMutation.mutateAsync({
        file,
        name: values.name,
        documentType: values.documentType,
        isActive: values.isActive,
      });
      if (result.unknownPlaceholders.length > 0 || result.withoutPlaceholders) {
        // Предупреждения показываем в диалоге: пользователь должен их увидеть до закрытия.
        setUploadResult(result);
        return;
      }
      notifySuccess('Шаблон загружен', result.template.name);
      onClose();
    } catch (error) {
      if (error instanceof ApiError && error.isValidationError) {
        applyServerErrors(error, form.setError);
        return;
      }
      notifyError('Не удалось загрузить шаблон', errorToMessage(error));
    }
  });

  const pending = createMutation.isPending || updateMutation.isPending;

  return (
    <Dialog open={open} onClose={onClose} qa="document-template-modal">
      <Dialog.Header caption={isEdit ? 'Изменить шаблон' : 'Новый шаблон документа'} />
      <Dialog.Body>
        {uploadResult ? (
          <div className="g-flex g-flex-direction-column g-gap-3">
            <TemplateWarnings result={uploadResult} />
          </div>
        ) : (
          <form onSubmit={submit} className="g-4 g-flex g-flex-direction-column">
            {!isEdit ? (
              <div className="g-flex g-flex-direction-column g-gap-2">
                <Text as="span">Файл шаблона</Text>
                <TemplateFileField
                  file={file}
                  error={fileError}
                  onChange={(next) => {
                    setFile(next);
                    if (next) {
                      setFileError(null);
                      form.setValue('name', nameFromFileName(next.name), { shouldValidate: false });
                    }
                  }}
                  qa="document-template-file"
                />
                <Text color="secondary" className={styles.hint}>
                  DOCX, XLSX, HTML или HTM, до {formatFileSize(MAX_TEMPLATE_SIZE)}. Плейсхолдеры
                  вписываются в текст в виде {'{{document.number}}'} — латиница, цифры, точка и
                  подчёркивание (кириллица не распознаётся); переносы строк сохраняются.
                </Text>
              </div>
            ) : (
              <Text color="secondary" className={styles.hint}>
                Файл шаблона меняется отдельным действием «Заменить файл» — здесь только название,
                вид документа и активность.
              </Text>
            )}

            <TextInput
              label="Название"
              placeholder="Счёт — стандартный"
              value={form.watch('name') /* eslint-disable-line react-hooks/incompatible-library -- RHF watch() drives controlled Gravity inputs; useWatch migration is tracked separately. */}
              onUpdate={(value) => form.setValue('name', value, { shouldValidate: true })}
              validationState={form.formState.errors.name ? 'invalid' : undefined}
              errorMessage={form.formState.errors.name?.message}
              controlProps={{ maxLength: MAX_NAME_LENGTH }}
              qa="document-template-name"
            />

            <Select
              label="Вид документа"
              width="max"
              value={[form.watch('documentType')]}
              options={DOCUMENT_TYPES}
              onUpdate={(value) =>
                form.setValue('documentType', (value[0] as DocumentTemplateType) ?? 'invoice', {
                  shouldValidate: true,
                })
              }
              validationState={form.formState.errors.documentType ? 'invalid' : undefined}
              errorMessage={form.formState.errors.documentType?.message}
              qa="document-template-type"
            />

            <Checkbox
              checked={form.watch('isActive')}
              onUpdate={(value) => form.setValue('isActive', value)}
              content="Шаблон активен (доступен для формирования документов)"
              qa="document-template-active"
            />
          </form>
        )}
      </Dialog.Body>
      <Dialog.Footer
        onClickButtonCancel={onClose}
        onClickButtonApply={uploadResult ? onClose : () => void submit()}
        textButtonCancel="Отмена"
        loading={pending}
        textButtonApply={uploadResult ? 'Понятно' : isEdit ? 'Сохранить' : 'Загрузить'}
        propsButtonApply={{ view: 'action' }}
      />
    </Dialog>
  );
}
