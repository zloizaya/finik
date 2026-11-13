/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

'use client';

import { Button, PlaceholderContainer } from '@gravity-ui/uikit';
import { Magnifier, Persons, Plus } from '@gravity-ui/icons';

interface CounterpartiesEmptyProps {
  filtered: boolean;
  onCreate: () => void;
}

/** Пустое состояние реестра контрагентов (иконка `Users` в Gravity отсутствует — используем `Persons`). */
export function CounterpartiesEmpty({ filtered, onCreate }: CounterpartiesEmptyProps) {
  if (filtered) {
    return (
      <PlaceholderContainer
        image={<Magnifier width={40} height={40} aria-hidden />}
        title="Контрагентов не найдено"
        description="Измените поисковый запрос или фильтр по роли"
        size="m"
        maxWidth={480}
        align="center"
        qa="counterparties-empty"
      />
    );
  }

  return (
    <PlaceholderContainer
      image={<Persons width={40} height={40} aria-hidden />}
      title="Контрагентов нет"
      description="Добавьте первого контрагента, чтобы вести с ним расчёты"
      actions={
        <Button view="action" onClick={onCreate}>
          <Button.Icon>
            <Plus width={16} height={16} aria-hidden />
          </Button.Icon>
          Добавить
        </Button>
      }
      size="m"
      maxWidth={480}
      align="center"
      qa="counterparties-empty"
    />
  );
}
