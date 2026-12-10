/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

'use client';

import { useMemo, useState } from 'react';
import {
  Button,
  Card,
  Label,
  PlaceholderContainer,
  Text,
  TextArea,
  TextInput,
} from '@gravity-ui/uikit';
import type { LabelProps } from '@gravity-ui/uikit';
import { Comment, ListCheck, Pencil, Plus, TrashBin } from '@gravity-ui/icons';
import type { ContactComment } from '../../../entities/contact';
import { TASK_STATUS_LABELS, type TaskStatus } from '../../../entities/task';
import type { User } from '../../../entities/user';
import { ErrorState, SectionLoader } from '../../../shared/ui';
import { formatDateTimeRu } from '../../../shared/lib/date';
import { notifyError, notifySuccess } from '../../../shared/lib/toasts';
import { useAuthStore } from '../../auth/model/auth-store';
import { useMeQuery, useUsersQuery } from '../../auth/api/auth-api';
import { useModuleEnabled } from '../../modules/ui/module-gate';
import { dealsHash } from '../../../app/router';
import { TaskTypeBadge } from '../../tasks/ui/task-type-badge';
import { TaskTypeSelect } from '../../tasks/ui/task-type-select';
import {
  useAddContactCommentMutation,
  useContactFeedQuery,
  useContactTasksQuery,
  useCreateContactTaskMutation,
  useDeleteContactCommentMutation,
  useUpdateContactCommentMutation,
} from '../api/contacts-api';
import styles from './contacts.module.css';
import { ContactAvatar } from './contact-display';

type LabelTheme = NonNullable<LabelProps['theme']>;

/** Статусы задач в ленте контакта. */
const TASK_STATUS_THEME: Record<TaskStatus, LabelTheme> = {
  todo: 'warning',
  in_progress: 'info',
  review: 'warning',
  done: 'success',
  cancelled: 'danger',
};

function formatCommentDate(value: string): string {
  const [date, time = ''] = value.replace('T', ' ').split(' ');
  return formatDateTimeRu(`${date ?? ''} ${time.slice(0, 5)}`.trim());
}

function userFullName(user: User | undefined, userId: number | null): string {
  if (userId === null) return 'Система';
  if (!user) return `User #${userId}`;
  const name = [user.lastName, user.firstName, user.middleName].filter(Boolean).join(' ').trim();
  return name !== '' ? name : user.email || `User #${userId}`;
}

