'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { KeyboardEvent } from 'react';
import type { DealTabId } from '../lib/deal-tabs';
import styles from './deal-detail.module.css';

export interface DealTabItem {
  id: DealTabId;
  label: string;
  /** Счётчик: null/undefined/0 не показывается (в т.ч. во время загрузки). */
  count?: number | null;
}

export interface DealTabsProps {
  tabs: readonly DealTabItem[];
  activeTab: DealTabId;
  onSelectTab: (tab: DealTabId) => void;
}

export function DealTabBar({ tabs, activeTab, onSelectTab }: DealTabsProps) {
  const handleKeyDown = (event: KeyboardEvent<HTMLButtonElement>, index: number) => {
    let nextIndex = index;
    if (event.key === 'ArrowRight' || event.key === 'ArrowDown') {
      nextIndex = (index + 1) % tabs.length;
    } else if (event.key === 'ArrowLeft' || event.key === 'ArrowUp') {
      nextIndex = (index - 1 + tabs.length) % tabs.length;
    } else if (event.key === 'Home') {
      nextIndex = 0;
    } else if (event.key === 'End') {
      nextIndex = tabs.length - 1;
    } else {
      return;
    }
    event.preventDefault();
    const next = tabs[nextIndex];
    if (!next) return;
    onSelectTab(next.id);
    window.setTimeout(() => {
      document.getElementById(`deal-tab-${next.id}`)?.focus();
    }, 0);
  };

  return (
    <div
      className={styles.tabsBar}
      role="tablist"
      aria-label="Разделы сделки"
      data-qa="deal-tabs"
    >
      {tabs.map((tab, index) => {
        const active = tab.id === activeTab;
        const showCount = typeof tab.count === 'number' && tab.count > 0;
        return (
          <button
            key={tab.id}
            id={`deal-tab-${tab.id}`}
            type="button"
            role="tab"
            aria-selected={active}
            aria-controls={`deal-panel-${tab.id}`}
            tabIndex={active ? 0 : -1}
            className={active ? `${styles.tab} ${styles.tabActive}` : styles.tab}
            onClick={() => onSelectTab(tab.id)}
            onKeyDown={(event) => handleKeyDown(event, index)}
            data-qa={`deal-tab-${tab.id}`}
          >
            <span>{tab.label}</span>
            {showCount ? (
              <span className={styles.tabBadge} data-qa={`deal-tab-count-${tab.id}`}>
                {tab.count}
              </span>
            ) : null}
          </button>
        );
      })}
    </div>
  );
}
