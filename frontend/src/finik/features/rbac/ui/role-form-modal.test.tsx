/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { beforeEach, describe, expect, it, vi } from 'vitest';
import { fireEvent, screen } from '@testing-library/react';
import { renderWithProviders } from '../../../../test/render';
import type { RbacModuleMetadata, Role } from '../../../entities/rbac';
import { RoleFormModal } from './role-form-modal';

const mocks = vi.hoisted(() => ({
  walletsQuery: vi.fn(),
  budgetsQuery: vi.fn(),
}));

vi.mock('../../wallets/api/wallet-api', () => ({
  useWalletsQuery: mocks.walletsQuery,
}));

vi.mock('../../budgets/api/budget-api', () => ({
  useBudgetsQuery: mocks.budgetsQuery,
}));

const MODULES: RbacModuleMetadata[] = [
  { key: 'wallet', title: 'Счета', group: 'Финансы', core: true },
  { key: 'budget', title: 'Бюджеты', group: 'Финансы', core: false },
  { key: 'report', title: 'Отчёты', group: 'Финансы', core: false },
];

const WALLET_PERMISSIONS = [
  'wallet/index',
  'wallet/view',
  'wallet/create',
  'wallet/update',
];

const PERMISSIONS = [
  ...WALLET_PERMISSIONS,
  'budget/index',
  'budget/view',
  'report/income-statement',
];

const PERMISSION_MODULES = {
  'wallet/index': 'wallet',
  'wallet/view': 'wallet',
  'wallet/create': 'wallet',
  'wallet/update': 'wallet',
  'budget/index': 'budget',
  'budget/view': 'budget',
  'report/income-statement': 'report',
};

function queryQa(qa: string): HTMLElement | null {
  return document.querySelector<HTMLElement>(`[data-qa="${qa}"]`);
}

function qaElement(qa: string): HTMLElement {
  const element = queryQa(qa);
  expect(element).not.toBeNull();
  return element as HTMLElement;
}

function checkboxByQa(qa: string): HTMLInputElement {
  const element = qaElement(qa);
  const input = element instanceof HTMLInputElement ? element : element.querySelector('input');
  expect(input).toBeInstanceOf(HTMLInputElement);
  return input as HTMLInputElement;
}

function searchInput(): HTMLInputElement {
  const input = qaElement('role-permission-search').querySelector('input');
  expect(input).toBeInstanceOf(HTMLInputElement);
  return input as HTMLInputElement;
}

function renderModal(overrides: Partial<Parameters<typeof RoleFormModal>[0]> = {}) {
  return renderWithProviders(
    <RoleFormModal
      open
      mode="create"
      permissions={PERMISSIONS}
      modules={MODULES}
      permissionModules={PERMISSION_MODULES}
      onClose={vi.fn()}
      onSubmit={vi.fn(async () => undefined)}
      {...overrides}
    />,
  );
}

function editRole(overrides: Partial<Role> = {}): Role {
  return {
    name: 'scoped-wallet-role',
    description: 'Role with wallet scope only.',
    permissions: ['report/income-statement'],
    walletIds: [7],
    budgetIds: [],
    userCount: 0,
    system: false,
    ...overrides,
  };
}

describe('RoleFormModal permissions UX', () => {
  beforeEach(() => {
    vi.clearAllMocks();
    mocks.walletsQuery.mockReturnValue({
      data: { items: [{ id: 7, name: 'Касса', currency: 'RUB', isActive: true }], total: 1 },
      isLoading: false,
    });
    mocks.budgetsQuery.mockReturnValue({
      data: { items: [], total: 0 },
      isLoading: false,
    });
  });

  it('filters permissions by route and by module title', () => {
    renderModal();

    fireEvent.change(searchInput(), { target: { value: 'income' } });

    expect(queryQa('role-permission-report/income-statement')).not.toBeNull();
    expect(queryQa('role-permission-wallet/index')).toBeNull();

    fireEvent.change(searchInput(), { target: { value: 'Счета' } });

    expect(queryQa('role-permission-wallet/index')).not.toBeNull();
    expect(queryQa('role-permission-report/income-statement')).toBeNull();
  });

  it('filters groups with module chips and shows route keys and counts', () => {
    renderModal();

    const walletChip = screen.getByRole('button', { name: /Счета \(wallet\)/ });
    expect(walletChip).toHaveTextContent(`${WALLET_PERMISSIONS.length}`);

    fireEvent.click(walletChip);

    expect(queryQa('role-permission-wallet/index')).not.toBeNull();
    expect(queryQa('role-permission-report/income-statement')).toBeNull();

    fireEvent.click(screen.getByRole('button', { name: /Счета \(wallet\)/ }));

    expect(queryQa('role-permission-report/income-statement')).not.toBeNull();
  });

  it('selects and clears every permission of a group from its toolbar', () => {
    renderModal();

    fireEvent.click(qaElement('role-group-toggle-wallet'));

    for (const permission of WALLET_PERMISSIONS) {
      expect(checkboxByQa(`role-permission-${permission}`)).toBeChecked();
    }
    expect(checkboxByQa('role-permission-budget/index')).not.toBeChecked();

    fireEvent.click(qaElement('role-group-toggle-wallet'));

    for (const permission of WALLET_PERMISSIONS) {
      expect(checkboxByQa(`role-permission-${permission}`)).not.toBeChecked();
    }
  });

  it('grants and clears all wallet/* permissions from the master toggle', () => {
    renderModal();

    expect(checkboxByQa('role-wallet-access-toggle')).not.toBeChecked();

    fireEvent.click(checkboxByQa('role-wallet-access-toggle'));

    for (const permission of WALLET_PERMISSIONS) {
      expect(checkboxByQa(`role-permission-${permission}`)).toBeChecked();
    }
    expect(checkboxByQa('role-permission-budget/index')).not.toBeChecked();

    fireEvent.click(checkboxByQa('role-wallet-access-toggle'));

    for (const permission of WALLET_PERMISSIONS) {
      expect(checkboxByQa(`role-permission-${permission}`)).not.toBeChecked();
    }
  });

  it('warns when wallets are selected but no wallet/* permission is granted', () => {
    renderModal({ mode: 'edit', role: editRole() });

    expect(screen.getByRole('alert')).toHaveTextContent(
      'Кошельки выбраны, но доступ к счетам не выдан',
    );
    expect(checkboxByQa('role-permission-wallet/index')).not.toBeChecked();

    fireEvent.click(checkboxByQa('role-wallet-access-toggle'));

    expect(screen.queryByRole('alert')).not.toBeInTheDocument();
    expect(checkboxByQa('role-permission-wallet/index')).toBeChecked();
  });
});
