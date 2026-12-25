'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useEffect, useMemo, useRef, useState } from 'react';
import { useMutation, useQueryClient } from '@tanstack/react-query';
import {
  Button,
  Card,
  DropdownMenu,
  Label,
  Link,
  Switch,
  Table,
  TextArea,
  TextInput,
} from '@gravity-ui/uikit';
import type { TableColumnConfig } from '@gravity-ui/uikit';
import { DatePicker } from '@gravity-ui/date-components';
import type { DateTime } from '@gravity-ui/date-utils';
import { AppTabs as Tabs } from '@/finik/shared/ui/app-tabs';
import type { AppTabItem as TabsItemProps } from '@/finik/shared/ui/app-tabs';
import {
  ArrowUpFromLine,
  Calendar,
  Check,
  CircleCheck,
  Comment,
  EllipsisVertical,
  FileText,
  ListCheck,
  PaperPlane,
  Pencil,
  Plus,
  Receipt,
  TrashBin,
} from '@gravity-ui/icons';
import {
  DEAL_STATUS_LABELS,
  DEAL_STATUS_THEMES,
  dealDocumentTemplateId,
  type DealFeed,
  type DealFeedTask,
  type DealStage,
} from '../../entities/deal';
import { isDealCustomFieldVisible } from '../../entities/deal-custom-field';
import {
  DEAL_PAYMENT_SOURCE_LABELS,
  DEAL_PAYMENT_STATUS_LABELS,
  DEAL_PAYMENT_STATUS_THEMES,
  dealPaymentMethodLabel,
  type DealPayment,
} from '../../entities/deal-payment';
import { invoiceFromApi, INVOICE_STATUS_LABELS, type Invoice } from '../../entities/invoice';
import { DOCUMENT_KIND_LABELS, DOCUMENT_STATUS_LABELS, type Document } from '../../entities/document';
import { apiRequest, apiUpload } from '../../shared/api/http-client';
import { errorToMessage } from '../../shared/lib/form';
import { formatDateRu, toApiDate, today, UI_DATE_FORMAT } from '../../shared/lib/date';
import { triggerBlobDownload } from '../../shared/lib/download';
import { notifyError, notifySuccess } from '../../shared/lib/toasts';
import { ConfirmDialog, ContentCard, ErrorState, SectionLoader } from '../../shared/ui';
import { useMeQuery } from '../../features/auth/api/auth-api';
import { useModuleEnabled } from '../../features/modules/ui/module-gate';
import { useDownloadPdfMutation } from '../../features/pdf/api/pdf-api';
import {
  currentDealId,
  hashSearchParams,
  navigateToCounterparty,
  navigateToDeals,
  navigateToDocument,
  navigateToInvoice,
  navigateToTask,
} from '../../app/router';
import {
  useCreateDealCommentMutation,
  useDealFeedQuery,
  useDealPaymentsQuery,
  useDealPipelinesQuery,
  useDealQuery,
  useDealTagsQuery,
  useDealTypesQuery,
  useDeleteDealMutation,
  useDownloadDealDocxMutation,
  useUpdateDealMutation,
} from '../../features/deals/api/deals-api';
import { useDealCustomFieldsQuery } from '../../features/deals/api/deal-custom-fields-api';
import { useDealCustomReferenceData } from '../../features/deals/lib/use-deal-custom-reference-data';
import { useCurrencyCodesQuery } from '../../features/currency/api/currencies-api';
import { useContactQuery } from '../../features/contacts/api/contacts-api';
import { formatDealAmount } from '../../features/deals/ui/deal-money';
import { DealProgressSteps } from '../../features/deals/ui/deal-progress-steps';
import { DealDocumentModal } from '../../features/deals/ui/deal-document-modal';
import { DealFormModal } from '../../features/deals/ui/deal-form-modal';
import { DealHistoryTab } from '../../features/deals/ui/deal-history-tab';
import { DealItemsTab } from '../../features/deals/ui/deal-items-tab';
import { DealPaymentDialog } from '../../features/deals/ui/deal-payment-dialog';
import { DealPaymentSummary } from '../../features/deals/ui/deal-payment-summary';
import { DealCustomFieldsCard } from '../../features/deals/ui/deal-custom-fields-card';
import { TaskStageBadge } from '../../features/tasks/ui/task-stage-badge';
import { TaskTypeBadge } from '../../features/tasks/ui/task-type-badge';
import { TaskTypeSelect } from '../../features/tasks/ui/task-type-select';
import { invalidateTaskLists } from '../../features/tasks/api/tasks-api';
import {
  buildDealTaskDescription,
  legacyDealTaskTypeLabel,
} from '../../features/deals/lib/deal-task-composer';
import { InvoiceFormModal } from '../../features/invoices/ui/invoice-form-modal';
import { useCreateInvoiceFromDealMutation } from '../../features/invoices/api/invoices-api';
import { InvoicePaymentModal } from '../../features/invoices/ui/invoice-payment-modal';
import { ModuleSlot } from '../../app/module-slot';
import styles from '../../features/deals/ui/deal-detail.module.css';

/** DATE_ATOM (`2026-11-01T10:00:00+00:00`) -> `01.11.2026 10:00`. */
function formatIsoDateTime(value: string): string {
  if (!value) return '—';
  const date = value.slice(0, 10);
  const time = value.length > 11 ? value.slice(11, 16) : '';
  return time ? `${formatDateRu(date)} ${time}` : formatDateRu(date);
}

const DEAL_TAB_IDS = ['tasks', 'comments', 'items', 'documents', 'invoices', 'payments', 'history'] as const;
type DealTabId = (typeof DEAL_TAB_IDS)[number];

function isDealTabId(value: string): value is DealTabId {
  return (DEAL_TAB_IDS as readonly string[]).includes(value);
}

/** Активная вкладка из `#/deals/1?tab=history`; по умолчанию — задачи. */
function dealTabFromHash(): DealTabId {
  if (typeof window === 'undefined') return 'tasks';
  const raw = hashSearchParams(window.location.hash).get('tab');
  // Совместимость со старыми ссылками: вкладка «Проводки» стала «Платежами».
  const normalized = raw === 'postings' ? 'payments' : raw;

  return normalized !== null && isDealTabId(normalized) ? normalized : 'tasks';
}

