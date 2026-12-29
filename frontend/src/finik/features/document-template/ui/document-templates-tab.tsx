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

import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import {
  Button,
  Card,
  Disclosure,
  DropdownMenu,
  Icon,
  Label,
  Pagination,
  Select,
  Table,
  Text,
  TextInput,
  Tooltip,
} from '@gravity-ui/uikit';
import type { TableColumnConfig } from '@gravity-ui/uikit';
import {
  ArrowDown,
  ArrowDownToLine,
  ArrowRotateRight,
  ArrowUp,
  ArrowUpArrowDown,
  CircleCheck,
  CirclePause,
  EllipsisVertical,
  File,
  FileCode,
  FileLetterX,
  FileText,
  Funnel,
  Magnifier,
  Pencil,
  Plus,
  TrashBin,
  Xmark,
} from '@gravity-ui/icons';
import {
  ConfirmDialog,
  ContentCard,
  EmptyState,
  ErrorState,
  PageHeader,
} from '../../../shared/ui';
import { TableSkeleton } from '../../../shared/ui/data-table';
import {
  useHashFilters,
  type HashFilterValue,
  type SortOrder,
} from '../../../shared/lib/use-hash-filters';
import { MEDIA_MOBILE, useMediaQuery } from '../../../shared/lib/use-media-query';
import { formatFileSize, triggerBlobDownload } from '../../../shared/lib/download';
import { errorToMessage } from '../../../shared/lib/form';
import { formatDateRu } from '../../../shared/lib/date';
import { notifyError, notifySuccess } from '../../../shared/lib/toasts';
import type { DocumentTemplate, DocumentTemplateType } from '../../../entities/document-template';
import { isBuiltinTemplate, isHtmlTemplate, templateFileName } from '../../../entities/document-template';
import { useAuthStore } from '../../auth/model/auth-store';
import {
  useAllDocumentTemplatesQuery,
  useDeleteDocumentTemplateMutation,
  useDownloadDocumentTemplateMutation,
  useUpdateDocumentTemplateMutation,
} from '../api/document-template-api';
import { DOCUMENT_TYPES } from '../document-types';
import {
  buildTemplateFilterChips,
  countActiveTemplateFilters,
  DEFAULT_DOCUMENT_TEMPLATES_FILTERS,
  DOCUMENT_TEMPLATE_DEFAULT_ORDER,
  documentTypeLabel,
  filterTemplatesByName,
  formatShownRange,
  isActiveFromTemplateStatus,
  paginateTemplates,
  parseDocumentTemplatesFilters,
  sortTemplates,
  TEMPLATE_PER_PAGE_OPTIONS,
  templateFormatLabel,
  templateStatusLabel,
  type DocumentTemplatesFiltersState,
  type TemplatePerPage,
  type TemplateSortField,
  type TemplateStatusFilter,
} from '../model/document-templates-view';
import { PlaceholderCatalog } from './placeholder-catalog';
import { DocumentTemplateFormModal } from './document-template-form-modal';
import { DocumentTemplateReplaceFileModal } from './document-template-replace-file-modal';
import styles from './document-templates-tab.module.css';

const MEDIA_WIDE = '(min-width: 1280px)';
const MEDIA_COMPACT_FILTERS = '(max-width: 1023px)';

const TYPE_OPTIONS = [{ value: 'all', content: 'Все виды' }, ...DOCUMENT_TYPES];

const STATUS_OPTIONS = [
  { value: 'all', content: templateStatusLabel('all') },
  { value: 'active', content: templateStatusLabel('active') },
  { value: 'archive', content: templateStatusLabel('archive') },
];

const DOCUMENT_TYPE_THEME: Record<
  string,
  'normal' | 'info' | 'success' | 'utility' | 'warning'
> = {
  invoice: 'info',
  act: 'success',
  contract: 'utility',
  'vat-invoice': 'warning',
  'dividend-decision': 'info',
  'reconciliation-statement': 'success',
  upd: 'success',
  torg12: 'utility',
  ttn: 'utility',
  other: 'normal',
};

function documentTypeTheme(type: string): 'normal' | 'info' | 'success' | 'utility' | 'warning' {
  return DOCUMENT_TYPE_THEME[type] ?? 'normal';
}

/** `DATE_ATOM` (ISO 8601) → «05.10.2026 12:33»: дата из ISO-префикса + время. */
function formatTimestamp(value: string): string {
  const date = formatDateRu(value.slice(0, 10));
  const time = value.slice(11, 16);
  return time ? `${date} ${time}` : date;
}

