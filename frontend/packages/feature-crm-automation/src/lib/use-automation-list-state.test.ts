/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { beforeEach, describe, expect, it } from 'vitest';
import { act, renderHook, waitFor } from '@testing-library/react';
import { useAutomationListState } from './use-automation-list-state';

function hashParams(): URLSearchParams {
  return new URLSearchParams(window.location.hash.split('?')[1] ?? '');
}

describe('useAutomationListState pagination', () => {
  beforeEach(() => {
    window.localStorage.clear();
    window.history.replaceState(null, '', '#/crm/automation');
  });

  it('syncs page/perPage with URL, resets page on perPage/filter/search changes and restores on hashchange', async () => {
    window.history.replaceState(null, '', '#/crm/automation?page=2&perPage=20&entity=deal');
    const { result } = renderHook(() => useAutomationListState());

    expect(result.current.state).toMatchObject({
      page: 2,
      perPage: 20,
      entity: 'deal',
    });

    act(() => result.current.onPageChange(3, 20));
    expect(result.current.state).toMatchObject({ page: 3, perPage: 20 });
    expect(hashParams().get('page')).toBe('3');
    expect(hashParams().get('perPage')).toBe('20');

    // Pagination on resize may pass a clamped page; hook must still reset to 1.
    act(() => result.current.onPageChange(2, 50));
    expect(result.current.state).toMatchObject({ page: 1, perPage: 50 });
    expect(hashParams().get('page')).toBeNull();
    expect(hashParams().get('perPage')).toBeNull();

    act(() => result.current.onPageChange(1, 100));
    expect(result.current.state).toMatchObject({ page: 1, perPage: 100 });
    expect(hashParams().get('perPage')).toBe('100');

    act(() => result.current.onPageChange(2, 100));
    act(() => result.current.setStatus('active'));
    expect(result.current.state).toMatchObject({ page: 1, status: 'active', perPage: 100 });
    expect(hashParams().get('page')).toBeNull();
    expect(hashParams().get('status')).toBe('active');

    act(() => result.current.onPageChange(3, 100));
    act(() => result.current.setFilter({ entity: 'invoice' }));
    expect(result.current.state).toMatchObject({
      page: 1,
      entity: 'invoice',
      perPage: 100,
    });
    expect(hashParams().get('page')).toBeNull();

    act(() => {
      window.history.replaceState(
        null,
        '',
        '#/crm/automation?page=4&perPage=20&status=inactive&other=keep',
      );
      window.dispatchEvent(new HashChangeEvent('hashchange'));
    });
    expect(result.current.state).toMatchObject({
      page: 4,
      perPage: 20,
      status: 'inactive',
    });

    act(() => result.current.setSearchInput('крупная'));
    await waitFor(
      () => {
        expect(result.current.state).toMatchObject({
          search: 'крупная',
          page: 1,
          perPage: 20,
        });
      },
      { timeout: 1500 },
    );
    expect(hashParams().get('search')).toBe('крупная');
    expect(hashParams().get('page')).toBeNull();
    expect(hashParams().get('perPage')).toBe('20');
    expect(hashParams().get('other')).toBe('keep');

    act(() => result.current.onPageChange(2, 20));
    act(() => result.current.resetFilters());
    expect(result.current.state).toMatchObject({
      page: 1,
      entity: '',
      event: '',
      status: '',
      search: '',
      perPage: 20,
    });
    expect(hashParams().get('page')).toBeNull();
    expect(hashParams().get('status')).toBeNull();
    expect(hashParams().get('search')).toBeNull();
  });
});
