/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { ThemeProvider } from '@gravity-ui/uikit';
import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';
import { TaskAssignees, TaskManager, TaskObservers, formatTaskPersonName } from './task-assignees';
import { TaskAssigneesSelect, TaskManagerSelect } from './task-assignees-select';

describe('TaskAssignees', () => {
  const task = {
    id: 1,
    assigneeId: 7,
    assigneeName: 'Петров Иван Сергеевич',
    assignees: [
      { id: 7, name: 'Петров Иван Сергеевич' },
      { id: 8, name: 'Иванова Мария Алексеевна' },
      { id: 9, name: 'Сидоров Пётр Николаевич' },
    ],
  };

  it('shows all assignees as Фамилия Имя without initials', () => {
    const { container } = render(<TaskAssignees task={task} />);
    const root = container.querySelector('[data-qa="task-assignees-1"]');
    expect(root).toHaveAttribute(
      'title',
      'Петров Иван Сергеевич, Иванова Мария Алексеевна, Сидоров Пётр Николаевич',
    );
    expect(root?.textContent).toContain('Петров Иван');
    expect(root?.textContent).toContain('Иванова Мария');
    expect(root?.textContent).toContain('Сидоров Пётр');
    expect(root?.textContent).not.toContain('ИП');
    expect(root?.textContent).not.toContain('+1');
  });

  it('formats person name as first two words', () => {
    expect(formatTaskPersonName('Петров Иван Сергеевич')).toBe('Петров Иван');
    expect(formatTaskPersonName('  Сидоров   Пётр ')).toBe('Сидоров Пётр');
    expect(formatTaskPersonName('Иван')).toBe('Иван');
    expect(formatTaskPersonName(null)).toBe('');
  });

  it('renders all names in names mode', () => {
    const { container } = render(<TaskAssignees task={task} mode="names" />);
    expect(container.querySelector('[data-qa="task-assignees-1"]')?.textContent).toContain(
      'Сидоров Пётр',
    );
  });
});

describe('TaskManager and TaskObservers', () => {
  const task = {
    id: 2,
    managerId: 12,
    managerName: 'Смирнова Ольга Ивановна',
    observers: [
      { id: 15, name: 'Кузнецова Анна Петровна' },
      { id: 16, name: 'Орлов Павел Сергеевич' },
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
      'Смирнова Ольга',
    );
    expect(container.querySelector('[data-qa="task-manager-2"]')?.textContent).not.toContain('Ивановна');
    const observers = container.querySelector('[data-qa="task-observers-2"]');
    expect(observers).toHaveAttribute('title', 'Кузнецова Анна Петровна, Орлов Павел Сергеевич');
    expect(observers?.textContent).toContain('Кузнецова Анна');
    expect(observers?.textContent).toContain('Орлов Павел');
    expect(observers?.textContent).not.toContain('АК');
    expect(observers?.textContent).not.toContain('ПО');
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
            { value: 1, label: 'Первый Иван Сергеевич' },
            { value: 2, label: 'Второй Пётр' },
            { value: 3, label: 'Сидоров Пётр Николаевич' },
          ]}
          qa="assignees"
        />
      </ThemeProvider>,
    );
    const trigger = container.querySelector('[data-qa="assignees"]');
    expect(trigger).not.toBeNull();
    fireEvent.click(trigger as Element);
    const option = await screen.findByText('Сидоров Пётр');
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
            { value: 1, label: 'Смирнов Иван Петрович' },
            { value: 2, label: 'Орлов Павел Сергеевич' },
          ]}
          qa="manager"
        />
      </ThemeProvider>,
    );
    const trigger = container.querySelector('[data-qa="manager"]');
    expect(trigger).not.toBeNull();
    fireEvent.click(trigger as Element);
    const option = await screen.findByText('Орлов Павел');
    fireEvent.click(option);
    expect(onChange).toHaveBeenCalledWith(2);
  });
});
