'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useMemo, useRef, useState } from 'react';
import { useMutation, useQueryClient } from '@tanstack/react-query';
import {
  Button,
  Checkbox,
  Icon,
  Label,
  SegmentedRadioGroup,
  Skeleton,
  TextArea,
  TextInput,
} from '@gravity-ui/uikit';
import type { IconData } from '@gravity-ui/uikit';
import {
  Check,
  CircleCheck,
  CircleInfo,
  CirclePlus,
  Comment,
  CreditCard,
  FileText,
  Flag,
  ListCheck,
  PaperPlane,
  Pencil,
  Plus,
  Receipt,
  ShieldCheck,
} from '@gravity-ui/icons';
import { DatePicker } from '@gravity-ui/date-components';
import type { DateTime } from '@gravity-ui/date-utils';
import type { AuditLog } from '../../../entities/audit';
import type { CurrencyCode } from '../../../entities/currency';
import type {
  Deal,
  DealFeed,
  DealFeedTask,
  DealPipeline,
  DealTag,
  DealType,
} from '../../../entities/deal';
import type { DealPayment } from '../../../entities/deal-payment';
import type { Invoice } from '../../../entities/invoice';
import { apiRequest } from '../../../shared/api/http-client';
import { errorToMessage } from '../../../shared/lib/form';
import { toApiDate, formatDateRu, UI_DATE_FORMAT } from '../../../shared/lib/date';
import { notifyError, notifySuccess } from '../../../shared/lib/toasts';
import { ErrorState } from '../../../shared/ui';
import { useMeQuery } from '../../auth/api/auth-api';
import { TaskStageBadge } from '../../tasks/ui/task-stage-badge';
import { TaskTypeBadge } from '../../tasks/ui/task-type-badge';
import { TaskTypeSelect } from '../../tasks/ui/task-type-select';
import { invalidateTaskLists } from '../../tasks/api/tasks-api';
import { useCreateDealCommentMutation } from '../api/deals-api';
import {
  buildDealTaskDescription,
  legacyDealTaskTypeLabel,
} from '../lib/deal-task-composer';
import {
  buildDealHistoryEntries,
  type DealHistoryDetail,
  type DealHistoryEntry,
  type DealHistoryEventType,
} from '../lib/deal-history';
import {
  formatHistoryDateTime,
  formatHistoryRelative,
  groupHistoryEntries,
} from '../lib/deal-history-time';
import {
  buildDealActivityFeed,
  filterDealActivityItems,
  isDealTaskDone,
  type DealActivityItem,
} from '../lib/deal-activity';
import {
  DEAL_ACTIVITY_SEGMENTS,
  isDealActivitySegment,
  type DealActivitySegment,
} from '../lib/deal-tabs';
import { DealEmptyState } from './deal-empty-state';
import styles from './deal-detail.module.css';

const TASK_TYPE_LEGACY_HINT =
  'Старый тип из описания задачи. Поле «Тип» появилось позже — выберите тип из справочника при редактировании.';

const EVENT_ICONS: Record<DealHistoryEventType, IconData> = {
  create: CirclePlus,
  update: Pencil,
  stage: Flag,
  comment: Comment,
  task: ListCheck,
  document: FileText,
  invoice: Receipt,
  payment: CreditCard,
  approval: ShieldCheck,
  system: CircleInfo,
};

