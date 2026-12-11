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

import { describe, expect, it, vi } from 'vitest';
import { render, screen } from '@testing-library/react';
import { ModuleSlot } from './module-slot';

vi.mock('./module-exports.generated', () => ({
  MODULE_EXPORTS: {
    demo: {
      Hello: ({ name }: { name?: string }) => (
        <div data-qa="module-slot-hello">Hello {name}</div>
      ),
    },
  },
}));

describe('ModuleSlot', () => {
  it('renders a registered component with props', () => {
    render(<ModuleSlot module="demo" exportName="Hello" props={{ name: 'UIS' }} />);

    expect(screen.getByText('Hello UIS')).toBeInTheDocument();
  });

  it('returns null when the module is not installed', () => {
    const { container } = render(<ModuleSlot module="missing" exportName="Hello" />);

    expect(container).toBeEmptyDOMElement();
  });

  it('returns null when the export is not provided by the package', () => {
    const { container } = render(<ModuleSlot module="demo" exportName="Missing" />);

    expect(container).toBeEmptyDOMElement();
  });

  it('renders the fallback when the slot is absent', () => {
    render(
      <ModuleSlot
        module="missing"
        exportName="Hello"
        fallback={<span>Модуль не установлен</span>}
      />,
    );

    expect(screen.getByText('Модуль не установлен')).toBeInTheDocument();
  });
});
