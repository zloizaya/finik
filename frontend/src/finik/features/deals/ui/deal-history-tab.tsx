'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useMemo, useState } from 'react';
import {
  Avatar,
  Button,
  Icon,
  Label,
  Select,
  Skeleton,
  Tooltip,
} from '@gravity-ui/uikit';
import type { IconData } from '@gravity-ui/uikit';
import {
  ArrowRotateLeft,
  ChevronDown,
  ChevronRight,
  CirclePlus,
  Comment,
  CreditCard,
  FileText,
  Flag,
  Gear,
  ListCheck,
  Pencil,
  Receipt,
  ShieldCheck,
} from '@gravity-ui/icons';
import { hashSearchParams } from '../../../app/router';
import type { CurrencyCode } from '../../../entities/currency';
import type { Deal, DealPipeline, DealTag, DealType } from '../../../entities/deal';
import { ErrorState } from '../../../shared/ui';
import { useDealHistoryQuery } from '../api/deals-api';
import {
  buildDealHistoryEntries,
  DEAL_HISTORY_TYPE_LABELS,
  DEAL_HISTORY_TYPE_ORDER,
  DEAL_HISTORY_TYPE_THEMES,
  type DealHistoryContext,
  type DealHistoryDetail,
  type DealHistoryEntry,
  type DealHistoryEventType,
} from '../lib/deal-history';
import {
  formatHistoryDateTime,
  formatHistoryRelative,
  groupHistoryEntries,
  parseHistoryDate,
} from '../lib/deal-history-time';
import { DealEmptyState } from './deal-empty-state';
import styles from './deal-history.module.css';

const PAGE_SIZE = 12;
const TYPE_PARAM = 'historyType';
const USER_PARAM = 'historyUser';
const PERIOD_PARAM = 'historyPeriod';
const SYSTEM_AUTHOR = 'system';

type HistoryPeriod = 'all' | '7d' | '30d' | '90d';

const PERIOD_DAYS: Record<Exclude<HistoryPeriod, 'all'>, number> = {
  '7d': 7,
  '30d': 30,
  '90d': 90,
};

const PERIOD_OPTIONS: Array<{ value: HistoryPeriod; content: string }> = [
  { value: 'all', content: 'За всё время' },
  { value: '7d', content: 'За 7 дней' },
  { value: '30d', content: 'За 30 дней' },
  { value: '90d', content: 'За 90 дней' },
];

function isHistoryPeriod(value: string | null): value is HistoryPeriod {
  return value === 'all' || value === '7d' || value === '30d' || value === '90d';
}

const EVENT_ICONS: Record<DealHistoryEventType, IconData> = {
  create: CirclePlus,
  update: Pencil,
  stage: Flag,
  comment: Comment,
  task: ListCheck,
  document: FileText,
  invoice: Receipt,
  payment: CreditCard,
  approval: ShieldCheck,
  system: Gear,
};

const EVENT_ICON_CLASS: Record<DealHistoryEventType, string> = {
  create: styles.iconPositive,
  update: styles.iconInfo,
  stage: styles.iconWarning,
  comment: styles.iconNeutral,
  task: styles.iconNeutral,
  document: styles.iconUtility,
  invoice: styles.iconInfo,
  payment: styles.iconPositive,
  approval: styles.iconPositive,
  system: styles.iconNeutral,
};

const TYPE_OPTIONS = [
  { value: 'all', content: 'Все типы' },
  ...DEAL_HISTORY_TYPE_ORDER.map((type) => ({
    value: type,
    content: DEAL_HISTORY_TYPE_LABELS[type],
  })),
];

interface DealHistoryTabProps {
  deal: Deal;
  pipelines: DealPipeline[];
  types: DealType[];
  tags: DealTag[];
  currencyCodes: CurrencyCode[] | undefined;
}

