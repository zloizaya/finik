/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useState } from 'react';
import { Button, Flex, Text, TextArea } from '@gravity-ui/uikit';
import { Pencil } from '@gravity-ui/icons';
import { ContentCard } from '../../../shared/ui';
import styles from './task-description.module.css';

export function TaskDescription({
  description,
  saving = false,
  onSave,
  readOnly = false,
}: {
  description: string | null;
  saving?: boolean;
  onSave?: (value: string | null) => void;
  readOnly?: boolean;
}) {
  const [editing, setEditing] = useState(false);
  const [draft, setDraft] = useState(description ?? '');
  const hasDescription = typeof description === 'string' && description.trim() !== '';
  const isEditing = editing && !readOnly;

  const startEditing = () => {
    if (readOnly) return;
    setDraft(description ?? '');
    setEditing(true);
  };

  const cancel = () => {
    setDraft(description ?? '');
    setEditing(false);
  };

  const save = () => {
    if (!onSave) return;
    onSave(draft.trim() === '' ? null : draft.trim());
    setEditing(false);
  };

  return (
    <ContentCard ariaLabel="Описание задачи" className={styles.card}>
      <Flex alignItems="center" justifyContent="space-between" gap="2">
        <Text as="h2" variant="subheader-2" className={styles.title}>
          Описание
        </Text>
        {onSave && !readOnly && !isEditing ? (
          <Button view="outlined" size="s" onClick={startEditing} qa="task-description-edit">
            <Pencil width={14} height={14} />
            {hasDescription ? 'Изменить' : 'Добавить'}
          </Button>
        ) : null}
      </Flex>

      {isEditing ? (
        <>
          <TextArea
            value={draft}
            onUpdate={setDraft}
            minRows={3}
            maxRows={12}
            placeholder="Добавьте описание задачи"
            qa="task-description-input"
          />
          <Flex gap="2" justifyContent="flex-end">
            <Button view="flat" onClick={cancel} disabled={saving}>
              Отмена
            </Button>
            <Button view="action" onClick={save} loading={saving} qa="task-description-save">
              Сохранить
            </Button>
          </Flex>
        </>
      ) : hasDescription ? (
        <Text as="p" variant="body-1" className={styles.text}>
          {description}
        </Text>
      ) : (
        <Text as="p" variant="body-1" color="secondary" className={styles.empty}>
          Описание отсутствует
        </Text>
      )}
    </ContentCard>
  );
}
