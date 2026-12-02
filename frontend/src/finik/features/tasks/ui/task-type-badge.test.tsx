/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { render, screen } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import { TaskTypeBadge } from './task-type-badge';

describe('TaskTypeBadge', () => {
  it('renders the type name and inactive marker', () => {
    render(
      <TaskTypeBadge
        type={{ id: 1, name: 'Звонок', color: '#2563EB', isActive: false }}
      />,
    );

    expect(screen.getByText('Звонок')).toBeInTheDocument();
    expect(screen.getByText('неактивен')).toBeInTheDocument();
  });

  it('renders an empty label when there is no type', () => {
    render(<TaskTypeBadge type={null} emptyLabel="—" />);

    expect(screen.getByText('—')).toBeInTheDocument();
  });
});