/** Вкладка «История»: аудит-лента сделки с фильтрами, группировкой и пагинацией. */
export function DealHistoryTab({
  deal,
  pipelines,
  types,
  tags,
  currencyCodes,
}: DealHistoryTabProps) {
  const historyQuery = useDealHistoryQuery(deal.id);
  const [typeFilter, setTypeFilter] = useState<DealHistoryEventType | 'all'>(readTypeFilter);
  const [userFilter, setUserFilter] = useState<string>(readUserFilter);
  const [periodFilter, setPeriodFilter] = useState<HistoryPeriod>(readPeriodFilter);
  const [visibleCount, setVisibleCount] = useState(PAGE_SIZE);

  const context = useMemo<DealHistoryContext>(
    () => ({ deal, pipelines, types, tags, currencyCodes }),
    [deal, pipelines, types, tags, currencyCodes],
  );

  const entries = useMemo(
    () => buildDealHistoryEntries(historyQuery.data ?? [], context),
    [historyQuery.data, context],
  );

  const authors = useMemo(() => {
    const byId = new Map<string, { id: string; name: string; isSystem: boolean }>();
    for (const entry of entries) {
      const id = entry.actorId ?? SYSTEM_AUTHOR;
      if (!byId.has(id)) {
        byId.set(id, { id, name: entry.actorName, isSystem: entry.isSystem });
      }
    }

    return [...byId.values()].sort((left, right) => {
      if (left.isSystem !== right.isSystem) return left.isSystem ? 1 : -1;
      return left.name.localeCompare(right.name, 'ru');
    });
  }, [entries]);

  const authorOptions = useMemo(() => {
    const options = [
      { value: 'all', content: 'Все авторы' },
      ...authors.map((author) => ({
        value: author.id,
        content: author.isSystem ? 'Система' : author.name,
      })),
    ];

    if (userFilter !== 'all' && !options.some((option) => option.value === userFilter)) {
      options.push({
        value: userFilter,
        content:
          userFilter === SYSTEM_AUTHOR
            ? 'Система'
            : `Пользователь #${userFilter}`,
      });
    }

    return options;
  }, [authors, userFilter]);

  const filtered = useMemo(() => {
    const cutoff =
      periodFilter === 'all' ? null : Date.now() - PERIOD_DAYS[periodFilter] * 24 * 60 * 60 * 1000;
    return entries.filter((entry) => {
      if (typeFilter !== 'all' && entry.type !== typeFilter) return false;
      if (userFilter !== 'all') {
        if (userFilter === SYSTEM_AUTHOR) {
          if (!entry.isSystem) return false;
        } else if (entry.actorId !== userFilter) {
          return false;
        }
      }
      if (cutoff !== null) {
        const date = parseHistoryDate(entry.occurredAt);
        if (date === null || date.getTime() < cutoff) return false;
      }
      return true;
    });
  }, [entries, typeFilter, userFilter, periodFilter]);

  const visible = filtered.slice(0, visibleCount);
  const groups = useMemo(() => groupHistoryEntries(visible), [visible]);
  const remaining = filtered.length - visible.length;
  const filtersActive =
    typeFilter !== 'all' || userFilter !== 'all' || periodFilter !== 'all';

  const updateFilters = (
    nextType: DealHistoryEventType | 'all',
    nextUser: string,
    nextPeriod: HistoryPeriod = periodFilter,
  ) => {
    setTypeFilter(nextType);
    setUserFilter(nextUser);
    setPeriodFilter(nextPeriod);
    setVisibleCount(PAGE_SIZE);
    writeFilters(nextType, nextUser, nextPeriod);
  };

  const resetFilters = () => {
    updateFilters('all', 'all', 'all');
  };

  let content: React.ReactNode;

  if (historyQuery.isLoading) {
    content = <HistorySkeleton />;
  } else if (historyQuery.isError) {
    content = (
      <ErrorState
        message="Не удалось загрузить историю сделки."
        onRetry={() => void historyQuery.refetch()}
      />
    );
  } else if (entries.length === 0) {
    content = (
      <div data-qa="deal-history-empty">
        <DealEmptyState
          title="Действий пока нет"
          description="Здесь появятся изменения карточки сделки, стадии, документы, счета и платежи."
          action={
            <Button view="outlined" onClick={() => void historyQuery.refetch()}>
              Обновить
            </Button>
          }
          qa="deal-history-empty-state"
        />
      </div>
    );
  } else if (filtered.length === 0) {
    content = (
      <div data-qa="deal-history-filtered-empty">
        <DealEmptyState
          title="Ничего не найдено"
          description="По выбранным фильтрам событий нет. Сбросьте фильтры, чтобы увидеть всю историю."
          action={
            <Button view="outlined" onClick={resetFilters}>
              Сбросить фильтры
            </Button>
          }
          qa="deal-history-filtered-empty-state"
        />
      </div>
    );
  } else {
    content = (
      <>
        <div
          className={styles.timeline}
          role="group"
          aria-label="События сделки"
          data-qa="deal-history-timeline"
        >
          {groups.map((group) => {
            const headingId = `deal-history-group-${group.key}`;
            return (
              <section key={group.key} className={styles.group} aria-labelledby={headingId}>
                <h3 id={headingId} className={styles.dateSeparator}>
                  {group.label}
                </h3>
                <ol className={styles.groupEntries} aria-label={`События: ${group.label}`}>
                  {group.entries.map((entry) => (
                    <HistoryEntryItem key={entry.id} entry={entry} />
                  ))}
                </ol>
              </section>
            );
          })}
        </div>

        <div className={styles.footer}>
          <span className={styles.shownCount} role="status" aria-live="polite">
            Показано {visible.length} из {filtered.length}
          </span>
          {remaining > 0 ? (
            <Button
              view="outlined"
              size="l"
              onClick={() => setVisibleCount((value) => value + PAGE_SIZE)}
              aria-label={`Показать ещё ${Math.min(PAGE_SIZE, remaining)} из ${filtered.length} событий`}
              qa="deal-history-load-more"
            >
              Показать ещё {Math.min(PAGE_SIZE, remaining)}
            </Button>
          ) : null}
        </div>
      </>
    );
  }

  return (
    <section className={styles.history} aria-label="История сделки" data-qa="deal-history">
      {entries.length > 0 ? (
        <div className={styles.toolbar} role="search" aria-label="Фильтры истории">
          <div className={styles.filters}>
            <div className={styles.filterField}>
              <Select
                label="Тип события"
                value={[typeFilter]}
                options={TYPE_OPTIONS}
                onUpdate={(values) => {
                  const next = values[0] ?? 'all';
                  updateFilters(isEventType(next) ? next : 'all', userFilter, periodFilter);
                }}
                width="max"
                aria-label="Тип события"
                qa="deal-history-type-filter"
              />
            </div>
            <div className={styles.filterField}>
              <Select
                label="Автор"
                value={[userFilter]}
                options={authorOptions}
                onUpdate={(values) =>
                  updateFilters(typeFilter, values[0] ?? 'all', periodFilter)
                }
                width="max"
                aria-label="Автор события"
                qa="deal-history-author-filter"
              />
            </div>
            <div className={styles.filterField}>
              <Select
                label="Период"
                value={[periodFilter]}
                options={PERIOD_OPTIONS}
                onUpdate={(values) => {
                  const next = values[0] ?? 'all';
                  updateFilters(typeFilter, userFilter, isHistoryPeriod(next) ? next : 'all');
                }}
                width="max"
                aria-label="Период"
                qa="deal-history-period-filter"
              />
            </div>
            {filtersActive ? (
              <Button
                className={styles.resetButton}
                view="flat"
                size="m"
                onClick={resetFilters}
                qa="deal-history-reset"
              >
                <ArrowRotateLeft width={16} height={16} aria-hidden />
                Сбросить
              </Button>
            ) : null}
          </div>

          <span className={styles.totalCount} role="status" aria-live="polite">
            Всего событий: {filtered.length}
            {filtered.length !== entries.length ? ` из ${entries.length}` : ''}
          </span>
        </div>
      ) : null}

      {content}
    </section>
  );
}

