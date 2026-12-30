/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

'use client';

import { useEffect, useId, useMemo, useRef, useState } from 'react';
import type { KeyboardEvent } from 'react';
import { Button, Card, Icon, Label, TextInput, Tooltip } from '@gravity-ui/uikit';
import {
  ChevronDown,
  ChevronLeft,
  ChevronRight,
  FileText,
  Layers,
  ListCheck,
  Lock,
  Magnifier,
  PlugConnection,
  Xmark,
} from '@gravity-ui/icons';
import clsx from 'clsx';
import {
  TAB_LABELS,
  readSettingsGroupExpansion,
  readSettingsNavCollapsed,
  searchSettingsGroups,
  settingsGroupIdForTab,
  splitSettingsSearchHighlight,
  visibleSettingsGroups,
  writeSettingsGroupExpansion,
  writeSettingsNavCollapsed,
  type SettingsGroupExpansion,
  type SettingsGroupId,
  type SettingsGroupWithTabs,
  type SettingsTab,
} from '../lib/settings-navigation';
import styles from './settings-navigation.module.css';

export interface SettingsNavigationProps {
  isDesktop: boolean;
  /** Планшет: боковая панель по умолчанию свёрнута. */
  isTablet?: boolean;
  /** Мобильный offcanvas-drawer. Если не задан, компактная навигация рендерится inline. */
  isMobile?: boolean;
  drawerOpen?: boolean;
  onCloseDrawer?: () => void;
  onCollapsedChange?: (collapsed: boolean) => void;
  visibleTabs: readonly SettingsTab[];
  activeTab: SettingsTab;
  onSelectTab: (tab: SettingsTab) => void;
}

const GROUP_ICONS: Record<SettingsGroupId, typeof Layers> = {
  general: Layers,
  integrations: PlugConnection,
  workflows: ListCheck,
  documents: FileText,
  security: Lock,
};

interface SearchResultsProps {
  groups: SettingsGroupWithTabs[];
  activeTab: SettingsTab;
  query: string;
  onSelectTab: (tab: SettingsTab) => void;
  onClearSearch: () => void;
  idPrefix: string;
  qaPrefix: string;
}

function HighlightedText({ text, query }: { text: string; query: string }) {
  const segments = splitSettingsSearchHighlight(text, query);
  return (
    <>
      {segments.map((segment, index) =>
        segment.match ? (
          <mark key={`${segment.text}-${index}`} className={styles.searchHighlight}>
            {segment.text}
          </mark>
        ) : (
          <span key={`${segment.text}-${index}`}>{segment.text}</span>
        ),
      )}
    </>
  );
}

function NavItemLabel({ tab, query }: { tab: SettingsTab; query?: string }) {
  const label = TAB_LABELS[tab];
  return (
    <Tooltip content={label} placement="top" openDelay={300}>
      <span className={styles.navItemLabel} data-settings-nav-label>
        {query ? <HighlightedText text={label} query={query} /> : label}
      </span>
    </Tooltip>
  );
}

function SearchResults({
  groups,
  activeTab,
  query,
  onSelectTab,
  onClearSearch,
  idPrefix,
  qaPrefix,
}: SearchResultsProps) {
  if (groups.length === 0) {
    return (
      <div className={styles.searchEmpty} role="status" data-qa="settings-search-empty">
        <span className={styles.searchEmptyTitle}>Ничего не найдено</span>
        <span className={styles.searchEmptyHint}>
          Попробуйте изменить запрос или проверьте доступные разделы настроек.
        </span>
        <Button view="flat" size="s" onClick={onClearSearch} qa="settings-search-reset">
          Сбросить поиск
        </Button>
      </div>
    );
  }

  return (
    <div className={styles.searchResults} data-qa={`${qaPrefix}-results`}>
      {groups.map(({ group, tabs }) => (
        <div
          key={group.id}
          className={styles.group}
          role="group"
          aria-labelledby={`${idPrefix}-search-${group.id}`}
          data-qa={`${qaPrefix}-group-${group.id}`}
        >
          <div className={styles.groupHeader} id={`${idPrefix}-search-${group.id}`}>
            <Tooltip content={group.label} placement="top" openDelay={300}>
              <span className={styles.groupTitle} data-settings-group-label>
                <HighlightedText text={group.label} query={query} />
              </span>
            </Tooltip>
            <Label size="xs" theme="clear" qa={`${qaPrefix}-count-${group.id}`} className={styles.groupCount}>
              {tabs.length}
            </Label>
          </div>
          <ul className={styles.navList}>
            {tabs.map((tab) => {
              const active = tab === activeTab;
              return (
                <li key={tab}>
                  <button
                    type="button"
                    className={clsx(styles.navItem, active && styles.navItemActive)}
                    aria-current={active ? 'page' : undefined}
                    onClick={() => onSelectTab(tab)}
                    data-settings-nav-item
                    data-qa={`settings-search-item-${tab}`}
                  >
                    <NavItemLabel tab={tab} query={query} />
                  </button>
                </li>
              );
            })}
          </ul>
        </div>
      ))}
    </div>
  );
}

