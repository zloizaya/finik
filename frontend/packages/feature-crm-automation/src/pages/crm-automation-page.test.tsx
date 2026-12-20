/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { readFileSync } from 'node:fs';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { act, fireEvent, screen, waitFor } from '@testing-library/react';
import { renderWithProviders } from '@/test/render';
import type {
  AutomationMeta,
  AutomationRule,
  AutomationRuleFilters,
} from '@/finik/entities/crm-automation';
import { CrmAutomationPage } from './crm-automation-page';

const mocks = vi.hoisted(() => ({
  rulesQuery: vi.fn(),
  metaQuery: { data: undefined as AutomationMeta | undefined, isLoading: false, isError: false },
  usersQuery: {
    data: [
      { userId: '1', firstName: 'Алексей', lastName: 'Абрамов', email: 'admin@finik.local' },
      { userId: '2', firstName: 'Борис', lastName: 'Борисов', email: 'manager@finik.local' },
      { userId: '3', firstName: 'Виктор', lastName: 'Волков', email: 'accountant@finik.local' },
    ],
  },
  deleteMutation: { mutate: vi.fn(), isPending: false, variables: undefined as unknown },
  duplicateMutation: { mutate: vi.fn(), isPending: false, variables: undefined as unknown },
  activeMutation: { mutate: vi.fn(), isPending: false, variables: undefined as { id: number; active: boolean } | undefined },
  reorderMutation: { mutate: vi.fn(), isPending: false, variables: undefined as unknown },
  testMutation: { mutate: vi.fn(), isPending: false },
  runMutation: { mutate: vi.fn(), isPending: false },
  templatesQuery: { data: [], isLoading: false, isError: false, error: null, refetch: vi.fn() },
  roles: ['admin'] as string[],
  permissions: [] as string[],
  currentUserId: '1' as string | null,
  compact: false,
  navigateToAutomationRule: vi.fn(),
  navigateToNewAutomationRule: vi.fn(),
  notifySuccess: vi.fn(),
  notifyError: vi.fn(),
  rules: [] as AutomationRule[],
  listState: 'ok' as 'ok' | 'loading' | 'error',
  refetch: vi.fn(),
}));

vi.mock('../api/crm-automation-api', () => ({
  useAutomationMetaQuery: () => mocks.metaQuery,
  useAutomationRulesQuery: (...args: [AutomationRuleFilters?]) => mocks.rulesQuery(...args),
  useDeleteAutomationRuleMutation: () => mocks.deleteMutation,
  useDuplicateAutomationRuleMutation: () => mocks.duplicateMutation,
  useSetAutomationRuleActiveMutation: () => mocks.activeMutation,
  useReorderAutomationRulesMutation: () => mocks.reorderMutation,
  useTestAutomationRuleMutation: () => mocks.testMutation,
  useRunAutomationRuleMutation: () => mocks.runMutation,
  useAutomationTemplatesQuery: () => mocks.templatesQuery,
  useAutomationLogsQuery: () => ({
    data: { items: [], total: 0, page: 1, perPage: 50, pages: 1 },
    isLoading: false,
    isError: false,
    error: null,
    refetch: vi.fn(),
  }),
  useAutomationLogQuery: () => ({ data: undefined, isLoading: false, isError: false, error: null, refetch: vi.fn() }),
}));

vi.mock('@/finik/features/auth/model/auth-store', () => ({
  useAuthStore: (
    selector: (state: {
      userId: string | null;
      roles: string[];
      permissions: string[];
      grants: { users: boolean };
    }) => unknown,
  ) =>
    selector({
      userId: mocks.currentUserId,
      roles: mocks.roles,
      permissions: mocks.permissions,
      grants: { users: true },
    }),
}));

vi.mock('@/finik/features/auth/api/auth-api', () => ({
  useUsersQuery: () => mocks.usersQuery,
}));

vi.mock('@/finik/shared/lib/use-media-query', () => ({
  MEDIA_MOBILE: '(max-width: 767px)',
  MEDIA_TABLET: '(min-width: 768px) and (max-width: 1023px)',
  MEDIA_DESKTOP: '(min-width: 1024px)',
  useMediaQuery: (query: string) => (query.includes('767') ? mocks.compact : false),
}));

vi.mock('@/finik/app/router', () => ({
  navigateToAutomationRule: (...args: unknown[]) => mocks.navigateToAutomationRule(...args),
  navigateToNewAutomationRule: (...args: unknown[]) => mocks.navigateToNewAutomationRule(...args),
}));

vi.mock('@/finik/shared/lib/toasts', () => ({
  notifySuccess: (...args: unknown[]) => mocks.notifySuccess(...args),
  notifyError: (...args: unknown[]) => mocks.notifyError(...args),
}));

const META: AutomationMeta = {
  entities: [
    {
      code: 'deal',
      label: 'Сделка',
      events: [
        { code: 'deal.created', label: 'Сделка создана' },
        { code: 'deal.closed_won', label: 'Сделка успешно закрыта' },
      ],
    },
    {
      code: 'invoice',
      label: 'Счёт на оплату',
      events: [{ code: 'invoice.overdue', label: 'Счёт просрочен' }],
    },
  ],
  scheduleEvents: [{ code: 'schedule.daily', label: 'Ежедневно по расписанию' }],
  operators: ['eq', 'gt'],
  operatorLabels: { eq: 'равно', gt: 'больше' },
  fieldTypes: ['money'],
  fields: {
    deal: {
      amount: {
        name: 'amount',
        label: 'Сумма',
        type: 'money',
        operators: ['gt'],
        nullable: false,
        enumValues: null,
        options: null,
        referenceTarget: null,
      },
    },
    invoice: {
      amount: {
        name: 'amount',
        label: 'Сумма',
        type: 'money',
        operators: ['gt'],
        nullable: false,
        enumValues: null,
        options: null,
        referenceTarget: null,
      },
    },
  },
  customFields: {},
  supportsCustomFields: false,
  actions: [
    { code: 'create_task', label: 'Создать задачу', paramsSchema: {}, isEnabled: true },
    { code: 'delay', label: 'Отложить выполнение', paramsSchema: {}, isEnabled: true },
  ],
};

