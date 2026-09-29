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

import { apiRequest } from './http-client';

/** Страница данных списочного эндпоинта (контракт `PaginatedResult<T>` бэкенда). */
export interface PaginatedResponse<T> {
  items: T[];
  total: number;
  page: number;
  perPage: number;
  pages: number;
}

/** Значения по умолчанию: бэкенд отдаёт 50 записей на страницу, максимум — 200. */
export const DEFAULT_PER_PAGE = 50;
export const MAX_PER_PAGE = 200;

export type QueryParams = Record<string, string | number | boolean | null | undefined>;

/**
 * Собирает query-параметры страницы: `page` (с 1) и `perPage`.
 * Для справочников (выпадающие списки, id→name) по умолчанию запрашивается максимум.
 */
export function withPagination<T extends object>(
  filters: T,
  page?: number,
  perPage: number = MAX_PER_PAGE,
): T & { page: number; perPage: number } {
  return { ...filters, page: page ?? 1, perPage };
}

function withoutPagination(filters: QueryParams): QueryParams {
  const { page: _page, perPage: _perPage, ...rest } = filters;
  return rest;
}

/**
 * Загружает все страницы списка по порядку.
 *
 * Нужен там, где список используется целиком, а не постранично: деревья
 * категорий и агрегации дашборда. Для пользовательских таблиц используйте
 * обычный постраничный запрос с `Pagination`.
 */
export async function fetchAllPages<T>(path: string, filters: QueryParams = {}): Promise<T[]> {
  const perPage = MAX_PER_PAGE;
  const base = withoutPagination(filters);
  const items: T[] = [];
  let page = 1;
  let pages = 1;

  do {
    const chunk = await apiRequest<PaginatedResponse<T>>(path, {
      params: { ...base, page, perPage },
    });
    items.push(...chunk.items);
    pages = chunk.pages;
    page += 1;
  } while (page <= pages);

  return items;
}

/**
 * Клампит номер страницы по метаданным ответа: после удаления последней
 * записи последней страницы страница может оказаться за пределами выборки.
 */
export function clampPage(page: number, pages: number): number {
  if (pages <= 0) return 1;
  if (page < 1) return 1;
  return Math.min(page, pages);
}