function taskStatusView(task: DealFeedTask): {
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

function actorLabel(authorId: number | null, currentUserId: string | null | undefined): string {
  if (authorId === null) return 'Система';
  if (currentUserId != null && authorId === Number(currentUserId)) return 'Вы';
  return `Пользователь #${authorId}`;
}

function detailText(detail: DealHistoryDetail): string {
  if (detail.added || detail.removed) {
    const parts: string[] = [];
    for (const tag of detail.added ?? []) parts.push(`+ ${tag}`);
    for (const tag of detail.removed ?? []) parts.push(`− ${tag}`);
    return parts.join(', ');
  }
  if (detail.oldText !== undefined && detail.newText !== undefined) {
    return `${detail.oldText || '—'} → ${detail.newText || '—'}`;
  }
  return detail.newText ?? detail.value ?? '—';
}

function ActivitySkeleton() {
  return (
    <div className={styles.activitySkeleton} role="status" aria-label="Загрузка активностей">
      <span className={styles.srOnly}>Загрузка активностей сделки…</span>
      {Array.from({ length: 4 }, (_, index) => (
        <div key={index} className={styles.activitySkeletonRow}>
          <Skeleton variant="circle" size="m" />
          <div className={styles.activitySkeletonBody}>
            <Skeleton width="48%" height={16} />
            <Skeleton width="32%" height={12} />
            <Skeleton width="78%" height={12} />
          </div>
        </div>
      ))}
    </div>
  );
}

export interface DealActivitiesTabProps {
  deal: Deal;
  feed: DealFeed | undefined;
  feedLoading: boolean;
  feedError: unknown;
  onRetryFeed: () => void;
  historyLogs: AuditLog[];
  historyLoading: boolean;
  historyError: unknown;
  onRetryHistory: () => void;
  taskEnabled: boolean;
  canManage: boolean;
  segment: DealActivitySegment;
  onSegmentChange: (segment: DealActivitySegment) => void;
  onChanged: () => void;
  pipelines: DealPipeline[];
  types: DealType[];
  tags: DealTag[];
  currencyCodes?: CurrencyCode[];
  documents?: ReadonlyArray<{
    id: number;
    number?: string;
    title?: string | null;
    kind?: string;
    createdAt?: string;
    issuedAt?: string;
  }>;
  invoices?: Invoice[];
  payments?: DealPayment[];
}

export function DealActivitiesTab({
  deal,
  feed,
  feedLoading,
  feedError,
  onRetryFeed,
  historyLogs,
  historyLoading,
  historyError,
  onRetryHistory,
  taskEnabled,
  canManage,
  segment,
  onSegmentChange,
  onChanged,
  pipelines,
  types,
  tags,
  currencyCodes,
  documents,
  invoices,
  payments,
}: DealActivitiesTabProps) {
  const queryClient = useQueryClient();
  const meQuery = useMeQuery(true);
  const commentMutation = useCreateDealCommentMutation();

  const [taskTitle, setTaskTitle] = useState('');
  const [taskDescription, setTaskDescription] = useState('');
  const [taskTypeId, setTaskTypeId] = useState<number | null>(null);
  const [taskDueDate, setTaskDueDate] = useState<DateTime | null>(null);
  const [taskDueTime, setTaskDueTime] = useState('');
  const [comment, setComment] = useState('');
  const [search, setSearch] = useState('');
  const [openTasksOnly, setOpenTasksOnly] = useState(false);
  const taskInputRef = useRef<HTMLInputElement | null>(null);

  const availableSegments = DEAL_ACTIVITY_SEGMENTS.filter(
    (item) => item.id !== 'tasks' || taskEnabled,
  );
  const activeSegment: DealActivitySegment =
    segment === 'tasks' && !taskEnabled ? 'all' : segment;

  const historyEntries = useMemo<DealHistoryEntry[]>(
    () =>
      buildDealHistoryEntries(historyLogs, {
        deal,
        pipelines,
        types,
        tags,
        currencyCodes,
      }),
    [historyLogs, deal, pipelines, types, tags, currencyCodes],
  );

  const allItems = useMemo(() => {
    const built = buildDealActivityFeed({
      deal,
      feed,
      historyEntries,
      documents,
      invoices,
      payments,
      currencyCodes,
    });
    return taskEnabled ? built : built.filter((item) => item.kind !== 'task');
  }, [
    deal,
    feed,
    historyEntries,
    documents,
    invoices,
    payments,
    currencyCodes,
    taskEnabled,
  ]);

  const items = useMemo(
    () =>
      filterDealActivityItems(allItems, {
        segment: activeSegment,
        search,
        openTasksOnly,
      }),
    [allItems, activeSegment, search, openTasksOnly],
  );

  const groups = useMemo(() => groupHistoryEntries(items), [items]);
  const filtersActive = search.trim() !== '' || openTasksOnly;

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
          entity_id: deal.id,
        },
      }),
    onSuccess: () => {
      setTaskTitle('');
      setTaskDescription('');
      setTaskDueDate(null);
      setTaskDueTime('');
      setTaskTypeId(null);
      invalidateTaskLists(queryClient);
      onChanged();
      notifySuccess('Задача создана');
    },
    onError: (error) => notifyError('Не удалось создать задачу', errorToMessage(error)),
  });

  const completeTask = useMutation({
    mutationFn: (task: DealFeedTask) =>
      apiRequest(`/tasks/${task.id}/complete`, { method: 'POST', body: {} }),
    onMutate: async (task) => {
      const queryKey = ['deal', deal.id, 'feed'];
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
      if (context?.previous) {
        queryClient.setQueryData(['deal', deal.id, 'feed'], context.previous);
      }
      notifyError('Не удалось выполнить задачу', errorToMessage(error));
    },
    onSuccess: () => {
      notifySuccess('Задача выполнена');
      onChanged();
    },
    onSettled: () => {
      void queryClient.invalidateQueries({ queryKey: ['deals', 'task-counts'] });
    },
  });

  const submitTask = async () => {
    const title = taskTitle.trim();
    if (title === '') return;
    try {
      await createTask.mutateAsync({
        title,
        description: buildDealTaskDescription(taskDueTime, taskDescription),
        dueDate: taskDueDate ? toApiDate(taskDueDate) : null,
        typeId: taskTypeId,
      });
    } catch {
      // onError уже показал тост; форма сохраняет черновик.
    }
  };

  const submitComment = async () => {
    const content = comment.trim();
    if (content === '' || !canManage) return;
    try {
      await commentMutation.mutateAsync({ id: deal.id, content });
      setComment('');
      onChanged();
      notifySuccess('Комментарий добавлен');
    } catch (error) {
      notifyError('Не удалось добавить комментарий', errorToMessage(error));
    }
  };

  const resetFilters = () => {
    setSearch('');
    setOpenTasksOnly(false);
    if (activeSegment !== 'all') onSegmentChange('all');
  };

  const focusTaskInput = () => {
    if (activeSegment !== 'tasks' && taskEnabled) onSegmentChange('tasks');
    window.setTimeout(() => {
      taskInputRef.current?.focus();
    }, 0);
  };

  const renderTask = (item: DealActivityItem) => {
    const task = item.task;
    if (!task) return null;
    const done = isDealTaskDone(task);
    const statusView = taskStatusView(task);
    const legacyTypeLabel = task.taskType ? null : legacyDealTaskTypeLabel(task.description);
    return (
      <li key={item.id} className={styles.activityListItem} data-qa={`deal-activity-task-${task.id}`}>
        <Button
          view="flat"
          size="l"
          className={done ? styles.taskCheckDone : styles.taskCheck}
          onClick={() => {
            if (!done && canManage) completeTask.mutate(task);
          }}
          disabled={done || !canManage}
          aria-label={`Выполнить задачу «${task.title}»`}
          qa={`deal-task-complete-${task.id}`}
        >
          {done ? <CircleCheck width={24} height={24} aria-hidden /> : <Check width={24} height={24} aria-hidden />}
        </Button>
        <div className={styles.activityBody}>
          <div className={styles.taskTitleRow}>
            <a className={styles.linkButton} href={`#/tasks/${task.id}`}>
              <span className={done ? styles.taskTitleDone : undefined}>{task.title}</span>
            </a>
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
            <span className={styles.activityKindTag}>Задача</span>
          </div>
          {task.description ? (
            <div className={styles.taskDescription}>{task.description.split('\n')[0]}</div>
          ) : null}
          <div className={styles.activityMeta}>
            <span>{task.dueDate ? `Срок: ${formatDateRu(task.dueDate)}` : 'Без срока'}</span>
            {task.completedAt ? (
              <span> · Выполнена {formatHistoryDateTime(task.completedAt)}</span>
            ) : null}
          </div>
        </div>
      </li>
    );
  };

  const renderComment = (item: DealActivityItem) => {
    const commentItem = item.comment;
    if (!commentItem) return null;
    const isSystem = commentItem.authorId === null;
    return (
      <li key={item.id} className={styles.activityListItem} data-qa={`deal-comment-item-${commentItem.id}`}>
        <span className={styles.activityIcon} aria-hidden>
          <Comment width={18} height={18} />
        </span>
        <div className={styles.activityBody}>
          <div className={styles.activityMeta}>
            <span>{actorLabel(commentItem.authorId, meQuery.data?.userId)}</span>
            <span aria-hidden>·</span>
            <time dateTime={commentItem.createdAt}>{formatHistoryDateTime(commentItem.createdAt)}</time>
            <span className={styles.activityKindTag}>Комментарий</span>
            {isSystem ? <span className={styles.srOnly}>Системный комментарий</span> : null}
          </div>
          <div className={styles.commentText}>{commentItem.content}</div>
        </div>
      </li>
    );
  };

  const renderEvent = (item: DealActivityItem) => {
    const event = item.event;
    if (!event) return null;
    return (
      <li key={item.id} className={styles.activityListItem} data-qa={`deal-activity-event-${item.id}`}>
        <span className={styles.activityIcon} aria-hidden>
          <Icon data={EVENT_ICONS[event.type]} size={18} />
        </span>
        <div className={styles.activityBody}>
          <div className={styles.activityEventHead}>
            <span className={styles.activityTitle}>{event.action}</span>
            <Label size="xs" theme="normal">
              Событие
            </Label>
          </div>
          <div className={styles.activityMeta}>
            <span>{event.isSystem ? 'Система' : event.actorName}</span>
            <span aria-hidden>·</span>
            <time dateTime={item.occurredAt} title={formatHistoryDateTime(item.occurredAt)}>
              {formatHistoryDateTime(item.occurredAt)}
            </time>
            <span className={styles.activityRelative}>{formatHistoryRelative(item.occurredAt)}</span>
          </div>
          {event.details.length > 0 ? (
            <dl className={styles.activityDetails}>
              {event.details.map((detail, index) => (
                <div key={`${detail.label}-${index}`} className={styles.activityDetailRow}>
                  <dt>{detail.label}</dt>
                  <dd>{detailText(detail)}</dd>
                </div>
              ))}
            </dl>
          ) : null}
        </div>
      </li>
    );
  };

  if (feedLoading && !feed) {
    return (
      <div className={styles.tabContent} data-qa="deal-activities-tab">
        <ActivitySkeleton />
      </div>
    );
  }

  if (feedError && !feed) {
    return (
      <div className={styles.tabContent} data-qa="deal-activities-tab">
        <ErrorState
          message={`Не удалось загрузить активности сделки: ${
            feedError instanceof Error ? feedError.message : errorToMessage(feedError)
          }`}
          onRetry={onRetryFeed}
        />
      </div>
    );
  }

  const showTaskComposer =
    canManage && taskEnabled && (activeSegment === 'all' || activeSegment === 'tasks');
  const showCommentComposer =
    canManage && (activeSegment === 'all' || activeSegment === 'comments');
  const showQuickAdd = showTaskComposer || showCommentComposer;
  const loadingEvents = historyLoading && allItems.every((item) => item.kind !== 'event');

  return (
    <div className={styles.tabContent} data-qa="deal-activities-tab">
      <div className={styles.activityToolbar}>
        <SegmentedRadioGroup
          name="deal-activity-segment"
          size="m"
          value={activeSegment}
          onUpdate={(value) => {
            if (isDealActivitySegment(value)) onSegmentChange(value);
          }}
          options={availableSegments.map((item) => ({
            value: item.id,
            content: item.label,
          }))}
          aria-label="Разделы активностей"
          qa="deal-activity-segments"
        />
        <div className={styles.activityFilters}>
          <TextInput
            value={search}
            onUpdate={setSearch}
            placeholder="Поиск по активностям"
            size="m"
            hasClear
            aria-label="Поиск по активностям"
            qa="deal-activity-search"
            className={styles.activitySearch}
          />
          {taskEnabled && (activeSegment === 'tasks' || activeSegment === 'all') ? (
            <Checkbox
              checked={openTasksOnly}
              onUpdate={setOpenTasksOnly}
              qa="deal-activity-open-only"
            >
              Только открытые
            </Checkbox>
          ) : null}
          {filtersActive ? (
            <Button view="flat" size="s" onClick={resetFilters} qa="deal-activity-reset-filters">
              Сбросить
            </Button>
          ) : null}
        </div>
      </div>

      {historyError ? (
        <div className={styles.inlineAlert} role="alert">
          Не удалось загрузить события сделки. Задачи и комментарии доступны.{' '}
          <Button view="flat" size="s" onClick={onRetryHistory} qa="deal-activity-history-retry">
            Повторить
          </Button>
        </div>
      ) : null}

      {showQuickAdd ? (
        <div className={styles.activityQuickAdd}>
          {showTaskComposer ? (
            <section className={styles.composerCard} aria-label="Новая задача">
              <div className={styles.composerTitle}>Новая задача</div>
              <TextInput
                value={taskTitle}
                onUpdate={setTaskTitle}
                placeholder="Название задачи"
                size="m"
                controlRef={taskInputRef}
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
                minRows={2}
                maxRows={5}
                qa="deal-task-description"
              />
              <div className={styles.taskComposerActions}>
                <Button
                  view="outlined"
                  onClick={() => void submitTask()}
                  loading={createTask.isPending}
                  disabled={taskTitle.trim() === ''}
                  qa="deal-task-quick-create"
                >
                  <Plus width={16} height={16} aria-hidden />
                  Добавить задачу
                </Button>
              </div>
            </section>
          ) : null}

          {showCommentComposer ? (
            <section className={styles.composerCard} aria-label="Новый комментарий">
              <div className={styles.composerTitle}>Новый комментарий</div>
              <TextArea
                value={comment}
                onUpdate={setComment}
                placeholder="Новый комментарий"
                minRows={2}
                maxRows={6}
                onKeyDown={(event) => {
                  if (event.key === 'Enter' && (event.ctrlKey || event.metaKey)) {
                    event.preventDefault();
                    void submitComment();
                  }
                }}
                qa="deal-comment-input"
              />
              <div className={styles.taskComposerActions}>
                <Button
                  view="outlined"
                  onClick={() => void submitComment()}
                  loading={commentMutation.isPending}
                  disabled={comment.trim() === ''}
                  qa="deal-comment-submit"
                >
                  <PaperPlane width={16} height={16} aria-hidden />
                  Отправить
                </Button>
              </div>
            </section>
          ) : null}
        </div>
      ) : null}

      {loadingEvents && items.length === 0 ? (
        <ActivitySkeleton />
      ) : allItems.length === 0 ? (
        <DealEmptyState
          title="Активностей пока нет"
          description="Добавьте задачу или комментарий — они появятся в ленте вместе с событиями сделки."
          action={
            canManage && taskEnabled ? (
              <Button view="outlined" onClick={focusTaskInput} qa="deal-activity-empty-add-task">
                <Plus width={16} height={16} aria-hidden />
                Добавить задачу
              </Button>
            ) : canManage ? (
              <Button
                view="outlined"
                onClick={() => onSegmentChange('comments')}
                qa="deal-activity-empty-add-comment"
              >
                Добавить комментарий
              </Button>
            ) : undefined
          }
          qa="deal-activities-empty"
        />
      ) : items.length === 0 ? (
        <DealEmptyState
          title="Ничего не найдено"
          description="По выбранным фильтрам активностей нет. Сбросьте фильтры, чтобы увидеть всю ленту."
          action={
            <Button view="outlined" onClick={resetFilters} qa="deal-activity-filtered-reset">
              Сбросить фильтры
            </Button>
          }
          qa="deal-activities-filtered-empty"
        />
      ) : (
        <div className={styles.activityTimeline} data-qa="deal-activity-timeline">
          {groups.map((group) => (
            <section key={group.key} className={styles.activityGroup} aria-label={`Активности: ${group.label}`}>
              <h3 className={styles.dateSeparator}>{group.label}</h3>
              <ol className={styles.activityList}>
                {group.entries.map((item) => {
                  if (item.kind === 'task') return renderTask(item);
                  if (item.kind === 'comment') return renderComment(item);
                  return renderEvent(item);
                })}
              </ol>
            </section>
          ))}
        </div>
      )}
    </div>
  );
}
