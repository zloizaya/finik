/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { Text } from '@gravity-ui/uikit';
import { ContentCard } from '../../../shared/ui';
import styles from './task-description.module.css';

export function TaskDescription({ description }: { description: string | null }) {
  const hasDescription = typeof description === 'string' && description.trim() !== '';

  return (
    <ContentCard ariaLabel="Описание задачи" className={styles.card}>
      <Text as="h2" variant="subheader-2" className={styles.title}>
        Описание
      </Text>
      {hasDescription ? (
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