function HistoryEntryItem({ entry }: { entry: DealHistoryEntry }) {
  const [detailsOpen, setDetailsOpen] = useState(false);
  const detailsId = `deal-history-details-${entry.id}`;

  return (
    <li className={styles.entryItem}>
      <span className={styles.entryRail} aria-hidden="true">
        <span className={`${styles.entryIcon} ${EVENT_ICON_CLASS[entry.type]}`}>
          <Icon data={EVENT_ICONS[entry.type]} size={16} />
        </span>
      </span>

      <article className={styles.entryCard} aria-labelledby={`deal-history-entry-${entry.id}`}>
        <div className={styles.entryHeader}>
          <h4 id={`deal-history-entry-${entry.id}`} className={styles.entryAction}>
            {entry.action}
          </h4>
          <Label size="xs" theme={DEAL_HISTORY_TYPE_THEMES[entry.type]}>
            {DEAL_HISTORY_TYPE_LABELS[entry.type]}
          </Label>
        </div>

        <div className={styles.actorRow}>
          {entry.isSystem ? (
            <span className={styles.systemAvatar} aria-hidden="true">
              <Gear width={16} height={16} />
            </span>
          ) : (
            <Avatar
              size="s"
              text={initials(entry.actorName)}
              aria-label={entry.actorName}
              title={entry.actorName}
            />
          )}

          <span className={styles.actorMeta}>
            <span className={styles.actorName}>{entry.actorName}</span>
            <span className={styles.actorRole}>
              {entry.isSystem
                ? 'Автоматическое действие'
                : entry.actorRoles.join(' · ') || 'Роль не указана'}
            </span>
          </span>

          <span className={styles.timing}>
            <time
              className={styles.entryTime}
              dateTime={entry.occurredAt.replace(' ', 'T')}
              title={formatHistoryDateTime(entry.occurredAt)}
            >
              {formatHistoryDateTime(entry.occurredAt)}
            </time>
            <span className={styles.entryRelative}>{formatHistoryRelative(entry.occurredAt)}</span>
          </span>
        </div>

        {entry.details.length > 0 ? (
          <div className={styles.detailsBlock}>
            <Button
              view="flat"
              size="s"
              className={styles.detailsToggle}
              aria-expanded={detailsOpen}
              aria-controls={detailsId}
              onClick={() => setDetailsOpen((value) => !value)}
              qa={`deal-history-details-toggle-${entry.id}`}
            >
              {detailsOpen ? (
                <ChevronDown width={14} height={14} aria-hidden />
              ) : (
                <ChevronRight width={14} height={14} aria-hidden />
              )}
              {detailsOpen ? 'Скрыть детали' : `Детали (${entry.details.length})`}
            </Button>
            {detailsOpen ? (
              <dl id={detailsId} className={styles.details}>
                {entry.details.map((item, index) => (
                  <HistoryDetail key={`${item.label}-${index}`} detail={item} />
                ))}
              </dl>
            ) : null}
          </div>
        ) : null}
      </article>
    </li>
  );
}

