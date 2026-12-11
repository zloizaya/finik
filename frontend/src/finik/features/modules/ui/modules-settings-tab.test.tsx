/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Affero General Public License as published
 * by the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU Affero General Public License for more details.
 *
 * You should have received a copy of the GNU Affero General Public License
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 */

import { fireEvent, screen } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { renderWithProviders } from '../../../../test/render';
import { ModulesSettingsTab } from './modules-settings-tab';
import type { ModuleDefinition } from '../../../entities/module';

const MODULES: ModuleDefinition[] = [
  {
    key: 'auth',
    title: 'Авторизация',
    description: 'Пользователи, роли и права доступа',
    group: 'Система',
    enabled: true,
    core: true,
    softDeps: [],
    hardDeps: [],
  },
  {
    key: 'counterparty',
    title: 'Контрагенты',
    description: 'Справочник контрагентов',
    group: 'Финансы',
    enabled: true,
    core: false,
    softDeps: [],
    hardDeps: [],
  },
  {
    key: 'warehouse',
    title: 'Склады',
    description: 'Складской учёт и остатки',
    group: 'Склад',
    enabled: false,
    core: false,
    softDeps: ['product'],
    hardDeps: [],
    package: {
      name: 'finik/module-warehouse',
      version: '0.1.0',
      ref: 'abc123',
      frontendPackage: '@finik/feature-warehouse',
      frontendPath: 'packages/feature-warehouse',
      migrations: 'modules/backend/warehouse/migrations',
      slots: ['deal-detail'],
    },
  },
];

vi.mock('../api/modules-api', () => ({
  useModulesQuery: () => ({
    data: MODULES,
    isLoading: false,
    isError: false,
    refetch: vi.fn(),
  }),
  useUpdateModuleMutation: () => ({ mutate: vi.fn() }),
}));

afterEach(() => {
  window.location.hash = '';
});

describe('ModulesSettingsTab', () => {
  it('renders modules grouped by group', () => {
    renderWithProviders(<ModulesSettingsTab />);

    expect(screen.getAllByText('Контрагенты').length).toBeGreaterThan(0);
    expect(screen.getAllByText('Склады').length).toBeGreaterThan(0);
    expect(screen.getAllByText('ядро').length).toBeGreaterThan(0);
  });

  it('filters modules by search and keeps the query in the hash', () => {
    renderWithProviders(<ModulesSettingsTab />);

    fireEvent.change(screen.getByRole('textbox'), { target: { value: 'склад' } });

    expect(screen.queryAllByText('Контрагенты')).toHaveLength(0);
    expect(screen.getAllByText('Склады').length).toBeGreaterThan(0);
    expect(window.location.hash).toContain('q=');
    expect(window.location.hash).toContain('tab=modules');
  });

  it('shows an empty state and resets filters', () => {
    renderWithProviders(<ModulesSettingsTab />);

    fireEvent.change(screen.getByRole('textbox'), { target: { value: 'несуществующий модуль' } });

    expect(screen.getByText('Модули не найдены')).toBeInTheDocument();

    fireEvent.click(screen.getAllByRole('button', { name: /Сбросить фильтры/i })[0]);

    expect(screen.getAllByText('Контрагенты').length).toBeGreaterThan(0);
  });

  it('shows build-time package metadata and the runtime toggle note', () => {
    renderWithProviders(<ModulesSettingsTab />);

    fireEvent.click(screen.getAllByRole('button', { name: /Склады/ })[0]);

    expect(screen.getByText('finik/module-warehouse · 0.1.0')).toBeInTheDocument();
    expect(screen.getByText('@finik/feature-warehouse')).toBeInTheDocument();
    expect(screen.getByText('packages/feature-warehouse')).toBeInTheDocument();
    expect(screen.getByText('modules/backend/warehouse/migrations')).toBeInTheDocument();
    expect(screen.getByText('deal-detail')).toBeInTheDocument();
    expect(screen.getByText('Включение и пакеты')).toBeInTheDocument();
  });

  it('does not show package rows for a core module', () => {
    renderWithProviders(<ModulesSettingsTab />);

    fireEvent.click(screen.getAllByRole('button', { name: /Авторизация/ })[0]);

    expect(screen.getByText('Включение и пакеты')).toBeInTheDocument();
    expect(screen.queryByText('Пакет')).not.toBeInTheDocument();
  });
});
