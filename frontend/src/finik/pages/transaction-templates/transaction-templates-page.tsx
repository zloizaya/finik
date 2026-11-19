'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import {
  Button,
  Dialog,
  DropdownMenu,
  Icon,
  Select,
  TextInput,
  type DropdownMenuItem,
} from '@gravity-ui/uikit';
import {
  ArrowDown,
  ArrowRight,
  ArrowRightArrowLeft,
  ArrowUp,
  ArrowUpArrowDown,
  ChevronDown,
  ChevronLeft,
  ChevronRight,
  ChevronUp,
  Copy,
  Layers,
  Lock,
  Magnifier,
  Pencil,
  Persons,
  Plus,
  TrashBin,
  TriangleExclamation,
} from '@gravity-ui/icons';
import { ConfirmDialog, FilterBar, PageHeader, SectionLoader } from '../../shared/ui';
import { formatKopecks } from '../../shared/lib/money';
import { notifyError, notifySuccess } from '../../shared/lib/toasts';
import { hashSearchParams } from '../../app/router';
import { MAX_PER_PAGE } from '../../shared/api/pagination';
import {
  TRANSACTION_TEMPLATE_TYPE_LABELS,
  type TransactionTemplate,
  type TransactionTemplateType,
} from '../../entities/transaction-template';
import {
  useApplyTransactionTemplateMutation,
  useCreateTransactionTemplateMutation,
  useDeleteTransactionTemplateMutation,
  useTransactionTemplatesQuery,
  useUpdateTransactionTemplateMutation,
  type ApplyTransactionTemplatePayload,
  type TransactionTemplateAccess,
  type TransactionTemplatePayload,
} from '../../features/transaction-templates/api/transaction-templates-api';
import { useWalletsQuery } from '../../features/wallets/api/wallet-api';
import { useCategoriesQuery } from '../../features/categories/api/category-api';
import { useAuthStore } from '../../features/auth/model/auth-store';
import { useMeQuery } from '../../features/auth/api/auth-api';
import { ApplyTemplateDialog } from '../../features/transaction-templates/ui/apply-template-dialog';
import {
  TemplateFormDialog,
  type TemplateFormMode,
  type TemplateOption,
} from '../../features/transaction-templates/ui/template-form-dialog';
import styles from '../../features/transaction-templates/ui/transaction-templates.module.css';

const PAGE_SIZE = 20;
const SORT_FIELDS = ['updatedAt', 'name', 'amount'] as const;
const SORT_ORDERS = ['asc', 'desc'] as const;

type SortField = (typeof SORT_FIELDS)[number];
type SortOrder = (typeof SORT_ORDERS)[number];
type TypeFilter = '' | TransactionTemplateType;
type AccessFilter = '' | TransactionTemplateAccess;

interface UiFilters {
  q: string;
  type: TypeFilter;
  wallet: string;
  access: AccessFilter;
  sort: SortField;
  order: SortOrder;
  page: number;
  perPage: number;
}

const DEFAULT_FILTERS: UiFilters = {
  q: '',
  type: '',
  wallet: '',
  access: '',
  sort: 'updatedAt',
  order: 'desc',
  page: 1,
  perPage: PAGE_SIZE,
};

function parseType(value: string | null): TypeFilter {
  return value === 'income' || value === 'expense' || value === 'transfer' ? value : '';
}

function parseAccess(value: string | null): AccessFilter {
  return value === 'shared' || value === 'personal' ? value : '';
}

function parseSort(value: string | null): SortField {
  return value === 'name' || value === 'amount' || value === 'updatedAt' ? value : 'updatedAt';
}

function parseOrder(value: string | null): SortOrder {
  return value === 'asc' || value === 'desc' ? value : 'desc';
}

function readFilters(): UiFilters {
  if (typeof window === 'undefined') return DEFAULT_FILTERS;

  const params = hashSearchParams(window.location.hash);
  const page = Number(params.get('page'));
  const perPage = Number(params.get('perPage'));
  const wallet = params.get('wallet') ?? '';

  return {
    q: params.get('q') ?? '',
    type: parseType(params.get('type')),
    wallet: /^\d+$/.test(wallet) ? wallet : '',
    access: parseAccess(params.get('access')),
    sort: parseSort(params.get('sort')),
    order: parseOrder(params.get('order')),
    page: Number.isFinite(page) && page > 0 ? page : 1,
    perPage: [20, 50, 100].includes(perPage) ? perPage : PAGE_SIZE,
  };
}

function useUrlFilters() {
  const [filters, setFilters] = useState<UiFilters>(readFilters);

  useEffect(() => {
    const onHashChange = () => setFilters(readFilters());
    window.addEventListener('hashchange', onHashChange);
    return () => window.removeEventListener('hashchange', onHashChange);
  }, []);

  const update = useCallback((patch: Partial<UiFilters>, mode: 'push' | 'replace' = 'replace') => {
    const next = { ...readFilters(), ...patch };
    const params = new URLSearchParams();

    if (next.q) params.set('q', next.q);
    if (next.type) params.set('type', next.type);
    if (next.wallet) params.set('wallet', next.wallet);
    if (next.access) params.set('access', next.access);
    if (next.sort !== DEFAULT_FILTERS.sort || next.order !== DEFAULT_FILTERS.order) {
      params.set('sort', next.sort);
      params.set('order', next.order);
    }
    if (next.page > 1) params.set('page', String(next.page));
    if (next.perPage !== PAGE_SIZE) params.set('perPage', String(next.perPage));

    const query = params.toString();
    const hash = `#/transaction-templates${query ? `?${query}` : ''}`;
    window.history[mode === 'push' ? 'pushState' : 'replaceState'](null, '', hash);
    window.dispatchEvent(new HashChangeEvent('hashchange'));
  }, []);

  return { filters, update };
}

