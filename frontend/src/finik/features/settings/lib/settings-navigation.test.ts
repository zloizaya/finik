/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest';
import {
  SETTINGS_GROUPS,
  SETTINGS_TABS,
  buildSettingsTabHash,
  isSettingsTab,
  normalizeSettingsSearch,
  parseSettingsTabFromHash,
  readSettingsTabStorage,
  resolveInitialSettingsTab,
  searchSettingsGroups,
  settingsGroupIdForTab,
  visibleSettingsGroups,
  visibleSettingsTabs,
  writeSettingsTabStorage,
  readSettingsNavCollapsed,
  writeSettingsNavCollapsed,
  readSettingsGroupExpansion,
  writeSettingsGroupExpansion,
  splitSettingsSearchHighlight,
  type SettingsTab,
} from './settings-navigation';

const ALL_VISIBLE = {
  fullSettings: true,
  taskSettings: true,
  absenceSettings: true,
  numberingVisible: true,
  modules: undefined,
};

describe('settings navigation groups', () => {
  it('covers all 18 tabs exactly once in semantic groups', () => {
    expect(
      SETTINGS_GROUPS.map((group) => ({ label: group.label, tabs: group.tabs })),
    ).toEqual([
      { label: 'Общее', tabs: ['system', 'payroll', 'modules', 'currency'] },
      {
        label: 'Интеграции',
        tabs: ['bank', 'bots', 'crm', 'onec', 'dadata', 'salebot', 'bizon365', 'uis', 'wazzup'],
      },
      { label: 'Рабочие процессы', tabs: ['tasks', 'absences'] },
      { label: 'Документы', tabs: ['templates', 'numbering'] },
      { label: 'Безопасность', tabs: ['security'] },
    ]);
    expect(SETTINGS_TABS).toHaveLength(18);
    expect(new Set(SETTINGS_TABS).size).toBe(18);
  });

  it('resolves the group for a tab', () => {
    expect(settingsGroupIdForTab('payroll')).toBe('general');
    expect(settingsGroupIdForTab('wazzup')).toBe('integrations');
    expect(settingsGroupIdForTab('tasks')).toBe('workflows');
    expect(settingsGroupIdForTab('numbering')).toBe('documents');
    expect(settingsGroupIdForTab('security')).toBe('security');
  });

  it('drops groups without visible tabs', () => {
    expect(
      visibleSettingsGroups(['system', 'tasks', 'security']).map((item) => ({
        id: item.group.id,
        tabs: item.tabs,
      })),
    ).toEqual([
      { id: 'general', tabs: ['system'] },
      { id: 'workflows', tabs: ['tasks'] },
      { id: 'security', tabs: ['security'] },
    ]);
  });
});

describe('settings visibility', () => {
  it('shows all tabs when allowed and modules are enabled', () => {
    expect(visibleSettingsTabs(ALL_VISIBLE)).toEqual([...SETTINGS_TABS]);
  });

  it('hides disabled modules, absences and numbering according to permissions', () => {
    const visible = visibleSettingsTabs({
      ...ALL_VISIBLE,
      absenceSettings: false,
      numberingVisible: false,
      modules: {
        bank: false,
        bot: false,
        crm: false,
        'document-template': false,
      },
    });

    expect(visible).not.toContain('bank');
    expect(visible).not.toContain('bots');
    expect(visible).not.toContain('crm');
    expect(visible).not.toContain('templates');
    expect(visible).not.toContain('absences');
    expect(visible).not.toContain('numbering');
    expect(visible).toContain('system');
    expect(visible).toContain('tasks');
    expect(visible).toContain('security');
  });

  it('supports narrow manager/accountant access', () => {
    const base = {
      fullSettings: false,
      taskSettings: false,
      absenceSettings: false,
      numberingVisible: false,
      modules: undefined,
    };

    expect(visibleSettingsTabs(base)).toEqual([]);
    expect(visibleSettingsTabs({ ...base, taskSettings: true })).toEqual(['tasks']);
    expect(
      visibleSettingsTabs({ ...base, taskSettings: true, numberingVisible: true }),
    ).toEqual(['numbering', 'tasks']);
    expect(
      visibleSettingsTabs({
        ...base,
        taskSettings: true,
        numberingVisible: true,
        modules: { task: false },
      }),
    ).toEqual(['numbering']);
  });
});