function useStoredCollapsed(isTablet: boolean): [boolean, (next: boolean) => void] {
  const [collapsed, setCollapsed] = useState<boolean>(() => {
    if (typeof window === 'undefined') return isTablet;
    return readSettingsNavCollapsed(window.localStorage) ?? isTablet;
  });
  const update = (next: boolean) => {
    setCollapsed(next);
    if (typeof window !== 'undefined') {
      writeSettingsNavCollapsed(window.localStorage, next);
    }
  };
  return [collapsed, update];
}

function useGroupExpansion(): [
  SettingsGroupExpansion,
  (groupId: SettingsGroupId, expanded: boolean) => void,
] {
  const [expansion, setExpansion] = useState<SettingsGroupExpansion>(() =>
    typeof window === 'undefined' ? {} : readSettingsGroupExpansion(window.localStorage),
  );
  const update = (groupId: SettingsGroupId, expanded: boolean) => {
    setExpansion((current) => {
      const next = { ...current, [groupId]: expanded };
      if (typeof window !== 'undefined') {
        writeSettingsGroupExpansion(window.localStorage, next);
      }
      return next;
    });
  };
  return [expansion, update];
}

function handleNavArrows(event: KeyboardEvent<HTMLElement>) {
  if (!['ArrowDown', 'ArrowUp', 'Home', 'End'].includes(event.key)) return;
  const target = event.target as HTMLElement | null;
  const container = event.currentTarget;
  const items = Array.from(
    container.querySelectorAll<HTMLElement>('[data-settings-nav-item]'),
  ).filter((item) => item.offsetParent !== null && !item.hasAttribute('disabled'));
  if (items.length === 0) return;
  const index = target ? items.indexOf(target) : -1;
  if (index === -1 && event.key !== 'Home' && event.key !== 'End') return;
  event.preventDefault();
  if (event.key === 'Home') {
    items[0]?.focus();
    return;
  }
  if (event.key === 'End') {
    items[items.length - 1]?.focus();
    return;
  }
  const nextIndex =
    event.key === 'ArrowDown'
      ? (index + 1) % items.length
      : (index - 1 + items.length) % items.length;
  items[nextIndex]?.focus();
}

