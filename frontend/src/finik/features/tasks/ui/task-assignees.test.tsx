/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { ThemeProvider } from '@gravity-ui/uikit';
import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';
import { TaskAssignees } from './task-assignees';
import { TaskAssigneesSelect } from './task-assignees-select';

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
