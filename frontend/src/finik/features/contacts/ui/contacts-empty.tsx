/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

'use client';

import { Button, PlaceholderContainer } from '@gravity-ui/uikit';
import { Magnifier, Persons, Plus } from '@gravity-ui/icons';

/** Пустое состояние списка контактов. */
export function ContactsEmpty({ filtered, onCreate }: { filtered: boolean; onCreate: () => void }) {
  if (filtered) {
    return (
      <PlaceholderContainer
        image={<Magnifier width={40} height={40} aria-hidden />}
        title="Контактов не найдено"
        description="Измените поисковый запрос или фильтр по статусу"
        size="m"
        maxWidth={420}
        align="center"
        qa="contacts-empty"
      />
    );
  }

  return (
    <PlaceholderContainer
      image={<Persons width={40} height={40} aria-hidden />}
      title="Контактов нет"
      description="Добавьте первого контакта или привяжите его к контрагенту"
      actions={
        <Button view="action" onClick={onCreate}>
          <Button.Icon>
            <Plus width={16} height={16} aria-hidden />
          </Button.Icon>
          Добавить контакт
        </Button>
      }
      size="m"
      maxWidth={420}
      align="center"
      qa="contacts-empty"
    />
  );
}
