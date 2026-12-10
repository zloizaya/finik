'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useCallback, useEffect, useMemo, useState } from 'react';
import { useQueryClient } from '@tanstack/react-query';
import {
  Button,
  Checkbox,
  Icon,
  Label,
  Select,
  TextInput,
} from '@gravity-ui/uikit';
import { ArrowDownToLine, ArrowUpFromLine, CloudArrowUpIn, Magnifier, Plus } from '@gravity-ui/icons';
import { DEAL_STATUS_LABELS, type Deal, type DealStatus } from '../../entities/deal';
import { qk } from '../../shared/api/query-keys';
import { errorToMessage } from '../../shared/lib/form';
import { notifyError, notifySuccess } from '../../shared/lib/toasts';
import { ConfirmDialog, ContentCard, EmptyState, ErrorState, SectionLoader } from '../../shared/ui';
import { usePageState } from '../../shared/lib/use-pagination';
import { DataPagination } from '../../shared/ui';
import { useMeQuery } from '../../features/auth/api/auth-api';
import {
  hashSearchParams,
  navigateToDeal,
  navigateToDeals,
} from '../../app/router';
import {
  useDealBulkMutation,
  useDealKanbanQuery,
  useDealPipelinesQuery,
  useDealTagsQuery,
  useDealTaskCountsQuery,
  useDealTypesQuery,
  useDealsQuery,
  useDeleteDealMutation,
  useKanbanStagePages,
  useUpdateDealMutation,
} from '../../features/deals/api/deals-api';
import {
  moveDealsBetweenStagePages,
  restoreStagePageSnapshots,
} from '../../features/deals/model/kanban-pages';
import { useCurrencyCodesQuery } from '../../features/currency/api/currencies-api';
import { useLegalEntityNameMap } from '../../features/legal-entity/api/legal-entity-api';
import { useLegalEntityScopeStore } from '../../features/legal-entity/model/legal-entity-scope-store';
import { useDealsViewStore, type DealsView } from '../../features/deals/model/deals-view-store';
import dynamic from 'next/dynamic';
import { DealTable } from '../../features/deals/ui/deal-table';
import { DealFormModal } from '../../features/deals/ui/deal-form-modal';
import { DealBulkBar } from '../../features/deals/ui/deal-bulk-bar';
import { DealExportModal } from '../../features/deals/ui/deal-export-modal';
import { DealImportModal } from '../../features/deals/ui/deal-import-modal';
import { DealOneCModal } from '../../features/deals/ui/deal-onec-modal';
import styles from '../../features/deals/ui/deals.module.css';

const KanbanBoard = dynamic(
  () => import('../../features/deals/ui/kanban-board').then((module) => module.KanbanBoard),
  {
    ssr: false,
    loading: () => <SectionLoader label="Загрузка канбана" />,
  },
);

type SortKey = 'id' | 'title' | 'amount' | 'dueDate';

/** Reads `?contactId=` from the current hash; invalid or missing values are ignored. */
function contactIdFromHash(): number | null {
  if (typeof window === 'undefined') return null;
  const raw = hashSearchParams(window.location.hash).get('contactId');
  if (raw === null || raw.trim() === '') return null;
  const id = Number(raw);
  return Number.isInteger(id) && id > 0 ? id : null;
}

function compareDeals(key: SortKey, direction: 'asc' | 'desc') {
  const sign = direction === 'asc' ? 1 : -1;
  return (a: Deal, b: Deal): number => {
    if (key === 'amount') return (a.amount - b.amount) * sign;
    if (key === 'dueDate') return String(a.dueDate ?? '').localeCompare(String(b.dueDate ?? '')) * sign;
    if (key === 'title') return a.title.localeCompare(b.title, 'ru') * sign;
    return (a.id - b.id) * sign;
  };
}

