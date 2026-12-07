'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { memo, useEffect, useRef } from 'react';
import { Button, Loader } from '@gravity-ui/uikit';
import { defaultRangeExtractor, useVirtualizer } from '@tanstack/react-virtual';
import type { Deal } from '../../../entities/deal';
import type { CurrencyCode } from '../../../entities/currency';
import { DealCard } from './deal-card';
import styles from './deals.module.css';

/** Высота карточки до первого измерения; после — measureElement. */
const ESTIMATED_CARD_HEIGHT = 128;
/** Сколько карточек рендерить за пределами видимой области. */
const OVERSCAN = 6;
/** Размер viewport для первого кадра (до ResizeObserver). */
const INITIAL_VIEWPORT = { width: 300, height: 480 };

const MemoDealCard = memo(DealCard);

export interface VirtualizedColumnProps {
  stageId: number;
  deals: Deal[];
  /** Активная drag-карточка: её строка не должна размонтироваться при автоскролле. */
  activeId?: number | null;
  total: number;
  hasMore: boolean;
  isLoading: boolean;
  isLoadingMore: boolean;
  isError: boolean;
  selected: ReadonlySet<number>;
  taskCounts: Record<number, number>;
  currencyCodes: CurrencyCode[] | undefined;
  onToggle: (id: number) => void;
  onOpen: (id: number) => void;
  onLoadMore: () => void;
  onRetry: () => void;
  readOnly?: boolean;
}

/**
 * Виртуализированный список карточек одной колонки.
 *
 * В DOM живут только видимые строки + overscan (≈10–20 карточек), поэтому
 * колонка на 13 000 сделок не создаёт 13 000 компонентов. Следующая страница
 * (50 записей) догружается, когда нижний sentinel попадает во viewport.
 */
export function VirtualizedColumn({
  stageId,
  deals,
  activeId = null,
  total,
  hasMore,
  isLoading,
  isLoadingMore,
  isError,
  selected,
  taskCounts,
  currencyCodes,
  onToggle,
  onOpen,
  onLoadMore,
  onRetry,
  readOnly = false,
}: VirtualizedColumnProps) {
  const scrollRef = useRef<HTMLDivElement>(null);
  const loadMoreRef = useRef<HTMLDivElement>(null);
  const activeIndex = activeId === null ? -1 : deals.findIndex((deal) => deal.id === activeId);

  // React Compiler не умеет безопасно мемоизировать API виртуализатора;
  // компонент остаётся обычным клиентским рендером.
  // eslint-disable-next-line react-hooks/incompatible-library
  const virtualizer = useVirtualizer({
    count: deals.length,
    getScrollElement: () => scrollRef.current,
    estimateSize: () => ESTIMATED_CARD_HEIGHT,
    overscan: OVERSCAN,
    gap: 8,
    paddingStart: 8,
    paddingEnd: 8,
    initialRect: INITIAL_VIEWPORT,
    getItemKey: (index) => deals[index]?.id ?? index,
    // dnd-kit держит ссылку на активный node: оставляем его в DOM, даже если
    // автоскролл увёл виртуальное окно далеко.
    rangeExtractor: (range) => {
      const indexes = defaultRangeExtractor(range);
      if (activeIndex >= 0 && !indexes.includes(activeIndex)) {
        indexes.push(activeIndex);
        indexes.sort((left, right) => left - right);
      }
      return indexes;
    },
  });

  useEffect(() => {
    const sentinel = loadMoreRef.current;
    const root = scrollRef.current;
    if (!sentinel || !root || !hasMore || isLoadingMore || isError) return;
    if (typeof IntersectionObserver === 'undefined') return;

    const observer = new IntersectionObserver(
      (entries) => {
        if (entries.some((entry) => entry.isIntersecting)) onLoadMore();
      },
      { root, rootMargin: '240px 0px', threshold: 0 },
    );

    observer.observe(sentinel);

    return () => observer.disconnect();
  }, [deals.length, hasMore, isError, isLoadingMore, onLoadMore, stageId]);

  if (isLoading && deals.length === 0) {
    return (
      <div className={styles.columnBody} data-qa={`deal-cards-loading-${stageId}`}>
        <div className={styles.columnLoader}>
          <Loader size="s" />
          <span>Загружаем сделки…</span>
        </div>
      </div>
    );
  }

  if (isError && deals.length === 0) {
    return (
      <div className={styles.columnBody} data-qa={`deal-cards-error-${stageId}`}>
        <div className={styles.columnLoader}>
          <span>Не удалось загрузить сделки</span>
          <Button view="outlined" size="s" onClick={onRetry}>
            Повторить
          </Button>
        </div>
      </div>
    );
  }

  if (deals.length === 0) {
    return (
      <div ref={scrollRef} className={styles.columnBody}>
        <div className={styles.emptyColumn}>Перетащите сделку сюда</div>
      </div>
    );
  }

  const virtualItems = virtualizer.getVirtualItems();
  const showFooter = hasMore || isLoadingMore || deals.length < total;

  return (
    <div ref={scrollRef} className={styles.columnBody} data-qa={`deal-cards-${stageId}`}>
      <div className={styles.virtualList} style={{ height: virtualizer.getTotalSize() }}>
        {virtualItems.map((virtualItem) => {
          const deal = deals[virtualItem.index];
          if (!deal) return null;

          return (
            <div
              key={virtualItem.key}
              ref={virtualizer.measureElement}
              data-index={virtualItem.index}
              className={styles.virtualItem}
              style={{ transform: `translateY(${virtualItem.start}px)` }}
            >
              <MemoDealCard
                deal={deal}
                selected={selected.has(deal.id)}
                taskCount={taskCounts[deal.id] ?? 0}
                currencyCodes={currencyCodes}
                onToggle={onToggle}
                onOpen={onOpen}
                readOnly={readOnly}
              />
            </div>
          );
        })}
      </div>

      {showFooter ? (
        <div ref={loadMoreRef} className={styles.columnLoader} data-qa={`deal-cards-more-${stageId}`}>
          {isLoadingMore ? (
            <>
              <Loader size="s" />
              <span>Загружаем ещё…</span>
            </>
          ) : isError ? (
            <>
              <span>Ошибка загрузки</span>
              <Button view="outlined" size="s" onClick={onRetry}>
                Повторить
              </Button>
            </>
          ) : hasMore ? (
            <>
              <span>
                Показано {deals.length} из {total}
              </span>
              <Button view="flat" size="s" onClick={onLoadMore}>
                Показать ещё
              </Button>
            </>
          ) : (
            <span>Все сделки загружены</span>
          )}
        </div>
      ) : null}
    </div>
  );
}