function makeRule(overrides: Partial<AutomationRule> = {}): AutomationRule {
  return {
    id: 1,
    name: 'Крупная сделка',
    description: 'Описание правила для проверки',
    entity: 'deal',
    event: 'deal.created',
    conditions: [],
    actions: [{ type: 'create_task', params: { title: 'Позвонить' } }],
    isActive: true,
    priority: 10,
    stopOnMatch: false,
    runOnce: false,
    legalEntityId: null,
    createdByUserId: 1,
    version: 1,
    targetFilter: null,
    createdAt: '2026-11-30T10:00:00+00:00',
    updatedAt: null,
    deletedAt: null,
    ...overrides,
  };
}

function page<T>(items: T[], total = items.length, pageNumber = 1, perPage = 50) {
  return {
    items,
    total,
    page: pageNumber,
    perPage,
    pages: Math.max(1, Math.ceil(total / perPage)),
  };
}

function filterRules(filters: AutomationRuleFilters): AutomationRule[] {
  return mocks.rules
    .filter((rule) => (filters.entity ? rule.entity === filters.entity : true))
    .filter((rule) => (filters.event ? rule.event === filters.event : true))
    .filter((rule) =>
      filters.isActive === null || filters.isActive === undefined
        ? true
        : rule.isActive === filters.isActive,
    )
    .filter((rule) => {
      const search = (filters.search ?? '').trim().toLowerCase();
      if (search === '') return true;
      return (
        rule.name.toLowerCase().includes(search) ||
        (rule.description ?? '').toLowerCase().includes(search)
      );
    })
    .sort((left, right) => left.priority - right.priority || left.id - right.id);
}

function queryResult(data: unknown, overrides: Record<string, unknown> = {}) {
  return {
    data,
    isLoading: false,
    isError: false,
    isFetching: false,
    error: null,
    refetch: mocks.refetch,
    ...overrides,
  };
}

function inputFor(qaName: string): HTMLInputElement {
  const root = document.querySelector<HTMLElement>(`[data-qa="${qaName}"]`);
  const input = root?.querySelector<HTMLInputElement>('input');
  if (!input) throw new Error(`input not found for ${qaName}`);
  return input;
}

function qa(name: string): HTMLElement | null {
  return document.querySelector<HTMLElement>(`[data-qa="${name}"]`);
}

async function renderPage() {
  const result = renderWithProviders(<CrmAutomationPage />);
  await screen.findByRole('tablist', { name: 'Разделы автоматизации CRM' });
  return result;
}