function normalizeStatus(value: string | undefined): TemplateStatusFilter {
  return value === 'active' || value === 'archive' ? value : 'all';
}

function normalizePerPage(value: number): TemplatePerPage {
  return TEMPLATE_PER_PAGE_OPTIONS.includes(value as TemplatePerPage)
    ? (value as TemplatePerPage)
    : DEFAULT_DOCUMENT_TEMPLATES_FILTERS.perPage;
}

interface TemplatePermissions {
  canCreate: boolean;
  canDownload: boolean;
  canUpdate: boolean;
  canReplace: boolean;
  canDelete: boolean;
}

function useDocumentTemplatePermissions(): TemplatePermissions {
  const roles = useAuthStore((state) => state.roles);
  const permissions = useAuthStore((state) => state.permissions);

  return useMemo(() => {
    // Если /auth/me ещё не наполнил сессию (пустые roles/permissions), не
    // блокируем UI до загрузки прав: серверный 403 остаётся источником истины.
    const hasAuthContext = roles.length > 0 || permissions.length > 0;
    const allowed = (route: string) =>
      !hasAuthContext || roles.includes('admin') || permissions.includes(route);
    return {
      canCreate: allowed('document-template/create'),
      canDownload: allowed('document-template/download'),
      canUpdate: allowed('document-template/update'),
      canReplace: allowed('document-template/replace-file'),
      canDelete: allowed('document-template/delete'),
    };
  }, [permissions, roles]);
}

function TemplateFileIcon({ template }: { template: DocumentTemplate }) {
  const format = templateFormatLabel(template);
  const icon =
    format === 'XLSX'
      ? FileLetterX
      : format === 'HTML'
        ? FileCode
        : format === 'DOCX'
          ? FileText
          : File;
  const toneClass =
    format === 'XLSX'
      ? styles.fileIconXlsx
      : format === 'HTML'
        ? styles.fileIconHtml
        : format === 'DOCX'
          ? styles.fileIconDocx
          : styles.fileIconOther;

  return (
    <span className={`${styles.fileIcon} ${toneClass}`} aria-hidden>
      <Icon data={icon} size={18} />
    </span>
  );
}

function TemplateNameCell({ template }: { template: DocumentTemplate }) {
  const builtin = isBuiltinTemplate(template);
  return (
    <div className={styles.nameCell} data-qa={`document-template-name-${template.id}`}>
      <TemplateFileIcon template={template} />
      <div className={styles.nameTextWrap}>
        <Tooltip content={template.name} placement="top" openDelay={300}>
          <span className={styles.nameText} title={template.name} tabIndex={0}>
            {template.name}
          </span>
        </Tooltip>
        {builtin ? (
          <Label theme="utility" size="xs" qa={`document-template-builtin-${template.id}`}>
            встроенный
          </Label>
        ) : null}
      </div>
    </div>
  );
}

function TemplateStatusCell({ template }: { template: DocumentTemplate }) {
  return (
    <div className={styles.statusCell}>
      <Tooltip
        content={
          template.isActive
            ? 'Активный шаблон используется для формирования документов этого вида'
            : 'Неактивный шаблон не используется при печати'
        }
        placement="top"
      >
        <span className={styles.statusBadge} tabIndex={0}>
          <Label
            theme={template.isActive ? 'success' : 'normal'}
            size="xs"
            qa={`document-template-status-${template.id}`}
          >
            {template.isActive ? 'Активен' : 'Неактивен'}
          </Label>
        </span>
      </Tooltip>
      {template.isActive ? (
        <Text color="secondary" variant="caption-1" className={styles.statusHint}>
          по умолчанию
        </Text>
      ) : null}
    </div>
  );
}

function EllipsisText({ text }: { text: string }) {
  if (!text) return <Text color="secondary">—</Text>;
  return (
    <Tooltip content={text} placement="top" openDelay={300}>
      <span className={styles.ellipsisText} title={text} tabIndex={0}>
        {text}
      </span>
    </Tooltip>
  );
}

function IconActionButton({
  label,
  icon,
  onClick,
  disabledReason,
  pending = false,
  qa,
}: {
  label: string;
  icon: React.ReactNode;
  onClick: () => void;
  disabledReason: string | null;
  pending?: boolean;
  qa: string;
}) {
  const blocked = disabledReason !== null || pending;
  const tooltip = disabledReason ?? (pending ? 'Выполняется…' : label);
  const button = (
    <Button
      view="flat"
      size="s"
      onClick={onClick}
      disabled={blocked}
      aria-label={label}
      className={styles.iconButton}
      qa={qa}
    >
      <Button.Icon>{icon}</Button.Icon>
    </Button>
  );

  if (blocked) {
    return (
      <Tooltip content={tooltip} placement="top">
        <span className={styles.tooltipAnchor} tabIndex={0}>
          {button}
        </span>
      </Tooltip>
    );
  }

  return (
    <Tooltip content={tooltip} placement="top">
      {button}
    </Tooltip>
  );
}

