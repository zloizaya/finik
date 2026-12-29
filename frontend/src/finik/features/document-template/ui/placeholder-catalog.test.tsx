/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { fireEvent, screen, waitFor } from '@testing-library/react';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { renderWithProviders } from '../../../../test/render';
import type { PlaceholderDefinition, PlaceholdersCatalog } from '../../../entities/document-template';
import { PlaceholderCatalog } from './placeholder-catalog';

const mocks = vi.hoisted(() => ({
  query: {
    isLoading: false,
    isSuccess: true,
    isError: false,
    data: {} as PlaceholdersCatalog,
    error: null as Error | null,
    refetch: vi.fn(),
  },
  lastType: undefined as string | null | undefined,
  notifySuccess: vi.fn(),
  notifyError: vi.fn(),
  writeText: vi.fn(),
}));

vi.mock('../api/document-template-api', () => ({
  useDocumentTemplatePlaceholdersQuery: (type?: string | null) => {
    mocks.lastType = type;
    return mocks.query;
  },
}));

vi.mock('../../../shared/lib/toasts', () => ({
  notifySuccess: (...args: unknown[]) => mocks.notifySuccess(...args),
  notifyError: (...args: unknown[]) => mocks.notifyError(...args),
}));

function def(key: string, overrides: Partial<PlaceholderDefinition> = {}): PlaceholderDefinition {
  return {
    key,
    label: key,
    description: 'Описание плейсхолдера',
    example: 'Пример значения',
    ...overrides,
  };
}

const CATALOG: PlaceholdersCatalog = {
  invoice: [
    def('document.number', { label: 'Номер счёта', description: 'Номер документа.' }),
    def('document.issued_at', { label: 'Дата выставления', description: 'Дата счёта.' }),
    def('legal_entity.name', { label: 'Наименование юрлица' }),
    def('counterparty.name', { label: 'Контрагент' }),
    def('invoice.qr_code', { label: 'QR-код счёта' }),
    def('amount.total', { label: 'Сумма' }),
    def('tax.vat_title', { label: 'Название налога' }),
    def('payment.link', { label: 'Ссылка на оплату' }),
    def('generated_at', { label: 'Дата формирования' }),
  ],
  act: [def('document.number', { label: 'Номер акта' })],
};

