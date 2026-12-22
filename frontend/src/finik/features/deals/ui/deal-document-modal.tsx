'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useState } from 'react';
import { Select, Text } from '@gravity-ui/uikit';
import { Dialog } from '@/finik/shared/ui/app-dialog';
import { errorToMessage } from '../../../shared/lib/form';
import { notifyError, notifySuccess } from '../../../shared/lib/toasts';
import { useDocumentTemplatesQuery } from '../../document-template/api/document-template-api';
import { useGenerateDealDocumentMutation } from '../api/deals-api';
import styles from './deal-form-modal.module.css';

type DealDocType = 'invoice' | 'act' | 'contract';

const DOCUMENT_TYPE_OPTIONS: Array<{ value: DealDocType; label: string }> = [
  { value: 'invoice', label: 'Счёт' },
  { value: 'act', label: 'Акт' },
  { value: 'contract', label: 'Договор' },
];

export interface DealDocumentModalProps {
  open: boolean;
  dealId: number;
  onClose: () => void;
  onCreated?: () => void;
}

/** Генерация документа сделки из DOCX-шаблона. */
export function DealDocumentModal({ open, dealId, onClose, onCreated }: DealDocumentModalProps) {
  const [documentType, setDocumentType] = useState<DealDocType>('invoice');
  const [templateId, setTemplateId] = useState('');
  const templatesQuery = useDocumentTemplatesQuery({ documentType, isActive: true }, undefined, { enabled: open });
  const generateMutation = useGenerateDealDocumentMutation();

  const templates = (templatesQuery.data?.items ?? []).filter((template) =>
    template.mimeType.includes('wordprocessingml') || template.fileName.toLowerCase().endsWith('.docx'),
  );

  const run = async () => {
    const id = Number(templateId);
    if (!Number.isInteger(id) || id <= 0) return;
    try {
      await generateMutation.mutateAsync({ id: dealId, documentType, templateId: id });
      notifySuccess('Документ создан', 'PDF и DOCX доступны во вкладке «Документы»');
      onCreated?.();
      onClose();
    } catch (error) {
      notifyError('Не удалось создать документ', errorToMessage(error));
    }
  };

  return (
    <Dialog open={open} onClose={onClose} size="m" qa="deal-document-dialog">
      <Dialog.Header caption="Сгенерировать документ" />
      <Dialog.Body>
        <div className={styles.spacing}>
          <Select
            label="Вид документа"
            width="max"
            value={[documentType]}
            onUpdate={(values) => {
              const next = values[0] as DealDocType | undefined;
              setDocumentType(next ?? 'invoice');
              setTemplateId('');
            }}
            qa="deal-document-type"
          >
            {DOCUMENT_TYPE_OPTIONS.map((option) => (
              <Select.Option key={option.value} value={option.value}>
                {option.label}
              </Select.Option>
            ))}
          </Select>

          <Select
            label="DOCX-шаблон"
            width="max"
            value={templateId === '' ? [] : [templateId]}
            onUpdate={(values) => setTemplateId(values[0] ?? '')}
            loading={templatesQuery.isLoading}
            placeholder={templates.length === 0 ? 'Нет активных DOCX-шаблонов' : 'Выберите шаблон'}
            disabled={templates.length === 0}
            qa="deal-document-template"
          >
            {templates.map((template) => (
              <Select.Option key={template.id} value={String(template.id)}>
                {template.name}
              </Select.Option>
            ))}
          </Select>

          <Text className={styles.hint}>
            DOCX собирается из актуальных данных сделки при скачивании; файл не хранится.
          </Text>
        </div>
      </Dialog.Body>
      <Dialog.Footer
        onClickButtonCancel={onClose}
        textButtonCancel="Отмена"
        textButtonApply="Создать"
        onClickButtonApply={() => void run()}
        propsButtonApply={{
          loading: generateMutation.isPending,
          disabled: templateId === '',
          qa: 'deal-document-submit',
        }}
      />
    </Dialog>
  );
}
