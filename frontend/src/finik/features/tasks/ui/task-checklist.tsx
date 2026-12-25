/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useState } from 'react';
import { Button, Checkbox, Flex, Icon, Text, TextInput } from '@gravity-ui/uikit';
import { ListCheck, Plus, TrashBin } from '@gravity-ui/icons';
import { ContentCard } from '../../../shared/ui';
import { useLocalStorageState } from './use-local-storage';
import styles from './task-checklist.module.css';

interface ChecklistItem {
  id: number;
  text: string;
  done: boolean;
}

function isChecklistItem(value: unknown): value is ChecklistItem {
  if (!value || typeof value !== 'object') return false;
  const item = value as Partial<ChecklistItem>;
  return typeof item.id === 'number' && typeof item.text === 'string' && typeof item.done === 'boolean';
}

/** Чек-лист задачи. Хранится локально: в API задачи нет checklist-сущности. */
export function TaskChecklist({
  taskId,
  readOnly = false,
}: {
  taskId: number;
  readOnly?: boolean;
}) {
  const [stored, setStored] = useLocalStorageState<unknown>(
    `finik.task.checklist.${taskId}`,
    [],
  );
  const items: ChecklistItem[] = Array.isArray(stored) ? stored.filter(isChecklistItem) : [];
  const [draft, setDraft] = useState('');
  const doneCount = items.filter((item) => item.done).length;

  const addItem = () => {
    if (readOnly) return;
    const text = draft.trim();
    if (text === '') return;
    setStored([...items, { id: Date.now(), text, done: false }]);
    setDraft('');
  };

  const toggleItem = (id: number, done: boolean) => {
    if (readOnly) return;
    setStored(items.map((item) => (item.id === id ? { ...item, done } : item)));
  };

  const removeItem = (id: number) => {
    if (readOnly) return;
    setStored(items.filter((item) => item.id !== id));
  };

  return (
    <ContentCard ariaLabel="Чек-лист" className={styles.card}>
      <Flex alignItems="center" justifyContent="space-between" gap="2">
        <Text as="h2" variant="subheader-2" className={styles.title}>
          Чек-лист
        </Text>
        <Text variant="caption-2" color="secondary">
          {doneCount} из {items.length}
        </Text>
      </Flex>

      {items.length === 0 ? (
        <div className={styles.empty}>
          <Icon data={ListCheck} size={24} />
          <Text variant="body-1">Чек-лист пуст, добавьте первый шаг</Text>
        </div>
      ) : (
        <div className={styles.list}>
          {items.map((item) => (
            <div key={item.id} className={styles.item}>
              <Checkbox
                checked={item.done}
                disabled={readOnly}
                onUpdate={(checked) => toggleItem(item.id, checked)}
                content={
                  <span className={item.done ? styles.itemTextDone : styles.itemText}>
                    {item.text}
                  </span>
                }
              />
              {!readOnly ? (
                <Button
                  view="flat-danger"
                  size="s"
                  className={styles.remove}
                  aria-label={`Удалить пункт «${item.text}»`}
                  onClick={() => removeItem(item.id)}
                >
                  <TrashBin width={14} height={14} />
                </Button>
              ) : null}
            </div>
          ))}
        </div>
      )}

      {!readOnly ? (
        <Flex gap="2" alignItems="center" wrap>
          <TextInput
            className={styles.input}
            value={draft}
            onUpdate={setDraft}
            placeholder="Новый пункт"
            qa="task-checklist-input"
            onKeyDown={(event) => {
              if (event.key === 'Enter') addItem();
            }}
          />
          <Button
            view="action"
            onClick={addItem}
            disabled={draft.trim() === ''}
            qa="task-checklist-add"
          >
            <Plus width={16} height={16} />
            Добавить пункт
          </Button>
        </Flex>
      ) : null}
      <Text variant="caption-2" color="secondary">
        Пункты сохраняются автоматически
      </Text>
    </ContentCard>
  );
}