describe('PlaceholderCatalog', () => {
  beforeEach(() => {
    mocks.query = {
      isLoading: false,
      isSuccess: true,
      isError: false,
      data: CATALOG,
      error: null,
      refetch: vi.fn(),
    };
    mocks.lastType = undefined;
    mocks.notifySuccess = vi.fn();
    mocks.notifyError = vi.fn();
    mocks.writeText = vi.fn().mockResolvedValue(undefined);
    Object.defineProperty(window.navigator, 'clipboard', {
      configurable: true,
      value: { writeText: mocks.writeText },
    });
  });

  it('renders syntax callout, linked document type and categories with counts', () => {
    renderWithProviders(<PlaceholderCatalog documentType="invoice" />);

    expect(mocks.lastType).toBe('invoice');
    expect(screen.getByText('Справочник плейсхолдеров')).toBeInTheDocument();
    expect(document.querySelector('[data-qa="document-template-placeholder-type"]')).toHaveTextContent('Счёт');
    expect(screen.getByText(/двойных фигурных скобках/)).toBeInTheDocument();
    expect(screen.getAllByText('{{document.number}}').length).toBeGreaterThan(0);
    expect(screen.getByText(/заменяется пустой строкой/)).toBeInTheDocument();
    expect(screen.getByText('Всего: 9')).toBeInTheDocument();

    expect(document.querySelector('[data-qa="document-template-placeholder-category-document"]')).not.toBeNull();
    expect(document.querySelector('[data-qa="document-template-placeholder-count-document"]')).toHaveTextContent('2');
    expect(document.querySelector('[data-qa="document-template-placeholder-count-payments"]')).toHaveTextContent('1');
    expect(document.querySelector('[data-qa="document-template-placeholder-count-other"]')).toHaveTextContent('1');
    expect(document.querySelector('[data-qa="document-template-placeholders-invoice"]')).not.toBeNull();
  });

  it('expands category, copies token to clipboard with toast and shows example', async () => {
    renderWithProviders(<PlaceholderCatalog documentType="invoice" />);

    const summary = screen.getByRole('button', { name: /Документ/ });
    expect(summary).toHaveAttribute('aria-expanded', 'false');
    fireEvent.click(summary);
    expect(summary).toHaveAttribute('aria-expanded', 'true');

    const copyButton = screen.getByRole('button', {
      name: 'Скопировать плейсхолдер {{document.issued_at}}',
    });
    expect(screen.getByText('Дата выставления')).toBeInTheDocument();
    expect(screen.getByText('Дата счёта.')).toBeInTheDocument();
    expect(screen.getAllByText(/Пример:/).length).toBeGreaterThan(0);

    fireEvent.click(copyButton);

    await waitFor(() => {
      expect(mocks.writeText).toHaveBeenCalledWith('{{document.issued_at}}');
      expect(mocks.notifySuccess).toHaveBeenCalledWith(
        'Плейсхолдер скопирован',
        '{{document.issued_at}}',
      );
    });
  });

  it('shows error toast when clipboard fails', async () => {
    mocks.writeText = vi.fn().mockRejectedValue(new Error('denied'));
    Object.defineProperty(window.navigator, 'clipboard', {
      configurable: true,
      value: { writeText: mocks.writeText },
    });
    renderWithProviders(<PlaceholderCatalog documentType="invoice" />);

    fireEvent.click(screen.getByRole('button', { name: /Документ/ }));
    fireEvent.click(
      screen.getByRole('button', { name: 'Скопировать плейсхолдер {{document.number}}' }),
    );

    await waitFor(() => {
      expect(mocks.notifyError).toHaveBeenCalledWith(
        'Не удалось скопировать плейсхолдер',
        expect.stringContaining('{{document.number}}'),
      );
    });
  });

  it('searches by key, label and description and resets empty search', () => {
    renderWithProviders(<PlaceholderCatalog documentType="invoice" />);

    const input = screen.getByPlaceholderText('Ключ, название или описание');
    fireEvent.change(input, { target: { value: 'QR' } });

    expect(screen.getByText('Найдено: 1 из 9')).toBeInTheDocument();
    expect(
      screen.getByRole('button', { name: 'Скопировать плейсхолдер {{invoice.qr_code}}' }),
    ).toBeInTheDocument();
    expect(
      screen.queryByRole('button', { name: 'Скопировать плейсхолдер {{document.number}}' }),
    ).not.toBeInTheDocument();

    fireEvent.change(input, { target: { value: 'нет такого' } });
    expect(screen.getByText('Ничего не найдено')).toBeInTheDocument();
    fireEvent.click(screen.getByRole('button', { name: 'Очистить поиск' }));
    expect(screen.getByDisplayValue('')).toBeInTheDocument();
    expect(screen.getByText('Всего: 9')).toBeInTheDocument();
  });

  it('shows only preview items and toggles show-all for long categories', () => {
    mocks.query.data = {
      invoice: Array.from({ length: 8 }, (_, index) =>
        def(`document.field_${index}`, { label: `Поле ${index}` }),
      ),
    };
    renderWithProviders(<PlaceholderCatalog documentType="invoice" />);

    fireEvent.click(screen.getByRole('button', { name: /Документ/ }));
    expect(
      document.querySelectorAll('[data-qa^="document-template-placeholder-document."]'),
    ).toHaveLength(6);
    const showAll = screen.getByRole('button', { name: 'Показать все (8)' });
    fireEvent.click(showAll);
    expect(
      document.querySelectorAll('[data-qa^="document-template-placeholder-document."]'),
    ).toHaveLength(8);
    expect(screen.getByRole('button', { name: 'Свернуть список' })).toBeInTheDocument();
  });

  it('renders loading, error with retry and empty states', () => {
    mocks.query = {
      isLoading: true,
      isSuccess: false,
      isError: false,
      data: undefined as unknown as PlaceholdersCatalog,
      error: null,
      refetch: vi.fn(),
    };
    const { unmount } = renderWithProviders(<PlaceholderCatalog documentType="invoice" />);
    expect(screen.getByRole('status', { name: 'Загрузка справочника плейсхолдеров' })).toBeInTheDocument();
    unmount();

    mocks.query = {
      isLoading: false,
      isSuccess: false,
      isError: true,
      data: undefined as unknown as PlaceholdersCatalog,
      error: new Error('Справочник недоступен'),
      refetch: vi.fn(),
    };
    const { unmount: unmountError } = renderWithProviders(
      <PlaceholderCatalog documentType="invoice" />,
    );
    expect(screen.getByText('Не удалось загрузить данные')).toBeInTheDocument();
    expect(screen.getByText('Справочник недоступен')).toBeInTheDocument();
    fireEvent.click(screen.getByRole('button', { name: 'Повторить' }));
    expect(mocks.query.refetch).toHaveBeenCalled();
    unmountError();

    mocks.query = {
      isLoading: false,
      isSuccess: true,
      isError: false,
      data: { invoice: [] },
      error: null,
      refetch: vi.fn(),
    };
    renderWithProviders(<PlaceholderCatalog documentType="invoice" />);
    expect(screen.getByText('Плейсхолдеры не найдены')).toBeInTheDocument();
  });
});
