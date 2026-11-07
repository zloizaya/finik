/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest';
import { articleFromApi, filterArticlesForCategory, type Article } from './article';

function article(overrides: Partial<Article> & Pick<Article, 'id' | 'name' | 'type'>): Article {
  return {
    categoryId: null,
    categoryName: null,
    isActive: true,
    description: null,
    createdAt: '2026-11-07T10:00:00+00:00',
    updatedAt: null,
    ...overrides,
  };
}

describe('articleFromApi', () => {
  it('normalizes the type and keeps the category', () => {
    const mapped = articleFromApi({
      id: 7,
      name: 'Выручка',
      type: 'income',
      categoryId: 3,
      categoryName: 'Услуги',
      isActive: true,
      description: null,
      createdAt: '2026-11-07T10:00:00+00:00',
      updatedAt: null,
    });

    expect(mapped.type).toBe('income');
    expect(mapped.categoryId).toBe(3);
    expect(mapped.categoryName).toBe('Услуги');
  });
});

describe('filterArticlesForCategory', () => {
  const articles = [
    article({ id: 1, name: 'Любая выручка', type: 'income' }),
    article({ id: 2, name: 'Выручка услуг', type: 'income', categoryId: 10 }),
    article({ id: 3, name: 'Выручка товаров', type: 'income', categoryId: 11 }),
    article({ id: 4, name: 'Расход', type: 'expense', categoryId: 10 }),
    article({ id: 5, name: 'Выключенная', type: 'income', categoryId: 10, isActive: false }),
  ];

  it('keeps category-less, matching-category and active articles only', () => {
    expect(filterArticlesForCategory(articles, 10, 'income').map((item) => item.id)).toEqual([1, 2]);
  });

  it('returns category-less articles when no category is selected', () => {
    expect(filterArticlesForCategory(articles, null, 'expense').map((item) => item.id)).toEqual([]);
    expect(filterArticlesForCategory(articles, null, 'income').map((item) => item.id)).toEqual([1]);
  });
});