/** Список сделок: канбан/таблица, drag&drop, фильтры, bulk, экспорт/импорт. */
export function DealsPage() {
  const queryClient = useQueryClient();
  const view = useDealsViewStore((s) => s.view);
  const storedPipelineId = useDealsViewStore((s) => s.pipelineId);
  const setView = useDealsViewStore((s) => s.setView);
  const setStorePipelineId = useDealsViewStore((s) => s.setPipelineId);
  const showWonColumns = useDealsViewStore((s) => s.showWonColumns);
  const showLostColumns = useDealsViewStore((s) => s.showLostColumns);
  const setShowWonColumns = useDealsViewStore((s) => s.setShowWonColumns);
  const setShowLostColumns = useDealsViewStore((s) => s.setShowLostColumns);
  const freshOnly = useDealsViewStore((s) => s.freshOnly);
  const onlyMine = useDealsViewStore((s) => s.onlyMine);
  const setFreshOnly = useDealsViewStore((s) => s.setFreshOnly);
  const setOnlyMine = useDealsViewStore((s) => s.setOnlyMine);

  // Контактный фильтр живёт только в URL и не попадает в persisted store.
  const [contactId, setContactId] = useState<number | null>(contactIdFromHash);
  const effectiveView: DealsView = contactId !== null ? 'table' : view;

  const [searchInput, setSearchInput] = useState('');
  const [search, setSearch] = useState('');
  const [status, setStatus] = useState<DealStatus | ''>('');
  const [typeId, setTypeId] = useState<string>('');
  const [stageId, setStageId] = useState<string>('');
  const [sortKey, setSortKey] = useState<SortKey>('id');
  const [sortDirection, setSortDirection] = useState<'asc' | 'desc'>('desc');
  const [selected, setSelected] = useState<Set<number>>(new Set());
  const [formOpen, setFormOpen] = useState(false);
  const [editingDeal, setEditingDeal] = useState<Deal | null>(null);
  const [exportOpen, setExportOpen] = useState(false);
  const [importOpen, setImportOpen] = useState(false);
  const [onecOpen, setOneCOpen] = useState(false);
  const [pendingDelete, setPendingDelete] = useState<{ ids: number[]; title: string } | null>(null);

  const page = usePageState(50);
  const resetPage = page.reset;
  const legalEntityId = useLegalEntityScopeStore((s) => s.legalEntityId);
  const meQuery = useMeQuery(true);
  const roles = meQuery.data?.roles ?? [];
  const canManage = roles.includes('admin') || roles.includes('manager');

  const pipelinesQuery = useDealPipelinesQuery();
  const typesQuery = useDealTypesQuery();
  const tagsQuery = useDealTagsQuery();
  const currencyCodesQuery = useCurrencyCodesQuery();
  const pipelines = useMemo(() => pipelinesQuery.data ?? [], [pipelinesQuery.data]);
  const types = typesQuery.data ?? [];
  const tags = tagsQuery.data ?? [];
  const currencyCodes = currencyCodesQuery.data;

  const currentPipeline = useMemo(() => {
    if (pipelines.length === 0) return undefined;
    const stored = pipelines.find((pipeline) => pipeline.id === storedPipelineId);
    return stored ?? pipelines.find((pipeline) => pipeline.isDefault) ?? pipelines[0];
  }, [pipelines, storedPipelineId]);
  const pipelineId = currentPipeline?.id ?? null;

  // URL query (?view=, ?pipeline=, ?fresh=, ?mine=, ?contactId=) is the source of truth on first render.
  useEffect(() => {
    const params = hashSearchParams(window.location.hash);
    const urlView = params.get('view');
    const urlPipeline = Number(params.get('pipeline'));
    const urlFresh = params.get('fresh');
    const urlMine = params.get('mine');
    if (urlView === 'table' || urlView === 'kanban') setView(urlView);
    if (Number.isInteger(urlPipeline) && urlPipeline > 0) setStorePipelineId(urlPipeline);
    if (urlFresh !== null) setFreshOnly(urlFresh === '1' || urlFresh === 'true');
    if (urlMine !== null) setOnlyMine(urlMine === '1' || urlMine === 'true');

    // Фильтр контакта всегда открывается таблицей: канбан его не поддерживает.
    if (contactIdFromHash() !== null) {
      setView('table');
    }
  }, [setFreshOnly, setOnlyMine, setStorePipelineId, setView]);

  useEffect(() => {
    const timer = window.setTimeout(() => setSearch(searchInput.trim()), 300);
    return () => window.clearTimeout(timer);
  }, [searchInput]);

  useEffect(() => {
    resetPage();
  }, [search, resetPage]);

  useEffect(() => {
    resetPage();
  }, [contactId, resetPage]);

  // Keep the URL-only contact filter in sync with browser back/forward.
  useEffect(() => {
    const onHashChange = () => setContactId(contactIdFromHash());
    window.addEventListener('hashchange', onHashChange);
    return () => window.removeEventListener('hashchange', onHashChange);
  }, []);

  // Persist the resolved pipeline when the stored one no longer exists.
  useEffect(() => {
    if (pipelineId !== null && pipelineId !== storedPipelineId && pipelines.length > 0) {
      setStorePipelineId(pipelineId);
    }
  }, [pipelineId, pipelines.length, setStorePipelineId, storedPipelineId]);

  const updateUrl = useCallback(
    (
      nextView: DealsView,
      nextPipelineId: number | null,
      nextFresh: boolean,
      nextMine: boolean,
      nextContactId: number | null,
    ) => {
      navigateToDeals({
        // Контактный фильтр поддерживает только таблицу.
        view: nextContactId !== null ? 'table' : nextView,
        pipelineId: nextPipelineId,
        contactId: nextContactId,
        fresh: nextFresh,
        mine: nextMine,
      });
    },
    [],
  );

  const handleView = (next: DealsView) => {
    if (next === 'kanban' && contactId !== null) return;
    setView(next);
    updateUrl(next, pipelineId, freshOnly, onlyMine, contactId);
  };

  const handlePipeline = (nextId: string) => {
    const parsed = Number(nextId);
    if (!Number.isInteger(parsed) || parsed <= 0) return;
    setStorePipelineId(parsed);
    setStageId('');
    setSelected(new Set());
    updateUrl(effectiveView, parsed, freshOnly, onlyMine, contactId);
  };

  const handleFreshOnly = (enabled: boolean) => {
    setFreshOnly(enabled);
    page.reset();
    updateUrl(effectiveView, pipelineId, enabled, onlyMine, contactId);
  };

  const handleOnlyMine = (enabled: boolean) => {
    setOnlyMine(enabled);
    page.reset();
    updateUrl(effectiveView, pipelineId, freshOnly, enabled, contactId);
  };

  const resetContactFilter = () => {
    setContactId(null);
    setView('table');
    page.reset();
    updateUrl('table', pipelineId, freshOnly, onlyMine, null);
  };

  const filters = useMemo(
    () => ({
      pipelineId,
      stageId: stageId === '' ? null : Number(stageId),
      typeId: typeId === '' ? null : Number(typeId),
      status: status === '' ? null : status,
      search,
      legalEntityId,
      contactId,
      fresh: freshOnly,
      mine: onlyMine,
      page: page.page,
      perPage: page.perPage,
    }),
    [
      pipelineId,
      stageId,
      typeId,
      status,
      search,
      legalEntityId,
      contactId,
      freshOnly,
      onlyMine,
      page.page,
      page.perPage,
    ],
  );

  const kanbanQuery = useDealKanbanQuery(pipelineId, {
    enabled: effectiveView === 'kanban' && contactId === null && pipelineId !== null,
    legalEntityId,
    fresh: freshOnly,
    mine: onlyMine,
    // Метаданные колонок без массива сделок: карточки грузятся постадийно.
    includeDeals: false,
  });
  const kanbanReady = kanbanQuery.data !== undefined && kanbanQuery.data.pipeline.id === pipelineId;
  const kanbanStages = useMemo(() => {
    if (!kanbanReady) return [];
    return kanbanQuery.data.stages
      .map((column) => column.stage)
      .filter((stage) => {
        if (stage.group === 'won') return showWonColumns;
        if (stage.group === 'lost') return showLostColumns;
        return true;
      });
  }, [kanbanReady, kanbanQuery.data, showLostColumns, showWonColumns]);
  const stagePages = useKanbanStagePages({
    pipelineId,
    stages: kanbanStages,
    legalEntityId,
    fresh: freshOnly,
    mine: onlyMine,
    enabled: effectiveView === 'kanban' && contactId === null && kanbanReady,
  });
  const tableQuery = useDealsQuery({ ...filters, legalEntityId }, { enabled: effectiveView === 'table' });
  const taskCountsQuery = useDealTaskCountsQuery({ enabled: effectiveView === 'kanban' && contactId === null });
  const updateMutation = useUpdateDealMutation();
  const bulkMutation = useDealBulkMutation();
  const deleteMutation = useDeleteDealMutation();

  const resetSelection = useCallback(() => setSelected(new Set()), []);

  useEffect(() => {
    if (selected.size === 0) return;
    const onKeyDown = (event: KeyboardEvent) => {
      if (event.key === 'Escape') setSelected(new Set());
    };
    window.addEventListener('keydown', onKeyDown);
    return () => window.removeEventListener('keydown', onKeyDown);
  }, [selected.size]);

  const toggleSelected = useCallback((id: number) => {
    setSelected((previous) => {
      const next = new Set(previous);
      if (next.has(id)) next.delete(id);
      else next.add(id);
      return next;
    });
  }, []);

  const sortedDeals = useMemo(() => {
    const items = tableQuery.data?.items ?? [];
    return [...items].sort(compareDeals(sortKey, sortDirection));
  }, [tableQuery.data?.items, sortKey, sortDirection]);

  const legalEntityNames = useLegalEntityNameMap(
    sortedDeals
      .map((deal) => deal.legalEntityId)
      .filter((id): id is number => id !== null),
  );

  const allVisibleSelected =
    sortedDeals.length > 0 && sortedDeals.every((deal) => selected.has(deal.id));

  const toggleAllVisible = () => {
    setSelected((previous) => {
      const next = new Set(previous);
      if (allVisibleSelected) sortedDeals.forEach((deal) => next.delete(deal.id));
      else sortedDeals.forEach((deal) => next.add(deal.id));
      return next;
    });
  };

  const handleDragEnd = async (activeId: number, targetStageId: number) => {
    const kanban = kanbanQuery.data;
    if (!kanban) return;
    const target = kanban.stages.find((column) => column.stage.id === targetStageId)?.stage;
    if (!target) return;

    const stageByDeal = new Map<number, number>();
    for (const column of kanban.stages) {
      for (const deal of stagePages.states[column.stage.id]?.deals ?? []) {
        stageByDeal.set(deal.id, column.stage.id);
      }
    }

    const requested = selected.has(activeId) ? Array.from(selected) : [activeId];
    const ids = requested.filter((id) => {
      const stageId = stageByDeal.get(id);
      if (stageId === undefined) return id === activeId;
      return stageId !== targetStageId;
    });
    if (ids.length === 0) return;

    const snapshots = moveDealsBetweenStagePages(
      queryClient,
      pipelineId,
      legalEntityId,
      ids,
      target,
      { fresh: freshOnly, mine: onlyMine },
    );

    try {
      if (ids.length === 1) {
        await updateMutation.mutateAsync({ id: ids[0], payload: { stageId: targetStageId } });
      } else {
        await bulkMutation.mutateAsync({ action: 'move_stage', ids, stageId: targetStageId });
      }
      notifySuccess(
        ids.length > 1 ? `${ids.length} сделок перемещено` : 'Сделка перемещена',
        target.name,
      );
      resetSelection();
      await queryClient.invalidateQueries({ queryKey: qk.deals });
      await queryClient.invalidateQueries({ queryKey: qk.dealPipelines });
    } catch (error) {
      restoreStagePageSnapshots(queryClient, snapshots);
      notifyError('Не удалось переместить сделку', errorToMessage(error));
    }
  };

  const runBulk = async (
    payload:
      | { action: 'move_stage'; stageId: number }
      | { action: 'change_type'; typeId: number }
      | { action: 'delete' },
  ) => {
    const ids = Array.from(selected);
    if (ids.length === 0) return;
    try {
      const result = await bulkMutation.mutateAsync({ ...payload, ids });
      notifySuccess('Массовая операция выполнена', `Применено: ${result.applied}, пропущено: ${result.skipped}`);
      resetSelection();
    } catch (error) {
      notifyError('Не удалось выполнить массовую операцию', errorToMessage(error));
    }
  };

  const requestDelete = (deal: Deal) => setPendingDelete({ ids: [deal.id], title: deal.title });
  const requestBulkDelete = () =>
    setPendingDelete({ ids: Array.from(selected), title: `${selected.size} сделок` });

  const confirmDelete = async () => {
    if (!pendingDelete) return;
    const target = pendingDelete;
    try {
      if (target.ids.length === 1) {
        await deleteMutation.mutateAsync(target.ids[0]);
      } else {
        await bulkMutation.mutateAsync({ action: 'delete', ids: target.ids });
      }
      notifySuccess('Удалено', target.title);
      resetSelection();
      setPendingDelete(null);
    } catch (error) {
      notifyError('Не удалось удалить', errorToMessage(error));
    }
  };

  const openCreate = () => {
    setEditingDeal(null);
    setFormOpen(true);
  };

  const openEdit = (deal: Deal) => {
    setEditingDeal(deal);
    setFormOpen(true);
  };

  const pipelineOptions = pipelines.map((pipeline) => (
    <Select.Option key={pipeline.id} value={String(pipeline.id)}>
      {pipeline.name}
    </Select.Option>
  ));

  const stages = currentPipeline?.stages ?? [];

  let content: React.ReactNode;
  if (pipelinesQuery.isLoading) {
    content = (
      <div className={styles.state}>
        <SectionLoader />
      </div>
    );
  } else if (pipelinesQuery.isError) {
    content = (
      <div className={styles.state}>
        <ErrorState message={pipelinesQuery.error.message} onRetry={() => void pipelinesQuery.refetch()} />
      </div>
    );
  } else if (pipelines.length === 0) {
    content = (
      <div className={styles.state}>
        <EmptyState
          title="Воронки не настроены"
          description="Создайте воронку и стадии в разделе «Настройки → CRM → Воронки и стадии»"
        />
      </div>
    );
  } else if (effectiveView === 'kanban') {
    if (kanbanQuery.isLoading) {
      content = (
        <div className={styles.state}>
          <SectionLoader />
        </div>
      );
    } else if (kanbanQuery.isError) {
      content = (
        <div className={styles.state}>
          <ErrorState message={kanbanQuery.error.message} onRetry={() => void kanbanQuery.refetch()} />
        </div>
      );
    } else if (!kanbanQuery.data) {
      content = (
        <div className={styles.state}>
          <EmptyState title="Нет данных канбана" />
        </div>
      );
    } else if (!kanbanReady) {
      content = (
        <div className={styles.state}>
          <SectionLoader label="Загрузка канбана" />
        </div>
      );
    } else {
      content = (
        <KanbanBoard
          kanban={kanbanQuery.data}
          stageStates={stagePages.states}
          selected={selected}
          taskCounts={taskCountsQuery.data ?? {}}
          currencyCodes={currencyCodes}
          onToggle={toggleSelected}
          onOpen={navigateToDeal}
          onDragEnd={(activeId, targetStageId) => void handleDragEnd(activeId, targetStageId)}
          onLoadMore={stagePages.loadMore}
          onRetryStage={stagePages.retry}
          readOnly={!canManage}
          showWon={showWonColumns}
          showLost={showLostColumns}
        />
      );
    }
  } else {
    content = (
      <div className={styles.tableArea}>
        <ContentCard className={styles.tableCard}>
          <div className={styles.tableToolbar}>
            {canManage ? (
              <Checkbox
                checked={allVisibleSelected}
                onUpdate={toggleAllVisible}
                content="Выбрать страницу"
                qa="deals-select-page"
              />
            ) : null}
            <span className={styles.toolbarSpacer} />
            <div className={styles.toolbarGroup}>
              <Select
                size="s"
                value={[sortKey]}
                onUpdate={(values) => setSortKey((values[0] as SortKey) ?? 'id')}
                aria-label="Сортировка"
                qa="deals-sort-key"
              >
                <Select.Option value="id">По ID</Select.Option>
                <Select.Option value="title">По названию</Select.Option>
                <Select.Option value="amount">По сумме</Select.Option>
                <Select.Option value="dueDate">По сроку</Select.Option>
              </Select>
              <Button
                view="outlined"
                size="s"
                onClick={() => setSortDirection((value) => (value === 'asc' ? 'desc' : 'asc'))}
                qa="deals-sort-direction"
              >
                {sortDirection === 'asc' ? '↑' : '↓'}
              </Button>
            </div>
          </div>
          {canManage && selected.size > 0 ? (
            <DealBulkBar
              count={selected.size}
              stages={stages}
              types={types}
              busy={bulkMutation.isPending}
              onMoveStage={(id) => void runBulk({ action: 'move_stage', stageId: id })}
              onChangeType={(id) => void runBulk({ action: 'change_type', typeId: id })}
              onDelete={requestBulkDelete}
              onClear={resetSelection}
            />
          ) : null}
          {tableQuery.isLoading ? (
            <div className={styles.tableState}>
              <SectionLoader />
            </div>
          ) : tableQuery.isError ? (
            <div className={styles.tableState}>
              <ErrorState message={tableQuery.error.message} onRetry={() => void tableQuery.refetch()} />
            </div>
          ) : sortedDeals.length === 0 ? (
            <div className={styles.tableState}>
              <EmptyState
                title="Сделок пока нет"
                description="Создайте первую сделку или измените фильтры"
                action={
                  canManage ? (
                    <Button view="action" onClick={openCreate}>
                      Создать сделку
                    </Button>
                  ) : undefined
                }
              />
            </div>
          ) : (
            <DealTable
              deals={sortedDeals}
              selected={selected}
              legalEntityNames={legalEntityNames}
              currencyCodes={currencyCodes}
              onToggle={toggleSelected}
              onOpen={navigateToDeal}
              onEdit={openEdit}
              onDelete={requestDelete}
              canManage={canManage}
            />
          )}
          <DataPagination page={tableQuery.data} onPageChange={page.onPageChange} />
        </ContentCard>
      </div>
    );
  }

  return (
    <div className={styles.page} data-qa="deals-page">
      <header className={styles.header}>
        <div className={styles.headerRow}>
          <div className={styles.titleBlock}>
            <h1 className={styles.title}>Сделки</h1>
            <p className={styles.subtitle}>Воронка продаж: канбан, суммы по валютам, задачи и документы</p>
          </div>
          <div className={styles.actions}>
            <Button
              view="outlined"
              size="m"
              onClick={() => setExportOpen(true)}
              qa="deals-export"
            >
              <Icon data={ArrowDownToLine} size={16} />
              Экспорт
            </Button>
            {canManage ? (
              <>
                <Button view="outlined" size="m" onClick={() => setImportOpen(true)} qa="deals-import">
                  <Icon data={ArrowUpFromLine} size={16} />
                  Импорт
                </Button>
                <Button view="outlined" size="m" onClick={() => setOneCOpen(true)} qa="deals-onec">
                  <Icon data={CloudArrowUpIn} size={16} />
                  1С
                </Button>
                <Button view="action" size="m" onClick={openCreate} qa="deals-create">
                  <Icon data={Plus} size={16} />
                  Создать сделку
                </Button>
              </>
            ) : null}
          </div>
        </div>
      </header>

      {contactId !== null ? (
        <div className={styles.contactFilter} data-qa="deals-contact-filter">
          <Label size="s" theme="info">
            Сделки контакта #{contactId}
          </Label>
          <Button
            view="flat"
            size="s"
            onClick={resetContactFilter}
            qa="deals-contact-filter-reset"
          >
            Сбросить
          </Button>
        </div>
      ) : null}

      <div className={styles.toolbar}>
        {contactId === null ? (
          <div className={styles.toolbarGroup} role="group" aria-label="Режим отображения">
            <Button
              view={effectiveView === 'kanban' ? 'action' : 'outlined'}
              size="m"
              onClick={() => handleView('kanban')}
              qa="deals-view-kanban"
            >
              Канбан
            </Button>
            <Button
              view={effectiveView === 'table' ? 'action' : 'outlined'}
              size="m"
              onClick={() => handleView('table')}
              qa="deals-view-table"
            >
              Таблица
            </Button>
          </div>
        ) : null}

        {pipelines.length > 1 ? (
          <div className={styles.toolbarGroup}>
            <Select
              width={220}
              value={pipelineId === null ? [] : [String(pipelineId)]}
              onUpdate={(values) => handlePipeline(values[0] ?? '')}
              aria-label="Воронка"
              qa="deals-pipeline-select"
            >
              {pipelineOptions}
            </Select>
          </div>
        ) : null}

        <div className={styles.search}>
          <TextInput
            size="m"
            value={searchInput}
            onUpdate={setSearchInput}
            hasClear
            placeholder="Поиск по названию"
            aria-label="Поиск по сделкам"
            startContent={<Icon data={Magnifier} size={16} />}
            qa="deals-search"
          />
        </div>

        <div className={styles.toolbarGroup} role="group" aria-label="Фильтры сделок">
          <Checkbox
            checked={freshOnly}
            onUpdate={handleFreshOnly}
            content="Только свежие (30 дней)"
            qa="deals-toggle-fresh"
          />
          <Checkbox
            checked={onlyMine}
            onUpdate={handleOnlyMine}
            content="Только мои"
            qa="deals-toggle-mine"
          />
        </div>

        {effectiveView === 'kanban' ? (
          <div className={styles.toolbarGroup} role="group" aria-label="Видимость колонок">
            <Checkbox
              checked={showWonColumns}
              onUpdate={setShowWonColumns}
              content="Показывать успешные"
              qa="deals-toggle-won"
            />
            <Checkbox
              checked={showLostColumns}
              onUpdate={setShowLostColumns}
              content="Показывать проигранные"
              qa="deals-toggle-lost"
            />
          </div>
        ) : null}

        {effectiveView === 'table' ? (
          <>
            <div className={styles.toolbarGroup}>
              <Select
                width={180}
                value={status === '' ? [] : [status]}
                onUpdate={(values) => {
                  setStatus((values[0] as DealStatus) ?? '');
                  page.reset();
                }}
                placeholder="Все статусы"
                aria-label="Статус"
                qa="deals-status-filter"
              >
                {(Object.keys(DEAL_STATUS_LABELS) as DealStatus[]).map((value) => (
                  <Select.Option key={value} value={value}>
                    {DEAL_STATUS_LABELS[value]}
                  </Select.Option>
                ))}
              </Select>
            </div>
            <div className={styles.toolbarGroup}>
              <Select
                width={190}
                value={typeId === '' ? [] : [typeId]}
                onUpdate={(values) => {
                  setTypeId(values[0] ?? '');
                  page.reset();
                }}
                placeholder="Все типы"
                aria-label="Тип сделки"
                qa="deals-type-filter"
              >
                {types.map((type) => (
                  <Select.Option key={type.id} value={String(type.id)}>
                    {type.name}
                  </Select.Option>
                ))}
              </Select>
            </div>
            <div className={styles.toolbarGroup}>
              <Select
                width={200}
                value={stageId === '' ? [] : [stageId]}
                onUpdate={(values) => {
                  setStageId(values[0] ?? '');
                  page.reset();
                }}
                placeholder="Все стадии"
                aria-label="Стадия"
                qa="deals-stage-filter"
              >
                {stages.map((stage) => (
                  <Select.Option key={stage.id} value={String(stage.id)}>
                    {stage.name}
                  </Select.Option>
                ))}
              </Select>
            </div>
          </>
        ) : null}
        <span className={styles.toolbarSpacer} />
        {effectiveView === 'kanban' && contactId === null && kanbanQuery.data ? (
          <Label size="xs" theme="normal">
            {kanbanQuery.data.stages.reduce((sum, column) => sum + column.total, 0)} сделок
          </Label>
        ) : null}
      </div>

      {content}

      <DealFormModal
        key={`${editingDeal?.id ?? 'create'}-${legalEntityId ?? 'all'}`}
        open={formOpen}
        deal={editingDeal}
        pipelines={pipelines}
        types={types}
        tags={tags}
        currencyCodes={currencyCodes}
        onClose={() => setFormOpen(false)}
        onCreated={(deal) => {
          void queryClient.invalidateQueries({ queryKey: qk.deals });
          void queryClient.invalidateQueries({ queryKey: qk.dealPipelines });
          navigateToDeal(deal.id);
        }}
      />

      <DealExportModal
        open={exportOpen}
        pipelines={pipelines}
        initialPipelineId={pipelineId}
        initialSearch={search}
        onClose={() => setExportOpen(false)}
      />
      <DealImportModal open={importOpen} onClose={() => setImportOpen(false)} />
      <DealOneCModal open={onecOpen} onClose={() => setOneCOpen(false)} />

      <ConfirmDialog
        open={pendingDelete !== null}
        title="Удалить сделки?"
        message={<>Будет удалено: {pendingDelete?.title ?? ''}. Действие можно отменить только вручную через API восстановления.</>}
        confirmLabel="Удалить"
        danger
        loading={deleteMutation.isPending || bulkMutation.isPending}
        onConfirm={() => void confirmDelete()}
        onClose={() => setPendingDelete(null)}
      />
    </div>
  );
}
