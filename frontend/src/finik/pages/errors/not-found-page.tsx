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
import { Magnifier } from '@gravity-ui/icons';
import { navigate } from '../../app/router';

/** Unknown hash route. */
export function NotFoundPage() {
  return (
    <PlaceholderContainer
      image={<Magnifier width={56} height={56} aria-hidden />}
      title="Не найдено"
      description="Такой страницы не существует. Проверьте адрес или вернитесь на дашборд."
      maxWidth={480}
      align="center"
      actions={[{ text: 'На дашборд', view: 'action', onClick: () => navigate('dashboard') }]}
      qa="not-found-page"
    />
  );
}
