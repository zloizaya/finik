'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useState } from 'react';
import { Button, Select, Text } from '@gravity-ui/uikit';
import { Dialog } from '@/finik/shared/ui/app-dialog';
import { ApiError } from '../../../shared/api/http-client';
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

const TEMPLATES_SETTINGS_HASH = '#/settings?tab=templates';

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
  const [error, setError] = useState<string | null>(null);
  const [templateMissing, setTemplateMissing] = useState(false);
  const templatesQuery = useDocumentTemplatesQuery(
    { documentType, isActive: true },
    undefined,
    { enabled: open },
  );
  const generateMutation = useGenerateDealDocumentMutation();

  const closeModal = () => {
    setError(null);
    setTemplateMissing(false);
    onClose();
  };

  const templates = (templatesQuery.data?.items ?? []).filter(
    (template) =>
      template.mimeType.includes('wordprocessingml') ||
      template.fileName.toLowerCase().endsWith('.docx'),
  );
  const noTemplates = templatesQuery.isSuccess && templates.length === 0;

  const run = async () => {
    const id = Number(templateId);
    if (!Number.isInteger(id) || id <= 0) return;
    setError(null);
    setTemplateMissing(false);
    try {
      await generateMutation.mutateAsync({ id: dealId, documentType, templateId: id });
      notifySuccess('Документ создан', 'PDF и DOCX доступны во вкладке «Документы»');
      onCreated?.();
      closeModal();
    } catch (caught) {
      const message = errorToMessage(caught);
      const validation = caught instanceof ApiError && caught.status === 422;
      setTemplateMissing(validation);
      setError(
        validation
          ? `Не удалось создать документ по шаблону: ${message}. Проверьте, что активный шаблон имеет формат DOCX.`
          : message,
      );
      notifyError('Не удалось создать документ', message);
    }
  };

  return (
    <Dialog open={open} onClose={closeModal} size="m" qa="deal-document-dialog">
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
              setError(null);
              setTemplateMissing(false);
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
            onUpdate={(values) => {
              setTemplateId(values[0] ?? '');
              setError(null);
              setTemplateMissing(false);
            }}
            loading={templatesQuery.isLoading}
            placeholder={noTemplates ? 'Нет активных DOCX-шаблонов' : 'Выберите шаблон'}
            disabled={templates.length === 0}
            qa="deal-document-template"
          >
            {templates.map((template) => (
              <Select.Option key={template.id} value={String(template.id)}>
                {template.name}
              </Select.Option>
            ))}
          </Select>

          {templatesQuery.isError ? (
            <div className={styles.templateNotice} role="alert">
              <Text variant="body-2" color="danger">
                Не удалось загрузить список шаблонов:{' '}
                {errorToMessage(templatesQuery.error)}
              </Text>
              <Button
                view="outlined"
                size="s"
                onClick={() => void templatesQuery.refetch()}
                qa="deal-document-templates-retry"
              >
                Повторить
              </Button>
            </div>
          ) : null}

          {noTemplates || templateMissing ? (
            <div className={styles.templateNotice} role="alert" data-qa="deal-document-no-template">
              <Text variant="body-2" color="primary">
                {templateMissing
                  ? error
                  : 'Нет активных DOCX-шаблонов для выбранного вида документа. Создайте или активируйте шаблон в настройках.'}
              </Text>
              <a
                className={styles.templateLink}
                href={TEMPLATES_SETTINGS_HASH}
                onClick={() => closeModal()}
                data-qa="deal-document-templates-link"
              >
                Открыть настройки шаблонов →
              </a>
            </div>
          ) : null}

          {error && !templateMissing ? (
            <Text variant="body-2" color="danger" role="alert" data-qa="deal-document-error">
              {error}
            </Text>
          ) : null}

          <Text className={styles.hint}>
            DOCX собирается из актуальных данных сделки при скачивании; файл не хранится.
          </Text>
        </div>
      </Dialog.Body>
      <Dialog.Footer
        onClickButtonCancel={closeModal}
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
