/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { ThemeProvider } from '@gravity-ui/uikit';
import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';
import { TaskAssignees, TaskManager, TaskObservers } from './task-assignees';
import { TaskAssigneesSelect, TaskManagerSelect } from './task-assignees-select';

describe('TaskAssignees', () => {
  const task = {
    id: 1,
    assigneeId: 7,
    assigneeName: 'Иван Петров',
    assignees: [
      { id: 7, name: 'Иван Петров' },
      { id: 8, name: 'Мария Иванова' },
      { id: 9, name: 'Пётр Сидоров' },
    ],
  };

  it('shows an avatar stack with +N and full names in title', () => {
    const { container } = render(<TaskAssignees task={task} />);
    const root = container.querySelector('[data-qa="task-assignees-1"]');
    expect(root).toHaveAttribute('title', 'Иван Петров, Мария Иванова, Пётр Сидоров');
    expect(root?.textContent).toContain('ИП');
    expect(root?.textContent).toContain('МИ');
    expect(root?.textContent).toContain('+1');
  });

  it('renders all names in names mode', () => {
    const { container } = render(<TaskAssignees task={task} mode="names" />);
    expect(container.querySelector('[data-qa="task-assignees-1"]')?.textContent).toContain(
      'Пётр Сидоров',
    );
  });
});

describe('TaskManager and TaskObservers', () => {
  const task = {
    id: 2,
    managerId: 12,
    managerName: 'Ольга Смирнова',
    observers: [
      { id: 15, name: 'Анна Кузнецова' },
      { id: 16, name: 'Павел Орлов' },
    ],
  };

  it('renders manager and observers', () => {
    const { container } = render(
      <>
        <TaskManager task={task} />
        <TaskObservers task={task} />
      </>,
    );
    expect(container.querySelector('[data-qa="task-manager-2"]')?.textContent).toContain(
      'Ольга Смирнова',
    );
    const observers = container.querySelector('[data-qa="task-observers-2"]');
    expect(observers).toHaveAttribute('title', 'Анна Кузнецова, Павел Орлов');
    expect(observers?.textContent).toContain('АК');
    expect(observers?.textContent).toContain('ПО');
  });

  it('shows empty labels when roles are not set', () => {
    const { container } = render(
      <>
        <TaskManager task={{ id: 3, managerId: null, managerName: null }} emptyLabel="Не назначен" />
        <TaskObservers task={{ id: 3, observers: [] }} emptyLabel="Нет наблюдателей" />
      </>,
    );
    expect(container.querySelector('[data-qa="task-manager-3"]')?.textContent).toBe(
      'Не назначен',
    );
    expect(container.querySelector('[data-qa="task-observers-3"]')?.textContent).toBe(
      'Нет наблюдателей',
    );
  });
});

describe('TaskAssigneesSelect', () => {
  it('opens options and keeps numeric ids when selecting', async () => {
    const onChange = vi.fn();
    const { container } = render(
      <ThemeProvider theme="light">
        <TaskAssigneesSelect
          value={[1, 2]}
          onChange={onChange}
          options={[
            { value: 1, label: 'Первый' },
            { value: 2, label: 'Второй' },
            { value: 3, label: 'Третий' },
          ]}
          qa="assignees"
        />
      </ThemeProvider>,
    );
    const trigger = container.querySelector('[data-qa="assignees"]');
    expect(trigger).not.toBeNull();
    fireEvent.click(trigger as Element);
    const option = await screen.findByText('Третий');
    fireEvent.click(option);
    expect(onChange).toHaveBeenCalled();
  });
});

describe('TaskManagerSelect', () => {
  it('keeps numeric id for a single manager selection', async () => {
    const onChange = vi.fn();
    const { container } = render(
      <ThemeProvider theme="light">
        <TaskManagerSelect
          value={null}
          onChange={onChange}
          options={[
            { value: 1, label: 'Первый' },
            { value: 2, label: 'Второй' },
          ]}
          qa="manager"
        />
      </ThemeProvider>,
    );
    const trigger = container.querySelector('[data-qa="manager"]');
    expect(trigger).not.toBeNull();
    fireEvent.click(trigger as Element);
    const option = await screen.findByText('Второй');
    fireEvent.click(option);
    expect(onChange).toHaveBeenCalledWith(2);
  });
});