export function SettingsNavigation({
  isDesktop,
  isTablet = false,
  isMobile = false,
  drawerOpen = false,
  onCloseDrawer,
  onCollapsedChange,
  visibleTabs,
  activeTab,
  onSelectTab,
}: SettingsNavigationProps) {
  const idPrefix = useId();
  const rootRef = useRef<HTMLDivElement | null>(null);
  const [searchQuery, setSearchQuery] = useState('');
  const [selectedMobileGroupId, setSelectedMobileGroupId] = useState<SettingsGroupId | null>(null);
  const [collapsed, setCollapsed] = useStoredCollapsed(isTablet);
  const [groupExpansion, setGroupExpansion] = useGroupExpansion();
  const [collapsedOpenGroupId, setCollapsedOpenGroupId] = useState<SettingsGroupId | null>(null);

  const sidebarMode = isDesktop || isTablet;

  useEffect(() => {
    onCollapsedChange?.(collapsed);
  }, [collapsed, onCollapsedChange]);

  // При смене активной вкладки (в т.ч. hashchange) возвращаем компактную навигацию к её группе.
  useEffect(() => {
    // eslint-disable-next-line react-hooks/set-state-in-effect
    setSelectedMobileGroupId(null);
    const groupId = settingsGroupIdForTab(activeTab);
    if (groupId && sidebarMode) {
      if (groupExpansion[groupId] === false) {
        setGroupExpansion(groupId, true);
      }
    }
    const root = rootRef.current;
    if (!root) return;
    const timer = window.setTimeout(() => {
      const item = root.querySelector<HTMLElement>(`[data-qa="settings-tab-${activeTab}"]`);
      const scroller = root.querySelector<HTMLElement>('[data-qa="settings-nav-scroll"]');
      if (!item || !scroller) return;
      const itemRect = item.getBoundingClientRect();
      const scrollerRect = scroller.getBoundingClientRect();
      if (itemRect.top < scrollerRect.top) {
        scroller.scrollTop -= scrollerRect.top - itemRect.top + 8;
      } else if (itemRect.bottom > scrollerRect.bottom) {
        scroller.scrollTop += itemRect.bottom - scrollerRect.bottom + 8;
      }
    }, 0);
    return () => window.clearTimeout(timer);
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [activeTab, sidebarMode]);

  useEffect(() => {
    if (!isMobile || !drawerOpen) return;
    const onKeyDown = (event: globalThis.KeyboardEvent) => {
      if (event.key === 'Escape') {
        event.preventDefault();
        onCloseDrawer?.();
      }
    };
    window.addEventListener('keydown', onKeyDown);
    return () => window.removeEventListener('keydown', onKeyDown);
  }, [drawerOpen, isMobile, onCloseDrawer]);

  useEffect(() => {
    if (collapsedOpenGroupId === null) return;
    const onPointerDown = (event: globalThis.PointerEvent) => {
      const root = rootRef.current;
      if (root && !root.contains(event.target as Node)) {
        setCollapsedOpenGroupId(null);
      }
    };
    window.addEventListener('pointerdown', onPointerDown);
    return () => window.removeEventListener('pointerdown', onPointerDown);
  }, [collapsedOpenGroupId]);

  const visibleGroups = useMemo(() => visibleSettingsGroups(visibleTabs), [visibleTabs]);
  const searchGroups = useMemo(
    () => searchSettingsGroups(visibleTabs, searchQuery),
    [visibleTabs, searchQuery],
  );
  const hasSearch = searchQuery.trim() !== '';
  const firstSearchTab = searchGroups[0]?.tabs[0] ?? null;

  const activeGroupId = settingsGroupIdForTab(activeTab) ?? visibleGroups[0]?.group.id;
  const selectedGroupIsVisible =
    selectedMobileGroupId !== null &&
    visibleGroups.some((item) => item.group.id === selectedMobileGroupId);
  const mobileGroupId = selectedGroupIsVisible ? selectedMobileGroupId : activeGroupId;
  const mobileGroup =
    visibleGroups.find((item) => item.group.id === mobileGroupId) ?? visibleGroups[0];

  const handleSelect = (tab: SettingsTab) => {
    onSelectTab(tab);
    setSearchQuery('');
    setSelectedMobileGroupId(null);
    setCollapsedOpenGroupId(null);
    if (isMobile) onCloseDrawer?.();
  };

  const handleClearSearch = () => setSearchQuery('');

  const handleSearchKeyDown = (event: KeyboardEvent<HTMLInputElement>) => {
    if (event.key === 'Enter' && firstSearchTab) {
      event.preventDefault();
      handleSelect(firstSearchTab);
      return;
    }
    if (event.key === 'Escape' && searchQuery !== '') {
      event.preventDefault();
      setSearchQuery('');
    }
  };

  const searchInput = (
    <TextInput
      value={searchQuery}
      onUpdate={setSearchQuery}
      onKeyDown={handleSearchKeyDown}
      placeholder="Поиск по настройкам"
      controlProps={{ 'aria-label': 'Поиск по разделам настроек' }}
      hasClear
      startContent={<Icon data={Magnifier} size={16} aria-hidden />}
      className={styles.searchInput}
      qa="settings-search"
    />
  );

  const handleNavKeyDown = (event: KeyboardEvent<HTMLElement>) => {
    if (event.key === 'Escape' && collapsedOpenGroupId !== null) {
      event.preventDefault();
      setCollapsedOpenGroupId(null);
      return;
    }
    handleNavArrows(event);
  };

  const isGroupExpanded = (groupId: SettingsGroupId) => groupExpansion[groupId] !== false;

  const toggleGroup = (groupId: SettingsGroupId) => {
    setGroupExpansion(groupId, !isGroupExpanded(groupId));
  };

  const renderSidebar = () => (
    <Card
      view="outlined"
      className={clsx(styles.desktopCard, collapsed && styles.desktopCardCollapsed)}
      qa="settings-nav"
    >
      <div ref={rootRef} className={styles.sidebarInner}>
        <div className={styles.navHeader}>
          {!collapsed ? <span className={styles.navTitle}>Разделы</span> : null}
          <Tooltip content={collapsed ? 'Развернуть меню настроек' : 'Свернуть меню настроек'}>
            <Button
              view="flat"
              size="s"
              className={styles.collapseButton}
              aria-label={collapsed ? 'Развернуть меню настроек' : 'Свернуть меню настроек'}
              aria-expanded={!collapsed}
              onClick={() => setCollapsed(!collapsed)}
              qa="settings-nav-collapse"
            >
              <Icon data={collapsed ? ChevronRight : ChevronLeft} size={16} aria-hidden />
            </Button>
          </Tooltip>
        </div>

        {!collapsed ? <div className={styles.searchWrap}>{searchInput}</div> : null}

        <div
          className={clsx(styles.navScroll, collapsed && styles.navScrollCollapsed)}
          data-qa="settings-nav-scroll"
        >
          <nav
            className={clsx(styles.nav, collapsed && styles.collapsedNav)}
            aria-label="Разделы настроек"
            data-qa="settings-tabs"
            onKeyDown={handleNavKeyDown}
          >
          {collapsed ? (
            visibleGroups.map(({ group, tabs }) => {
              const active = group.id === activeGroupId;
              const open = collapsedOpenGroupId === group.id;
              const icon = GROUP_ICONS[group.id];
              return (
                <div key={group.id} className={styles.collapsedGroup}>
                  <Tooltip content={group.label} placement="right">
                    <button
                      type="button"
                      className={clsx(styles.collapsedGroupButton, active && styles.collapsedGroupButtonActive)}
                      aria-label={`${group.label}: ${tabs.length} разделов`}
                      aria-expanded={open}
                      aria-haspopup="true"
                      aria-current={active ? 'true' : undefined}
                      data-active={active ? 'true' : undefined}
                      onClick={() => setCollapsedOpenGroupId((current) => (current === group.id ? null : group.id))}
                      data-qa={`settings-group-icon-${group.id}`}
                    >
                      <Icon data={icon} size={18} aria-hidden />
                    </button>
                  </Tooltip>
                  {open ? (
                    <div
                      className={styles.collapsedPopover}
                      role="group"
                      aria-label={group.label}
                      data-qa={`settings-collapsed-group-${group.id}`}
                    >
                      <div className={styles.collapsedPopoverHead}>
                        <Tooltip content={group.label} placement="top" openDelay={300}>
                          <span className={styles.groupTitle} data-settings-group-label>{group.label}</span>
                        </Tooltip>
                        <Tooltip content="Количество разделов">
                          <span className={styles.groupCount}>
                            <Label size="xs" theme="clear">{tabs.length}</Label>
                          </span>
                        </Tooltip>
                      </div>
                      <ul className={styles.navList}>
                        {tabs.map((tab) => {
                          const tabActive = tab === activeTab;
                          return (
                            <li key={tab}>
                              <button
                                type="button"
                                className={clsx(styles.navItem, tabActive && styles.navItemActive)}
                                aria-current={tabActive ? 'page' : undefined}
                                onClick={() => handleSelect(tab)}
                                data-settings-nav-item
                                data-qa={`settings-tab-${tab}`}
                              >
                                <NavItemLabel tab={tab} />
                              </button>
                            </li>
                          );
                        })}
                      </ul>
                    </div>
                  ) : null}
                </div>
              );
            })
          ) : hasSearch ? (
            <SearchResults
              groups={searchGroups}
              activeTab={activeTab}
              query={searchQuery}
              onSelectTab={handleSelect}
              onClearSearch={handleClearSearch}
              idPrefix={`${idPrefix}-desktop`}
              qaPrefix="settings-search"
            />
          ) : (
            visibleGroups.map(({ group, tabs }) => {
              const expanded = isGroupExpanded(group.id);
              return (
                <div
                  key={group.id}
                  className={styles.group}
                  role="group"
                  aria-labelledby={`${idPrefix}-desktop-group-${group.id}`}
                  data-qa={`settings-group-${group.id}`}
                >
                  <div className={styles.groupHeader}>
                    <button
                      type="button"
                      className={styles.groupToggle}
                      aria-expanded={expanded}
                      aria-controls={`${idPrefix}-desktop-group-list-${group.id}`}
                      onClick={() => toggleGroup(group.id)}
                      data-qa={`settings-group-toggle-${group.id}`}
                    >
                      <Tooltip content={group.label} placement="top" openDelay={300}>
                        <span className={styles.groupTitle} id={`${idPrefix}-desktop-group-${group.id}`} data-settings-group-label>
                          {group.label}
                        </span>
                      </Tooltip>
                      <Icon
                        data={ChevronDown}
                        size={14}
                        aria-hidden
                        className={clsx(styles.groupChevron, !expanded && styles.groupChevronCollapsed)}
                      />
                    </button>
                    <Tooltip content="Количество разделов">
                      <span className={styles.groupCount}>
                        <Label size="xs" theme="clear" qa={`settings-group-count-${group.id}`}>
                          {tabs.length}
                        </Label>
                      </span>
                    </Tooltip>
                  </div>
                  {expanded ? (
                    <ul className={styles.navList} id={`${idPrefix}-desktop-group-list-${group.id}`}>
                      {tabs.map((tab) => {
                        const active = tab === activeTab;
                        return (
                          <li key={tab}>
                            <button
                              type="button"
                              className={clsx(styles.navItem, active && styles.navItemActive)}
                              aria-current={active ? 'page' : undefined}
                              onClick={() => handleSelect(tab)}
                              data-settings-nav-item
                              data-qa={`settings-tab-${tab}`}
                            >
                              <NavItemLabel tab={tab} />
                            </button>
                          </li>
                        );
                      })}
                    </ul>
                  ) : null}
                </div>
              );
            })
          )}
          </nav>
        </div>
      </div>
    </Card>
  );

  if (sidebarMode) return renderSidebar();

  const mobileGroupLabel = mobileGroup?.group.label ?? '';

  const mobileContent = (
    <Card view="outlined" className={styles.mobileCard} qa="settings-mobile-nav">
      <div className={styles.searchWrap}>{searchInput}</div>
      {hasSearch ? (
        <div data-qa="settings-mobile-search">
          <SearchResults
            groups={searchGroups}
            activeTab={activeTab}
            query={searchQuery}
            onSelectTab={handleSelect}
            onClearSearch={handleClearSearch}
            idPrefix={`${idPrefix}-mobile`}
            qaPrefix="settings-search"
          />
        </div>
      ) : (
        <>
          <div
            className={styles.mobileGroups}
            role="group"
            aria-label="Группы настроек"
            data-qa="settings-mobile-groups"
          >
            {visibleGroups.map(({ group, tabs }) => {
              const active = group.id === mobileGroupId;
              return (
                <button
                  key={group.id}
                  type="button"
                  className={clsx(styles.groupChip, active && styles.groupChipActive)}
                  aria-pressed={active}
                  onClick={() => setSelectedMobileGroupId(group.id)}
                  data-qa={`settings-mobile-group-${group.id}`}
                >
                  <span className={styles.groupChipLabel}>{group.label}</span>
                  <Tooltip content="Количество разделов">
                    <span className={styles.groupCount}>
                      <Label size="xs" theme={active ? 'info' : 'clear'}>
                        {tabs.length}
                      </Label>
                    </span>
                  </Tooltip>
                </button>
              );
            })}
          </div>
          <div
            className={styles.mobileTabs}
            role="tablist"
            aria-label={`Разделы настроек: ${mobileGroupLabel}`}
            data-qa="settings-tabs"
            onKeyDown={handleNavArrows}
          >
            {(mobileGroup?.tabs ?? []).map((tab) => {
              const active = tab === activeTab;
              return (
                <button
                  key={tab}
                  type="button"
                  role="tab"
                  aria-selected={active}
                  className={clsx(styles.mobileTab, active && styles.mobileTabActive)}
                  onClick={() => handleSelect(tab)}
                  data-settings-nav-item
                  data-qa={`settings-tab-${tab}`}
                >
                  {TAB_LABELS[tab]}
                </button>
              );
            })}
          </div>
        </>
      )}
    </Card>
  );

  if (!isMobile) return mobileContent;
  if (!drawerOpen) return null;

  return (
    <div
      className={styles.drawerOverlay}
      data-qa="settings-mobile-overlay"
      onClick={(event) => {
        if (event.target === event.currentTarget) onCloseDrawer?.();
      }}
    >
      <aside
        className={styles.drawerPanel}
        role="dialog"
        aria-modal="true"
        aria-label="Разделы настроек"
      >
        <div className={styles.drawerHeader}>
          <span className={styles.drawerTitle}>Настройки</span>
          <Button
            view="flat"
            size="s"
            aria-label="Закрыть меню настроек"
            onClick={() => onCloseDrawer?.()}
            qa="settings-mobile-close"
          >
            <Icon data={Xmark} size={16} aria-hidden />
          </Button>
        </div>
        <div className={styles.drawerBody} data-qa="settings-mobile-body">
          {mobileContent}
        </div>
      </aside>
    </div>
  );
}