function TemplateFileCell({
  template,
  onDownload,
  canDownload,
  downloadPending,
}: {
  template: DocumentTemplate;
  onDownload: (template: DocumentTemplate) => void;
  canDownload: boolean;
  downloadPending: boolean;
}) {
  const html = isHtmlTemplate(template);
  const fileName = templateFileName(template);
  const downloadReason = !canDownload ? 'Недостаточно прав для скачивания шаблона' : null;

  return (
    <div className={styles.fileCell}>
      <div className={styles.fileNameRow}>
        <Tooltip content={fileName} placement="top" openDelay={300}>
          <span className={styles.fileName} title={fileName} tabIndex={0}>
            {fileName}
          </span>
        </Tooltip>
        <Label
          theme={html ? 'info' : 'normal'}
          size="xs"
          qa={`document-template-format-${template.id}`}
        >
          {templateFormatLabel(template)}
        </Label>
      </div>
      <div className={styles.fileMetaRow}>
        <Text color="secondary" variant="caption-1">
          {formatFileSize(template.size)}
        </Text>
        <IconActionButton
          label="Скачать файл"
          icon={<ArrowDownToLine width={15} height={15} aria-hidden />}
          onClick={() => onDownload(template)}
          disabledReason={downloadReason}
          pending={downloadPending}
          qa={`document-template-file-download-${template.id}`}
        />
      </div>
    </div>
  );
}

function DeleteOverflowAction({
  template,
  canDelete,
  onDelete,
}: {
  template: DocumentTemplate;
  canDelete: boolean;
  onDelete: (template: DocumentTemplate) => void;
}) {
  const builtin = isBuiltinTemplate(template);
  const reason = builtin
    ? 'Встроенный шаблон нельзя удалить'
    : !canDelete
      ? 'Недостаточно прав для удаления шаблона'
      : null;

  const menu = (
    <DropdownMenu
      size="s"
      disabled={reason !== null}
      icon={<Icon data={EllipsisVertical} size={16} aria-hidden />}
      items={[
        {
          text: 'Удалить',
          theme: 'danger',
          iconStart: <TrashBin width={16} height={16} aria-hidden />,
          action: () => onDelete(template),
          qa: `document-template-delete-${template.id}`,
        },
      ]}
      defaultSwitcherProps={{
        'aria-label': `Действия с шаблоном «${template.name}»`,
        qa: `document-template-actions-${template.id}`,
      }}
    />
  );

  if (reason) {
    return (
      <Tooltip content={reason} placement="top">
        <span className={styles.tooltipAnchor} tabIndex={0}>
          {menu}
        </span>
      </Tooltip>
    );
  }

  return (
    <Tooltip content="Действия" placement="top">
      <span className={styles.dropdownAnchor}>{menu}</span>
    </Tooltip>
  );
}

