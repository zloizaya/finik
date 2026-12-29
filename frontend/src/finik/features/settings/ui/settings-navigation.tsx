/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

'use client';

import { useEffect, useId, useMemo, useState } from 'react';
import type { KeyboardEvent } from 'react';
import { Button, Card, Icon, Label, TextInput } from '@gravity-ui/uikit';
import { Magnifier } from '@gravity-ui/icons';
import clsx from 'clsx';
import {
  TAB_LABELS,
  searchSettingsGroups,
  settingsGroupIdForTab,
  visibleSettingsGroups,
  type SettingsGroupId,
  type SettingsGroupWithTabs,
  type SettingsTab,
} from '../lib/settings-navigation';
import styles from './settings-navigation.module.css';

export interface SettingsNavigationProps {
  isDesktop: boolean;
  visibleTabs: readonly SettingsTab[];
  activeTab: SettingsTab;
  onSelectTab: (tab: SettingsTab) => void;
}

interface SearchResultsProps {
  groups: SettingsGroupWithTabs[];
  activeTab: SettingsTab;
  onSelectTab: (tab: SettingsTab) => void;
  onClearSearch: () => void;
  idPrefix: string;
  qaPrefix: string;
}

function SearchResults({
  groups,
  activeTab,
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
          Очистить поиск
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
            <span className={styles.groupTitle}>{group.label}</span>
            <Label size="xs" theme="clear" qa={`${qaPrefix}-count-${group.id}`}>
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
                    data-qa={`settings-search-item-${tab}`}
                  >
                    <span className={styles.navItemLabel}>{TAB_LABELS[tab]}</span>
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

export function SettingsNavigation({
  isDesktop,
  visibleTabs,
  activeTab,
  onSelectTab,
}: SettingsNavigationProps) {
  const idPrefix = useId();
  const [searchQuery, setSearchQuery] = useState('');
  const [selectedMobileGroupId, setSelectedMobileGroupId] = useState<SettingsGroupId | null>(null);

  // При смене активной вкладки (в т.ч. hashchange) возвращаем компактную навигацию к её группе.
  useEffect(() => {
    // eslint-disable-next-line react-hooks/set-state-in-effect
    setSelectedMobileGroupId(null);
  }, [activeTab]);

  const visibleGroups = useMemo(() => visibleSettingsGroups(visibleTabs), [visibleTabs]);
  const searchGroups = useMemo(
    () => searchSettingsGroups(visibleTabs, searchQuery),
    [visibleTabs, searchQuery],
  );
  const hasSearch = searchQuery.trim() !== '';
  const firstSearchTab = searchGroups[0]?.tabs[0] ?? null;

  const activeGroupId =
    settingsGroupIdForTab(activeTab) ?? visibleGroups[0]?.group.id;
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
  };

  const handleClearSearch = () => {
    setSearchQuery('');
  };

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

  if (isDesktop) {
    return (
      <Card view="outlined" className={styles.desktopCard} qa="settings-nav">
        <div className={styles.searchWrap}>{searchInput}</div>
        <nav
          className={styles.nav}
          aria-label="Разделы настроек"
          data-qa="settings-tabs"
        >
          {hasSearch ? (
            <SearchResults
              groups={searchGroups}
              activeTab={activeTab}
              onSelectTab={handleSelect}
              onClearSearch={handleClearSearch}
              idPrefix={`${idPrefix}-desktop`}
              qaPrefix="settings-search"
            />
          ) : (
            visibleGroups.map(({ group, tabs }) => (
              <div
                key={group.id}
                className={styles.group}
                role="group"
                aria-labelledby={`${idPrefix}-desktop-group-${group.id}`}
                data-qa={`settings-group-${group.id}`}
              >
                <div
                  className={styles.groupHeader}
                  id={`${idPrefix}-desktop-group-${group.id}`}
                >
                  <span className={styles.groupTitle}>{group.label}</span>
                  <Label size="xs" theme="clear" qa={`settings-group-count-${group.id}`}>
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
                          onClick={() => handleSelect(tab)}
                          data-qa={`settings-tab-${tab}`}
                        >
                          <span className={styles.navItemLabel}>{TAB_LABELS[tab]}</span>
                        </button>
                      </li>
                    );
                  })}
                </ul>
              </div>
            ))
          )}
        </nav>
      </Card>
    );
  }

  const mobileGroupLabel = mobileGroup?.group.label ?? '';

  return (
    <Card view="outlined" className={styles.mobileCard} qa="settings-mobile-nav">
      <div className={styles.searchWrap}>{searchInput}</div>
      {hasSearch ? (
        <div data-qa="settings-mobile-search">
          <SearchResults
            groups={searchGroups}
            activeTab={activeTab}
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
                  <Label size="xs" theme={active ? 'info' : 'clear'}>
                    {tabs.length}
                  </Label>
                </button>
              );
            })}
          </div>
          <div
            className={styles.mobileTabs}
            role="tablist"
            aria-label={`Разделы настроек: ${mobileGroupLabel}`}
            data-qa="settings-tabs"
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
}