/** Пишет `tab` в hash-query, сохраняя остальные параметры (фильтры истории). */
function writeDealTabToHash(tab: DealTabId): void {
  if (typeof window === 'undefined') return;

  const hash = window.location.hash;
  const [path, query = ''] = hash.replace(/^#/, '').split('?');
  const params = new URLSearchParams(query);
  params.set('tab', tab);
  const search = params.toString();
  const nextHash = `#${path}?${search}`;

  if (nextHash !== hash) {
    window.history.replaceState(null, '', nextHash);
  }
}

const TASK_TYPE_LEGACY_HINT =
  'Старый тип из описания задачи. Поле «Тип» появилось позже — выберите тип из справочника при редактировании.';

function taskStatusView(task: {
  status: string;
  dueDate: string | null;
  stage?: { name: string; color: string | null } | null;
}): {
  label: string;
  theme: 'info' | 'success' | 'danger' | 'normal' | 'warning';
} {
  if (task.stage?.name) return { label: task.stage.name, theme: 'info' };
  if (task.status === 'done') return { label: 'Завершена', theme: 'success' };
  if (task.status === 'cancelled') return { label: 'Отменена', theme: 'normal' };
  const today = new Date().toISOString().slice(0, 10);
  if (task.dueDate && task.dueDate < today) return { label: 'Просрочена', theme: 'danger' };
  if (task.status === 'in_progress') return { label: 'В работе', theme: 'info' };
  return { label: 'Запланирована', theme: 'warning' };
}

function Field({
  label,
  value,
  icon,
  caption,
}: {
  label: string;
  value: React.ReactNode;
  icon?: React.ReactNode;
  caption?: boolean;
}) {
  return (
    <div className={styles.sidebarField}>
      <span className={styles.sidebarLabel}>{label}</span>
      <span className={[styles.sidebarValue, caption ? styles.sidebarValueCaption : ''].filter(Boolean).join(' ')}>
        {icon ? (
          <span className={styles.fieldIcon} aria-hidden>
            {icon}
          </span>
        ) : null}
        {value}
      </span>
    </div>
  );
}

/** Компактная заглушка для пустой вкладки сделки. */
function DealEmptyState({
  icon,
  title,
  description,
}: {
  icon: React.ReactNode;
  title: string;
  description?: string;
}) {
  return (
    <div className={styles.emptyState}>
      <span className={styles.emptyIcon}>{icon}</span>
      <div className={styles.emptyText}>
        <div className={styles.emptyTitle}>{title}</div>
        {description ? <div className={styles.emptyDescription}>{description}</div> : null}
      </div>
    </div>
  );
}

interface FeedDocument extends Document {
  type: 'document';
}

function asDocument(raw: Record<string, unknown>): FeedDocument {
  return raw as unknown as FeedDocument;
}

/** Деталка сделки: заголовок, стадии, сайдбар, лента и вкладки. */
export function DealDetailPage() {
  const [activeTab, setActiveTab] = useState<DealTabId>(dealTabFromHash);

  // re-render on every hash change so the id follows the address bar
  const [, setTick] = useState(0);
  useEffect(() => {
    const onChange = () => {
      setTick((value) => value + 1);
      setActiveTab(dealTabFromHash());
    };
    window.addEventListener('hashchange', onChange);
    return () => window.removeEventListener('hashchange', onChange);
  }, []);

  const id = currentDealId();
  const dealEnabled = useModuleEnabled('deal');
  const projectEnabled = useModuleEnabled('project');
  const counterpartyEnabled = useModuleEnabled('counterparty');
  const contactEnabled = useModuleEnabled('contact');
  const taskEnabled = useModuleEnabled('task');
  const documentEnabled = useModuleEnabled('document');
  const invoiceEnabled = useModuleEnabled('invoice');
  const contractEnabled = useModuleEnabled('contract');
  const queryClient = useQueryClient();
  const dealQuery = useDealQuery(id);
  const feedQuery = useDealFeedQuery(id);
  const dealPaymentsQuery = useDealPaymentsQuery(id, { enabled: invoiceEnabled });
  const currencyCodesQuery = useCurrencyCodesQuery();
  const pipelinesQuery = useDealPipelinesQuery();
  const typesQuery = useDealTypesQuery();
  const tagsQuery = useDealTagsQuery();
  const customFieldsQuery = useDealCustomFieldsQuery({ enabled: dealEnabled });
  const meQuery = useMeQuery(true);
  const roles = meQuery.data?.roles ?? [];
  const canManage = roles.includes('admin') || roles.includes('manager');

  const updateMutation = useUpdateDealMutation();
  const deleteMutation = useDeleteDealMutation();
  const commentMutation = useCreateDealCommentMutation();
  const docxMutation = useDownloadDealDocxMutation();
  const createInvoiceFromDealMutation = useCreateInvoiceFromDealMutation();
  const uisEnabled = useModuleEnabled('uis');
  const imboxEnabled = useModuleEnabled('imbox');

  const [formOpen, setFormOpen] = useState(false);
  const [taskTitle, setTaskTitle] = useState('');
  const [taskDescription, setTaskDescription] = useState('');
  const [taskTypeId, setTaskTypeId] = useState<number | null>(null);
  const [taskDueDate, setTaskDueDate] = useState<DateTime | null>(null);
  const [taskDueTime, setTaskDueTime] = useState('');
  const [comment, setComment] = useState('');
  const [documentOpen, setDocumentOpen] = useState(false);
  const [invoiceOpen, setInvoiceOpen] = useState(false);
  const [paymentInvoice, setPaymentInvoice] = useState<Invoice | null>(null);
  const [dealPaymentOpen, setDealPaymentOpen] = useState(false);
  const [dealPaymentInvoice, setDealPaymentInvoice] = useState<Invoice | null>(null);
  const [deleting, setDeleting] = useState(false);
  const [uploading, setUploading] = useState(false);
  const uploadInputRef = useRef<HTMLInputElement | null>(null);

  const deal = dealQuery.data;
  const customCardFields = useMemo(
    () =>
      (customFieldsQuery.data ?? []).filter((field) =>
        isDealCustomFieldVisible(field, 'card'),
      ),
    [customFieldsQuery.data],
  );
  const customReferenceData = useDealCustomReferenceData(
    customCardFields,
    deal?.customFields,
  );
  const contactId = deal?.contactId ?? null;
  const contactQuery = useContactQuery(contactEnabled ? contactId : null);
  const feed = feedQuery.data;
  const payments = dealPaymentsQuery.data?.items ?? [];
  const paymentSummary = dealPaymentsQuery.data?.summary ?? null;

  const invoiceDealPrefill = useMemo(() => {
    if (deal) {
      return {
        counterpartyId: deal.counterpartyId,
        contactId: deal.contactId,
        projectId: deal.projectId,
        contractId: deal.contractId,
        loading: dealQuery.isLoading,
      };
    }
    if (dealQuery.isLoading) {
      return {
        counterpartyId: null,
        contactId: null,
        projectId: null,
        contractId: null,
        loading: true,
      };
    }
    return null;
  }, [deal, dealQuery.isLoading]);

  const invalidateFeed = () => {
    if (id === null) return;
    void queryClient.invalidateQueries({ queryKey: ['deal', id] });
    void queryClient.invalidateQueries({ queryKey: ['deal', id, 'feed'] });
    void queryClient.invalidateQueries({ queryKey: ['deal', id, 'history'] });
    void queryClient.invalidateQueries({ queryKey: ['deals', 'task-counts'] });
  };

  const createTask = useMutation({
    mutationFn: (payload: {
      title: string;
      description: string | null;
      dueDate: string | null;
      typeId: number | null;
    }) =>
      apiRequest('/tasks', {
        method: 'POST',
        body: {
          title: payload.title,
          description: payload.description,
          due_date: payload.dueDate,
          typeId: payload.typeId,
          entity_type: 'deal',
          entity_id: id,
        },
      }),
    onSuccess: () => {
      setTaskTitle('');
      setTaskDescription('');
      setTaskDueDate(null);
      setTaskDueTime('');
      setTaskTypeId(null);
      // Лента/счётчики сделки + общие списки задач и usageCount справочника.
      invalidateTaskLists(queryClient);
      notifySuccess('Задача создана');
    },
    onError: (error) => notifyError('Не удалось создать задачу', errorToMessage(error)),
  });

  const completeTask = useMutation({
    mutationFn: (task: DealFeedTask) => apiRequest(`/tasks/${task.id}/complete`, { method: 'POST', body: {} }),
    // эндпоинт завершения не принимает фактическую дату.
    // Пишем её оптимистично в кеш ленты; после появления поля в API — передавать due_date.
    onMutate: async (task) => {
      if (id === null) return;
      const queryKey = ['deal', id, 'feed'];
      await queryClient.cancelQueries({ queryKey });
      const previous = queryClient.getQueryData<DealFeed>(queryKey);
      const now = new Date();
      const todayValue = now.toISOString().slice(0, 10);
      queryClient.setQueryData<DealFeed>(queryKey, (current) =>
        current
          ? {
              ...current,
              tasks: current.tasks.map((item) =>
                item.id === task.id
                  ? {
                      ...item,
                      status: 'done',
                      completedAt: now.toISOString(),
                      dueDate: task.dueDate && task.dueDate > todayValue ? todayValue : item.dueDate,
                    }
                  : item,
              ),
            }
          : current,
      );
      return { previous };
    },
    onError: (error, _task, context) => {
      if (context?.previous) queryClient.setQueryData(['deal', id, 'feed'], context.previous);
      notifyError('Не удалось выполнить задачу', errorToMessage(error));
    },
    onSuccess: () => {
      notifySuccess('Задача выполнена');
    },
    // не инвалидируем ленту, чтобы сохранить фактическую дату
    // завершения в кеше. Когда API начнёт принимать дату — обновлять ленту штатно.
    onSettled: () => {
      void queryClient.invalidateQueries({ queryKey: ['deals', 'task-counts'] });
    },
  });

  const downloadPdf = useDownloadPdfMutation();

  const invoices = useMemo<Invoice[]>(() => {
    if (!feed) return [];
    return feed.invoices.map((raw) => invoiceFromApi(raw as unknown as Parameters<typeof invoiceFromApi>[0]));
  }, [feed]);

  const documents = useMemo<FeedDocument[]>(
    () => (feed?.documents ?? []).map((raw) => asDocument(raw as Record<string, unknown>)),
    [feed],
  );

  const changeStage = async (stage: DealStage) => {
    if (!deal) return;
    try {
      await updateMutation.mutateAsync({ id: deal.id, payload: { stageId: stage.id } });
      notifySuccess('Стадия изменена', stage.name);
      invalidateFeed();
    } catch (error) {
      notifyError('Не удалось сменить стадию', errorToMessage(error));
    }
  };

  const toggleAutomation = async (paused: boolean) => {
    if (!deal) return;
    try {
      await updateMutation.mutateAsync({ id: deal.id, payload: { automationPaused: paused } });
      notifySuccess(paused ? 'Автоматизация приостановлена' : 'Автоматизация включена');
    } catch (error) {
      notifyError('Не удалось изменить автоматизацию', errorToMessage(error));
    }
  };

  const handleDelete = async () => {
    if (!deal) return;
    try {
      await deleteMutation.mutateAsync(deal.id);
      notifySuccess('Сделка удалена', deal.title);
      setDeleting(false);
      navigateToDeals();
    } catch (error) {
      notifyError('Не удалось удалить сделку', errorToMessage(error));
    }
  };

  const handleComment = async () => {
    if (!deal || comment.trim() === '') return;
    try {
      await commentMutation.mutateAsync({ id: deal.id, content: comment.trim() });
      setComment('');
      notifySuccess('Комментарий добавлен');
    } catch (error) {
      notifyError('Не удалось добавить комментарий', errorToMessage(error));
    }
  };

  const submitTask = async () => {
    const title = taskTitle.trim();
    if (title === '') return;
    await createTask.mutateAsync({
      title,
      description: buildDealTaskDescription(taskDueTime, taskDescription),
      dueDate: taskDueDate ? toApiDate(taskDueDate) : null,
      typeId: taskTypeId,
    });
  };

  const handleUploadFile = async (event: React.ChangeEvent<HTMLInputElement>) => {
    const file = event.target.files?.[0];
    event.target.value = '';
    if (!file || id === null) return;
    if (file.size === 0) {
      notifyError('Не удалось загрузить документ', 'Файл пуст');
      return;
    }
    if (file.size > 10 * 1024 * 1024) {
      notifyError('Не удалось загрузить документ', 'Файл больше 10 МБ');
      return;
    }

    setUploading(true);
    let documentId: number | null = null;
    try {
      const created = await apiRequest<{ id: number }>('/documents', {
        method: 'POST',
        body: {
          kind: 'other',
          title: file.name,
          issued_at: today(),
          skip_numbering: true,
          source_entity_type: 'deal',
          source_entity_id: id,
        },
      });
      documentId = created.id;

      const formData = new FormData();
      formData.append('file', file, file.name);
      formData.append('entityType', 'document');
      formData.append('entityId', String(documentId));
      await apiUpload('/attachments', formData);

      invalidateFeed();
      notifySuccess('Документ загружен', file.name);
    } catch (error) {
      if (documentId !== null) {
        // Не оставляем пустую карточку документа, если файл не прикрепился.
        void apiRequest(`/documents/${documentId}`, { method: 'DELETE' }).catch(() => undefined);
      }
      notifyError('Не удалось загрузить документ', errorToMessage(error));
    } finally {
      setUploading(false);
    }
  };

  const handleDocx = async (document: FeedDocument) => {
    if (!deal) return;
    try {
      const result = await docxMutation.mutateAsync({ dealId: deal.id, documentId: document.id });
      triggerBlobDownload(result.blob, result.filename);
      notifySuccess('DOCX скачан', result.filename);
    } catch (error) {
      notifyError('Не удалось скачать DOCX', errorToMessage(error));
    }
  };

  const openPayment = () => {
    const target = invoices.find((invoice) => invoice.outstanding > 0) ?? null;
    setDealPaymentInvoice(target);
    setDealPaymentOpen(true);
  };

  const copyLink = async () => {
    try {
      await navigator.clipboard.writeText(window.location.href);
      notifySuccess('Ссылка скопирована');
    } catch {
      notifyError('Не удалось скопировать ссылку');
    }
  };

  if (id === null) {
    return (
      <div className={styles.page}>
        <ErrorState message="Некорректный идентификатор сделки" onRetry={navigateToDeals} />
      </div>
    );
  }

  if (dealQuery.isLoading) {
    return (
      <div className={styles.page}>
        <SectionLoader />
      </div>
    );
  }

  if (dealQuery.isError || !deal) {
    return (
      <div className={styles.page}>
        <ErrorState
          message={dealQuery.error ? errorToMessage(dealQuery.error) : 'Сделка не найдена'}
          onRetry={() => void dealQuery.refetch()}
        />
      </div>
    );
  }

  const pipeline = deal.pipeline;

  const tabCount = (count: number) => (
    <span className={count === 0 ? styles.tabCountEmpty : styles.tabCount}>({count})</span>
  );

  const tabItems: TabsItemProps[] = [
    ...(taskEnabled ? [{ id: 'tasks', title: <>Задачи {tabCount(feed?.counts.tasks ?? 0)}</> }] : []),
    { id: 'comments', title: <>Комментарии {tabCount(feed?.counts.comments ?? 0)}</> },
    { id: 'items', title: 'Товары' },
    ...(documentEnabled ? [{ id: 'documents', title: <>Документы {tabCount(feed?.counts.documents ?? 0)}</> }] : []),
    ...(invoiceEnabled ? [{ id: 'invoices', title: <>Счета {tabCount(feed?.counts.invoices ?? 0)}</> }] : []),
    ...(invoiceEnabled
      ? [{ id: 'payments', title: <>Платежи {tabCount(paymentSummary?.paymentsCount ?? 0)}</> }]
      : []),
    { id: 'history', title: 'История' },
  ];
  const currentTab: DealTabId = tabItems.some((item) => item.id === activeTab)
    ? activeTab
    : 'comments';

  const invoiceColumns: TableColumnConfig<Invoice>[] = [
    { id: 'number', name: 'Номер', template: (invoice) => invoice.number },
    {
      id: 'status',
      name: 'Статус',
      template: (invoice) => (
        <Label size="xs" theme={invoice.status === 'paid' ? 'success' : invoice.status === 'overdue' ? 'danger' : 'info'}>
          {INVOICE_STATUS_LABELS[invoice.status] ?? invoice.status}
        </Label>
      ),
    },
    {
      id: 'amount',
      name: 'Сумма',
      align: 'end',
      template: (invoice) => formatDealAmount(invoice.amount, invoice.currency, currencyCodesQuery.data),
    },
    {
      id: 'outstanding',
      name: 'Остаток',
      align: 'end',
      template: (invoice) => formatDealAmount(invoice.outstanding, invoice.currency, currencyCodesQuery.data),
    },
    {
      id: 'dueAt',
      name: 'Срок',
      template: (invoice) => (invoice.dueAt ? formatDateRu(invoice.dueAt) : '—'),
    },
    {
      id: 'actions',
      name: '',
      template: (invoice) => (
        <div className={styles.inlineActions}>
          <Button view="flat" size="s" onClick={() => navigateToInvoice(invoice.id)}>
            Открыть
          </Button>
          {invoice.outstanding > 0 && canManage ? (
            <Button view="flat" size="s" onClick={() => setPaymentInvoice(invoice)}>
              Оплата
            </Button>
          ) : null}
        </div>
      ),
    },
  ];

  const documentColumns: TableColumnConfig<FeedDocument>[] = [
    {
      id: 'number',
      name: 'Номер',
      template: (document) => document.number || <span className={styles.muted}>Без номера</span>,
    },
    { id: 'title', name: 'Название', template: (document) => document.title ?? '—' },
    {
      id: 'kind',
      name: 'Вид',
      template: (document) => DOCUMENT_KIND_LABELS[document.kind] ?? document.kindLabel ?? document.kind,
    },
    {
      id: 'status',
      name: 'Статус',
      template: (document) => DOCUMENT_STATUS_LABELS[document.status] ?? document.statusLabel ?? document.status,
    },
    {
      id: 'issuedAt',
      name: 'Дата',
      template: (document) => (document.issuedAt ? formatDateRu(document.issuedAt) : '—'),
    },
    {
      id: 'actions',
      name: '',
      template: (document) => (
        <div className={styles.inlineActions}>
          <Button view="flat" size="s" onClick={() => navigateToDocument(document.id)}>
            Открыть
          </Button>
          <Button
            view="flat"
            size="s"
            onClick={() =>
              downloadPdf.mutate({ kind: 'document', id: document.id, number: document.number })
            }
          >
            PDF
          </Button>
          {dealDocumentTemplateId(document.extra) !== null ? (
            <Button view="flat" size="s" onClick={() => void handleDocx(document)} loading={docxMutation.isPending}>
              DOCX
            </Button>
          ) : null}
        </div>
      ),
    },
  ];

  const paymentColumns: TableColumnConfig<DealPayment>[] = [
    {
      id: 'paidAt',
      name: 'Дата',
      template: (payment) => (payment.paidAt ? formatDateRu(payment.paidAt) : '—'),
    },
    {
      id: 'amount',
      name: 'Сумма',
      align: 'end',
      template: (payment) =>
        formatDealAmount(payment.amount, payment.currency, currencyCodesQuery.data),
    },
    {
      id: 'type',
      name: 'Тип',
      template: (payment) => (
        <div>
          <div>{DEAL_PAYMENT_SOURCE_LABELS[payment.source] ?? payment.source}</div>
          <div className={styles.muted}>{dealPaymentMethodLabel(payment.method)}</div>
        </div>
      ),
    },
    {
      id: 'status',
      name: 'Статус',
      template: (payment) => (
        <Label size="xs" theme={DEAL_PAYMENT_STATUS_THEMES[payment.status] ?? 'normal'}>
          {DEAL_PAYMENT_STATUS_LABELS[payment.status] ?? payment.status}
        </Label>
      ),
    },
    {
      id: 'author',
      name: 'Кто выполнил',
      template: (payment) => payment.createdByName ?? '—',
    },
    {
      id: 'invoice',
      name: 'Счёт',
      template: (payment) =>
        payment.invoiceId > 0 ? (
          <Link href={`#/invoices/${payment.invoiceId}`}>
            {payment.invoiceNumber ? `№${payment.invoiceNumber}` : `#${payment.invoiceId}`}
          </Link>
        ) : (
          '—'
        ),
    },
  ];

  let tabContent: React.ReactNode;
  if (currentTab === 'history') {
    tabContent = (
      <DealHistoryTab
        deal={deal}
        pipelines={pipelinesQuery.data ?? []}
        types={typesQuery.data ?? []}
        tags={tagsQuery.data ?? []}
        currencyCodes={currencyCodesQuery.data}
      />
    );
  } else if (feedQuery.isLoading) {
    tabContent = <SectionLoader />;
  } else if (feedQuery.isError) {
    tabContent = <ErrorState message={errorToMessage(feedQuery.error)} onRetry={() => void feedQuery.refetch()} />;
  } else if (!feed) {
    tabContent = <DealEmptyState icon={<FileText width={32} height={32} />} title="Лента пуста" />;
  } else if (currentTab === 'tasks') {
    tabContent = (
      <>
        {canManage ? (
          <div className={styles.taskComposer}>
            <TextInput
              value={taskTitle}
              onUpdate={setTaskTitle}
              placeholder="Название задачи"
              size="l"
              qa="deal-task-quick-input"
            />
            <div className={styles.taskComposerRow}>
              <div className={styles.taskComposerField}>
                <TaskTypeSelect
                  value={taskTypeId}
                  onChange={setTaskTypeId}
                  emptyLabel="Без типа"
                  width="max"
                  qa="deal-task-type"
                />
              </div>
              <div className={styles.taskComposerField}>
                <DatePicker
                  value={taskDueDate}
                  onUpdate={setTaskDueDate}
                  format={UI_DATE_FORMAT}
                  placeholder="Срок"
                  hasClear
                />
              </div>
              <div className={styles.taskComposerTime}>
                <TextInput
                  value={taskDueTime}
                  onUpdate={setTaskDueTime}
                  placeholder="Время"
                  qa="deal-task-time"
                />
              </div>
            </div>
            <TextArea
              value={taskDescription}
              onUpdate={setTaskDescription}
              placeholder="Описание (необязательно)"
              minRows={3}
              maxRows={6}
              qa="deal-task-description"
            />
            <div className={styles.taskComposerActions}>
              <Button
                view="action"
                onClick={() => void submitTask()}
                loading={createTask.isPending}
                disabled={taskTitle.trim() === ''}
                qa="deal-task-quick-create"
              >
                <Plus width={16} height={16} />
                Добавить задачу
              </Button>
            </div>
          </div>
        ) : null}
        {feed.tasks.length === 0 ? (
          <DealEmptyState
            icon={<ListCheck width={32} height={32} />}
            title="Задач пока нет"
            description="Создайте задачу, чтобы не потерять следующий шаг"
          />
        ) : (
          <ul className={styles.taskList}>
            {feed.tasks.map((task) => {
              const done = task.status === 'done' || task.status === 'cancelled';
              const statusView = taskStatusView(task);
              const legacyTypeLabel = task.taskType
                ? null
                : legacyDealTaskTypeLabel(task.description);
              return (
                <li key={task.id} className={`${styles.taskRow}${done ? ` ${styles.taskRowDone}` : ''}`}>
                  <Button
                    view="flat"
                    size="l"
                    className={done ? styles.taskCheckDone : styles.taskCheck}
                    onClick={() => {
                      if (!done) completeTask.mutate(task);
                    }}
                    disabled={done || !canManage}
                    aria-label={`Выполнить задачу «${task.title}»`}
                    qa={`deal-task-complete-${task.id}`}
                  >
                    {done ? <CircleCheck width={24} height={24} /> : <Check width={24} height={24} />}
                  </Button>
                  <span className={styles.taskTitle}>
                    <span className={styles.taskTitleRow}>
                      <button type="button" className={styles.linkButton} onClick={() => navigateToTask(task.id)}>
                        <span className={done ? styles.taskTitleDone : undefined}>{task.title}</span>
                      </button>
                      <TaskStageBadge stage={task.stage} fallback={statusView.label} />
                      {task.taskType ? (
                        <TaskTypeBadge type={task.taskType} qa={`deal-task-type-${task.id}`} />
                      ) : legacyTypeLabel ? (
                        <Label
                          size="s"
                          theme="normal"
                          title={TASK_TYPE_LEGACY_HINT}
                          qa={`deal-task-legacy-type-${task.id}`}
                        >
                          {legacyTypeLabel}
                        </Label>
                      ) : null}
                    </span>
                    {task.description ? (
                      <span className={styles.taskDescription}>{task.description.split('\n')[0]}</span>
                    ) : null}
                    <span className={styles.taskMeta}>
                      {task.dueDate ? `Срок: ${formatDateRu(task.dueDate)}` : 'Без срока'}
                      {task.completedAt ? ` · Выполнена ${formatIsoDateTime(task.completedAt)}` : ''}
                    </span>
                  </span>
                </li>
              );
            })}
          </ul>
        )}
      </>
    );
  } else if (currentTab === 'comments') {
    tabContent = (
      <>
        {feed.comments.length === 0 ? (
          <DealEmptyState
            icon={<Comment width={32} height={32} />}
            title="Комментариев нет"
            description="Оставьте заметку, чтобы сохранить контекст по сделке"
          />
        ) : (
          <ul className={styles.commentList}>
            {feed.comments.map((item) => (
              <li key={item.id} className={styles.comment}>
                <div className={styles.commentMeta}>
                  {item.authorId === null
                    ? 'Система'
                    : item.authorId === Number(meQuery.data?.userId)
                      ? 'Вы'
                      : `Пользователь #${item.authorId}`}
                  {' · '}
                  {formatIsoDateTime(item.createdAt)}
                </div>
                <div className={styles.commentText}>{item.content}</div>
              </li>
            ))}
          </ul>
        )}
        {canManage ? (
          <div>
            {/* заменить TextArea на RichTextEditor после появления компонента/поля. */}
            <TextArea
              value={comment}
              onUpdate={setComment}
              placeholder="Новый комментарий"
              minRows={2}
              maxRows={8}
              onKeyDown={(event) => {
                if (event.key === 'Enter' && (event.ctrlKey || event.metaKey)) {
                  event.preventDefault();
                  void handleComment();
                }
              }}
              qa="deal-comment-input"
            />
            <div className={styles.inlineActions} style={{ marginTop: 8 }}>
              <Button
                view="action"
                size="m"
                onClick={() => void handleComment()}
                loading={commentMutation.isPending}
                disabled={comment.trim() === ''}
                qa="deal-comment-submit"
              >
                <PaperPlane width={16} height={16} />
                Отправить
              </Button>
            </div>
          </div>
        ) : null}
      </>
    );
  } else if (currentTab === 'documents') {
    tabContent = (
      <>
        {canManage ? (
          <div className={styles.documentActions}>
            <Button
              view="action"
              size="m"
              onClick={() => setDocumentOpen(true)}
              qa="deal-document-generate"
            >
              <FileText width={16} height={16} />
              Сгенерировать документ
            </Button>
            <Button
              view="outlined"
              size="m"
              onClick={() => uploadInputRef.current?.click()}
              loading={uploading}
              qa="deal-document-upload"
            >
              <ArrowUpFromLine width={16} height={16} />
              Загрузить документ
            </Button>
            <input
              ref={uploadInputRef}
              type="file"
              hidden
              onChange={handleUploadFile}
              data-qa="deal-document-file-input"
            />
          </div>
        ) : null}
        {documents.length === 0 ? (
          <DealEmptyState
            icon={<FileText width={32} height={32} />}
            title="Документов пока нет"
            description="Сгенерируйте или загрузите документ"
          />
        ) : (
          <Table
            width="max"
            data={documents}
            columns={documentColumns}
            getRowId={(document) => String(document.id)}
            qa="deal-documents-table"
          />
        )}
      </>
    );
  } else if (currentTab === 'items') {
    tabContent = (
      <DealItemsTab
        dealId={deal.id}
        currency={deal.currency}
        dealAmount={deal.amount}
        canManage={canManage}
      />
    );
  } else if (currentTab === 'invoices') {
    tabContent = (
      <>
        {canManage ? (
          <div className={styles.inlineActions} style={{ marginBottom: 12 }}>
            <Button view="action" onClick={() => setInvoiceOpen(true)} qa="deal-invoice-create">
              <Plus width={16} height={16} />
              Создать счёт
            </Button>
            <Button
              view="outlined-action"
              loading={createInvoiceFromDealMutation.isPending}
              onClick={() => {
                void createInvoiceFromDealMutation
                  .mutateAsync(deal.id)
                  .then((invoice) => {
                    notifySuccess('Счёт создан из сделки');
                    navigateToInvoice(invoice.id);
                  })
                  .catch((error: unknown) => notifyError('Не удалось создать счёт', errorToMessage(error)));
              }}
              qa="deal-invoice-from-deal"
            >
              <Receipt width={16} height={16} />
              Счёт из сделки
            </Button>
            <Button view="outlined" onClick={openPayment}>
              Принять оплату
            </Button>
          </div>
        ) : null}
        {invoices.length === 0 ? (
          <DealEmptyState
            icon={<Receipt width={32} height={32} />}
            title="Счетов нет"
            description="Создайте счёт и зарегистрируйте оплату"
          />
        ) : (
          <Table
            width="max"
            data={invoices}
            columns={invoiceColumns}
            getRowId={(invoice) => String(invoice.id)}
            qa="deal-invoices-table"
          />
        )}
      </>
    );
  } else if (currentTab === 'payments') {
    tabContent = dealPaymentsQuery.isLoading ? (
      <SectionLoader />
    ) : dealPaymentsQuery.isError ? (
      <ErrorState
        message={errorToMessage(dealPaymentsQuery.error)}
        onRetry={() => void dealPaymentsQuery.refetch()}
      />
    ) : (
      <>
        <div className={styles.paymentSummaryWrap}>
          <DealPaymentSummary
            summary={paymentSummary}
            currencyCodes={currencyCodesQuery.data}
            fallbackTotal={deal.amount}
            fallbackCurrency={deal.currency}
            loading={dealPaymentsQuery.isLoading}
            qa="deal-payments-summary"
          />
        </div>
        {payments.length === 0 ? (
          <DealEmptyState
            icon={<Receipt width={32} height={32} />}
            title="Платежей нет"
            description="Платежи появятся после оплаты счёта или сделки"
          />
        ) : (
          <Table
            width="max"
            data={payments}
            columns={paymentColumns}
            getRowId={(payment) => String(payment.id)}
            qa="deal-payments-table"
          />
        )}
      </>
    );
  } else {
    tabContent = (
      <DealEmptyState
        icon={<FileText width={32} height={32} />}
        title="Раздел недоступен"
        description="Включите соответствующий модуль в настройках"
      />
    );
  }

  return (
    <div className={styles.page} data-qa="deal-detail-page">
      <nav className={styles.breadcrumbs} aria-label="Хлебные крошки">
        <button type="button" className={styles.crumbButton} onClick={() => navigateToDeals()}>
          Сделки
        </button>
        <span className={styles.crumbSeparator} aria-hidden>
          /
        </span>
        <span className={styles.crumbCurrent}>#{deal.id}</span>
      </nav>

      <header className={styles.header}>
        <div className={styles.titleBlock}>
          <div className={styles.titleRow}>
            <h1 className={styles.title}>{deal.title}</h1>
            {canManage ? (
              <Button
                view="flat"
                size="s"
                onClick={() => setFormOpen(true)}
                aria-label="Редактировать сделку"
                qa="deal-title-edit"
              >
                <Pencil width={16} height={16} />
              </Button>
            ) : null}
          </div>
          <div className={styles.meta}>
            <Label theme={DEAL_STATUS_THEMES[deal.status]} size="xs">
              {DEAL_STATUS_LABELS[deal.status]}
            </Label>
            <span className={styles.metaText}>
              {deal.stage?.name ?? 'Без стадии'}
              {deal.pipeline ? ` · ${deal.pipeline.name}` : ''}
            </span>
          </div>
        </div>

        <div className={styles.actions}>
          {canManage ? (
            <>
              <Button view="outlined-warning" onClick={() => setFormOpen(true)} qa="deal-edit">
                <Pencil width={16} height={16} />
                Изменить
              </Button>
              <Button view="outlined-action" onClick={() => setDocumentOpen(true)} qa="deal-document-open">
                <FileText width={16} height={16} />
                Сгенерировать документ
              </Button>
              <Button view="outlined-success" onClick={() => setInvoiceOpen(true)} qa="deal-invoice-open">
                <Receipt width={16} height={16} />
                Создать счёт
              </Button>
              <Button view="outlined-danger" onClick={() => setDeleting(true)} qa="deal-delete">
                <TrashBin width={16} height={16} />
                Удалить
              </Button>
            </>
          ) : null}
        </div>
      </header>

      <div className={styles.layout}>
        <main className={styles.main}>
          <ContentCard className={styles.stageCard}>
            <DealProgressSteps
              pipeline={pipeline}
              stageId={deal.stageId}
              disabled={!canManage || updateMutation.isPending}
              onChangeStage={(stage) => void changeStage(stage)}
            />
          </ContentCard>

          <ContentCard className={styles.tabsCard}>
            <div className={styles.tabsBar}>
              <Tabs
                size="l"
                activeTab={currentTab}
                items={tabItems}
                onSelectTab={(tabId) => {
                  if (!isDealTabId(tabId)) return;
                  setActiveTab(tabId);
                  writeDealTabToHash(tabId);
                }}
                aria-label="Вкладки сделки"
                qa="deal-tabs"
              />
            </div>
            <div className={styles.tabBody}>{tabContent}</div>
          </ContentCard>
        </main>

        <aside className={styles.side} data-qa="deal-sidebar">
          <Card view="outlined" type="container" className={styles.sidebar}>
            <div className={styles.sidebarTop}>
              <div className={styles.amountBlock}>
                {invoiceEnabled ? (
                  <DealPaymentSummary
                    summary={paymentSummary}
                    currencyCodes={currencyCodesQuery.data}
                    fallbackTotal={deal.amount}
                    fallbackCurrency={deal.currency}
                    loading={dealPaymentsQuery.isLoading}
                    compact
                    qa="deal-payments-summary-sidebar"
                  />
                ) : (
                  <>
                    <span className={styles.sidebarLabel}>Сумма сделки</span>
                    <div className={styles.sidebarAmount}>
                      {formatDealAmount(deal.amount, deal.currency, currencyCodesQuery.data)}
                    </div>
                  </>
                )}
              </div>
              <span data-qa="deal-more-actions">
                <DropdownMenu
                  icon={<EllipsisVertical width={16} height={16} />}
                  size="s"
                  items={[
                  { text: 'Копировать ссылку', action: () => void copyLink() },
                  ...(counterpartyEnabled && deal.counterparty
                    ? [
                        {
                          text: 'Открыть контрагента',
                          action: () => {
                            if (deal.counterparty) navigateToCounterparty(deal.counterparty.id);
                          },
                        },
                      ]
                    : []),
                  ...(counterpartyEnabled && deal.counterparty?.email
                    ? [{ text: 'Написать', href: `mailto:${deal.counterparty.email}` }]
                    : []),
                  ...(counterpartyEnabled && deal.counterparty?.phone && !uisEnabled
                    ? [{ text: 'Позвонить', href: `tel:${deal.counterparty.phone}` }]
                    : []),
                  ]}
                />
              </span>
            </div>

            {uisEnabled ? (
              <div style={{ display: 'flex', flexDirection: 'column', gap: 8 }}>
                <ModuleSlot
                  module="uis"
                  exportName="UisCallButton"
                  props={{
                    toNumber: deal.counterparty?.phone,
                    dealId: deal.id,
                    counterpartyId: deal.counterpartyId,
                    view: 'outlined-action',
                    qa: 'deal-uis-call',
                  }}
                />
                <ModuleSlot
                  module="uis"
                  exportName="UisCallLogList"
                  props={{ dealId: deal.id, title: 'Звонки' }}
                />
              </div>
            ) : null}

            {imboxEnabled ? (
              <ModuleSlot
                module="imbox"
                exportName="ImboxRecentConversations"
                props={{ dealId: deal.id, title: 'Диалоги' }}
              />
            ) : null}

            {canManage && invoiceEnabled ? (
              <Button view="action" size="l" width="max" onClick={openPayment} qa="deal-accept-payment">
                Принять оплату
              </Button>
            ) : null}

            <div className={styles.sidebarMeta}>
              <Field label="Тип" value={deal.type?.name ?? '—'} />
              <Field
                label="Срок"
                icon={<Calendar width={14} height={14} />}
                value={deal.dueDate ? formatDateRu(deal.dueDate) : '—'}
              />
              <Field label="Воронка" value={deal.pipeline?.name ?? '—'} />
              {counterpartyEnabled && deal.counterparty ? (
                <Field
                  label="Контрагент"
                  value={
                    <Link href={`#/counterparties/${deal.counterparty.id}`}>
                      {deal.counterparty.name}
                    </Link>
                  }
                />
              ) : null}
              {contactEnabled && contactId !== null ? (
                <Field
                  label="Контакт"
                  value={
                    <Link href={`#/contacts/${contactId}`} className={styles.contactStack}>
                      <span>
                        {contactQuery.data?.fullName ??
                          (contactQuery.isLoading ? 'Загрузка…' : `Контакт #${contactId}`)}
                      </span>
                      {contactQuery.data?.position ? (
                        <span className={styles.sidebarValueCaption}>
                          {contactQuery.data.position}
                        </span>
                      ) : null}
                    </Link>
                  }
                />
              ) : null}
              <Field
                label="Договор"
                value={
                  deal.contract ? (
                    contractEnabled ? (
                      <Link href={`#/contracts/${deal.contract.id}`}>№ {deal.contract.number}</Link>
                    ) : (
                      `№ ${deal.contract.number}`
                    )
                  ) : (
                    '—'
                  )
                }
              />
              {projectEnabled ? (
                <Field
                  label="Проект"
                  value={
                    deal.project ? (
                      <Link href={`#/projects/${deal.project.id}`}>{deal.project.name}</Link>
                    ) : (
                      <span className={styles.muted}>Не указан</span>
                    )
                  }
                />
              ) : null}
              <Field
                label="Ответственный"
                value={
                  deal.responsible ? (
                    deal.responsible.name
                  ) : (
                    <>
                      <span className={styles.muted}>Не назначен</span>
                      {canManage ? (
                        <Button view="flat" size="s" onClick={() => setFormOpen(true)}>
                          Назначить
                        </Button>
                      ) : null}
                    </>
                  )
                }
              />
              <Field label="Создана" caption value={formatIsoDateTime(deal.createdAt)} />
              {deal.closedAt ? <Field label="Закрыта" caption value={formatIsoDateTime(deal.closedAt)} /> : null}
              {deal.tags.length > 0 ? (
                <div className={styles.sidebarField}>
                  <span className={styles.sidebarLabel}>Теги</span>
                  <div className={styles.tagsRow}>
                    {deal.tags.map((tag) => (
                      <Label key={tag.id ?? tag.name} size="xs">
                        {tag.name}
                      </Label>
                    ))}
                  </div>
                </div>
              ) : null}
              {customCardFields.length > 0 ? (
                <DealCustomFieldsCard
                  fields={customCardFields}
                  values={deal.customFields}
                  referenceData={customReferenceData}
                  currency={deal.currency}
                />
              ) : null}
            </div>

            {canManage ? (
              <div className={styles.sidebarFooter}>
                <div>
                  <div className={styles.sidebarLabel}>Пауза автоматизации</div>
                  <div className={styles.sidebarHint}>Не переводить сделку автоматически</div>
                </div>
                <Switch
                  checked={deal.automationPaused}
                  onUpdate={(checked) => void toggleAutomation(checked)}
                  qa="deal-automation-paused"
                />
              </div>
            ) : null}
          </Card>
        </aside>
      </div>

      <DealFormModal
        open={formOpen}
        deal={deal}
        pipelines={pipelinesQuery.data ?? []}
        types={typesQuery.data ?? []}
        tags={tagsQuery.data ?? []}
        currencyCodes={currencyCodesQuery.data}
        onClose={() => setFormOpen(false)}
        onCreated={invalidateFeed}
      />

      <DealDocumentModal
        open={documentOpen}
        dealId={deal.id}
        onClose={() => setDocumentOpen(false)}
        onCreated={invalidateFeed}
      />

      <InvoiceFormModal
        open={invoiceOpen}
        invoice={null}
        dealId={deal.id}
        dealPrefill={invoiceDealPrefill}
        onClose={() => {
          setInvoiceOpen(false);
          invalidateFeed();
        }}
      />

      <DealPaymentDialog
        key={`${dealPaymentOpen ? 'open' : 'closed'}-${dealPaymentInvoice?.id ?? 0}`}
        open={dealPaymentOpen}
        invoice={dealPaymentInvoice}
        deal={deal}
        contact={contactQuery.data ?? null}
        counterparty={
          deal.counterparty
            ? { name: deal.counterparty.name, email: deal.counterparty.email }
            : null
        }
        onClose={() => setDealPaymentOpen(false)}
        onChanged={invalidateFeed}
      />

      <InvoicePaymentModal
        open={paymentInvoice !== null}
        invoice={paymentInvoice}
        onClose={() => {
          setPaymentInvoice(null);
          invalidateFeed();
        }}
      />

      <ConfirmDialog
        open={deleting}
        title="Удалить сделку?"
        message={<>Сделка «{deal.title}» будет скрыта (soft delete).</>}
        confirmLabel="Удалить"
        danger
        loading={deleteMutation.isPending}
        onConfirm={() => void handleDelete()}
        onClose={() => setDeleting(false)}
      />
    </div>
  );
}
