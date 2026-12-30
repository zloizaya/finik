/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { beforeEach, describe, expect, it, vi } from 'vitest';
import { fireEvent, screen } from '@testing-library/react';
import { renderWithProviders } from '../../../../test/render';
import { SettingsNavigation } from './settings-navigation';
import type { SettingsTab } from '../lib/settings-navigation';

const VISIBLE_TABS: SettingsTab[] = ['system', 'crm', 'tasks', 'security'];

function searchInput(): HTMLInputElement {
  return screen.getByRole('textbox', {
    name: 'Поиск по разделам настроек',
  }) as HTMLInputElement;
}

describe('SettingsNavigation', () => {
  beforeEach(() => {
    window.localStorage.clear();
  });

  it('renders grouped desktop navigation with counts and only visible groups', () => {
    const onSelectTab = vi.fn();
    renderWithProviders(
      <SettingsNavigation
        isDesktop
        visibleTabs={VISIBLE_TABS}
        activeTab="system"
        onSelectTab={onSelectTab}
      />,
    );

    expect(
      screen.getByRole('navigation', { name: 'Разделы настроек' }),
    ).toHaveAttribute('data-qa', 'settings-tabs');
    expect(document.querySelector('[data-qa="settings-group-general"]')).not.toBeNull();
    expect(document.querySelector('[data-qa="settings-group-integrations"]')).not.toBeNull();
    expect(document.querySelector('[data-qa="settings-group-workflows"]')).not.toBeNull();
    expect(document.querySelector('[data-qa="settings-group-documents"]')).toBeNull();
    expect(document.querySelector('[data-qa="settings-group-security"]')).not.toBeNull();
    expect(screen.getByRole('button', { name: 'Системные' })).toHaveAttribute(
      'aria-current',
      'page',
    );

    fireEvent.click(screen.getByRole('button', { name: 'CRM' }));
    expect(onSelectTab).toHaveBeenCalledWith('crm');
  });

  it('filters visible tabs by search, selects first result with Enter and clears with Escape', () => {
    const onSelectTab = vi.fn();
    renderWithProviders(
      <SettingsNavigation
        isDesktop
        visibleTabs={VISIBLE_TABS}
        activeTab="system"
        onSelectTab={onSelectTab}
      />,
    );

    fireEvent.change(searchInput(), { target: { value: 'crm' } });
    expect(document.querySelector('[data-qa="settings-search-results"]')).not.toBeNull();
    expect(screen.queryByRole('button', { name: 'Системные' })).not.toBeInTheDocument();
    expect(
      document.querySelector('[data-qa="settings-search-item-crm"]'),
    ).not.toBeNull();

    fireEvent.keyDown(searchInput(), { key: 'Enter' });
    expect(onSelectTab).toHaveBeenCalledWith('crm');
    expect(document.querySelector('[data-qa="settings-group-general"]')).not.toBeNull();

    fireEvent.change(searchInput(), { target: { value: 'задачи' } });
    expect(document.querySelector('[data-qa="settings-search-item-tasks"]')).not.toBeNull();
    fireEvent.keyDown(searchInput(), { key: 'Escape' });
    expect(searchInput().value).toBe('');
    expect(document.querySelector('[data-qa="settings-group-general"]')).not.toBeNull();
  });

  it('clicking a search result selects the tab', () => {
    const onSelectTab = vi.fn();
    renderWithProviders(
      <SettingsNavigation
        isDesktop
        visibleTabs={VISIBLE_TABS}
        activeTab="system"
        onSelectTab={onSelectTab}
      />,
    );

    fireEvent.change(searchInput(), { target: { value: 'безопасность' } });
    fireEvent.click(document.querySelector('[data-qa="settings-search-item-security"]') as HTMLElement);
    expect(onSelectTab).toHaveBeenCalledWith('security');
  });

  it('search ignores tabs that are not visible and shows an empty state', () => {
    const onSelectTab = vi.fn();
    renderWithProviders(
      <SettingsNavigation
        isDesktop
        visibleTabs={['system', 'tasks']}
        activeTab="system"
        onSelectTab={onSelectTab}
      />,
    );

    fireEvent.change(searchInput(), { target: { value: 'wazzup' } });
    expect(document.querySelector('[data-qa="settings-search-empty"]')).not.toBeNull();
    expect(screen.getByText('Ничего не найдено')).toBeInTheDocument();
    expect(document.querySelector('[data-qa="settings-search-item-wazzup"]')).toBeNull();
  });

  it('renders compact mobile navigation with group selector and child tabs', () => {
    const onSelectTab = vi.fn();
    renderWithProviders(
      <SettingsNavigation
        isDesktop={false}
        visibleTabs={VISIBLE_TABS}
        activeTab="system"
        onSelectTab={onSelectTab}
      />,
    );

    expect(document.querySelector('[data-qa="settings-mobile-nav"]')).not.toBeNull();
    expect(document.querySelector('[data-qa="settings-mobile-groups"]')).not.toBeNull();
    expect(document.querySelector('[data-qa="settings-tabs"]')).not.toBeNull();
    expect(
      document.querySelector('[data-qa="settings-mobile-group-general"]'),
    ).toHaveAttribute('aria-pressed', 'true');
    expect(screen.getByRole('tab', { name: 'Системные' })).toBeInTheDocument();
    expect(screen.queryByRole('tab', { name: 'CRM' })).not.toBeInTheDocument();

    fireEvent.click(
      document.querySelector('[data-qa="settings-mobile-group-integrations"]') as HTMLElement,
    );
    expect(screen.getByRole('tab', { name: 'CRM' })).toBeInTheDocument();
    expect(screen.queryByRole('tab', { name: 'Системные' })).not.toBeInTheDocument();

    fireEvent.click(screen.getByRole('tab', { name: 'CRM' }));
    expect(onSelectTab).toHaveBeenCalledWith('crm');
  });

  it('mobile search results are grouped and selectable', () => {
    const onSelectTab = vi.fn();
    renderWithProviders(
      <SettingsNavigation
        isDesktop={false}
        visibleTabs={VISIBLE_TABS}
        activeTab="system"
        onSelectTab={onSelectTab}
      />,
    );

    fireEvent.change(searchInput(), { target: { value: 'интеграции' } });
    expect(document.querySelector('[data-qa="settings-mobile-search"]')).not.toBeNull();
    expect(document.querySelector('[data-qa="settings-mobile-groups"]')).toBeNull();
    expect(document.querySelector('[data-qa="settings-search-group-integrations"]')).not.toBeNull();
    fireEvent.click(document.querySelector('[data-qa="settings-search-item-crm"]') as HTMLElement);
    expect(onSelectTab).toHaveBeenCalledWith('crm');
  });
  it('collapses the desktop menu, persists state and opens group popover', () => {
    const onCollapsedChange = vi.fn();
    renderWithProviders(
      <SettingsNavigation
        isDesktop
        visibleTabs={VISIBLE_TABS}
        activeTab="system"
        onSelectTab={vi.fn()}
        onCollapsedChange={onCollapsedChange}
      />,
    );

    fireEvent.click(document.querySelector('[data-qa="settings-nav-collapse"]') as HTMLElement);
    expect(onCollapsedChange).toHaveBeenCalledWith(true);
    expect(window.localStorage.getItem('finik.settings.nav.collapsed')).toBe('1');
    expect(document.querySelector('[data-qa="settings-group-general"]')).toBeNull();
    expect(document.querySelector('[data-qa="settings-group-icon-general"]')).not.toBeNull();

    fireEvent.click(document.querySelector('[data-qa="settings-group-icon-general"]') as HTMLElement);
    expect(document.querySelector('[data-qa="settings-collapsed-group-general"]')).not.toBeNull();
    expect(document.querySelector('[data-qa="settings-tab-system"]')).not.toBeNull();
  });

  it('remembers collapsed groups and highlights search matches', () => {
    renderWithProviders(
      <SettingsNavigation
        isDesktop
        visibleTabs={VISIBLE_TABS}
        activeTab="system"
        onSelectTab={vi.fn()}
      />,
    );

    fireEvent.click(document.querySelector('[data-qa="settings-group-toggle-integrations"]') as HTMLElement);
    expect(document.querySelector('[data-qa="settings-tab-crm"]')).toBeNull();
    expect(JSON.parse(window.localStorage.getItem('finik.settings.nav.groups') ?? '{}')).toMatchObject({
      integrations: false,
    });
    fireEvent.click(document.querySelector('[data-qa="settings-group-toggle-integrations"]') as HTMLElement);
    expect(document.querySelector('[data-qa="settings-tab-crm"]')).not.toBeNull();

    fireEvent.change(searchInput(), { target: { value: 'crm' } });
    expect(document.querySelector('mark')?.textContent).toBe('CRM');
  });

  it('defaults to collapsed sidebar on tablet and closes mobile drawer by Escape', () => {
    const { unmount } = renderWithProviders(
      <SettingsNavigation
        isDesktop={false}
        isTablet
        visibleTabs={VISIBLE_TABS}
        activeTab="system"
        onSelectTab={vi.fn()}
      />,
    );
    expect(document.querySelector('[data-qa="settings-nav-collapse"]')).toHaveAttribute(
      'aria-expanded',
      'false',
    );
    expect(document.querySelector('[data-qa="settings-group-icon-general"]')).not.toBeNull();
    expect(document.querySelector('[data-qa="settings-tab-system"]')).toBeNull();
    unmount();

    const onCloseDrawer = vi.fn();
    renderWithProviders(
      <SettingsNavigation
        isDesktop={false}
        isMobile
        drawerOpen
        onCloseDrawer={onCloseDrawer}
        visibleTabs={VISIBLE_TABS}
        activeTab="system"
        onSelectTab={vi.fn()}
      />,
    );
    expect(document.querySelector('[data-qa="settings-mobile-overlay"]')).not.toBeNull();
    fireEvent.keyDown(window, { key: 'Escape' });
    expect(onCloseDrawer).toHaveBeenCalled();
  });

});