function TemplateActions({
  template,
  permissions,
  onDownload,
  onToggleRequest,
  onEdit,
  onReplace,
  onDelete,
  downloadPending,
  togglePending,
}: {
  template: DocumentTemplate;
  permissions: TemplatePermissions;
  onDownload: (template: DocumentTemplate) => void;
  onToggleRequest: (template: DocumentTemplate) => void;
  onEdit: (template: DocumentTemplate) => void;
  onReplace: (template: DocumentTemplate) => void;
  onDelete: (template: DocumentTemplate) => void;
  downloadPending: boolean;
  togglePending: boolean;
}) {
  const builtin = isBuiltinTemplate(template);
  const toggleLabel = template.isActive ? 'Сделать неактивным' : 'Сделать активным';
  const downloadReason = !permissions.canDownload ? 'Недостаточно прав для скачивания шаблона' : null;
  const toggleReason = !permissions.canUpdate
    ? 'Недостаточно прав для изменения активности шаблона'
    : null;
  const editReason = builtin
    ? 'Встроенный шаблон нельзя изменить'
    : !permissions.canUpdate
      ? 'Недостаточно прав для изменения шаблона'
      : null;
  const replaceReason = builtin
    ? 'Встроенный шаблон нельзя заменить'
    : !permissions.canReplace
      ? 'Недостаточно прав для замены файла'
      : null;

  return (
    <div className={styles.actions} data-qa={`document-template-actions-cell-${template.id}`}>
      <IconActionButton
        label="Скачать шаблон"
        icon={<ArrowDownToLine width={16} height={16} aria-hidden />}
        onClick={() => onDownload(template)}
        disabledReason={downloadReason}
        pending={downloadPending}
        qa={`document-template-download-${template.id}`}
      />
      <IconActionButton
        label={toggleLabel}
        icon={
          template.isActive ? (
            <CirclePause width={16} height={16} aria-hidden />
          ) : (
            <CircleCheck width={16} height={16} aria-hidden />
          )
        }
        onClick={() => onToggleRequest(template)}
        disabledReason={toggleReason}
        pending={togglePending}
        qa={`document-template-toggle-${template.id}`}
      />
      <IconActionButton
        label="Изменить"
        icon={<Pencil width={16} height={16} aria-hidden />}
        onClick={() => onEdit(template)}
        disabledReason={editReason}
        qa={`document-template-edit-${template.id}`}
      />
      <IconActionButton
        label="Заменить файл"
        icon={<ArrowRotateRight width={16} height={16} aria-hidden />}
        onClick={() => onReplace(template)}
        disabledReason={replaceReason}
        qa={`document-template-replace-${template.id}`}
      />
      <DeleteOverflowAction template={template} canDelete={permissions.canDelete} onDelete={onDelete} />
    </div>
  );
}

function CreateTemplateButton({
  onClick,
  disabledReason,
  view = 'action',
  qa = 'document-template-create',
}: {
  onClick: () => void;
  disabledReason: string | null;
  view?: 'action' | 'outlined';
  qa?: string;
}) {
  const button = (
    <Button view={view} size="m" onClick={onClick} disabled={disabledReason !== null} qa={qa}>
      <Button.Icon>
        <Plus width={16} height={16} aria-hidden />
      </Button.Icon>
      <span>Загрузить шаблон</span>
    </Button>
  );

  if (disabledReason) {
    return (
      <Tooltip content={disabledReason} placement="top">
        <span className={styles.tooltipAnchor} tabIndex={0}>
          {button}
        </span>
      </Tooltip>
    );
  }

  return button;
}

function TemplateSortHeader({
  label,
  field,
  sort,
  order,
  onSort,
}: {
  label: string;
  field: TemplateSortField;
  sort: TemplateSortField;
  order: SortOrder;
  onSort: (field: TemplateSortField) => void;
}) {
  const active = sort === field;
  const direction = active
    ? order === 'asc'
      ? 'по возрастанию'
      : 'по убыванию'
    : 'не задана';
  const buttonRef = useRef<HTMLButtonElement>(null);

  useEffect(() => {
    const header = buttonRef.current?.closest('th');
    if (!header) return;
    header.setAttribute(
      'aria-sort',
      active ? (order === 'asc' ? 'ascending' : 'descending') : 'none',
    );
  }, [active, order]);

  return (
    <button
      ref={buttonRef}
      type="button"
      className={styles.sortButton}
      onClick={() => onSort(field)}
      aria-label={`${label}: сортировка ${direction}`}
      data-qa={`document-template-sort-${field}`}
    >
      <span>{label}</span>
      <Icon
        data={active ? (order === 'asc' ? ArrowUp : ArrowDown) : ArrowUpArrowDown}
        size={14}
        className={active ? undefined : styles.sortIdle}
        aria-hidden
      />
    </button>
  );
}

/** Вкладка «Шаблоны документов» на странице настроек: DOCX/XLSX/HTML-шаблоны с плейсхолдерами. */
function shouldPersistTemplateFilter(
  key: string,
  _value: HashFilterValue,
  next: ReturnType<typeof parseDocumentTemplatesFilters>,
  defaults: ReturnType<typeof parseDocumentTemplatesFilters>,
): boolean {
  return key === 'order' && next.sort !== defaults.sort;
}

