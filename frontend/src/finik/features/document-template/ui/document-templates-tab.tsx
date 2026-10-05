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

import { useMemo, useState } from 'react';
import { Button, DropdownMenu, Label, Select, Table, Text } from '@gravity-ui/uikit';
import type { TableColumnConfig } from '@gravity-ui/uikit';
import { ArrowDownToLine, ArrowRotateRight, Pencil, Plus, TrashBin } from '@gravity-ui/icons';
import { ConfirmDialog, ContentCard, DataPagination, EmptyState, ErrorState, FilterBar, SectionLoader } from '../../../shared/ui';
import { usePageState } from '../../../shared/lib/use-pagination';
import { formatFileSize, triggerBlobDownload } from '../../../shared/lib/download';
import { errorToMessage } from '../../../shared/lib/form';
import { formatDateRu } from '../../../shared/lib/date';
import { notifyError, notifySuccess } from '../../../shared/lib/toasts';
import type { DocumentTemplate, DocumentTemplateType } from '../../../entities/document-template';
import {
  useDeleteDocumentTemplateMutation,
  useDocumentTemplatesQuery,
  useDownloadDocumentTemplateMutation,
} from '../api/document-template-api';
import { PlaceholderCatalog } from './placeholder-catalog';
import { DOCUMENT_TYPES } from '../document-types';
import { DocumentTemplateFormModal } from './document-template-form-modal';
import { DocumentTemplateReplaceFileModal } from './document-template-replace-file-modal';
import styles from './document-templates-tab.module.css';

const TYPE_OPTIONS = [{ value: 'all', content: 'Все виды' }, ...DOCUMENT_TYPES];

const STATUS_ALL = 'all';
const STATUS_ACTIVE = 'active';
const STATUS_INACTIVE = 'inactive';

const STATUS_OPTIONS = [
  { value: STATUS_ALL, content: 'Любой статус' },
  { value: STATUS_ACTIVE, content: 'Активные' },
  { value: STATUS_INACTIVE, content: 'Неактивные' },
];

/** `DATE_ATOM` (ISO 8601) → «05.10.2026 12:33»: дата из ISO-префикса + время. */
function formatTimestamp(value: string): string {
  const date = formatDateRu(value.slice(0, 10));
  const time = value.slice(11, 16);
  return time ? `${date} ${time}` : date;
}

function isActiveFilter(status: string): boolean | null {
  if (status === STATUS_ACTIVE) return true;
  if (status === STATUS_INACTIVE) return false;
  return null;
}

function RowActions({
  template,
  onEdit,
  onReplace,
  onDelete,
  onDownload,
  downloadPending,
}: {
  template: DocumentTemplate;
  onEdit: (template: DocumentTemplate) => void;
  onReplace: (template: DocumentTemplate) => void;
  onDelete: (template: DocumentTemplate) => void;
  onDownload: (template: DocumentTemplate) => void;
  downloadPending: boolean;
}) {
  return (
    <DropdownMenu
      aria-label={`Действия с шаблоном «${template.name}»`}
      items={[
        {
          action: () => onDownload(template),
          text: 'Скачать шаблон',
          iconStart: <ArrowDownToLine width={16} height={16} />,
          disabled: downloadPending,
          qa: `document-template-download-${template.id}`,
        },
        {
          action: () => onReplace(template),
          text: 'Заменить файл',
          iconStart: <ArrowRotateRight width={16} height={16} />,
          qa: `document-template-replace-${template.id}`,
        },
        {
          action: () => onEdit(template),
          text: 'Изменить',
          iconStart: <Pencil width={16} height={16} />,
          qa: `document-template-edit-${template.id}`,
        },
        {
          action: () => onDelete(template),
          text: 'Удалить',
          iconStart: <TrashBin width={16} height={16} />,
          qa: `document-template-delete-${template.id}`,
        },
      ]}
    />
  );
}

