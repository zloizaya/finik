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

import { PlaceholderContainer } from '@gravity-ui/uikit';
import { ShieldExclamation } from '@gravity-ui/icons';
import { navigate } from '../../app/router';

/** 403 — the current role has no access to the section. */
export function ForbiddenPage() {
  return (
    <PlaceholderContainer
      image={<ShieldExclamation width={56} height={56} aria-hidden />}
      title="Доступ запрещён"
      description="У вашей роли нет права на этот раздел. Обратитесь к администратору, если считаете, что это ошибка."
      maxWidth={480}
      align="center"
      actions={[{ text: 'На дашборд', view: 'action', onClick: () => navigate('dashboard') }]}
      qa="forbidden-page"
    />
  );
}