function templatePayload(template: TransactionTemplate, isShared = template.isShared): TransactionTemplatePayload {
  return {
    name: template.name,
    type: template.type,
    walletId: template.walletId,
    toWalletId: template.toWalletId,
    categoryId: template.categoryId,
    counterpartyId: template.counterpartyId,
    projectId: template.projectId,
    amount: template.amount,
    description: template.description,
    vatRate: template.vatRate,
    vatIncluded: template.vatIncluded,
    legalEntityId: template.legalEntityId,
    isShared,
  };
}

function formatVat(template: TransactionTemplate): string {
  if (template.vatRate === null) return '—';
  if (template.vatRate === 0) return 'Без НДС';
  return `${template.vatRate}%${template.vatIncluded ? ' вкл.' : ''}`;
}

function TypeBadge({ type }: { type: TransactionTemplateType }) {
  const IconComponent = type === 'income' ? ArrowDown : type === 'expense' ? ArrowUp : ArrowRightArrowLeft;
  return (
    <span className={`${styles.badge} ${styles[`type_${type}`]}`}>
      <IconComponent width={14} height={14} aria-hidden />
      {TRANSACTION_TEMPLATE_TYPE_LABELS[type]}
    </span>
  );
}

function AccessBadge({ shared }: { shared: boolean }) {
  const IconComponent = shared ? Persons : Lock;
  return (
    <span className={`${styles.badge} ${shared ? styles.accessShared : styles.accessPersonal}`}>
      <IconComponent width={14} height={14} aria-hidden />
      {shared ? 'Общий' : 'Личный'}
    </span>
  );
}

function paginationItems(current: number, pages: number): Array<number | 'gap'> {
  if (pages <= 7) return Array.from({ length: pages }, (_, index) => index + 1);
  const items: Array<number | 'gap'> = [1];
  if (current > 3) items.push('gap');
  for (let page = Math.max(2, current - 1); page <= Math.min(pages - 1, current + 1); page += 1) {
    items.push(page);
  }
  if (current < pages - 2) items.push('gap');
  items.push(pages);
  return items;
}

function sortLabel(sort: SortField, order: SortOrder): string {
  if (sort === 'name') return order === 'asc' ? 'Название: А–Я' : 'Название: Я–А';
  if (sort === 'amount') return order === 'asc' ? 'Сумма: по возрастанию' : 'Сумма: по убыванию';
  return order === 'asc' ? 'Изменены: сначала старые' : 'Изменены: сначала новые';
}

