'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { PlaceholderContainer } from '@gravity-ui/uikit';
import { FileText } from '@gravity-ui/icons';

/** Пустое состояние реестра документов. */
export function DocumentsEmpty({
  filtered,
  onCreate,
  onReset,
}: {
  filtered: boolean;
  onCreate: () => void;
  onReset: () => void;
}) {
  if (filtered) {
    return (
      <PlaceholderContainer
        image={<FileText width={40} height={40} aria-hidden />}
        title="Ничего не найдено"
        description="Попробуйте изменить поисковый запрос или сбросить фильтры"
        actions={[{ text: 'Сбросить фильтры', view: 'outlined', onClick: onReset }]}
        size="m"
        maxWidth={420}
        align="center"
        qa="empty-state"
      />
    );
  }

  return (
    <PlaceholderContainer
      image={<FileText width={40} height={40} aria-hidden />}
      title="Документов нет"
      description="Создайте первый документ или загрузите вложение"
      actions={[{ text: 'Создать документ', view: 'action', onClick: onCreate }]}
      size="m"
      maxWidth={420}
      align="center"
      qa="empty-state"
    />
  );
}