function HistoryDetail({ detail }: { detail: DealHistoryDetail }) {
  return (
    <div className={styles.detailRow}>
      <dt className={styles.detailLabel}>{detail.label}</dt>
      <dd className={styles.detailValue}>
        {detail.added || detail.removed ? (
          <ul className={styles.tagChanges} aria-label={`${detail.label}: изменения`}>
            {(detail.added ?? []).map((tag) => (
              <li key={`added-${tag}`}>
                <Label size="xs" theme="success">
                  + {tag}
                </Label>
              </li>
            ))}
            {(detail.removed ?? []).map((tag) => (
              <li key={`removed-${tag}`}>
                <Label size="xs" theme="danger">
                  − {tag}
                </Label>
              </li>
            ))}
          </ul>
        ) : detail.oldText !== undefined && detail.newText !== undefined ? (
          <span className={styles.changePair}>
            <span className={styles.oldValue}>
              <ExpandableText text={detail.oldText} />
            </span>
            <span className={styles.changeArrow} aria-hidden="true">
              →
            </span>
            <span className={styles.newValue}>
              <ExpandableText text={detail.newText} />
            </span>
          </span>
        ) : (
          <ExpandableText text={detail.newText ?? detail.value ?? '—'} />
        )}
      </dd>
    </div>
  );
}

