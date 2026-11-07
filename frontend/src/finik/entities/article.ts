/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

export type ArticleType = 'income' | 'expense';

export interface Article {
  id: number;
  name: string;
  type: ArticleType;
  categoryId: number | null;
  categoryName: string | null;
  isActive: boolean;
  description: string | null;
  createdAt: string;
  updatedAt: string | null;
}

interface ArticleRaw {
  id: number;
  name: string;
  type: string;
  categoryId: number | null;
  categoryName: string | null;
  isActive: boolean;
  description: string | null;
  createdAt: string;
  updatedAt: string | null;
}

export function articleFromApi(raw: ArticleRaw): Article {
  return {
    ...raw,
    type: raw.type === 'income' ? 'income' : 'expense',
  };
}

export const ARTICLE_TYPE_LABELS: Record<ArticleType, string> = {
  income: 'Доход',
  expense: 'Расход',
};

/**
 * Статьи, доступные для операции: активные, того же типа и либо без категории,
 * либо привязанные к выбранной категории.
 */
export function filterArticlesForCategory(
  articles: Article[],
  categoryId: number | null,
  type: ArticleType,
): Article[] {
  return articles.filter(
    (article) =>
      article.isActive
      && article.type === type
      && (article.categoryId === null || article.categoryId === categoryId),
  );
}
