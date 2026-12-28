/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

'use client';

import { Button, Link, PlaceholderContainer } from '@gravity-ui/uikit';
import { Copy, Magnifier, Persons, Plus } from '@gravity-ui/icons';

interface CounterpartiesEmptyProps {
  filtered: boolean;
  onCreate: () => void;
  onReset?: () => void;
  onDuplicates?: () => void;
  canCreate?: boolean;
  canDeduplicate?: boolean;
}

/** Пустое состояние реестра контрагентов (иконка `Users` в Gravity отсутствует — используем `Persons`). */
export function CounterpartiesEmpty({
  filtered,
  onCreate,
  onReset,
  onDuplicates,
  canCreate = true,
  canDeduplicate = false,
}: CounterpartiesEmptyProps) {
  if (filtered) {
    return (
      <PlaceholderContainer
        image={<Magnifier width={40} height={40} aria-hidden />}
        title="Контрагентов не найдено"
        description="Измените поисковый запрос или сбросьте активные фильтры"
        actions={
          onReset ? (
            <Button view="outlined" onClick={onReset} qa="counterparties-empty-reset">
              Сбросить фильтры
            </Button>
          ) : null
        }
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
      title="Контрагентов пока нет"
      description="Добавьте первого контрагента, импортируйте справочник или запустите обогащение"
      actions={
        <div style={{ display: 'flex', gap: 'var(--g-spacing-2)', flexWrap: 'wrap', justifyContent: 'center' }}>
          {canCreate ? (
            <Button view="action" onClick={onCreate} qa="counterparties-empty-create">
              <Button.Icon>
                <Plus width={16} height={16} aria-hidden />
              </Button.Icon>
              Новый контрагент
            </Button>
          ) : null}
          {canDeduplicate && onDuplicates ? (
            <Button view="outlined" onClick={onDuplicates} qa="counterparties-empty-duplicates">
              <Button.Icon>
                <Copy width={16} height={16} aria-hidden />
              </Button.Icon>
              Дубли и обогащение
            </Button>
          ) : null}
          <Link href="#/imports" qa="counterparties-empty-import">Импорт</Link>
        </div>
      }
      size="m"
      maxWidth={480}
      align="center"
      qa="counterparties-empty"
    />
  );
}