export function DocumentTemplatesTab() {
  const [filters, update] = useHashFilters(
    DEFAULT_DOCUMENT_TEMPLATES_FILTERS,
    parseDocumentTemplatesFilters,
    { shouldPersist: shouldPersistTemplateFilter },
  );
  const permissions = useDocumentTemplatePermissions();

  const isWide = useMediaQuery(MEDIA_WIDE);
  const isMobile = useMediaQuery(MEDIA_MOBILE);
  const isCompactFilters = useMediaQuery(MEDIA_COMPACT_FILTERS);

  const [searchInput, setSearchInput] = useState(filters.q);
  const urlQueryRef = useRef(filters.q);

  useEffect(() => {
    if (filters.q === urlQueryRef.current) return;
    urlQueryRef.current = filters.q;
    setSearchInput(filters.q);
  }, [filters.q]);

  useEffect(() => {
    const next = searchInput.trim();
    if (next === filters.q) return;
    const timer = window.setTimeout(() => {
      urlQueryRef.current = next;
      update({ q: next, page: 1 });
    }, 300);
    return () => window.clearTimeout(timer);
  }, [filters.q, searchInput, update]);

  const [creating, setCreating] = useState(false);
  const [editing, setEditing] = useState<DocumentTemplate | null>(null);
  const [replacing, setReplacing] = useState<DocumentTemplate | null>(null);
  const [deleting, setDeleting] = useState<DocumentTemplate | null>(null);
  const [toggling, setToggling] = useState<DocumentTemplate | null>(null);

  const apiFilters = useMemo(
    () => ({
      documentType: filters.type === 'all' ? null : (filters.type as DocumentTemplateType),
      isActive: isActiveFromTemplateStatus(filters.status),
    }),
    [filters.status, filters.type],
  );

  const templatesQuery = useAllDocumentTemplatesQuery(apiFilters);
  const deleteMutation = useDeleteDocumentTemplateMutation();
  const downloadMutation = useDownloadDocumentTemplateMutation();
  const updateMutation = useUpdateDocumentTemplateMutation();

  const allTemplates = useMemo(() => templatesQuery.data ?? [], [templatesQuery.data]);
  const filteredTemplates = useMemo(
    () => filterTemplatesByName(allTemplates, filters.q),
    [allTemplates, filters.q],
  );
  const sortedTemplates = useMemo(
    () => sortTemplates(filteredTemplates, filters.sort, filters.order),
    [filteredTemplates, filters.order, filters.sort],
  );
  const paged = useMemo(
    () => paginateTemplates(sortedTemplates, filters.page, filters.perPage),
    [filters.page, filters.perPage, sortedTemplates],
  );

  useEffect(() => {
    if (!templatesQuery.isSuccess) return;
    if (filters.page !== paged.page) update({ page: paged.page });
  }, [filters.page, paged.page, templatesQuery.isSuccess, update]);

  const activeChips = useMemo(
    () =>
      buildTemplateFilterChips({
        q: filters.q,
        type: filters.type,
        status: filters.status,
      }),
    [filters.q, filters.status, filters.type],
  );
  const activeFilterCount = countActiveTemplateFilters(filters);

  const resetFilters = useCallback(() => {
    update({ q: '', type: 'all', status: 'all', page: 1 });
  }, [update]);

  const applyFilterChange = useCallback(
    (patch: Partial<DocumentTemplatesFiltersState>) => {
      update({ ...patch, page: 1 });
    },
    [update],
  );

  const handleSort = (field: TemplateSortField) => {
    const order: SortOrder =
      filters.sort === field ? (filters.order === 'asc' ? 'desc' : 'asc') : DOCUMENT_TEMPLATE_DEFAULT_ORDER[field];
    update({ sort: field, order, page: 1 });
  };

  const handlePageChange = (nextPage: number, nextPerPage: number) => {
    if (nextPerPage !== filters.perPage) {
      update({ page: 1, perPage: normalizePerPage(nextPerPage) });
      return;
    }
    update({ page: nextPage });
  };

  const handleDownload = async (template: DocumentTemplate) => {
    try {
      const { blob, filename } = await downloadMutation.mutateAsync(template);
      triggerBlobDownload(blob, filename);
    } catch (error) {
      notifyError('Не удалось скачать шаблон', errorToMessage(error));
    }
  };

  const handleToggleConfirm = async () => {
    if (!toggling) return;
    const target = toggling;
    const nextActive = !target.isActive;
    try {
      await updateMutation.mutateAsync({ id: target.id, payload: { isActive: nextActive } });
      notifySuccess(
        nextActive ? 'Шаблон активирован' : 'Шаблон деактивирован',
        target.name,
      );
      setToggling(null);
    } catch (error) {
      notifyError(
        nextActive ? 'Не удалось активировать шаблон' : 'Не удалось деактивировать шаблон',
        errorToMessage(error),
      );
      setToggling(null);
    }
  };

  const handleDelete = async () => {
    if (!deleting) return;
    const target = deleting;
    try {
      await deleteMutation.mutateAsync(target.id);
      notifySuccess('Шаблон удалён', target.name);
      setDeleting(null);
    } catch (error) {
      notifyError('Не удалось удалить шаблон', errorToMessage(error));
      setDeleting(null);
    }
  };

  const createDisabledReason = permissions.canCreate
    ? null
    : 'Недостаточно прав для загрузки шаблона';

  const columns: TableColumnConfig<DocumentTemplate>[] = [
    {
      id: 'name',
      name: () => (
        <TemplateSortHeader
          label="Название"
          field="name"
          sort={filters.sort}
          order={filters.order}
          onSort={handleSort}
        />
      ),
      width: '24%',
      template: (template) => <TemplateNameCell template={template} />,
    },
    {
      id: 'documentType',
      name: () => (
        <TemplateSortHeader
          label="Вид документа"
          field="documentType"
          sort={filters.sort}
          order={filters.order}
          onSort={handleSort}
        />
      ),
      width: '14%',
      template: (template) => (
        <Label
          theme={documentTypeTheme(template.documentType)}
          size="xs"
          qa={`document-template-type-${template.id}`}
        >
          {template.documentTypeLabel || documentTypeLabel(template.documentType)}
        </Label>
      ),
    },
    {
      id: 'file',
      name: () => (
        <TemplateSortHeader
          label="Файл"
          field="file"
          sort={filters.sort}
          order={filters.order}
          onSort={handleSort}
        />
      ),
      width: '21%',
      template: (template) => (
        <TemplateFileCell
          template={template}
          onDownload={handleDownload}
          canDownload={permissions.canDownload}
          downloadPending={downloadMutation.isPending}
        />
      ),
    },
    {
      id: 'status',
      name: () => (
        <TemplateSortHeader
          label="Статус"
          field="status"
          sort={filters.sort}
          order={filters.order}
          onSort={handleSort}
        />
      ),
      width: '12%',
      template: (template) => <TemplateStatusCell template={template} />,
    },
    {
      id: 'updatedAt',
      name: () => (
        <TemplateSortHeader
          label="Обновлён"
          field="updatedAt"
          sort={filters.sort}
          order={filters.order}
          onSort={handleSort}
        />
      ),
      width: '12%',
      template: (template) => (
        <Text variant="body-2" color="secondary">
          {formatTimestamp(template.updatedAt ?? template.createdAt)}
        </Text>
      ),
    },
    {
      id: 'uploadedBy',
      name: 'Загрузил',
      width: '9%',
      template: (template) => <EllipsisText text={template.uploadedBy || '—'} />,
    },
    {
      id: 'actions',
      name: 'Действия',
      align: 'end',
      sticky: 'end',
      width: 196,
      template: (template) => (
        <TemplateActions
          template={template}
          permissions={permissions}
          onEdit={setEditing}
          onReplace={setReplacing}
          onDelete={setDeleting}
          onDownload={handleDownload}
          onToggleRequest={setToggling}
          downloadPending={downloadMutation.isPending}
          togglePending={updateMutation.isPending}
        />
      ),
    },
  ];

  const filterFields = (
    <>
      <div className={styles.filterField}>
        <TextInput
          label="Поиск по названию"
          placeholder="Введите название шаблона"
          value={searchInput}
          onUpdate={setSearchInput}
          hasClear
          startContent={<Icon data={Magnifier} size={16} aria-hidden />}
          qa="document-template-filter-search"
        />
      </div>
      <div className={styles.filterField}>
        <Select
          label="Вид документа"
          width="max"
          filterable
          filterPlaceholder="Поиск вида документа"
          filterOption={(option, filter) =>
            String(option.content ?? option.value ?? '')
              .toLocaleLowerCase('ru')
              .includes(filter.trim().toLocaleLowerCase('ru'))
          }
          value={[filters.type]}
          options={TYPE_OPTIONS}
          onUpdate={(values) => applyFilterChange({ type: values[0] ?? 'all' })}
          qa="document-template-filter-type"
        />
      </div>
      <div className={styles.filterField}>
        <Select
          label="Статус"
          width="max"
          value={[filters.status]}
          options={STATUS_OPTIONS}
          onUpdate={(values) => applyFilterChange({ status: normalizeStatus(values[0]) })}
          qa="document-template-filter-status"
        />
      </div>
    </>
  );

  let content: React.ReactNode;
  if (templatesQuery.isLoading) {
    content = <TableSkeleton rows={6} columns={7} label="Загрузка шаблонов документов" />;
  } else if (templatesQuery.isError) {
    content = (
      <div className={styles.stateBox}>
        <ErrorState
          message={errorToMessage(templatesQuery.error)}
          onRetry={() => void templatesQuery.refetch()}
        />
      </div>
    );
  } else if (sortedTemplates.length === 0) {
    if (activeFilterCount > 0) {
      content = (
        <div className={styles.stateBox}>
          <EmptyState
            title="Ничего не найдено"
            description="Измените поисковый запрос или сбросьте фильтры."
            action={
              <Button
                view="outlined"
                onClick={resetFilters}
                qa="document-template-empty-reset"
              >
                Сбросить фильтры
              </Button>
            }
          />
        </div>
      );
    } else {
      content = (
        <div className={styles.stateBox}>
          <EmptyState
            title="Шаблонов пока нет"
            description="Загрузите DOCX, XLSX или HTML-шаблон документа: значения подставляются по плейсхолдерам вида {{document.number}} из справочника вида документа."
            action={
              <CreateTemplateButton
                onClick={() => setCreating(true)}
                disabledReason={createDisabledReason}
                view="outlined"
                qa="document-template-empty-create"
              />
            }
          />
        </div>
      );
    }
  } else if (isMobile) {
    content = (
      <div className={styles.mobileCards} data-qa="document-templates-cards">
        {paged.items.map((template) => (
          <Card
            key={String(template.id)}
            view="raised"
            className={styles.mobileCard}
            qa={`document-template-card-${template.id}`}
          >
            <div className={styles.mobileCardHead}>
              <TemplateNameCell template={template} />
              <TemplateStatusCell template={template} />
            </div>
            <div className={styles.mobileMeta}>
              <div className={styles.mobileMetaRow}>
                <Text color="secondary" variant="caption-1">
                  Вид документа
                </Text>
                <Label
                  theme={documentTypeTheme(template.documentType)}
                  size="xs"
                  qa={`document-template-type-${template.id}`}
                >
                  {template.documentTypeLabel || documentTypeLabel(template.documentType)}
                </Label>
              </div>
              <div className={styles.mobileMetaRow}>
                <Text color="secondary" variant="caption-1">
                  Файл
                </Text>
                <TemplateFileCell
                  template={template}
                  onDownload={handleDownload}
                  canDownload={permissions.canDownload}
                  downloadPending={downloadMutation.isPending}
                />
              </div>
              <div className={styles.mobileMetaRow}>
                <Text color="secondary" variant="caption-1">
                  Обновлён
                </Text>
                <Text variant="body-2" color="secondary">
                  {formatTimestamp(template.updatedAt ?? template.createdAt)}
                </Text>
              </div>
              <div className={styles.mobileMetaRow}>
                <Text color="secondary" variant="caption-1">
                  Загрузил
                </Text>
                <EllipsisText text={template.uploadedBy || '—'} />
              </div>
            </div>
            <div className={styles.mobileActions}>
              <TemplateActions
                template={template}
                permissions={permissions}
                onEdit={setEditing}
                onReplace={setReplacing}
                onDelete={setDeleting}
                onDownload={handleDownload}
                onToggleRequest={setToggling}
                downloadPending={downloadMutation.isPending}
                togglePending={updateMutation.isPending}
              />
            </div>
          </Card>
        ))}
      </div>
    );
  } else {
    content = (
      <div className={styles.tableScroll}>
        <Table
          columns={columns}
          data={paged.items}
          qa="document-templates-table"
          width="max"
        />
      </div>
    );
  }

  const showPaginationFooter =
    templatesQuery.isSuccess && sortedTemplates.length > 0 && !templatesQuery.isError;

  return (
    <div className={styles.page} data-qa="document-templates-tab">
      <PageHeader
        title="Шаблоны документов"
        subtitle="Управление печатными формами документов: загрузка, активность и справочник плейсхолдеров."
        actions={
          <CreateTemplateButton
            onClick={() => setCreating(true)}
            disabledReason={createDisabledReason}
          />
        }
      />

      <ContentCard
        className={styles.filtersCard}
        ariaLabel="Фильтры шаблонов документов"
        role="search"
      >
        {isCompactFilters ? (
          <Disclosure
            size="m"
            qa="document-template-filters-disclosure"
            summary={
              <span className={styles.filtersDisclosureSummary}>
                <Icon data={Funnel} size={16} aria-hidden />
                <Text variant="subheader-3">Фильтры</Text>
                {activeFilterCount > 0 ? (
                  <Label theme="info" size="xs">
                    {activeFilterCount}
                  </Label>
                ) : null}
              </span>
            }
          >
            <div className={styles.filterFieldsCompact}>{filterFields}</div>
          </Disclosure>
        ) : (
          <div className={styles.filterFieldsDesktop}>{filterFields}</div>
        )}

        <div className={styles.filterFooter}>
          <div className={styles.filterFooterInfo}>
            <Text
              color="secondary"
              variant="caption-1"
              role="status"
              aria-live="polite"
              data-qa="document-template-filter-count"
            >
              Активных фильтров: {activeFilterCount}
            </Text>
            {activeChips.length > 0 ? (
              <div className={styles.chips} data-qa="document-template-filter-chips">
                {activeChips.map((chip) => (
                  <Button
                    key={chip.key}
                    view="outlined"
                    size="s"
                    onClick={() => update(chip.patch)}
                    aria-label={`Убрать фильтр ${chip.label}`}
                    className={styles.chipButton}
                    qa={`document-template-filter-chip-${chip.key}`}
                  >
                    <span>{chip.label}</span>
                    <Icon data={Xmark} size={14} aria-hidden />
                  </Button>
                ))}
              </div>
            ) : null}
          </div>
          <Button
            view="flat"
            size="m"
            onClick={resetFilters}
            disabled={activeFilterCount === 0}
            qa="document-template-reset-filters"
          >
            Сбросить фильтры
          </Button>
        </div>
      </ContentCard>

      <div className={isWide ? styles.layoutWide : styles.layoutStacked}>
        <div className={styles.mainColumn}>
          <ContentCard
            className={styles.tableCard}
            ariaLabel="Таблица шаблонов документов"
            role="region"
          >
            {content}
            {showPaginationFooter ? (
              <div
                className={styles.tableFooter}
                role="navigation"
                aria-label="Постраничная навигация"
              >
                <Text
                  color="secondary"
                  variant="caption-1"
                  role="status"
                  aria-live="polite"
                  data-qa="document-template-pagination-range"
                >
                  {formatShownRange(paged.page, paged.perPage, paged.total, paged.items.length)}
                </Text>
                {paged.pages > 1 ? (
                  <Pagination
                    page={paged.page}
                    pageSize={paged.perPage}
                    total={paged.total}
                    pageSizeOptions={[...TEMPLATE_PER_PAGE_OPTIONS]}
                    onUpdate={handlePageChange}
                    size="m"
                    qa="document-template-pagination"
                  />
                ) : null}
              </div>
            ) : null}
          </ContentCard>
        </div>

        <aside className={styles.sideColumn} aria-label="Справочник плейсхолдеров">
          <ContentCard className={styles.catalogCard}>
            {isWide ? (
              <PlaceholderCatalog key={`wide-${filters.type}`} documentType={filters.type} />
            ) : (
              <Disclosure
                size="m"
                className={styles.catalogDisclosure}
                qa="document-template-placeholders-panel"
                summary={
                  <span className={styles.catalogSummary}>
                    <Text variant="subheader-2">Справочник плейсхолдеров</Text>
                    <Label theme="info" size="xs" qa="document-template-placeholder-type">
                      {documentTypeLabel(filters.type)}
                    </Label>
                  </span>
                }
              >
                <PlaceholderCatalog
                  key={`embedded-${filters.type}`}
                  documentType={filters.type}
                  embedded
                />
              </Disclosure>
            )}
          </ContentCard>
        </aside>
      </div>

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
        onConfirm={() => void handleDelete()}
        onClose={() => setDeleting(null)}
        qa="document-template-delete-confirm"
      />

      <ConfirmDialog
        open={toggling !== null}
        title={toggling?.isActive ? 'Сделать шаблон неактивным?' : 'Сделать шаблон активным?'}
        message={
          toggling?.isActive ? (
            <>
              Шаблон «{toggling.name}» перестанет использоваться для формирования документов вида
              «{toggling.documentTypeLabel || documentTypeLabel(toggling.documentType)}».
            </>
          ) : (
            <>
              Шаблон «{toggling?.name ?? ''}» станет активным для вида «
              {toggling
                ? toggling.documentTypeLabel || documentTypeLabel(toggling.documentType)
                : ''}
              ». Прежний активный шаблон этого вида будет деактивирован.
            </>
          )
        }
        confirmLabel={toggling?.isActive ? 'Сделать неактивным' : 'Сделать активным'}
        loading={updateMutation.isPending}
        onConfirm={() => void handleToggleConfirm()}
        onClose={() => setToggling(null)}
        qa="document-template-toggle-confirm"
      />
    </div>
  );
}
