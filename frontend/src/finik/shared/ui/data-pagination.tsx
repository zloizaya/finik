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

import { Pagination } from '@gravity-ui/uikit';
import { DEFAULT_PER_PAGE, type PaginatedResponse } from '../api/pagination';
import styles from './shared-ui.module.css';

const PAGE_SIZE_OPTIONS = [20, 50, 100, 200];

interface DataPaginationProps {
  /** Страница ответа (`data` списочного эндпоинта). */
  page: PaginatedResponse<unknown> | undefined;
  onPageChange: (page: number, perPage: number) => void;
  /** Подпись над контролами, по умолчанию — общее число записей. */
  showTotal?: boolean;
  /** Если страница одна, оставить только компактный счётчик без Pagination. */
  hideControlsOnSinglePage?: boolean;
}

/**
 * Контрол постраничной навигации для таблиц: показывает «Найдено N» и
 * кнопки Gravity `Pagination`. Скрыт, пока данных нет или идёт загрузка.
 */
export function DataPagination({
  page,
  onPageChange,
  showTotal = true,
  hideControlsOnSinglePage = false,
}: DataPaginationProps) {
  if (!page || page.total === 0) return null;

  const showControls = !hideControlsOnSinglePage || (page.pages ?? 1) > 1;

  return (
    <div
      className={styles.pagination}
      role="navigation"
      aria-label="Постраничная навигация"
    >
      {showTotal && (
        <span className={styles.paginationTotal} role="status" aria-live="polite">
          Найдено: {page.total}
        </span>
      )}
      {showControls ? (
        <Pagination
          page={page.page || 1}
          pageSize={page.perPage || DEFAULT_PER_PAGE}
          total={page.total}
          pageSizeOptions={PAGE_SIZE_OPTIONS}
          onUpdate={onPageChange}
          size="m"
        />
      ) : null}
    </div>
  );
}
