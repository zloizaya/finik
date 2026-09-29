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

import { useCallback, useMemo, useState } from 'react';
import { DEFAULT_PER_PAGE } from '@/finik/shared/api/pagination';

export interface PageState {
  page: number;
  perPage: number;
  /** Готовые параметры для query-ключа и запроса. */
  params: { page: number; perPage: number };
  setPage: (page: number) => void;
  /** Обработчик `onUpdate` компонента `Pagination`. */
  onPageChange: (page: number, perPage: number) => void;
  /** Сброс на первую страницу — вызывается при смене фильтра/поиска. */
  reset: () => void;
}

/**
 * Состояние постраничной выдачи для таблиц. При смене размера страницы
 * всегда возвращает на первую страницу, иначе пользователь может оказаться
 * за пределами выборки.
 */
export function usePageState(initialPerPage: number = DEFAULT_PER_PAGE): PageState {
  const [page, setPage] = useState(1);
  const [perPage, setPerPage] = useState(initialPerPage);

  const onPageChange = useCallback(
    (nextPage: number, nextPerPage: number) => {
      if (nextPerPage !== perPage) {
        setPerPage(nextPerPage);
        setPage(1);
        return;
      }
      setPage(nextPage);
    },
    [perPage],
  );

  return {
    page,
    perPage,
    params: useMemo(() => ({ page, perPage }), [page, perPage]),
    setPage,
    onPageChange,
    reset: useCallback(() => setPage(1), []),
  };
}