function ExpandableText({ text, limit = 160 }: { text: string; limit?: number }) {
  const [expanded, setExpanded] = useState(false);

  if (text.length <= limit) {
    return <span title={text}>{text}</span>;
  }

  return (
    <span className={styles.expandable}>
      <Tooltip content={text} disabled={expanded}>
        <span>{expanded ? text : `${text.slice(0, limit).trimEnd()}…`}</span>
      </Tooltip>
      <Button
        view="flat"
        size="s"
        className={styles.expandButton}
        aria-expanded={expanded}
        onClick={() => setExpanded((value) => !value)}
      >
        {expanded ? 'Свернуть' : 'Показать полностью'}
      </Button>
    </span>
  );
}

function HistorySkeleton() {
  return (
    <div className={styles.skeletonList} role="status" aria-label="Загрузка истории">
      <span className={styles.visuallyHidden}>Загрузка истории сделки…</span>
      {Array.from({ length: 4 }, (_, index) => (
        <div className={styles.skeletonRow} key={index}>
          <Skeleton variant="circle" size="m" />
          <div className={styles.skeletonBody}>
            <Skeleton width="55%" height={16} />
            <Skeleton width="35%" height={12} />
            <Skeleton width="80%" height={12} />
          </div>
        </div>
      ))}
    </div>
  );
}

function initials(name: string): string {
  const letters = name
    .split(/\s+/)
    .filter(Boolean)
    .slice(0, 2)
    .map((part) => part[0]?.toUpperCase() ?? '')
    .join('');

  return letters || '?';
}

function isEventType(value: string): value is DealHistoryEventType {
  return (DEAL_HISTORY_TYPE_ORDER as string[]).includes(value);
}

function readTypeFilter(): DealHistoryEventType | 'all' {
  if (typeof window === 'undefined') return 'all';
  const raw = hashSearchParams(window.location.hash).get(TYPE_PARAM);

  return raw !== null && isEventType(raw) ? raw : 'all';
}

function readUserFilter(): string {
  if (typeof window === 'undefined') return 'all';

  return hashSearchParams(window.location.hash).get(USER_PARAM) ?? 'all';
}

function readPeriodFilter(): HistoryPeriod {
  if (typeof window === 'undefined') return 'all';
  const raw = hashSearchParams(window.location.hash).get(PERIOD_PARAM);
  return isHistoryPeriod(raw) ? raw : 'all';
}

function writeFilters(
  type: DealHistoryEventType | 'all',
  user: string,
  period: HistoryPeriod,
): void {
  if (typeof window === 'undefined') return;

  const hash = window.location.hash;
  const [path, query = ''] = hash.replace(/^#/, '').split('?');
  const params = new URLSearchParams(query);

  if (type === 'all') params.delete(TYPE_PARAM);
  else params.set(TYPE_PARAM, type);

  if (user === 'all') params.delete(USER_PARAM);
  else params.set(USER_PARAM, user);

  if (period === 'all') params.delete(PERIOD_PARAM);
  else params.set(PERIOD_PARAM, period);

  const search = params.toString();
  const nextHash = `#${path}${search ? `?${search}` : ''}`;

  if (nextHash !== hash) {
    window.history.replaceState(null, '', nextHash);
  }
}