describe('settings search', () => {
  const allTabs = visibleSettingsTabs(ALL_VISIBLE);

  it('returns nothing for an empty query', () => {
    expect(searchSettingsGroups(allTabs, '   ')).toEqual([]);
  });

  it('matches tab labels, keywords, metadata and group names', () => {
    expect(searchSettingsGroups(allTabs, 'wazzup')).toEqual([
      expect.objectContaining({
        group: expect.objectContaining({ id: 'integrations' }),
        tabs: ['wazzup'],
      }),
    ]);

    expect(searchSettingsGroups(allTabs, 'ндс')).toEqual([
      expect.objectContaining({
        group: expect.objectContaining({ id: 'general' }),
        tabs: ['system'],
      }),
    ]);

    expect(searchSettingsGroups(allTabs, 'дивиденд')).toEqual([
      expect.objectContaining({
        group: expect.objectContaining({ id: 'general' }),
        tabs: ['system'],
      }),
    ]);

    const integrationGroups = searchSettingsGroups(allTabs, 'Интеграции');
    expect(integrationGroups).toHaveLength(1);
    expect(integrationGroups[0]?.group.id).toBe('integrations');
    expect(integrationGroups[0]?.tabs).toEqual(
      SETTINGS_GROUPS.find((group) => group.id === 'integrations')?.tabs,
    );
  });

  it('matches case-insensitively with ё normalized to е', () => {
    expect(normalizeSettingsSearch('  ЁЛКА   CRM!! ')).toBe('елка crm');
    expect(
      searchSettingsGroups(allTabs, '  СИСТЕМНЫЕ   ндс ').flatMap((item) => item.tabs),
    ).toContain('system');
    expect(
      searchSettingsGroups(allTabs, 'счёт').flatMap((item) => item.tabs),
    ).toContain('numbering');
  });

  it('searches only tabs visible to the current user and modules', () => {
    const visible: SettingsTab[] = ['system', 'tasks'];
    expect(searchSettingsGroups(visible, 'wazzup')).toEqual([]);
    expect(searchSettingsGroups(visible, 'Банки')).toEqual([]);
    expect(searchSettingsGroups(visible, 'Интеграции')).toEqual([]);
    expect(searchSettingsGroups(visible, 'Рабочие процессы')).toEqual([
      expect.objectContaining({
        group: expect.objectContaining({ id: 'workflows' }),
        tabs: ['tasks'],
      }),
    ]);
  });
});

