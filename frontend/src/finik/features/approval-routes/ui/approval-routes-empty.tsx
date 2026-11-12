'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Affero General Public License as published
 * by the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU Affero General Public License for more details.
 *
 * You should have received a copy of the GNU Affero General Public License
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 */

import { Button, PlaceholderContainer } from '@gravity-ui/uikit';
import { ListCheck, Plus, Route } from '@gravity-ui/icons';

/**
 * Пустое состояние списка маршрутов: «ничего не найдено» при активном
 * фильтре или приглашение создать первый маршрут.
 */
export function ApprovalRoutesEmpty({
  filtered,
  onCreate,
}: {
  filtered: boolean;
  onCreate: () => void;
}) {
  if (filtered) {
    return (
      <PlaceholderContainer
        image={<ListCheck width={40} height={40} aria-hidden />}
        title="Ничего не найдено"
        description="Попробуйте изменить фильтр по статусу"
        size="m"
        maxWidth={420}
        align="center"
        qa="empty-state"
      />
    );
  }

  return (
    <PlaceholderContainer
      image={<Route width={40} height={40} aria-hidden />}
      title="Маршрутов нет"
      description="Создайте условие и шаги согласования заявок на оплату"
      actions={
        <Button view="action" onClick={onCreate} qa="approval-route-empty-create-button">
          <Plus width={16} height={16} aria-hidden />
          Создать маршрут
        </Button>
      }
      size="m"
      maxWidth={420}
      align="center"
      qa="empty-state"
    />
  );
}