export function TransactionTemplatesPage() {
  const { filters, update } = useUrlFilters();
  const [searchDraft, setSearchDraft] = useState(filters.q);
  const [suggestionsOpen, setSuggestionsOpen] = useState(false);
  const [activeSuggestion, setActiveSuggestion] = useState(-1);
  const searchRef = useRef<HTMLInputElement>(null);

  const userId = useAuthStore((state) => state.userId);
  const sessionActive = useAuthStore((state) => state.sessionActive);
  const meQuery = useMeQuery(sessionActive);
  const roles = meQuery.data?.roles ?? [];
  const isAdmin = roles.includes('admin');
  const isOwner = roles.includes('owner') && !isAdmin;
  const canCreate = !isOwner;
  const canShare = isAdmin || roles.includes('manager');

  const [formOpen, setFormOpen] = useState(false);
  const [formMode, setFormMode] = useState<TemplateFormMode>('create');
  const [editingTemplate, setEditingTemplate] = useState<TransactionTemplate | null>(null);

  const [applyTemplate, setApplyTemplate] = useState<TransactionTemplate | null>(null);
  const [applyError, setApplyError] = useState<string | null>(null);
  const [deleteTarget, setDeleteTarget] = useState<TransactionTemplate | null>(null);
  const [shareTarget, setShareTarget] = useState<TransactionTemplate | null>(null);

  const [quickOpen, setQuickOpen] = useState(false);
  const [quickSearch, setQuickSearch] = useState('');

  const query = useTransactionTemplatesQuery({
    search: filters.q,
    type: filters.type || null,
    walletId: filters.wallet ? Number(filters.wallet) : null,
    access: filters.access || null,
    sort: filters.sort,
    order: filters.order,
    page: filters.page,
    perPage: filters.perPage,
  });
  const suggestions = useTransactionTemplatesQuery(
    { search: searchDraft.trim(), page: 1, perPage: 6 },
    { enabled: suggestionsOpen && searchDraft.trim().length >= 2 },
  );
  const quickQuery = useTransactionTemplatesQuery(
    { search: quickSearch.trim(), page: 1, perPage: 20 },
    { enabled: quickOpen },
  );

  const wallets = useWalletsQuery();
  const categories = useCategoriesQuery();
  const create = useCreateTransactionTemplateMutation();
  const updateTemplate = useUpdateTransactionTemplateMutation();
  const remove = useDeleteTransactionTemplateMutation();
  const apply = useApplyTransactionTemplateMutation();

  useEffect(() => {
    const frame = window.requestAnimationFrame(() => setSearchDraft(filters.q));
    return () => window.cancelAnimationFrame(frame);
  }, [filters.q]);

  useEffect(() => {
    if (searchDraft === filters.q) return;
    const nextQuery = searchDraft.trim();
    if (nextQuery.length === 1) return;
    const timer = window.setTimeout(() => update({ q: nextQuery, page: 1 }, 'replace'), 300);
    return () => window.clearTimeout(timer);
  }, [searchDraft, filters.q, update]);

  useEffect(() => {
    if (!query.data) return;
    const pages = Math.max(1, Math.ceil(query.data.total / filters.perPage));
    if (filters.page > pages) update({ page: pages }, 'replace');
  }, [query.data, filters.page, filters.perPage, update]);

  useEffect(() => {
    const onKeyDown = (event: KeyboardEvent) => {
      const target = event.target as HTMLElement | null;
      const typing =
        target instanceof HTMLInputElement ||
        target instanceof HTMLTextAreaElement ||
        target instanceof HTMLSelectElement ||
        target?.isContentEditable;
      if (typing || event.metaKey || event.ctrlKey || event.altKey) return;

      if (event.key === '/') {
        event.preventDefault();
        searchRef.current?.focus();
      } else if (event.key.toLowerCase() === 'n' && canCreate) {
        event.preventDefault();
        setFormMode('create');
        setEditingTemplate(null);
        setFormOpen(true);
      } else if (event.key.toLowerCase() === 'o') {
        event.preventDefault();
        setQuickOpen(true);
      }
    };

    window.addEventListener('keydown', onKeyDown);
    return () => window.removeEventListener('keydown', onKeyDown);
  }, [canCreate]);

  const walletOptions = useMemo<TemplateOption[]>(
    () => (wallets.data?.items ?? []).map((wallet) => ({ value: String(wallet.id), content: wallet.name })),
    [wallets.data],
  );
  const categoryOptions = useMemo<TemplateOption[]>(
    () => (categories.data?.items ?? []).map((category) => ({ value: String(category.id), content: category.name })),
    [categories.data],
  );

  const hasFilters = Boolean(filters.q || filters.type || filters.wallet || filters.access);
  const suggestionItems = suggestions.data?.items ?? [];

  const clearFilters = () => {
    setSearchDraft('');
    update({ ...DEFAULT_FILTERS }, 'push');
  };

  const openCreate = () => {
    setFormMode('create');
    setEditingTemplate(null);
    setFormOpen(true);
  };

  const openEdit = (template: TransactionTemplate) => {
    setFormMode('edit');
    setEditingTemplate(template);
    setFormOpen(true);
  };

  const openDuplicate = (template: TransactionTemplate) => {
    setFormMode('duplicate');
    setEditingTemplate(template);
    setFormOpen(true);
  };

  const selectSuggestion = (template: TransactionTemplate) => {
    setSearchDraft(template.name);
    update({ q: template.name, page: 1 }, 'replace');
    setSuggestionsOpen(false);
    setActiveSuggestion(-1);
  };

  const submitForm = (payload: TransactionTemplatePayload) => {
    if (formMode === 'edit' && editingTemplate) {
      updateTemplate.mutate(
        { id: editingTemplate.id, payload },
        {
          onSuccess: () => {
            setFormOpen(false);
            notifySuccess('Шаблон сохранён');
          },
          onError: (error) => notifyError('Не удалось сохранить шаблон', error.message),
        },
      );
      return;
    }

    create.mutate(payload, {
      onSuccess: () => {
        setFormOpen(false);
        notifySuccess(formMode === 'duplicate' ? 'Шаблон дублирован' : 'Шаблон создан');
      },
      onError: (error) => notifyError('Не удалось создать шаблон', error.message),
    });
  };

  const setShared = (template: TransactionTemplate, isShared: boolean) => {
    updateTemplate.mutate(
      { id: template.id, payload: templatePayload(template, isShared) },
      {
        onSuccess: () => {
          setShareTarget(null);
          notifySuccess(isShared ? 'Шаблон доступен всем сотрудникам' : 'Шаблон теперь личный');
        },
        onError: (error) => notifyError('Не удалось изменить доступ', error.message),
      },
    );
  };

  const submitApply = (payload: ApplyTransactionTemplatePayload) => {
    if (!applyTemplate) return;
    setApplyError(null);
    apply.mutate(
      { id: applyTemplate.id, payload },
      {
        onSuccess: () => {
          setApplyTemplate(null);
          setApplyError(null);
          notifySuccess('Операция создана');
        },
        onError: (error) => {
          setApplyError(error.message);
          notifyError('Не удалось создать операцию', error.message);
        },
      },
    );
  };

  const confirmDelete = () => {
    if (!deleteTarget) return;
    remove.mutate(deleteTarget.id, {
      onSuccess: () => {
        setDeleteTarget(null);
        notifySuccess('Шаблон удалён');
      },
      onError: (error) => notifyError('Не удалось удалить шаблон', error.message),
    });
  };

  const changeSort = (field: SortField) => {
    if (filters.sort === field) {
      update({ order: filters.order === 'asc' ? 'desc' : 'asc', page: 1 }, 'push');
      return;
    }
    update({ sort: field, order: field === 'name' ? 'asc' : 'desc', page: 1 }, 'push');
  };

  const sortItems: DropdownMenuItem[] = [
    { text: 'Название: А–Я', action: () => update({ sort: 'name', order: 'asc', page: 1 }, 'push') },
    { text: 'Название: Я–А', action: () => update({ sort: 'name', order: 'desc', page: 1 }, 'push') },
    { text: 'Сумма: по возрастанию', action: () => update({ sort: 'amount', order: 'asc', page: 1 }, 'push') },
    { text: 'Сумма: по убыванию', action: () => update({ sort: 'amount', order: 'desc', page: 1 }, 'push') },
    {
      text: 'Изменены: сначала новые',
      action: () => update({ sort: 'updatedAt', order: 'desc', page: 1 }, 'push'),
    },
    {
      text: 'Изменены: сначала старые',
      action: () => update({ sort: 'updatedAt', order: 'asc', page: 1 }, 'push'),
    },
  ];

  const items = query.data?.items ?? [];
  const total = query.data?.total ?? 0;
  const pages = Math.max(1, Math.ceil(total / filters.perPage));
  const canManageTemplate = (template: TransactionTemplate) =>
    !isOwner && (isAdmin || (userId !== null && template.createdBy === Number(userId)));

  const renderMenu = (template: TransactionTemplate) => {
    const menuItems: DropdownMenuItem[] = [];
    if (canManageTemplate(template)) {
      menuItems.push({
        action: () => openEdit(template),
        text: 'Редактировать',
        iconStart: <Icon data={Pencil} size={16} />,
      });
    }
    if (canCreate) {
      menuItems.push({
        action: () => openDuplicate(template),
        text: 'Дублировать',
        iconStart: <Icon data={Copy} size={16} />,
      });
    }
    if (canManageTemplate(template) && canShare) {
      menuItems.push({
        action: () => {
          if (template.isShared) setShareTarget(template);
          else setShared(template, true);
        },
        text: template.isShared ? 'Сделать личным' : 'Сделать общим',
        iconStart: <Icon data={Persons} size={16} />,
      });
    }
    if (canManageTemplate(template)) {
      menuItems.push({
        action: () => setDeleteTarget(template),
        text: 'Удалить',
        theme: 'danger',
        iconStart: <Icon data={TrashBin} size={16} />,
      });
    }

    if (menuItems.length === 0) return null;
    return (
      <DropdownMenu
        aria-label={`Действия с шаблоном «${template.name}»`}
        items={menuItems}
        size="s"
      />
    );
  };

  const openApply = (template: TransactionTemplate) => {
    setApplyError(null);
    setApplyTemplate(template);
  };

  return (
    <div className={styles.page}>
      <PageHeader
        title="Шаблоны операций"
        subtitle="Повторяющиеся доходы, расходы и переводы — в один клик"
        actions={
          <>
            <Button view="outlined" onClick={() => setQuickOpen(true)} title="Клавиша O">
              <ArrowRight width={16} height={16} aria-hidden />
              Создать операцию
            </Button>
            {canCreate ? (
              <Button view="action" onClick={openCreate} title="Клавиша N" qa="transaction-template-create">
                <Plus width={16} height={16} aria-hidden />
                Новый шаблон
              </Button>
            ) : null}
          </>
        }
      />

      {isOwner ? (
        <div className={styles.readOnlyBanner} role="status">
          <span className={styles.readOnlyIcon} aria-hidden>
            <Lock width={16} height={16} />
          </span>
          <span>Только просмотр. Вы можете применять шаблоны, но не изменять их.</span>
        </div>
      ) : null}

      <FilterBar>
        <div className={styles.filterPanel}>
          <div className={styles.searchWrap}>
            <TextInput
              controlRef={searchRef}
              id="transaction-template-search"
              size="m"
              placeholder="Название или описание"
              aria-label="Поиск шаблонов"
              value={searchDraft}
              onUpdate={(value) => {
                setSearchDraft(value);
                setActiveSuggestion(-1);
              }}
              onKeyDown={(event) => {
                if (event.key === 'ArrowDown' && suggestionItems.length > 0) {
                  event.preventDefault();
                  setSuggestionsOpen(true);
                  setActiveSuggestion((current) => Math.min(current + 1, suggestionItems.length - 1));
                } else if (event.key === 'ArrowUp' && suggestionItems.length > 0) {
                  event.preventDefault();
                  setActiveSuggestion((current) => Math.max(current - 1, 0));
                } else if (event.key === 'Enter' && activeSuggestion >= 0 && suggestionItems[activeSuggestion]) {
                  event.preventDefault();
                  selectSuggestion(suggestionItems[activeSuggestion]);
                } else if (event.key === 'Escape') {
                  setSuggestionsOpen(false);
                  setActiveSuggestion(-1);
                }
              }}
              hasClear
              startContent={<Icon data={Magnifier} size={16} />}
              onFocus={() => setSuggestionsOpen(true)}
              onBlur={() => window.setTimeout(() => setSuggestionsOpen(false), 120)}
              aria-expanded={suggestionsOpen && searchDraft.trim().length >= 2}
              aria-controls="transaction-template-suggestions"
              aria-autocomplete="list"
              aria-activedescendant={
                activeSuggestion >= 0 ? `transaction-template-suggestion-${suggestionItems[activeSuggestion]?.id}` : undefined
              }
              qa="transaction-template-search"
            />
            {suggestionsOpen && searchDraft.trim().length >= 2 ? (
              <div
                id="transaction-template-suggestions"
                className={styles.suggestions}
                role="listbox"
                aria-label="Подсказки поиска"
              >
                {suggestions.isFetching && suggestionItems.length === 0 ? (
                  <div className={styles.suggestionEmpty}>Ищем шаблоны…</div>
                ) : null}
                {!suggestions.isFetching && suggestionItems.length === 0 ? (
                  <div className={styles.suggestionEmpty}>Ничего не найдено</div>
                ) : null}
                {suggestionItems.map((template, index) => (
                  <button
                    id={`transaction-template-suggestion-${template.id}`}
                    key={template.id}
                    type="button"
                    role="option"
                    aria-selected={index === activeSuggestion}
                    className={`${styles.suggestion} ${index === activeSuggestion ? styles.suggestionActive : ''}`}
                    onMouseEnter={() => setActiveSuggestion(index)}
                    onMouseDown={(event) => event.preventDefault()}
                    onClick={() => selectSuggestion(template)}
                  >
                    <span className={styles.suggestionMain}>
                      <span className={styles.suggestionName}>{template.name}</span>
                      <span className={styles.suggestionMeta}>
                        {TRANSACTION_TEMPLATE_TYPE_LABELS[template.type]}
                        {template.amount !== null ? ` · ${formatKopecks(template.amount)}` : ''}
                        {template.walletName ? ` · ${template.walletName}` : ''}
                      </span>
                    </span>
                  </button>
                ))}
              </div>
            ) : null}
          </div>

          <div className={styles.filters}>
            <Select
              label="Тип"
              size="m"
              width={160}
              value={[filters.type || 'all']}
              options={[
                { value: 'all', content: 'Все типы' },
                ...Object.entries(TRANSACTION_TEMPLATE_TYPE_LABELS).map(([value, content]) => ({
                  value,
                  content,
                })),
              ]}
              onUpdate={(values) => {
                const value = values[0] ?? 'all';
                update({ type: value === 'all' ? '' : (value as TransactionTemplateType), page: 1 }, 'push');
              }}
            />
            <Select
              label="Кошелёк"
              size="m"
              width={200}
              value={[filters.wallet || 'all']}
              options={[{ value: 'all', content: 'Все кошельки' }, ...walletOptions]}
              onUpdate={(values) => {
                const value = values[0] ?? 'all';
                update({ wallet: value === 'all' ? '' : value, page: 1 }, 'push');
              }}
            />
            <Select
              label="Доступ"
              size="m"
              width={180}
              value={[filters.access || 'all']}
              options={[
                { value: 'all', content: 'Все шаблоны' },
                { value: 'shared', content: 'Общие' },
                { value: 'personal', content: 'Мои' },
              ]}
              onUpdate={(values) => {
                const value = values[0] ?? 'all';
                update({ access: value === 'all' ? '' : (value as TransactionTemplateAccess), page: 1 }, 'push');
              }}
            />
          </div>

          {hasFilters ? (
            <Button view="flat" onClick={clearFilters} className={styles.clearFilters}>
              Сбросить фильтры
            </Button>
          ) : null}
        </div>
      </FilterBar>

      {hasFilters ? (
        <div className={styles.chips} aria-label="Активные фильтры">
          {filters.q ? (
            <span className={styles.chip}>
              Поиск: {filters.q}
              <button
                type="button"
                className={styles.chipRemove}
                aria-label="Очистить поиск"
                onClick={() => {
                  setSearchDraft('');
                  update({ q: '', page: 1 }, 'push');
                }}
              >
                ×
              </button>
            </span>
          ) : null}
          {filters.type ? (
            <span className={styles.chip}>
              Тип: {TRANSACTION_TEMPLATE_TYPE_LABELS[filters.type]}
              <button
                type="button"
                className={styles.chipRemove}
                aria-label="Убрать фильтр по типу"
                onClick={() => update({ type: '', page: 1 }, 'push')}
              >
                ×
              </button>
            </span>
          ) : null}
          {filters.wallet ? (
            <span className={styles.chip}>
              Кошелёк: {walletOptions.find((option) => option.value === filters.wallet)?.content ?? filters.wallet}
              <button
                type="button"
                className={styles.chipRemove}
                aria-label="Убрать фильтр по кошельку"
                onClick={() => update({ wallet: '', page: 1 }, 'push')}
              >
                ×
              </button>
            </span>
          ) : null}
          {filters.access ? (
            <span className={styles.chip}>
              Доступ: {filters.access === 'shared' ? 'Общие' : 'Мои'}
              <button
                type="button"
                className={styles.chipRemove}
                aria-label="Убрать фильтр по доступу"
                onClick={() => update({ access: '', page: 1 }, 'push')}
              >
                ×
              </button>
            </span>
          ) : null}
          <button type="button" className={styles.resetLink} onClick={clearFilters}>
            Сбросить всё
          </button>
        </div>
      ) : null}

      <div className={styles.metaRow}>
        <span className={styles.resultCount} aria-live="polite">
          {hasFilters ? `Найдено ${total} из ${total}` : `Всего ${total}`}
        </span>
        <DropdownMenu
          items={sortItems}
          renderSwitcher={(props) => (
            <Button {...props} view="flat" size="s" className={styles.sortButton}>
              <ArrowUpArrowDown width={16} height={16} aria-hidden />
              Сортировка: {sortLabel(filters.sort, filters.order)}
              <ChevronDown width={14} height={14} aria-hidden />
            </Button>
          )}
        />
      </div>

      {query.isError && query.data ? (
        <div className={styles.staleBanner} role="alert">
          <TriangleExclamation width={16} height={16} aria-hidden />
          <span>Не удалось обновить список. Показаны предыдущие данные.</span>
          <Button view="flat" size="s" onClick={() => void query.refetch()}>
            Повторить
          </Button>
        </div>
      ) : null}

      {query.isLoading ? (
        <div className={styles.tableSurface} aria-busy="true" aria-label="Загружаем шаблоны">
          <table className={styles.table}>
            <thead>
              <tr>
                <th scope="col">Название и описание</th>
                <th scope="col">Тип</th>
                <th scope="col">Кошелёк</th>
                <th scope="col">Категория</th>
                <th scope="col" className={styles.alignRight}>Сумма</th>
                <th scope="col">НДС</th>
                <th scope="col">Доступ</th>
                <th scope="col">Действия</th>
              </tr>
            </thead>
            <tbody>
              {Array.from({ length: 8 }, (_, index) => (
                <tr key={index} className={styles.skeletonRow}>
                  <td><span className={`${styles.skeleton} ${styles.skeletonName}`} /></td>
                  <td><span className={`${styles.skeleton} ${styles.skeletonBadge}`} /></td>
                  <td><span className={`${styles.skeleton} ${styles.skeletonText}`} /></td>
                  <td><span className={`${styles.skeleton} ${styles.skeletonText}`} /></td>
                  <td><span className={`${styles.skeleton} ${styles.skeletonAmount}`} /></td>
                  <td><span className={`${styles.skeleton} ${styles.skeletonVat}`} /></td>
                  <td><span className={`${styles.skeleton} ${styles.skeletonBadge}`} /></td>
                  <td><span className={`${styles.skeleton} ${styles.skeletonAction}`} /></td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      ) : query.isError && !query.data ? (
        <div className={styles.errorCard} role="alert">
          <TriangleExclamation width={40} height={40} className={styles.errorIcon} aria-hidden />
          <h2 className={styles.errorTitle}>Не удалось загрузить шаблоны</h2>
          <p className={styles.errorText}>{query.error.message}</p>
          <div className={styles.emptyActions}>
            <Button view="action" onClick={() => void query.refetch()}>
              Повторить
            </Button>
            <Button view="outlined" onClick={() => window.location.reload()}>
              Обновить страницу
            </Button>
          </div>
        </div>
      ) : items.length === 0 ? (
        <div className={styles.empty} role="status">
          <div className={styles.emptyIcon} aria-hidden>
            {hasFilters ? <Magnifier width={40} height={40} /> : <Layers width={40} height={40} />}
          </div>
          <h2 className={styles.emptyTitle}>{hasFilters ? 'Ничего не найдено' : 'Шаблонов пока нет'}</h2>
          <p className={styles.emptyText}>
            {hasFilters
              ? 'Измените запрос или сбросьте фильтры, чтобы увидеть все шаблоны.'
              : 'Создайте шаблон, чтобы не заполнять повторяющиеся операции с нуля.'}
          </p>
          <div className={styles.emptyActions}>
            {hasFilters ? (
              <>
                <Button view="action" onClick={clearFilters}>
                  Сбросить фильтры
                </Button>
                <Button
                  view="outlined"
                  onClick={() => {
                    setSearchDraft('');
                    update({ q: '', page: 1 }, 'push');
                  }}
                >
                  Очистить поиск
                </Button>
              </>
            ) : canCreate ? (
              <Button view="action" onClick={openCreate}>
                <Plus width={16} height={16} aria-hidden />
                Создать шаблон
              </Button>
            ) : null}
          </div>
        </div>
      ) : (
        <>
          <div className={styles.tableSurface} id="transaction-templates-list" tabIndex={-1}>
            <table className={styles.table}>
              <caption className={styles.srOnly}>Список шаблонов операций</caption>
              <thead>
                <tr>
                  <th
                    scope="col"
                    aria-sort={
                      filters.sort === 'name'
                        ? filters.order === 'asc'
                          ? 'ascending'
                          : 'descending'
                        : 'none'
                    }
                  >
                    <button type="button" className={styles.sortHeader} onClick={() => changeSort('name')}>
                      Название и описание
                      {filters.sort === 'name' ? (
                        filters.order === 'asc' ? <ChevronUp width={14} height={14} aria-hidden /> : <ChevronDown width={14} height={14} aria-hidden />
                      ) : null}
                    </button>
                  </th>
                  <th scope="col">Тип</th>
                  <th scope="col">Кошелёк</th>
                  <th scope="col">Категория</th>
                  <th
                    scope="col"
                    className={styles.alignRight}
                    aria-sort={
                      filters.sort === 'amount'
                        ? filters.order === 'asc'
                          ? 'ascending'
                          : 'descending'
                        : 'none'
                    }
                  >
                    <button type="button" className={`${styles.sortHeader} ${styles.sortHeaderRight}`} onClick={() => changeSort('amount')}>
                      Сумма
                      {filters.sort === 'amount' ? (
                        filters.order === 'asc' ? <ChevronUp width={14} height={14} aria-hidden /> : <ChevronDown width={14} height={14} aria-hidden />
                      ) : null}
                    </button>
                  </th>
                  <th scope="col">НДС</th>
                  <th scope="col">Доступ</th>
                  <th scope="col">Действия</th>
                </tr>
              </thead>
              <tbody>
                {items.map((template) => (
                  <tr key={template.id} tabIndex={-1}>
                    <td className={styles.nameCell}>
                      <div className={styles.name}>{template.name}</div>
                      {template.description ? <div className={styles.description}>{template.description}</div> : null}
                    </td>
                    <td><TypeBadge type={template.type} /></td>
                    <td>
                      {template.walletName ? (
                        <div className={styles.walletCell}>
                          <span>{template.walletName}</span>
                          {template.toWalletName ? <span className={styles.walletSub}>→ {template.toWalletName}</span> : null}
                        </div>
                      ) : (
                        <span className={styles.muted}>—</span>
                      )}
                    </td>
                    <td>{template.categoryName ?? <span className={styles.muted}>—</span>}</td>
                    <td className={`${styles.amount} ${styles.alignRight}`}>
                      {template.amount !== null ? formatKopecks(template.amount) : '—'}
                    </td>
                    <td><span className={styles.vat}>{formatVat(template)}</span></td>
                    <td><AccessBadge shared={template.isShared} /></td>
                    <td>
                      <div className={styles.rowActions}>
                        <Button view="outlined" size="s" onClick={() => openApply(template)} qa={`transaction-template-apply-${template.id}`}>
                          Применить
                        </Button>
                        {renderMenu(template)}
                      </div>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>

          <div className={styles.cards}>
            {items.map((template) => (
              <article key={template.id} className={styles.card} aria-label={template.name}>
                <div className={styles.cardTop}>
                  <div className={styles.cardBadges}>
                    <TypeBadge type={template.type} />
                    <AccessBadge shared={template.isShared} />
                  </div>
                  <div className={styles.cardAmount}>
                    {template.amount !== null ? formatKopecks(template.amount) : '—'}
                  </div>
                </div>
                <h2 className={styles.cardName}>{template.name}</h2>
                {template.description ? <p className={styles.cardDescription}>{template.description}</p> : null}
                <dl className={styles.cardMeta}>
                  <div>
                    <dt>Кошелёк</dt>
                    <dd>
                      {template.walletName ?? '—'}
                      {template.toWalletName ? ` → ${template.toWalletName}` : ''}
                    </dd>
                  </div>
                  <div>
                    <dt>Категория</dt>
                    <dd>{template.categoryName ?? '—'}</dd>
                  </div>
                  <div>
                    <dt>НДС</dt>
                    <dd>{formatVat(template)}</dd>
                  </div>
                </dl>
                <div className={styles.cardActions}>
                  <Button view="action" onClick={() => openApply(template)}>
                    Применить
                  </Button>
                  {renderMenu(template)}
                </div>
              </article>
            ))}
          </div>

          <nav className={styles.pagination} aria-label="Пагинация шаблонов">
            <span className={styles.paginationInfo}>
              {total === 0 ? '0 шаблонов' : `${(filters.page - 1) * filters.perPage + 1}–${Math.min(filters.page * filters.perPage, total)} из ${total}`}
            </span>
            <div className={styles.paginationControls}>
              <Select
                size="s"
                width={110}
                value={[String(filters.perPage)]}
                options={[20, 50, 100].map((size) => ({ value: String(size), content: `${size} / стр.` }))}
                onUpdate={(values) => {
                  const perPage = Number(values[0]);
                  update({ perPage: perPage || PAGE_SIZE, page: 1 }, 'push');
                }}
                aria-label="Строк на странице"
              />
              <div className={styles.pageButtons}>
                <Button
                  view="flat"
                  size="s"
                  disabled={filters.page <= 1}
                  aria-label="Предыдущая страница"
                  onClick={() => update({ page: Math.max(1, filters.page - 1) }, 'push')}
                >
                  <ChevronLeft width={16} height={16} />
                </Button>
                {paginationItems(filters.page, pages).map((item, index) =>
                  item === 'gap' ? (
                    <span key={`gap-${index}`} className={styles.pageGap} aria-hidden>
                      …
                    </span>
                  ) : (
                    <Button
                      key={item}
                      view={item === filters.page ? 'normal' : 'flat'}
                      size="s"
                      aria-label={`Страница ${item}`}
                      aria-current={item === filters.page ? 'page' : undefined}
                      className={item === filters.page ? styles.pageActive : undefined}
                      onClick={() => update({ page: item }, 'push')}
                    >
                      {item}
                    </Button>
                  ),
                )}
                <Button
                  view="flat"
                  size="s"
                  disabled={filters.page >= pages}
                  aria-label="Следующая страница"
                  onClick={() => update({ page: Math.min(pages, filters.page + 1) }, 'push')}
                >
                  <ChevronRight width={16} height={16} />
                </Button>
              </div>
            </div>
          </nav>
        </>
      )}

      <TemplateFormDialog
        key={`${formMode}-${formOpen ? 'open' : 'closed'}-${editingTemplate?.id ?? 'new'}-${editingTemplate?.updatedAt ?? ''}`}
        open={formOpen}
        mode={formMode}
        template={editingTemplate}
        walletOptions={walletOptions}
        categoryOptions={categoryOptions}
        canShare={canShare}
        loading={create.isPending || updateTemplate.isPending}
        onClose={() => setFormOpen(false)}
        onSubmit={submitForm}
      />

      <ApplyTemplateDialog
        key={`${applyTemplate?.id ?? 'none'}-${applyTemplate?.updatedAt ?? ''}`}
        open={applyTemplate !== null}
        template={applyTemplate}
        walletOptions={walletOptions}
        categoryOptions={categoryOptions}
        loading={apply.isPending}
        error={applyError}
        onClose={() => {
          setApplyTemplate(null);
          setApplyError(null);
        }}
        onSubmit={submitApply}
      />

      <ConfirmDialog
        open={deleteTarget !== null}
        title="Удалить шаблон?"
        message={
          deleteTarget
            ? `Шаблон «${deleteTarget.name}» будет удалён. Уже созданные операции не изменятся. Это действие нельзя отменить.`
            : ''
        }
        confirmLabel="Удалить"
        cancelLabel="Отмена"
        danger
        loading={remove.isPending}
        onConfirm={confirmDelete}
        onClose={() => setDeleteTarget(null)}
      />

      <ConfirmDialog
        open={shareTarget !== null}
        title="Сделать шаблон личным?"
        message={
          shareTarget
            ? `Шаблон «${shareTarget.name}» исчезнет у остальных сотрудников. Уже созданные операции не изменятся.`
            : ''
        }
        confirmLabel="Сделать личным"
        cancelLabel="Отмена"
        loading={updateTemplate.isPending}
        onConfirm={() => {
          if (shareTarget) setShared(shareTarget, false);
        }}
        onClose={() => setShareTarget(null)}
      />

      <Dialog open={quickOpen} onClose={() => setQuickOpen(false)} size="m" aria-label="Создать операцию из шаблона">
        <Dialog.Header caption="Создать операцию из шаблона" />
        <Dialog.Body>
          <div className={styles.quickEditor}>
            <TextInput
              label="Поиск"
              value={quickSearch}
              onUpdate={setQuickSearch}
              hasClear
              startContent={<Icon data={Magnifier} size={16} />}
            />
            {quickQuery.isLoading ? <SectionLoader label="Загружаем шаблоны…" /> : null}
            {quickQuery.isError ? <span className={styles.formError}>Не удалось загрузить шаблоны. Попробуйте ещё раз.</span> : null}
            {!quickQuery.isLoading && !quickQuery.isError && (quickQuery.data?.items.length ?? 0) === 0 ? (
              <span className={styles.muted}>Шаблонов не найдено.</span>
            ) : null}
            <div className={styles.quickList}>
              {(quickQuery.data?.items ?? []).map((template) => (
                <button
                  key={template.id}
                  type="button"
                  className={styles.quickItem}
                  onClick={() => {
                    setQuickOpen(false);
                    setQuickSearch('');
                    openApply(template);
                  }}
                >
                  <span className={styles.quickItemMain}>
                    <span className={styles.suggestionName}>{template.name}</span>
                    <span className={styles.suggestionMeta}>
                      {TRANSACTION_TEMPLATE_TYPE_LABELS[template.type]}
                      {template.walletName ? ` · ${template.walletName}` : ''}
                      {template.amount !== null ? ` · ${formatKopecks(template.amount)}` : ''}
                    </span>
                  </span>
                  <ChevronRight width={16} height={16} aria-hidden />
                </button>
              ))}
            </div>
          </div>
        </Dialog.Body>
        <Dialog.Footer onClickButtonCancel={() => setQuickOpen(false)} textButtonCancel="Закрыть" />
      </Dialog>
    </div>
  );
}
