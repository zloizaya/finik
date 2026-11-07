/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { apiRequest } from '../../../shared/api/http-client';
import { qk } from '../../../shared/api/query-keys';
import { MAX_PER_PAGE, type PaginatedResponse } from '../../../shared/api/pagination';
import { articleFromApi, type Article, type ArticleType } from '../../../entities/article';

export interface ArticleFilters {
  type?: ArticleType | null;
  categoryId?: number | null;
  search?: string;
  isActive?: boolean | null;
}

export interface ArticlePayload {
  name: string;
  type: ArticleType;
  categoryId?: number | null;
  isActive?: boolean;
  description?: string | null;
}

export function useArticlesQuery(filters: ArticleFilters = {}) {
  return useQuery({
    queryKey: qk.articleList(filters),
    queryFn: async () => {
      const raw = await apiRequest<PaginatedResponse<Parameters<typeof articleFromApi>[0]>>(
        '/articles',
        {
          params: {
            page: 1,
            perPage: MAX_PER_PAGE,
            ...(filters.type ? { type: filters.type } : {}),
            ...(filters.categoryId ? { categoryId: filters.categoryId } : {}),
            ...(filters.search ? { search: filters.search } : {}),
            ...(filters.isActive !== null && filters.isActive !== undefined
              ? { isActive: filters.isActive ? '1' : '0' }
              : {}),
          },
        },
      );

      return { ...raw, items: raw.items.map(articleFromApi) };
    },
    placeholderData: (previous) => previous,
  });
}

/** Справочник статей для выпадающих списков. */
export function useAllArticlesQuery(type?: ArticleType, enabled = true) {
  return useQuery({
    queryKey: qk.articles(type),
    queryFn: async () => {
      const raw = await apiRequest<PaginatedResponse<Parameters<typeof articleFromApi>[0]>>(
        '/articles',
        { params: { page: 1, perPage: 200, isActive: '1', ...(type ? { type } : {}) } },
      );

      return raw.items.map(articleFromApi);
    },
    enabled,
  });
}

export function useCreateArticleMutation() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: (payload: ArticlePayload) =>
      apiRequest<Article>('/articles', { method: 'POST', body: payload }),
    onSuccess: () => queryClient.invalidateQueries({ queryKey: qk.articles() }),
  });
}

export function useUpdateArticleMutation() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: ({ id, payload }: { id: number; payload: Partial<ArticlePayload> }) =>
      apiRequest<Article>(`/articles/${id}`, { method: 'PATCH', body: payload }),
    onSuccess: () => queryClient.invalidateQueries({ queryKey: qk.articles() }),
  });
}

export function useDeleteArticleMutation() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: (id: number) => apiRequest<{ deleted: boolean }>(`/articles/${id}`, { method: 'DELETE' }),
    onSuccess: () => queryClient.invalidateQueries({ queryKey: qk.articles() }),
  });
}

export function useRestoreArticleMutation() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: (id: number) => apiRequest<Article>(`/articles/${id}/restore`, { method: 'POST', body: {} }),
    onSuccess: () => queryClient.invalidateQueries({ queryKey: qk.articles() }),
  });
}