/** Лента контакта: связанные задачи, счётчики и комментарии. */
export function ContactFeed({ contactId }: { contactId: number }) {
  const taskEnabled = useModuleEnabled('task');
  const dealEnabled = useModuleEnabled('deal');
  const documentEnabled = useModuleEnabled('document');
  const feed = useContactFeedQuery(contactId);
  const tasks = useContactTasksQuery(contactId, taskEnabled);
  const me = useMeQuery(true);
  const canReadUsers = useAuthStore((state) => state.grants.users === true);
  const users = useUsersQuery(canReadUsers);

  const addComment = useAddContactCommentMutation(contactId);
  const addTask = useCreateContactTaskMutation(contactId);
  const updateComment = useUpdateContactCommentMutation(contactId);
  const deleteComment = useDeleteContactCommentMutation(contactId);

  const [draft, setDraft] = useState('');
  const [taskDraft, setTaskDraft] = useState('');
  const [taskTypeId, setTaskTypeId] = useState<number | null>(null);
  const [editingId, setEditingId] = useState<number | null>(null);
  const [editingText, setEditingText] = useState('');

  const userById = useMemo(() => {
    const map = new Map<number, User>();
    for (const user of users.data ?? []) {
      const numeric = Number(user.userId);
      if (Number.isInteger(numeric)) map.set(numeric, user);
    }
    return map;
  }, [users.data]);

  const myId = me.data ? Number(me.data.userId) : null;
  const counters = feed.data?.counts;
  const comments = feed.data?.comments ?? [];
  const taskCount = counters?.tasks ?? 0;
  const dealCount = counters?.deals ?? 0;
  const documentCount = counters?.documents ?? 0;

  const submitTask = async () => {
    const title = taskDraft.trim();
    if (title === '') return;
    try {
      await addTask.mutateAsync({ title, typeId: taskTypeId });
      setTaskDraft('');
      setTaskTypeId(null);
      notifySuccess('Задача создана');
    } catch (error) {
      notifyError('Не удалось создать задачу', error instanceof Error ? error.message : undefined);
    }
  };

  const submitComment = async () => {
    const content = draft.trim();
    if (content === '') return;
    try {
      await addComment.mutateAsync(content);
      setDraft('');
      notifySuccess('Комментарий добавлен');
    } catch (error) {
      notifyError('Не удалось добавить комментарий', error instanceof Error ? error.message : undefined);
    }
  };

  const saveComment = async (comment: ContactComment) => {
    const content = editingText.trim();
    if (content === '') return;
    try {
      await updateComment.mutateAsync({ commentId: comment.id, content });
      setEditingId(null);
      setEditingText('');
    } catch (error) {
      notifyError('Не удалось изменить комментарий', error instanceof Error ? error.message : undefined);
    }
  };

  const removeComment = async (comment: ContactComment) => {
    try {
      await deleteComment.mutateAsync(comment.id);
    } catch (error) {
      notifyError('Не удалось удалить комментарий', error instanceof Error ? error.message : undefined);
    }
  };

  if (feed.isLoading) return <SectionLoader />;
  if (feed.isError) return <ErrorState message={feed.error.message} onRetry={() => void feed.refetch()} />;

  return (
    <div className={styles.feed} data-qa="contact-feed">
      <div className={styles.kpiGrid}>
        {taskEnabled ? (
          <div
            className={`${styles.kpiCard} ${taskCount > 0 ? styles.kpiCardTasks : styles.kpiCardMuted}`}
          >
            <span className={styles.kpiLabel}>Задачи</span>
            <span
              className={`${styles.kpiValue} ${taskCount > 0 ? styles.kpiValuePositive : styles.kpiValueMuted}`}
              data-qa="contact-feed-tasks"
            >
              {taskCount}
            </span>
          </div>
        ) : null}
        {dealEnabled ? (
          <a
            className={`${styles.kpiCard} ${styles.kpiCardLink} ${dealCount > 0 ? styles.kpiCardDeals : styles.kpiCardMuted}`}
            href={dealsHash({ view: 'table', contactId })}
            aria-label={`Сделки: ${dealCount}. Открыть список сделок контакта`}
            data-qa="contact-feed-deals-link"
          >
            <span className={styles.kpiLabel}>Сделки</span>
            <span
              className={`${styles.kpiValue} ${dealCount > 0 ? styles.kpiValueInfo : styles.kpiValueMuted}`}
              data-qa="contact-feed-deals"
            >
              {dealCount}
            </span>
          </a>
        ) : null}
        {documentEnabled ? (
          <div
            className={`${styles.kpiCard} ${documentCount > 0 ? styles.kpiCardDocuments : styles.kpiCardMuted}`}
          >
            <span className={styles.kpiLabel}>Документы</span>
            <span
              className={`${styles.kpiValue} ${documentCount > 0 ? styles.kpiValueUtility : styles.kpiValueMuted}`}
              data-qa="contact-feed-documents"
            >
              {documentCount}
            </span>
          </div>
        ) : null}
      </div>

      {taskEnabled ? (
      <Card view="outlined" className={styles.feedCard}>
        <div className={styles.feedCardBody}>
          <h2 className={styles.cardTitle}>Задачи контакта</h2>
          <div className={styles.commentForm}>
            <TextInput
              placeholder="Новая задача для контакта"
              value={taskDraft}
              onUpdate={setTaskDraft}
              qa="contact-task-input"
            />
            <div className={styles.commentFormActions}>
              <TaskTypeSelect
                value={taskTypeId}
                onChange={setTaskTypeId}
                emptyLabel="Без типа"
                width="auto"
                qa="contact-task-type"
              />
              <Button
                view="action"
                onClick={() => void submitTask()}
                loading={addTask.isPending}
                disabled={taskDraft.trim() === ''}
                qa="contact-task-submit"
              >
                <Button.Icon>
                  <Plus width={16} height={16} aria-hidden />
                </Button.Icon>
                Добавить задачу
              </Button>
            </div>
          </div>
        </div>
        {tasks.isLoading ? (
          <div className={styles.feedEmpty}>
            <SectionLoader />
          </div>
        ) : tasks.isError ? (
          <div className={styles.feedEmpty}>
            <Text color="danger">Не удалось загрузить задачи</Text>
          </div>
        ) : (tasks.data ?? []).length === 0 ? (
          <div className={styles.feedEmpty}>
            <PlaceholderContainer
              image={<ListCheck width={40} height={40} aria-hidden />}
              title="Задач нет"
              description="Создайте первую задачу для этого контакта"
              size="m"
              maxWidth={420}
              align="center"
              qa="contact-tasks-empty"
            />
          </div>
        ) : (
          <ul className={styles.taskList} data-qa="contact-tasks">
            {(tasks.data ?? []).map((task) => (
              <li key={task.id} className={styles.taskItem} data-qa="contact-task">
                <span
                  className={`${styles.taskTitle} ${task.status === 'done' ? styles.taskTitleDone : ''}`}
                >
                  {task.title}
                </span>
                <Label size="xs" theme={TASK_STATUS_THEME[task.status]}>
                  {TASK_STATUS_LABELS[task.status]}
                </Label>
                {task.taskType ? (
                  <TaskTypeBadge type={task.taskType} qa={`contact-task-type-${task.id}`} />
                ) : null}
              </li>
            ))}
          </ul>
        )}
      </Card>
      ) : null}

      <Card view="outlined" className={styles.feedCard}>
        <div className={styles.feedCardBody}>
          <h2 className={styles.cardTitle}>Комментарии</h2>
          <div className={styles.commentForm}>
            <TextArea
              placeholder="Написать комментарий…"
              minRows={3}
              value={draft}
              onUpdate={setDraft}
              qa="contact-comment-input"
            />
            <div className={styles.commentFormActions}>
              <Button
                view="action"
                onClick={() => void submitComment()}
                loading={addComment.isPending}
                disabled={draft.trim() === ''}
                qa="contact-comment-submit"
              >
                <Button.Icon>
                  <Plus width={16} height={16} aria-hidden />
                </Button.Icon>
                Добавить
              </Button>
            </div>
          </div>
        </div>

        {comments.length === 0 ? (
          <div className={styles.feedEmpty}>
            <PlaceholderContainer
              image={<Comment width={40} height={40} aria-hidden />}
              title="Комментариев нет"
              description="Оставьте первую заметку о контакте"
              size="m"
              maxWidth={420}
              align="center"
              qa="contact-comments-empty"
            />
          </div>
        ) : (
          <ul className={styles.commentList} data-qa="contact-comments">
            {comments.map((comment) => {
              const author = comment.authorId === null ? undefined : userById.get(comment.authorId);
              const authorName = userFullName(author, comment.authorId);
              const canEdit = myId !== null && comment.authorId === myId;
              return (
                <li key={comment.id} className={styles.comment} data-qa="contact-comment">
                  <div className={styles.commentAvatar}>
                    <ContactAvatar fullName={authorName} />
                  </div>
                  <div className={styles.commentBody}>
                    <div className={styles.commentHead}>
                      <span className={styles.commentAuthor}>{authorName}</span>
                      <span className={styles.commentDate}>{formatCommentDate(comment.createdAt)}</span>
                    </div>
                    {editingId === comment.id ? (
                      <>
                        <TextArea
                          value={editingText}
                          onUpdate={setEditingText}
                          minRows={2}
                          qa="contact-comment-edit-input"
                        />
                        <div className={styles.actionsRow}>
                          <Button view="action" size="s" onClick={() => void saveComment(comment)}>
                            Сохранить
                          </Button>
                          <Button view="flat" size="s" onClick={() => setEditingId(null)}>
                            Отмена
                          </Button>
                        </div>
                      </>
                    ) : (
                      <>
                        <Text className={styles.commentText}>{comment.content}</Text>
                        {canEdit ? (
                          <div className={styles.actionsRow}>
                            <Button
                              view="flat"
                              size="s"
                              onClick={() => {
                                setEditingId(comment.id);
                                setEditingText(comment.content);
                              }}
                            >
                              <Button.Icon>
                                <Pencil width={14} height={14} aria-hidden />
                              </Button.Icon>
                              Изменить
                            </Button>
                            <Button view="flat-danger" size="s" onClick={() => void removeComment(comment)}>
                              <Button.Icon>
                                <TrashBin width={14} height={14} aria-hidden />
                              </Button.Icon>
                              Удалить
                            </Button>
                          </div>
                        ) : null}
                      </>
                    )}
                  </div>
                </li>
              );
            })}
          </ul>
        )}
      </Card>
    </div>
  );
}
