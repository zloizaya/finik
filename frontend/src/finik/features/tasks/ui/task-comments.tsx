/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useState } from 'react';
import { Avatar, Button, Card, Flex, Icon, Text, TextArea } from '@gravity-ui/uikit';
import { Comment, PaperPlane, TrashBin } from '@gravity-ui/icons';
import { formatDateRu } from '../../../shared/lib/date';
import { useLocalStorageState } from './use-local-storage';
import styles from './task-comments.module.css';

interface LocalComment {
  id: number;
  text: string;
  createdAt: string;
  authorName: string;
}

function isComment(value: unknown): value is LocalComment {
  if (!value || typeof value !== 'object') return false;
  const item = value as Partial<LocalComment>;
  return (
    typeof item.id === 'number' &&
    typeof item.text === 'string' &&
    typeof item.createdAt === 'string' &&
    typeof item.authorName === 'string'
  );
}

function initials(name: string): string {
  return name
    .split(/\s+/)
    .filter(Boolean)
    .slice(0, 2)
    .map((part) => part[0]?.toUpperCase() ?? '')
    .join('');
}

function formatCommentDate(value: string): string {
  const date = value.slice(0, 10);
  const time = value.length > 11 ? value.slice(11, 16) : '';
  return time ? `${formatDateRu(date)} ${time}` : formatDateRu(date);
}

/** Комментарии задачи. Хранятся локально: API комментариев к задачам нет. */
export function TaskComments({ taskId, authorName }: { taskId: number; authorName: string }) {
  const [stored, setStored] = useLocalStorageState<unknown>(
    `finik.task.comments.${taskId}`,
    [],
  );
  const comments: LocalComment[] = Array.isArray(stored) ? stored.filter(isComment) : [];
  const [draft, setDraft] = useState('');

  const submit = () => {
    const text = draft.trim();
    if (text === '') return;
    setStored([
      ...comments,
      {
        id: Date.now(),
        text,
        createdAt: new Date().toISOString(),
        authorName,
      },
    ]);
    setDraft('');
  };

  return (
    <div className={styles.wrapper}>
      {comments.length === 0 ? (
        <div className={styles.empty}>
          <Icon data={Comment} size={24} />
          <Text variant="body-1">Комментариев нет, оставьте первый</Text>
        </div>
      ) : (
        <div className={styles.list}>
          {comments.map((comment) => (
            <Card key={comment.id} view="outlined" className={styles.comment}>
              <Flex alignItems="center" justifyContent="space-between" gap="2">
                <Flex alignItems="center" gap="2">
                  <Avatar size="s" text={initials(comment.authorName)} />
                  <Flex direction="column" gap="0">
                    <Text variant="body-2">{comment.authorName}</Text>
                    <Text variant="caption-2" color="secondary">
                      {formatCommentDate(comment.createdAt)}
                    </Text>
                  </Flex>
                </Flex>
                <Button
                  view="flat-danger"
                  size="s"
                  aria-label="Удалить комментарий"
                  onClick={() => setStored(comments.filter((item) => item.id !== comment.id))}
                >
                  <TrashBin width={14} height={14} />
                </Button>
              </Flex>
              <Text variant="body-2" className={styles.text}>
                {comment.text}
              </Text>
            </Card>
          ))}
        </div>
      )}

      <TextArea
        value={draft}
        onUpdate={setDraft}
        minRows={2}
        maxRows={8}
        placeholder="Новый комментарий"
        qa="task-comment-input"
      />
      <Flex justifyContent="flex-end">
        <Button
          view="action"
          size="m"
          className={styles.submit}
          onClick={submit}
          disabled={draft.trim() === ''}
          qa="task-comment-submit"
        >
          <PaperPlane width={16} height={16} />
          Отправить
        </Button>
      </Flex>
      <Text variant="caption-2" color="secondary">
        Комментарии сохраняются локально
      </Text>
    </div>
  );
}