describe('settings tab persistence helpers', () => {
  it('parses and validates tab from hash', () => {
    expect(isSettingsTab('crm')).toBe(true);
    expect(isSettingsTab('unknown')).toBe(false);
    expect(isSettingsTab(null)).toBe(false);

    expect(parseSettingsTabFromHash('#/settings?tab=crm')).toBe('crm');
    expect(parseSettingsTabFromHash('#/settings?foo=1&tab=wazzup')).toBe('wazzup');
    expect(parseSettingsTabFromHash('#/settings')).toBeNull();
    expect(parseSettingsTabFromHash('#/settings?tab=unknown')).toBeNull();
    expect(parseSettingsTabFromHash('')).toBeNull();
  });

  it('accepts document-templates URL alias', () => {
    expect(parseSettingsTabFromHash('#/settings?tab=document-templates')).toBe('templates');
    expect(
      resolveInitialSettingsTab({
        hash: '#/settings?tab=document-templates',
        stored: null,
        fallback: 'system',
      }),
    ).toBe('templates');
  });

  it('resolves initial tab with hash priority over storage and fallback', () => {
    expect(
      resolveInitialSettingsTab({
        hash: '#/settings?tab=crm',
        stored: 'uis',
        fallback: 'system',
      }),
    ).toBe('crm');

    expect(
      resolveInitialSettingsTab({
        hash: '#/settings?tab=unknown',
        stored: 'uis',
        fallback: 'system',
      }),
    ).toBe('uis');

    expect(
      resolveInitialSettingsTab({
        hash: '#/settings',
        stored: 'invalid',
        fallback: 'system',
      }),
    ).toBe('system');
  });

  it('builds hash preserving base and unrelated query params', () => {
    expect(buildSettingsTabHash('', 'wazzup')).toBe('#/settings?tab=wazzup');
    expect(buildSettingsTabHash('#/settings', 'crm')).toBe('#/settings?tab=crm');
    expect(buildSettingsTabHash('#/settings?tab=system', 'uis')).toBe('#/settings?tab=uis');
    expect(buildSettingsTabHash('#/settings?foo=1&tab=system', 'tasks')).toBe(
      '#/settings?foo=1&tab=tasks',
    );
  });

  it('reads and writes tab storage safely', () => {
    const store = new Map<string, string>();
    const storage = {
      getItem: (key: string) => store.get(key) ?? null,
      setItem: (key: string, value: string) => {
        store.set(key, value);
      },
    };

    expect(readSettingsTabStorage(storage)).toBeNull();
    writeSettingsTabStorage(storage, 'tasks');
    expect(readSettingsTabStorage(storage)).toBe('tasks');
    expect(store.get('finik.settings.tab')).toBe('tasks');

    store.set('finik.settings.tab', 'invalid');
    expect(readSettingsTabStorage(storage)).toBeNull();

    const brokenStorage = {
      getItem: () => {
        throw new Error('storage unavailable');
      },
      setItem: () => {
        throw new Error('storage unavailable');
      },
    };
    expect(readSettingsTabStorage(brokenStorage)).toBeNull();
    expect(() => writeSettingsTabStorage(brokenStorage, 'crm')).not.toThrow();
    expect(readSettingsTabStorage(null)).toBeNull();
    expect(() => writeSettingsTabStorage(null, 'crm')).not.toThrow();
  });
});

describe('settings navigation collapse, groups and highlight helpers', () => {
  it('persists collapsed state and group expansion safely', () => {
    const store = new Map<string, string>();
    const storage = {
      getItem: (key: string) => store.get(key) ?? null,
      setItem: (key: string, value: string) => {
        store.set(key, value);
      },
    };

    expect(readSettingsNavCollapsed(storage)).toBeNull();
    writeSettingsNavCollapsed(storage, true);
    expect(readSettingsNavCollapsed(storage)).toBe(true);
    writeSettingsNavCollapsed(storage, false);
    expect(readSettingsNavCollapsed(storage)).toBe(false);

    expect(readSettingsGroupExpansion(storage)).toEqual({});
    writeSettingsGroupExpansion(storage, { integrations: false, general: true });
    expect(readSettingsGroupExpansion(storage)).toEqual({ integrations: false, general: true });
    store.set('finik.settings.nav.groups', '{bad json');
    expect(readSettingsGroupExpansion(storage)).toEqual({});
    expect(readSettingsNavCollapsed(null)).toBeNull();
    expect(readSettingsGroupExpansion(null)).toEqual({});
  });

  it('splits text into highlighted and plain search segments', () => {
    expect(splitSettingsSearchHighlight('Wazzup', 'waz')).toEqual([
      { text: 'Waz', match: true },
      { text: 'zup', match: false },
    ]);
    expect(splitSettingsSearchHighlight('Безопасность', '')).toEqual([
      { text: 'Безопасность', match: false },
    ]);
    expect(splitSettingsSearchHighlight('Счёт', 'счет')).toEqual([
      { text: 'Счёт', match: true },
    ]);
    expect(splitSettingsSearchHighlight('CRM', 'zzz')).toEqual([
      { text: 'CRM', match: false },
    ]);
  });
});
