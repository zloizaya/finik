/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

'use client';

import { Button, PlaceholderContainer } from '@gravity-ui/uikit';
import { FileText, Magnifier, Plus } from '@gravity-ui/icons';

interface ContractsEmptyProps {
  /** true — фильтры/поиск не дали результата. */
  filtered: boolean;
  onCreate: () => void;
}

/** Пустое состояние реестра договоров. */
export function ContractsEmpty({ filtered, onCreate }: ContractsEmptyProps) {
  if (filtered) {
    return (
      <PlaceholderContainer
        image={<Magnifier width={40} height={40} aria-hidden />}
        title="Ничего не найдено"
        description="Попробуйте изменить фильтры или поисковый запрос"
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
      title="Договоров пока нет"
      description="Создайте первый договор с контрагентом"
      actions={
        <Button view="action" onClick={onCreate}>
          <Button.Icon>
            <Plus width={16} height={16} aria-hidden />
          </Button.Icon>
          Создать договор
        </Button>
      }
      size="m"
      maxWidth={420}
      align="center"
      qa="empty-state"
    />
  );
}
