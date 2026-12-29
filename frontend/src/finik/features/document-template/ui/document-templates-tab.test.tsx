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

import { fireEvent, screen, waitFor, within } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { renderWithProviders } from '../../../../test/render';
import type { DocumentTemplate, DocumentTemplateFilters } from '../../../entities/document-template';
import { useAuthStore } from '../../auth/model/auth-store';
import { DocumentTemplatesTab } from './document-templates-tab';

const mocks = vi.hoisted(() => ({
  update: vi.fn(),
  deleteMutation: vi.fn(),
  downloadMutation: vi.fn(),
  toggleHook: vi.fn(),
  templates: [] as DocumentTemplate[],
  lastFilters: null as DocumentTemplateFilters | null,
  placeholdersData: {},
  loading: false,
  error: null as Error | null,
  refetch: vi.fn(),
}));

vi.mock('../api/document-template-api', () => ({
  useAllDocumentTemplatesQuery: (filters: DocumentTemplateFilters) => {
    mocks.lastFilters = filters;
    return {
      isLoading: mocks.loading,
      isSuccess: !mocks.loading && mocks.error === null,
      isError: mocks.error !== null,
      error: mocks.error,
      data: mocks.error ? undefined : mocks.templates,
      refetch: mocks.refetch,
    };
  },
  useDocumentTemplatePlaceholdersQuery: () => ({
    isLoading: false,
    isSuccess: true,
    isError: false,
    data: mocks.placeholdersData,
    error: null,
    refetch: vi.fn(),
  }),
  useDeleteDocumentTemplateMutation: () => mocks.deleteMutation(),
  useDownloadDocumentTemplateMutation: () => mocks.downloadMutation(),
  useUpdateDocumentTemplateMutation: () => mocks.toggleHook(),
  useCreateDocumentTemplateMutation: () => ({ mutateAsync: vi.fn(), isPending: false }),
  useReplaceDocumentTemplateFileMutation: () => ({ mutateAsync: vi.fn(), isPending: false }),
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

function hashParams(): URLSearchParams {
  const hash = window.location.hash;
  const queryIndex = hash.indexOf('?');
  return new URLSearchParams(queryIndex === -1 ? '' : hash.slice(queryIndex + 1));
}

describe('DocumentTemplatesTab', () => {
  beforeEach(() => {
    window.history.replaceState(null, '', '#/settings?tab=document-templates');
    useAuthStore.setState({ roles: ['admin'], permissions: [] });
    mocks.update = vi.fn().mockResolvedValue(undefined);
    mocks.deleteMutation = vi.fn().mockReturnValue({ mutateAsync: vi.fn(), isPending: false });
    mocks.downloadMutation = vi.fn().mockReturnValue({ mutateAsync: vi.fn(), isPending: false });
    mocks.toggleHook = vi.fn().mockReturnValue({ mutateAsync: mocks.update, isPending: false });
    mocks.templates = [];
    mocks.lastFilters = null;
    mocks.placeholdersData = {};
    mocks.loading = false;
    mocks.error = null;
    mocks.refetch = vi.fn();
  });

  afterEach(() => {
    window.history.replaceState(null, '', '#/');
  });

  it('renders header and user templates with their format', () => {
    mocks.templates = [template({ id: 1, name: 'Счёт DOCX', fileName: 'invoice.docx' })];

    renderWithProviders(<DocumentTemplatesTab />);

    expect(screen.getByRole('heading', { name: 'Шаблоны документов' })).toBeInTheDocument();
    expect(screen.getByRole('button', { name: /Загрузить шаблон/i })).toBeInTheDocument();
    expect(screen.getByText('Счёт DOCX')).toBeInTheDocument();
    expect(screen.getByText('invoice.docx')).toBeInTheDocument();
    expect(screen.getByText('DOCX')).toBeInTheDocument();
    expect(screen.queryByText('встроенный')).not.toBeInTheDocument();
  });

  it('renders built-in HTML templates with limited actions and confirms deactivation', async () => {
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

    expect(screen.getByRole('button', { name: 'Скачать шаблон' })).toBeEnabled();
    expect(screen.getByRole('button', { name: 'Сделать неактивным' })).toBeEnabled();
    expect(screen.getByRole('button', { name: 'Изменить' })).toBeDisabled();
    expect(screen.getByRole('button', { name: 'Заменить файл' })).toBeDisabled();
    expect(screen.getByRole('button', { name: /Действия с шаблоном/ })).toBeDisabled();

    fireEvent.click(screen.getByRole('button', { name: 'Сделать неактивным' }));

    const dialog = await screen.findByRole('dialog');
    expect(within(dialog).getByText('Сделать шаблон неактивным?')).toBeInTheDocument();
    fireEvent.click(within(dialog).getByRole('button', { name: 'Сделать неактивным' }));

    await waitFor(() => {
      expect(mocks.update).toHaveBeenCalledWith({ id: 2, payload: { isActive: false } });
    });
  });

  it('loads filters from the URL, shows chips and keeps tab/sort/pagination params', () => {
    window.history.replaceState(
      null,
      '',
      '#/settings?tab=document-templates&type=invoice&status=archive&q=договор&sort=name&order=asc&perPage=20',
    );
    mocks.templates = [
      template({
        id: 3,
        name: 'Договор поставки',
        documentType: 'contract',
        documentTypeLabel: 'Договор',
        isActive: false,
      }),
    ];

    renderWithProviders(<DocumentTemplatesTab />);

    expect(mocks.lastFilters).toEqual({ documentType: 'invoice', isActive: false });
    expect(screen.getByPlaceholderText('Введите название шаблона')).toHaveValue('договор');
    expect(screen.getByText('Поиск: «договор»')).toBeInTheDocument();
    expect(screen.getByText('Вид: Счёт')).toBeInTheDocument();
    expect(screen.getByText('Статус: Архивные')).toBeInTheDocument();
    expect(screen.getByText('Активных фильтров: 3')).toBeInTheDocument();

    fireEvent.click(screen.getByRole('button', { name: 'Убрать фильтр Вид: Счёт' }));

    const params = hashParams();
    expect(params.get('tab')).toBe('document-templates');
    expect(params.get('type')).toBeNull();
    expect(params.get('q')).toBe('договор');
    expect(params.get('status')).toBe('archive');
    expect(params.get('sort')).toBe('name');
    expect(params.get('order')).toBe('asc');
    expect(params.get('perPage')).toBe('20');
  });

  it('debounces search into the URL q parameter', async () => {
    mocks.templates = [template({ id: 1, name: 'Счёт DOCX' })];

    renderWithProviders(<DocumentTemplatesTab />);

    fireEvent.change(screen.getByPlaceholderText('Введите название шаблона'), {
      target: { value: 'счёт' },
    });

    await waitFor(
      () => {
        expect(hashParams().get('q')).toBe('счёт');
      },
      { timeout: 1500 },
    );
    expect(hashParams().get('tab')).toBe('document-templates');
  });

  it('shows empty state with upload CTA and filtered empty state with reset', async () => {
    renderWithProviders(<DocumentTemplatesTab />);

    expect(screen.getByText('Шаблонов пока нет')).toBeInTheDocument();
    expect(screen.getAllByRole('button', { name: /Загрузить шаблон/i }).length).toBe(2);
    expect(screen.getByRole('button', { name: 'Сбросить фильтры' })).toBeDisabled();
  });

  it('shows filtered empty state and resets filters', async () => {
    window.history.replaceState(
      null,
      '',
      '#/settings?tab=document-templates&q=несуществующий',
    );
    mocks.templates = [template({ id: 1, name: 'Счёт DOCX' })];

    renderWithProviders(<DocumentTemplatesTab />);

    expect(screen.getByText('Ничего не найдено')).toBeInTheDocument();
    fireEvent.click(document.querySelector('[data-qa="document-template-empty-reset"]') as Element);

    await waitFor(() => {
      expect(hashParams().get('q')).toBeNull();
      expect(hashParams().get('tab')).toBe('document-templates');
    });
    expect(screen.getByText('Счёт DOCX')).toBeInTheDocument();
  });

  it('shows error state with retry button', () => {
    mocks.error = new Error('Сеть недоступна');

    renderWithProviders(<DocumentTemplatesTab />);

    expect(screen.getByText('Не удалось загрузить данные')).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Повторить' })).toBeInTheDocument();
  });

  it('disables actions without permissions', () => {
    useAuthStore.setState({
      roles: ['accountant'],
      permissions: [
        'document-template/index',
        'document-template/placeholders',
        'document-template/view',
        'document-template/download',
      ],
    });
    mocks.templates = [template({ id: 5, name: 'Счёт по умолчанию' })];

    renderWithProviders(<DocumentTemplatesTab />);

    expect(screen.getByRole('button', { name: 'Скачать шаблон' })).toBeEnabled();
    expect(screen.getByRole('button', { name: 'Сделать неактивным' })).toBeDisabled();
    expect(screen.getByRole('button', { name: 'Изменить' })).toBeDisabled();
    expect(screen.getByRole('button', { name: 'Заменить файл' })).toBeDisabled();
    expect(screen.getByRole('button', { name: /Действия с шаблоном/ })).toBeDisabled();
    expect(screen.getByRole('button', { name: /Загрузить шаблон/i })).toBeDisabled();
  });

  it('paginates client-side and hides pagination on a single page', () => {
    mocks.templates = Array.from({ length: 12 }, (_, index) =>
      template({ id: index + 1, name: `Шаблон ${index + 1}` }),
    );

    const { unmount } = renderWithProviders(<DocumentTemplatesTab />);
    expect(screen.getByText('Показано 1–10 из 12')).toBeInTheDocument();
    expect(document.querySelector('[data-qa="document-template-pagination"]')).not.toBeNull();
    unmount();

    mocks.templates = [template({ id: 1, name: 'Единственный шаблон' })];
    renderWithProviders(<DocumentTemplatesTab />);
    expect(screen.getByText('Показано 1–1 из 1')).toBeInTheDocument();
    expect(document.querySelector('[data-qa="document-template-pagination"]')).toBeNull();
  });
});