describe('CrmAutomationPage', () => {
  beforeEach(() => {
    vi.clearAllMocks();
    window.localStorage.clear();
    window.history.replaceState(null, '', '#/crm/automation');
    mocks.rules = [
      makeRule(),
      makeRule({
        id: 2,
        name: 'Просроченный счёт',
        description: 'Второе описание',
        entity: 'invoice',
        event: 'invoice.overdue',
        conditions: [{ field: 'amount', operator: 'gt', value: 1000 }],
        actions: [
          { type: 'create_task', params: { title: 'Напомнить' } },
          { type: 'delay', params: { hours: 2 } },
        ],
        isActive: false,
        priority: 20,
        createdByUserId: 2,
        updatedAt: '2026-12-01T12:30:00+00:00',
      }),
    ];
    mocks.listState = 'ok';
    mocks.compact = false;
    mocks.roles = ['admin'];
    mocks.permissions = [];
    mocks.currentUserId = '1';
    mocks.metaQuery = { data: META, isLoading: false, isError: false };
    mocks.usersQuery = {
      data: [
        { userId: '1', firstName: 'Алексей', lastName: 'Абрамов', email: 'admin@finik.local' },
        { userId: '2', firstName: 'Борис', lastName: 'Борисов', email: 'manager@finik.local' },
        { userId: '3', firstName: 'Виктор', lastName: 'Волков', email: 'accountant@finik.local' },
      ],
    };
    mocks.activeMutation = { mutate: vi.fn(), isPending: false, variables: undefined };
    mocks.deleteMutation = { mutate: vi.fn(), isPending: false, variables: undefined };
    mocks.duplicateMutation = { mutate: vi.fn(), isPending: false, variables: undefined };
    mocks.reorderMutation = { mutate: vi.fn(), isPending: false, variables: undefined };
    mocks.testMutation = { mutate: vi.fn(), isPending: false };
    mocks.runMutation = { mutate: vi.fn(), isPending: false };
    mocks.refetch = vi.fn();
    mocks.rulesQuery.mockImplementation((filters: AutomationRuleFilters = {}) => {
      if (filters.perPage === 1) {
        if (filters.isActive === true) {
          const active = mocks.rules.filter((rule) => rule.isActive).length;
          return queryResult(page([], active, 1, 1));
        }
        if (filters.isActive === false) {
          const inactive = mocks.rules.filter((rule) => !rule.isActive).length;
          return queryResult(page([], inactive, 1, 1));
        }
        return queryResult(page([], mocks.rules.length, 1, 1));
      }
      if (filters.perPage === 200 && filters.page === undefined) {
        return queryResult(page(mocks.rules, mocks.rules.length, 1, 200));
      }
      if (mocks.listState === 'loading') {
        return queryResult(undefined, { isLoading: true });
      }
      if (mocks.listState === 'error') {
        return queryResult(undefined, {
          isError: true,
          error: new Error('Backend unavailable'),
        });
      }
      const filtered = filterRules(filters);
      const pageNumber = filters.page ?? 1;
      const perPage = filters.perPage ?? 50;
      const start = (pageNumber - 1) * perPage;
      return queryResult(page(filtered.slice(start, start + perPage), filtered.length, pageNumber, perPage));
    });
  });

  it('renders rules with real statuses, badges, summary and expandable detail', async () => {
    await renderPage();
    expect(await screen.findByRole('table', { name: 'Правила автоматизации CRM' })).toBeInTheDocument();
    expect(screen.getByRole('heading', { name: 'Автоматизация CRM' })).toBeInTheDocument();
    expect(qa('automation-templates')).toBeInTheDocument();
    expect(qa('automation-create')).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'Крупная сделка' })).toHaveAttribute(
      'href',
      '#/crm/automation/rules/1',
    );

    expect(screen.getAllByText('Без условий')).toHaveLength(1);
    expect(screen.getByText('Условий: 1')).toBeInTheDocument();
    expect(screen.getByText('Действий: 1')).toBeInTheDocument();
    expect(screen.getByText('Действий: 2')).toBeInTheDocument();
    expect(screen.getAllByText('Активно')).toHaveLength(1);
    expect(screen.getAllByText('Выключено')).toHaveLength(1);
    expect(screen.queryByText('Ошибка')).not.toBeInTheDocument();
    expect(screen.queryByText('Черновик')).not.toBeInTheDocument();

    expect(screen.getAllByText('Сделка').length).toBeGreaterThan(0);
    expect(screen.getAllByText('Сделка создана').length).toBeGreaterThan(0);
    expect(screen.getByText('Счёт на оплату')).toBeInTheDocument();
    expect(screen.getByText('Счёт просрочен')).toBeInTheDocument();
    expect(screen.queryByText('Сделка · Сделка создана')).not.toBeInTheDocument();

    expect(screen.getByRole('button', { name: 'Всего: 2' })).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Активные: 1' })).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Выключенные: 1' })).toBeInTheDocument();
    const priorityHeader = screen.getByRole('columnheader', { name: /Правило/ });
    expect(priorityHeader).toHaveAttribute('aria-sort', 'ascending');
    expect(priorityHeader).toHaveAttribute(
      'title',
      'Приоритет выполнения: меньшее число — раньше',
    );

    const expand = qa('automation-rule-expand-1');
    expect(expand).toHaveAttribute('aria-expanded', 'false');
    expect(expand).toHaveAttribute('aria-controls', 'automation-rule-detail-1');
    fireEvent.click(expand as HTMLElement);
    expect(expand).toHaveAttribute('aria-expanded', 'true');
    expect(qa('automation-rule-detail-1')).toBeInTheDocument();
    expect(screen.getByText(/Создать задачу \(title: Позвонить\)/)).toBeInTheDocument();
    expect(qa('automation-rule-detail-1')).toHaveTextContent('Описание правила для проверки');
  });

  it('shows two compact content badges, zero-conditions tooltip and readable detail without raw codes', async () => {
    await renderPage();
    await screen.findByRole('table', { name: 'Правила автоматизации CRM' });

    const zeroConditions = qa('automation-rule-conditions-1');
    expect(zeroConditions).toHaveTextContent('Без условий');
    expect(zeroConditions).toHaveAttribute(
      'title',
      'Правило выполняется для всех событий сущности',
    );
    expect(qa('automation-rule-actions-count-1')).toHaveTextContent('Действий: 1');
    expect(qa('automation-rule-conditions-2')).toHaveTextContent('Условий: 1');
    expect(qa('automation-rule-actions-count-2')).toHaveTextContent('Действий: 2');

    const expand = qa('automation-rule-expand-2') as HTMLButtonElement;
    fireEvent.click(expand);
    expect(expand).toHaveAttribute('aria-expanded', 'true');
    const detail = qa('automation-rule-detail-2');
    expect(detail).toHaveTextContent('Сумма больше 1000');
    expect(detail).toHaveTextContent('Создать задачу (title: Напомнить)');
    expect(detail).toHaveTextContent('Отложить выполнение (hours: 2)');
    expect(detail).not.toHaveTextContent('create_task');
    expect(detail).not.toHaveTextContent('delay');
    expect(detail).not.toHaveTextContent('conditions.0');
    expect(detail).toHaveTextContent('Второе описание');
  });

  it('strips CRM/demo prefixes, renders demo badge and keeps original title in tooltip', async () => {
    mocks.rules = [
      makeRule({
        id: 1,
        name: 'CRM: Демо-правило: CRM: Крупная сделка',
        description: 'Демо-правило: CRM: Длинное описание правила для показа в раскрытой детали.',
      }),
    ];
    await renderPage();
    await screen.findByRole('table', { name: 'Правила автоматизации CRM' });

    const title = qa('automation-rule-open-1');
    expect(title).toHaveTextContent('Крупная сделка');
    expect(title).toHaveAttribute('title', 'CRM: Демо-правило: CRM: Крупная сделка');
    expect(screen.getByText('Демо')).toBeInTheDocument();
    const description = qa('automation-rule-description-1');
    expect(description).toHaveTextContent('Длинное описание правила для показа в раскрытой детали.');
    expect(description).toHaveAttribute(
      'title',
      'Длинное описание правила для показа в раскрытой детали.',
    );
    fireEvent.click(qa('automation-rule-expand-1') as HTMLElement);
    expect(qa('automation-rule-detail-1')).toHaveTextContent(
      'Длинное описание правила для показа в раскрытой детали.',
    );
  });

  it('renders labeled author/date metadata, full tooltip and profile link only for real current API user', async () => {
    await renderPage();
    await screen.findByRole('table', { name: 'Правила автоматизации CRM' });

    const author1 = qa('automation-rule-author-date-1');
    expect(author1).toHaveTextContent('Автор: Абрамов Алексей');
    expect(author1).toHaveTextContent('Создано: 30.11.2026');
    expect(author1?.querySelector('a')).toHaveAttribute('href', '#/profile');
    const date1 = qa('automation-rule-date-1');
    expect(date1).toHaveAttribute('title', 'Создано: 30.11.2026 10:00');
    expect(date1).toHaveAttribute('dateTime', '2026-11-30T10:00:00+00:00');

    const author2 = qa('automation-rule-author-date-2');
    expect(author2).toHaveTextContent('Автор: Борисов Борис');
    expect(author2).toHaveTextContent('Изменено: 01.12.2026');
    expect(author2?.querySelector('a')).toBeNull();
    const date2 = qa('automation-rule-date-2');
    expect(date2).toHaveAttribute(
      'title',
      'Создано: 30.11.2026 10:00 · Изменено: 01.12.2026 12:30',
    );

    expect(screen.queryByText(/Обновил|Последний запуск|lastRun|updatedBy/)).not.toBeInTheDocument();
  });

  it('does not render a profile link when user data is not loaded from API', async () => {
    mocks.usersQuery = { data: [] };
    await renderPage();
    await screen.findByRole('table', { name: 'Правила автоматизации CRM' });
    expect(qa('automation-rule-author-date-1')).toHaveTextContent('Автор: #1');
    expect(qa('automation-rule-author-date-1')?.querySelector('a')).toBeNull();
  });

  it('syncs URL filters, debounces search, counts active filters and resets preserving unrelated params', async () => {
    window.history.replaceState(
      null,
      '',
      '#/crm/automation?entity=deal&status=active&other=keep',
    );
    await renderPage();
    await screen.findByText('Крупная сделка');

    expect(mocks.rulesQuery).toHaveBeenCalledWith(
      expect.objectContaining({ entity: 'deal', isActive: true, page: 1, perPage: 50 }),
    );
    expect(screen.getByText('Активных фильтров: 2')).toBeInTheDocument();

    const searchInput = inputFor('automation-search');
    fireEvent.change(searchInput, { target: { value: 'круп' } });
    expect(screen.getByText('Активных фильтров: 3')).toBeInTheDocument();
    expect(mocks.rulesQuery).not.toHaveBeenCalledWith(
      expect.objectContaining({ search: 'круп' }),
    );

    await waitFor(
      () => {
        expect(mocks.rulesQuery).toHaveBeenCalledWith(
          expect.objectContaining({ entity: 'deal', isActive: true, search: 'круп' }),
        );
      },
      { timeout: 1500 },
    );
    const urlAfterSearch = new URLSearchParams(window.location.hash.split('?')[1]);
    expect(urlAfterSearch.get('other')).toBe('keep');
    expect(urlAfterSearch.get('entity')).toBe('deal');
    expect(urlAfterSearch.get('status')).toBe('active');
    expect(urlAfterSearch.get('search')).toBe('круп');

    fireEvent.click(screen.getByRole('button', { name: 'Сбросить фильтры' }));
    await waitFor(() => {
      expect(mocks.rulesQuery).toHaveBeenCalledWith(
        expect.objectContaining({ entity: null, isActive: null, search: '' }),
      );
    });
    expect(screen.getByText('Активных фильтров: 0')).toBeInTheDocument();
    expect(inputFor('automation-search').value).toBe('');
    const urlAfterReset = new URLSearchParams(window.location.hash.split('?')[1]);
    expect(urlAfterReset.get('other')).toBe('keep');
    expect(urlAfterReset.get('entity')).toBeNull();
    expect(urlAfterReset.get('status')).toBeNull();
    expect(urlAfterReset.get('search')).toBeNull();
  });

  it('persists tab in URL and localStorage with keyboard navigation', async () => {
    await renderPage();
    const rulesTab = screen.getByRole('tab', { name: 'Правила' });
    const logsTab = screen.getByRole('tab', { name: 'Журнал срабатываний' });
    expect(rulesTab).toHaveAttribute('aria-selected', 'true');

    fireEvent.keyDown(rulesTab, { key: 'ArrowRight' });
    expect(logsTab).toHaveAttribute('aria-selected', 'true');
    expect(logsTab).toHaveFocus();
    expect(new URLSearchParams(window.location.hash.split('?')[1]).get('tab')).toBe('logs');
    expect(window.localStorage.getItem('finik.crm-automation.tab')).toBe('logs');

    fireEvent.keyDown(logsTab, { key: 'ArrowLeft' });
    expect(rulesTab).toHaveAttribute('aria-selected', 'true');
    expect(new URLSearchParams(window.location.hash.split('?')[1]).get('tab')).toBeNull();
    expect(window.localStorage.getItem('finik.crm-automation.tab')).toBe('rules');
  });

  it('uses URL state over localStorage and falls back to localStorage only for tab/perPage', async () => {
    window.localStorage.setItem('finik.crm-automation.tab', 'logs');
    window.localStorage.setItem('finik.crm-automation.per-page', '20');
    await renderPage();
    expect(screen.getByRole('tab', { name: 'Журнал срабатываний' })).toHaveAttribute(
      'aria-selected',
      'true',
    );
    expect(mocks.rulesQuery).toHaveBeenCalledWith(
      expect.objectContaining({ perPage: 20 }),
    );

    window.history.replaceState(null, '', '#/crm/automation?tab=rules&perPage=100');
    // перезагрузка страницы с явным URL
    window.dispatchEvent(new HashChangeEvent('hashchange'));
    await waitFor(() => {
      expect(screen.getByRole('tab', { name: 'Правила' })).toHaveAttribute(
        'aria-selected',
        'true',
      );
    });
    expect(mocks.rulesQuery).toHaveBeenCalledWith(
      expect.objectContaining({ perPage: 100 }),
    );
  });

  it('toggles summary chips with status filter/URL, resets on repeat click and exposes full tooltips', async () => {
    await renderPage();
    await screen.findByRole('button', { name: 'Всего: 2' });

    const allChip = screen.getByRole('button', { name: 'Всего: 2' });
    const activeChip = screen.getByRole('button', { name: 'Активные: 1' });
    const inactiveChip = screen.getByRole('button', { name: 'Выключенные: 1' });
    const reset = screen.getByRole('button', { name: 'Сбросить фильтры' });
    expect(screen.queryByRole('button', { name: /Активных:/ })).toBeNull();
    expect(screen.queryByRole('button', { name: /Выключенных:/ })).toBeNull();
    expect(reset).toBeDisabled();
    expect(allChip).toHaveAttribute('aria-pressed', 'true');
    expect(allChip).toHaveAttribute('title', 'Всего правил: 2. Показать все правила');
    expect(activeChip.getAttribute('title')).toContain('Активные правила: 1');
    expect(activeChip).toHaveTextContent('Активные: 1');
    expect(activeChip).not.toHaveTextContent('…');
    expect(activeChip).toHaveAttribute('aria-pressed', 'false');
    expect(inactiveChip).toHaveAttribute('aria-pressed', 'false');

    fireEvent.click(activeChip);
    await waitFor(() => {
      expect(mocks.rulesQuery).toHaveBeenCalledWith(
        expect.objectContaining({ isActive: true, page: 1 }),
      );
    });
    expect(new URLSearchParams(window.location.hash.split('?')[1]).get('status')).toBe('active');
    expect(activeChip).toHaveAttribute('aria-pressed', 'true');
    expect(allChip).toHaveAttribute('aria-pressed', 'false');
    expect(screen.getByText('Активных фильтров: 1')).toBeInTheDocument();
    expect(reset).not.toBeDisabled();

    // Повторный клик сбрасывает фильтр статуса.
    fireEvent.click(activeChip);
    await waitFor(() => {
      expect(mocks.rulesQuery).toHaveBeenCalledWith(
        expect.objectContaining({ isActive: null, page: 1 }),
      );
    });
    expect(new URLSearchParams(window.location.hash.split('?')[1]).get('status')).toBeNull();
    expect(activeChip).toHaveAttribute('aria-pressed', 'false');
    expect(allChip).toHaveAttribute('aria-pressed', 'true');
    expect(reset).toBeDisabled();

    fireEvent.click(inactiveChip);
    await waitFor(() => {
      expect(mocks.rulesQuery).toHaveBeenCalledWith(
        expect.objectContaining({ isActive: false, page: 1 }),
      );
    });
    expect(new URLSearchParams(window.location.hash.split('?')[1]).get('status')).toBe('inactive');
    expect(inactiveChip).toHaveAttribute('aria-pressed', 'true');
    expect(allChip).toHaveAttribute('aria-pressed', 'false');
    expect(inactiveChip.className).toMatch(/summaryChipSelected/);

    fireEvent.click(allChip);
    await waitFor(() => {
      expect(new URLSearchParams(window.location.hash.split('?')[1]).get('status')).toBeNull();
    });
    expect(allChip).toHaveAttribute('aria-pressed', 'true');
    expect(inactiveChip).toHaveAttribute('aria-pressed', 'false');
    expect(reset).toBeDisabled();
  });

  it('keeps compact summary chips and shared footer CSS unclipped and aligned with contacts', () => {
    const css = readFileSync('packages/feature-crm-automation/src/ui/crm-automation.module.css', 'utf8');
    const block = (selector: string) => {
      const match = new RegExp(`${selector.replace(/[.*+?^${}()|[\\]\\\\]/g, '\\\\$&')}\\s*\\{([^}]*)\\}`).exec(css);
      return match?.[1] ?? '';
    };

    const tabPanelBlock = block('.tabPanel');
    expect(tabPanelBlock).toContain('display: flex');
    expect(tabPanelBlock).toContain('flex-direction: column');
    expect(tabPanelBlock).toContain('gap: var(--g-spacing-3)');

    const summaryBarBlock = block('.summaryBar');
    expect(summaryBarBlock).toContain('flex-wrap: wrap');
    expect(summaryBarBlock).toContain('gap: var(--g-spacing-2)');
    expect(summaryBarBlock).toContain('max-width: 100%');
    expect(summaryBarBlock).toContain('overflow: visible');

    const summaryBlock = block('.summaryChip');
    expect(summaryBlock).toContain('box-sizing: border-box');
    expect(summaryBlock).toContain('height: 32px');
    expect(summaryBlock).toContain('padding: 6px 10px');
    expect(summaryBlock).toContain('border-radius: 8px');
    expect(summaryBlock).toContain('font-size: 13px');
    expect(summaryBlock).toContain('font-weight: 500');
    expect(summaryBlock).toContain('line-height: 20px');
    expect(summaryBlock).toContain('white-space: nowrap');

    const selectedSelector = ".summaryChip[aria-pressed='true']";
    expect(css).toContain(selectedSelector);
    const selectedBlock = css.slice(css.indexOf(selectedSelector)).split('}')[0];
    expect(selectedBlock).toContain('border-color: var(--g-color-line-info)');
    expect(selectedBlock).toContain('background: var(--g-color-base-info-light)');
    expect(selectedBlock).toContain('color: var(--g-color-text-info-heavy)');
    expect(selectedBlock).not.toContain('var(--g-color-base-brand)');
    expect(selectedBlock).not.toContain('#fff');

    const footerBlock = block('.tableFooter');
    expect(footerBlock).toContain('border-top: 1px solid var(--g-color-line-generic)');
    expect(footerBlock).toContain('padding: 0 var(--g-spacing-4) var(--g-spacing-4)');
    expect(footerBlock).not.toContain('overflow-x: auto');
    expect(css).not.toContain('.paginationWrap');
  });

  it('restores pagination from URL, syncs page/perPage and resets to page 1 on filters and search', async () => {
    mocks.rules = Array.from({ length: 25 }, (_, index) =>
      makeRule({
        id: index + 1,
        name: `Правило ${String(index + 1).padStart(2, '0')}`,
        priority: (index + 1) * 10,
        isActive: index % 2 === 0,
      }),
    );
    window.history.replaceState(null, '', '#/crm/automation?page=2&perPage=20&other=keep');
    await renderPage();
    await screen.findByText('Правило 21');

    expect(mocks.rulesQuery).toHaveBeenCalledWith(
      expect.objectContaining({ page: 2, perPage: 20 }),
    );
    const pagination = qa('automation-pagination') as HTMLElement;
    const nav = screen.getByRole('navigation', { name: 'Постраничная навигация' });
    expect(pagination).toContainElement(nav);
    expect(screen.getByText('Найдено: 25')).toBeInTheDocument();
    expect(qa('pagination-page-2')).toHaveAttribute('aria-pressed', 'true');
    expect(qa('pagination-page-1')).toHaveAttribute('aria-pressed', 'false');
    expect(qa('pagination-button-next')).toBeDisabled();
    expect(qa('pagination-button-previous')).not.toBeDisabled();

    fireEvent.click(qa('pagination-page-1') as HTMLElement);
    await waitFor(() => {
      expect(mocks.rulesQuery).toHaveBeenCalledWith(
        expect.objectContaining({ page: 1, perPage: 20 }),
      );
    });
    await screen.findByText('Правило 01');
    let params = new URLSearchParams(window.location.hash.split('?')[1]);
    expect(params.get('page')).toBeNull();
    expect(params.get('perPage')).toBe('20');
    expect(params.get('other')).toBe('keep');

    // Возврат на вторую страницу и сброс на page=1 при клике по фильтру статуса.
    fireEvent.click(qa('pagination-button-next') as HTMLElement);
    await screen.findByText('Правило 21');
    params = new URLSearchParams(window.location.hash.split('?')[1]);
    expect(params.get('page')).toBe('2');

    fireEvent.click(screen.getByRole('button', { name: 'Активные: 13' }));
    await waitFor(() => {
      expect(mocks.rulesQuery).toHaveBeenCalledWith(
        expect.objectContaining({ isActive: true, page: 1, perPage: 20 }),
      );
    });
    await screen.findByText('Правило 01');
    params = new URLSearchParams(window.location.hash.split('?')[1]);
    expect(params.get('status')).toBe('active');
    expect(params.get('page')).toBeNull();

    fireEvent.click(screen.getByRole('button', { name: 'Сбросить фильтры' }));
    await waitFor(() => {
      expect(mocks.rulesQuery).toHaveBeenCalledWith(
        expect.objectContaining({ isActive: null, page: 1, perPage: 20 }),
      );
    });
    await screen.findByText('Правило 01');

    // Возврат на page=2 и сброс на page=1 после debounce-поиска.
    fireEvent.click(qa('pagination-page-2') as HTMLElement);
    await screen.findByText('Правило 21');
    params = new URLSearchParams(window.location.hash.split('?')[1]);
    expect(params.get('page')).toBe('2');

    fireEvent.change(inputFor('automation-search'), { target: { value: 'Правило 2' } });
    await waitFor(
      () => {
        expect(mocks.rulesQuery).toHaveBeenCalledWith(
          expect.objectContaining({ search: 'Правило 2', page: 1, perPage: 20 }),
        );
      },
      { timeout: 1500 },
    );
    params = new URLSearchParams(window.location.hash.split('?')[1]);
    expect(params.get('search')).toBe('Правило 2');
    expect(params.get('page')).toBeNull();
  });

  it('uses a single switch+label status control and confirms disabling active rules', async () => {
    mocks.activeMutation.mutate.mockImplementation((_payload, options) => {
      options?.onSuccess?.();
    });
    await renderPage();
    await screen.findByText('Крупная сделка');

    const activeSwitch = qa('automation-rule-toggle-1') as HTMLButtonElement;
    expect(activeSwitch).toHaveAttribute('role', 'switch');
    expect(activeSwitch).toHaveAttribute('aria-checked', 'true');
    expect(activeSwitch).toHaveAttribute('aria-label', 'Выключить правило «Крупная сделка»');
    expect(activeSwitch).not.toHaveAttribute('aria-busy');
    expect(qa('automation-rule-status-1')).toHaveTextContent('Активно');
    // Нет дублирующего бейджа статуса: в контроле ровно один видимый статус.
    const statusControl1 = qa('automation-rule-status-control-1') as HTMLElement;
    expect(statusControl1.querySelectorAll('[data-qa="automation-rule-status-1"]')).toHaveLength(1);
    expect(statusControl1.querySelectorAll('.label, [class*="label"]')).toHaveLength(0);
    expect(screen.getAllByText('Активно')).toHaveLength(1);

    fireEvent.click(activeSwitch);
    expect(screen.getByText('Выключить правило?')).toBeInTheDocument();
    expect(screen.getByText(/перестанет срабатывать на событие «Сделка создана»/)).toBeInTheDocument();
    expect(mocks.activeMutation.mutate).not.toHaveBeenCalled();
    fireEvent.click(screen.getByRole('button', { name: 'Отмена' }));
    expect(mocks.activeMutation.mutate).not.toHaveBeenCalled();

    fireEvent.click(activeSwitch);
    const confirmButtons = screen.getAllByRole('button', { name: 'Выключить' });
    fireEvent.click(confirmButtons[confirmButtons.length - 1]);
    await waitFor(() => {
      expect(mocks.activeMutation.mutate).toHaveBeenCalledWith(
        { id: 1, active: false },
        expect.objectContaining({ onSuccess: expect.any(Function), onError: expect.any(Function) }),
      );
    });
    expect(mocks.notifySuccess).toHaveBeenCalledWith('Правило выключено', 'Крупная сделка');
    await waitFor(() => {
      expect(screen.queryByText('Выключить правило?')).not.toBeInTheDocument();
    });

    const inactiveSwitch = qa('automation-rule-toggle-2') as HTMLButtonElement;
    expect(inactiveSwitch).toHaveAttribute('aria-checked', 'false');
    expect(inactiveSwitch).toHaveAttribute('aria-label', 'Включить правило «Просроченный счёт»');
    fireEvent.click(inactiveSwitch);
    expect(screen.queryByText('Выключить правило?')).not.toBeInTheDocument();
    expect(mocks.activeMutation.mutate).toHaveBeenCalledWith(
      { id: 2, active: true },
      expect.objectContaining({ onSuccess: expect.any(Function) }),
    );
  });

  it('marks the status switch busy while activation is pending', async () => {
    mocks.activeMutation = {
      mutate: vi.fn(),
      isPending: true,
      variables: { id: 1, active: false },
    };
    await renderPage();
    await screen.findByText('Крупная сделка');
    const activeSwitch = qa('automation-rule-toggle-1') as HTMLButtonElement;
    expect(activeSwitch).toHaveAttribute('aria-busy', 'true');
    expect(activeSwitch).toBeDisabled();
    expect(qa('automation-rule-status-control-1')).toHaveAttribute('aria-busy', 'true');
  });

  it('confirms delete and copies with toast and navigation', async () => {
    mocks.deleteMutation.mutate.mockImplementation((_id, options) => options?.onSuccess?.());
    mocks.duplicateMutation.mutate.mockImplementation((_id, options) =>
      options?.onSuccess?.(makeRule({ id: 7, name: 'Крупная сделка (копия)' })),
    );
    await renderPage();
    await screen.findByText('Крупная сделка');

    fireEvent.click(qa('automation-rule-menu-1') as HTMLElement);
    fireEvent.click(await screen.findByText('Копировать'));
    expect(mocks.duplicateMutation.mutate).toHaveBeenCalledWith(
      1,
      expect.objectContaining({ onSuccess: expect.any(Function) }),
    );
    expect(mocks.notifySuccess).toHaveBeenCalledWith(
      'Правило скопировано',
      'Крупная сделка (копия)',
    );
    expect(mocks.navigateToAutomationRule).toHaveBeenCalledWith(7);

    fireEvent.click(qa('automation-rule-menu-1') as HTMLElement);
    fireEvent.click(await screen.findByText('Удалить'));
    expect(screen.getByText('Удалить правило?')).toBeInTheDocument();
    fireEvent.click(screen.getByRole('button', { name: 'Удалить' }));
    await waitFor(() => {
      expect(mocks.deleteMutation.mutate).toHaveBeenCalledWith(
        1,
        expect.objectContaining({ onSuccess: expect.any(Function) }),
      );
    });
    expect(mocks.notifySuccess).toHaveBeenCalledWith('Правило удалено', 'Крупная сделка');
  });

  it('disables mutating actions for manager with RBAC tooltip reason', async () => {
    mocks.roles = ['manager'];
    mocks.permissions = ['crm-automation/rule-test', 'crm-automation/rule-run'];
    await renderPage();
    await screen.findByText('Крупная сделка');

    expect(qa('automation-create')).toBeNull();
    const testButton = qa('automation-rule-test-1') as HTMLButtonElement;
    const runButton = qa('automation-rule-run-1') as HTMLButtonElement;
    const editButton = qa('automation-rule-edit-1') as HTMLButtonElement;
    expect(testButton).not.toBeDisabled();
    expect(runButton).not.toBeDisabled();
    expect(editButton).toBeDisabled();
    expect(editButton.parentElement).toHaveAttribute('title', 'Доступно только администратору');
    expect(qa('automation-rule-actions-1')).toBeNull();

    const switchControl = qa('automation-rule-toggle-1') as HTMLButtonElement;
    expect(switchControl).toBeDisabled();
    expect(switchControl).toHaveAttribute('title', 'Доступно только администратору');
    expect(switchControl.closest('[title]')).toHaveAttribute('title', 'Доступно только администратору');
    const dragButton = qa('automation-priority-1')?.querySelector('button') as HTMLButtonElement;
    expect(dragButton).toBeDisabled();
    // Без права редактирования заголовок — текст, а не ссылка.
    expect(screen.getByText('Крупная сделка')).toBeInTheDocument();
    expect(screen.queryByRole('link', { name: 'Крупная сделка' })).toBeNull();
  });

  it('renders mobile cards with all fields, labeled actions/menu and single status control', async () => {
    mocks.compact = true;
    await renderPage();
    const cards = await screen.findByRole('list', { name: 'Правила автоматизации' });
    expect(cards).toHaveAttribute('data-qa', 'automation-rules-cards');
    expect(screen.queryByRole('table')).not.toBeInTheDocument();
    expect(screen.getByText('Крупная сделка')).toBeInTheDocument();
    expect(screen.getAllByText('Активно')).toHaveLength(1);
    expect(qa('automation-rule-conditions-1')).toHaveTextContent('Без условий');
    expect(qa('automation-rule-actions-count-1')).toHaveTextContent('Действий: 1');
    expect(qa('automation-rule-author-date-1')).toHaveTextContent('Автор: Абрамов Алексей');
    expect(qa('automation-rule-author-date-2')).toHaveTextContent('Изменено: 01.12.2026');

    expect(qa('automation-rule-test-1')).toHaveTextContent('Тест (dry-run)');
    expect(qa('automation-rule-run-1')).toHaveTextContent('Запустить');
    expect(qa('automation-rule-edit-1')).toHaveTextContent('Изменить');
    expect(qa('automation-rule-toggle-1')).toHaveAttribute('role', 'switch');
    expect(qa('automation-rule-menu-1')).toHaveTextContent('Ещё');

    fireEvent.click(qa('automation-rule-expand-1') as HTMLElement);
    expect(qa('automation-rule-detail-1')).toHaveTextContent('Описание правила для проверки');
  });

  it('separates priority drag handle from number badge and disables bounds with reasons', async () => {
    await renderPage();
    await screen.findByText('Крупная сделка');

    const priority1 = qa('automation-priority-1') as HTMLElement;
    const dragHandle = priority1.querySelector('button') as HTMLButtonElement;
    const numberBadge = qa('automation-priority-number-1');
    expect(dragHandle).toBeInTheDocument();
    expect(numberBadge).toHaveTextContent('10');
    expect(dragHandle).not.toContainElement(numberBadge);
    expect(dragHandle).toHaveAttribute('title', 'Приоритет выполнения: меньшее число — раньше');
    expect(numberBadge).toHaveAttribute('title', 'Приоритет выполнения: меньшее число — раньше');

    fireEvent.click(qa('automation-rule-menu-1') as HTMLElement);
    const moveUp = await screen.findByText('Переместить выше');
    expect(moveUp.closest('[role="menuitem"]')).toHaveAttribute('aria-disabled', 'true');
    expect(moveUp.closest('[role="menuitem"]')).toHaveAttribute('title', 'Правило уже первое');
    expect(screen.getByText('Правило уже первое')).toBeInTheDocument();
    expect(screen.getByText('Переместить ниже').closest('[role="menuitem"]')).not.toHaveAttribute(
      'aria-disabled',
      'true',
    );
  });

  it('reorders from keyboard menu with optimistic announcement and focuses handle', async () => {
    await renderPage();
    await screen.findByText('Крупная сделка');

    fireEvent.click(qa('automation-rule-menu-1') as HTMLElement);
    fireEvent.click(await screen.findByText('Переместить ниже'));
    expect(mocks.reorderMutation.mutate).toHaveBeenCalledWith(
      [
        { id: 2, priority: 10 },
        { id: 1, priority: 20 },
      ],
      expect.objectContaining({ onSuccess: expect.any(Function), onError: expect.any(Function) }),
    );
    expect(qa('automation-reorder-announcement')).toHaveTextContent(
      'Правило «Крупная сделка» перемещено на позицию 2 из 2',
    );
    await waitFor(() => {
      const handle = qa('automation-priority-1')?.querySelector('button');
      expect(handle).toHaveFocus();
    });

    const call = mocks.reorderMutation.mutate.mock.calls[0];
    const options = call?.[1] as { onError?: (error: Error) => void };
    act(() => options.onError?.(new Error('Conflict')));
    expect(mocks.notifyError).toHaveBeenCalledWith('Не удалось изменить приоритет', 'Conflict');
    expect(qa('automation-reorder-announcement')).toHaveTextContent('порядок восстановлен');
  });

  it('disables moving the last rule down with a visible reason', async () => {
    await renderPage();
    await screen.findByText('Просроченный счёт');
    fireEvent.click(qa('automation-rule-menu-2') as HTMLElement);
    const moveDown = await screen.findByText('Переместить ниже');
    expect(moveDown.closest('[role="menuitem"]')).toHaveAttribute('title', 'Правило уже последнее');
    expect(screen.getByText('Правило уже последнее')).toBeInTheDocument();
  });

  it('shows loading skeleton, error with retry, first-run empty and filtered empty states', async () => {
    mocks.listState = 'loading';
    const { unmount } = await renderPage();
    expect(qa('automation-rules-loading')).toHaveAttribute('role', 'status');
    unmount();

    mocks.listState = 'error';
    const errorRender = await renderPage();
    expect(await screen.findByText('Не удалось загрузить данные')).toBeInTheDocument();
    expect(screen.getByText('Backend unavailable')).toBeInTheDocument();
    fireEvent.click(screen.getByRole('button', { name: 'Повторить' }));
    expect(mocks.refetch).toHaveBeenCalled();
    errorRender.unmount();

    mocks.listState = 'ok';
    mocks.rules = [];
    const emptyRender = await renderPage();
    expect(await screen.findByText('Правил пока нет')).toBeInTheDocument();
    fireEvent.click(qa('automation-create-empty') as HTMLElement);
    expect(mocks.navigateToNewAutomationRule).toHaveBeenCalled();
    expect(qa('automation-open-templates')).toBeInTheDocument();
    emptyRender.unmount();

    mocks.rules = [makeRule({ entity: 'invoice', event: 'invoice.overdue' })];
    window.history.replaceState(null, '', '#/crm/automation?entity=deal');
    await renderPage();
    expect(await screen.findByText('Ничего не найдено')).toBeInTheDocument();
    fireEvent.click(qa('automation-reset-empty') as HTMLElement);
    await waitFor(() => {
      expect(new URLSearchParams(window.location.hash.split('?')[1]).get('entity')).toBeNull();
    });
  });

  it('opens dry-run drawer, runs test, shows result and closes on Escape', async () => {
    mocks.testMutation.mutate.mockImplementation((_payload, options) => {
      options.onSuccess({
        matched: true,
        skippedReason: null,
        matchedPaths: ['conditions.0'],
        conditionsValid: true,
        conditionsErrors: [],
        plannedActions: [],
      });
    });
    await renderPage();
    await screen.findByText('Крупная сделка');

    const testButton = qa('automation-rule-test-1') as HTMLElement;
    fireEvent.click(testButton);
    expect(await screen.findByRole('heading', { name: /Тест правила «Крупная сделка»/ })).toBeInTheDocument();
    expect(qa('automation-dry-run-empty')).toBeInTheDocument();
    fireEvent.change(inputFor('automation-dry-run-entity-id'), { target: { value: '42' } });
    fireEvent.click(screen.getByRole('button', { name: 'Проверить' }));
    expect(mocks.testMutation.mutate).toHaveBeenCalledWith(
      { id: 1, entityId: 42 },
      expect.objectContaining({ onSuccess: expect.any(Function) }),
    );
    expect(await screen.findByText('Пройденные условия')).toBeInTheDocument();

    fireEvent.click(screen.getByRole('button', { name: 'Закрыть тест правила' }));
    await waitFor(() => {
      expect(screen.queryByRole('heading', { name: /Тест правила/ })).not.toBeInTheDocument();
    });

    fireEvent.click(testButton);
    await screen.findByRole('heading', { name: /Тест правила/ });
    fireEvent.keyDown(document, { key: 'Escape' });
    await waitFor(() => {
      expect(screen.queryByRole('heading', { name: /Тест правила/ })).not.toBeInTheDocument();
    });
  });
});