/** Вкладка «Шаблоны документов» на странице настроек: Office-шаблоны с плейсхолдерами. */
export function DocumentTemplatesTab() {
  const [documentType, setDocumentType] = useState('all');
  const [status, setStatus] = useState(STATUS_ALL);

  const [creating, setCreating] = useState(false);
  const [editing, setEditing] = useState<DocumentTemplate | null>(null);
  const [replacing, setReplacing] = useState<DocumentTemplate | null>(null);
  const [deleting, setDeleting] = useState<DocumentTemplate | null>(null);

  const paging = usePageState();

  const filters = useMemo(
    () => ({
      documentType: documentType === 'all' ? null : (documentType as DocumentTemplateType),
      isActive: isActiveFilter(status),
    }),
    [documentType, status],
  );

  const templatesQuery = useDocumentTemplatesQuery(filters, paging.params);
  const deleteMutation = useDeleteDocumentTemplateMutation();
  const downloadMutation = useDownloadDocumentTemplateMutation();

  const handleDownload = async (template: DocumentTemplate) => {
    try {
      const { blob, filename } = await downloadMutation.mutateAsync(template);
      triggerBlobDownload(blob, filename);
    } catch (error) {
      notifyError('Не удалось скачать шаблон', errorToMessage(error));
    }
  };

  const handleDelete = async () => {
    if (!deleting) return;
    const target = deleting;
    setDeleting(null);
    try {
      await deleteMutation.mutateAsync(target.id);
      notifySuccess('Шаблон удалён', target.name);
    } catch (error) {
      notifyError('Не удалось удалить шаблон', errorToMessage(error));
    }
  };

  const columns: TableColumnConfig<DocumentTemplate>[] = [
    {
      id: 'name',
      name: 'Название',
      template: (template) => (
        <span data-qa={`document-template-name-${template.id}`}>
          <Text variant="body-2">{template.name}</Text>
        </span>
      ),
    },
    {
      id: 'documentType',
      name: 'Вид документа',
      template: (template) => (
        <Label theme="info" size="xs">
          {template.documentTypeLabel || template.documentType}
        </Label>
      ),
    },
    {
      id: 'file',
      name: 'Файл',
      template: (template) => (
        <span className={styles.fileCell}>
          <Text variant="body-2">{template.fileName}</Text>
          <Text color="secondary" variant="caption-1">
            {formatFileSize(template.size)}
          </Text>
        </span>
      ),
    },
    {
      id: 'isActive',
      name: 'Статус',
      template: (template) => (
        <Label theme={template.isActive ? 'success' : 'normal'} size="xs">
          {template.isActive ? 'активен' : 'неактивен'}
        </Label>
      ),
    },
    {
      id: 'updatedAt',
      name: 'Обновлён',
      template: (template) => (
        <Text variant="body-2" color="secondary">
          {formatTimestamp(template.updatedAt ?? template.createdAt)}
        </Text>
      ),
    },
    {
      id: 'uploadedBy',
      name: 'Загрузил',
      template: (template) => (
        <Text variant="body-2" color="secondary">
          {template.uploadedBy || '—'}
        </Text>
      ),
    },
    {
      id: 'actions',
      name: '',
      align: 'end',
      sticky: 'end',
      template: (template) => (
        <RowActions
          template={template}
          onEdit={setEditing}
          onReplace={setReplacing}
          onDelete={setDeleting}
          onDownload={handleDownload}
          downloadPending={downloadMutation.isPending}
        />
      ),
    },
  ];

  let content: React.ReactNode;
  if (templatesQuery.isLoading) {
    content = <SectionLoader />;
  } else if (templatesQuery.isError) {
    content = (
      <ErrorState message={templatesQuery.error.message} onRetry={() => void templatesQuery.refetch()} />
    );
  } else if (!templatesQuery.data || templatesQuery.data.items.length === 0) {
    content = (
      <EmptyState
        title="Шаблоны не найдены"
        description="Загрузите DOCX или XLSX-шаблон документа: значения подставляются по плейсхолдерам вида {{document.number}} из справочника вида документа."
      />
    );
  } else {
    content = (
      <Table
        columns={columns}
        data={templatesQuery.data.items}
        qa="document-templates-table"
        width="max"
      />
    );
  }

  return (
    <div className={styles.page}>
      <div className={styles.toolbar}>
        <FilterBar>
          <div className={styles.filterField}>
            <Select
              label="Вид документа"
              width="max"
              value={[documentType]}
              options={TYPE_OPTIONS}
              onUpdate={(value) => {
                setDocumentType(value[0] ?? 'all');
                paging.reset();
              }}
              qa="document-template-filter-type"
            />
          </div>
          <div className={styles.filterField}>
            <Select
              label="Статус"
              width="max"
              value={[status]}
              options={STATUS_OPTIONS}
              onUpdate={(value) => {
                setStatus(value[0] ?? STATUS_ALL);
                paging.reset();
              }}
              qa="document-template-filter-status"
            />
          </div>
        </FilterBar>
        <Button view="action" size="m" onClick={() => setCreating(true)} qa="document-template-create">
          <Plus width={16} height={16} />
          <span>Загрузить шаблон</span>
        </Button>
      </div>

      <ContentCard className={styles.tableCard} ariaLabel="Таблица шаблонов документов">
        {content}
      </ContentCard>

      <DataPagination page={templatesQuery.data} onPageChange={paging.onPageChange} />

      <ContentCard className={styles.catalogCard} ariaLabel="Справочник плейсхолдеров">
        <PlaceholderCatalog />
      </ContentCard>

      {creating && (
        <DocumentTemplateFormModal
          key="document-template-create"
          template={null}
          open
          onClose={() => setCreating(false)}
        />
      )}

      {editing && (
        <DocumentTemplateFormModal
          key={`document-template-edit-${editing.id}`}
          template={editing}
          open
          onClose={() => setEditing(null)}
        />
      )}

      {replacing && (
        <DocumentTemplateReplaceFileModal
          key={`document-template-replace-${replacing.id}`}
          template={replacing}
          open
          onClose={() => setReplacing(null)}
        />
      )}

      <ConfirmDialog
        open={deleting !== null}
        title="Удалить шаблон?"
        message={
          <>
            Шаблон «{deleting?.name ?? ''}» и загруженный файл будут удалены без возможности
            восстановления.
          </>
        }
        confirmLabel="Удалить"
        danger
        loading={deleteMutation.isPending}
        onConfirm={handleDelete}
        onClose={() => setDeleting(null)}
      />
    </div>
  );
}