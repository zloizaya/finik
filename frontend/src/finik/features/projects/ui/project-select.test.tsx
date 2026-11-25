/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { afterEach, describe, expect, it, vi } from 'vitest';
import { screen } from '@testing-library/react';
import { renderWithProviders } from '../../../../test/render';
import { useAuthStore } from '../../auth/model/auth-store';
import { useProjectNameMap, useProjectsQuery } from '../api/projects-api';
import { ProjectSelect } from './project-select';

vi.mock('../api/projects-api', () => ({
  useProjectsQuery: vi.fn(),
  useProjectNameMap: vi.fn(),
}));

const mockProjectsQuery = vi.mocked(useProjectsQuery);
const mockProjectNameMap = vi.mocked(useProjectNameMap);

function mockEmptyProjects(): void {
  mockProjectsQuery.mockReturnValue({
    data: { items: [], total: 0, page: 1, perPage: 30 },
    isLoading: false,
    isError: false,
  } as unknown as ReturnType<typeof useProjectsQuery>);
  mockProjectNameMap.mockReturnValue(new Map());
}

afterEach(() => {
  useAuthStore.setState({ modules: {} });
});

describe('ProjectSelect', () => {
  it('is hidden when the project module is disabled', () => {
    mockEmptyProjects();
    useAuthStore.setState({ modules: { project: false } });

    renderWithProviders(<ProjectSelect label="Проект" value={null} onChange={vi.fn()} />);

    expect(screen.queryByText('Проект')).toBeNull();
  });

  it('is rendered when the project module is enabled', () => {
    mockEmptyProjects();
    useAuthStore.setState({ modules: { project: true } });

    renderWithProviders(<ProjectSelect label="Проект" value={null} onChange={vi.fn()} />);

    expect(screen.getByText('Проект')).toBeInTheDocument();
  });
});
