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

import { fireEvent, screen, waitFor } from '@testing-library/react';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { renderWithProviders } from '../../../../test/render';
import type { DocumentTemplate } from '../../../entities/document-template';
import { DocumentTemplatesTab } from './document-templates-tab';

const mocks = vi.hoisted(() => ({
  update: vi.fn(),
  templates: [] as DocumentTemplate[],
  toggleHook: vi.fn(),
}));

vi.mock('../api/document-template-api', () => ({
  useDocumentTemplatesQuery: () => ({
    isLoading: false,
    isError: false,
    error: null,
    data: { items: mocks.templates, total: mocks.templates.length, page: 1, perPage: 50, pages: 1 },
    refetch: vi.fn(),
  }),
  useDocumentTemplatePlaceholdersQuery: () => ({
    isLoading: false,
    isError: false,
    data: {},
    error: null,
  }),
  useDeleteDocumentTemplateMutation: () => ({ mutateAsync: vi.fn(), isPending: false }),
  useDownloadDocumentTemplateMutation: () => ({ mutateAsync: vi.fn(), isPending: false }),
  useUpdateDocumentTemplateMutation: () => mocks.toggleHook(),
}));

function template(overrides: Partial<DocumentTemplate>): DocumentTemplate {
  return {
    id: 1,
    name: 'Шаблон',
    documentType: 'invoice',
    documentTypeLabel: 'Счёт',
    fileName: 'invoice.docx',
    mimeType: 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    size: 12000,
    isActive: true,
    uploadedBy: '1',
    createdAt: '2026-01-10T10:00:00+00:00',
    updatedAt: null,
    downloadUrl: '/document-templates/1/download',
    ...overrides,
  };
}

describe('DocumentTemplatesTab', () => {
  beforeEach(() => {
    mocks.update = vi.fn().mockResolvedValue(undefined);
    mocks.templates = [];
    mocks.toggleHook.mockReturnValue({ mutateAsync: mocks.update, isPending: false });
  });

  it('renders user templates with their format', () => {
    mocks.templates = [template({ id: 1, name: 'Счёт DOCX', fileName: 'invoice.docx' })];

    renderWithProviders(<DocumentTemplatesTab />);

    expect(screen.getByText('Счёт DOCX')).toBeInTheDocument();
    expect(screen.getByText('invoice.docx')).toBeInTheDocument();
    expect(screen.getByText('DOCX')).toBeInTheDocument();
    expect(screen.queryByText('встроенный')).not.toBeInTheDocument();
  });

  it('renders built-in HTML templates clearly and allows toggling activity', async () => {
    mocks.templates = [
      template({
        id: 2,
        name: 'Счёт HTML',
        fileName: '',
        originalName: 'invoice-builtin.html',
        mimeType: 'text/html',
        size: 4200,
        isActive: true,
        isBuiltin: true,
      }),
    ];

    renderWithProviders(<DocumentTemplatesTab />);

    expect(screen.getByText('Счёт HTML')).toBeInTheDocument();
    expect(screen.getAllByText('встроенный').length).toBeGreaterThan(0);
    expect(screen.getAllByText('HTML').length).toBeGreaterThan(0);
    expect(screen.getAllByText('invoice-builtin.html').length).toBeGreaterThan(0);

    const actionsButton = document.querySelector('.g-dropdown-menu__switcher-button');
    expect(actionsButton).not.toBeNull();
    fireEvent.click(actionsButton as Element);
    expect(await screen.findByText('Скачать шаблон')).toBeInTheDocument();
    expect(screen.getByText('Деактивировать')).toBeInTheDocument();
    expect(screen.queryByText('Заменить файл')).not.toBeInTheDocument();
    expect(screen.queryByText('Изменить')).not.toBeInTheDocument();
    expect(screen.queryByText('Удалить')).not.toBeInTheDocument();

    fireEvent.click(screen.getByText('Деактивировать'));

    await waitFor(() => {
      expect(mocks.update).toHaveBeenCalledWith({ id: 2, payload: { isActive: false } });
    });
  });
});
