/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it, vi, beforeEach } from 'vitest';
import { fireEvent, screen } from '@testing-library/react';
import { renderWithProviders } from '@/test/render';
import {
  CopyableValue,
  IntegrationStatusBadge,
  IntegrationTabHeader,
  SecretField,
  SettingsCallout,
  SettingsField,
} from './integration-settings';

const toasts = vi.hoisted(() => ({ notifySuccess: vi.fn(), notifyError: vi.fn() }));
vi.mock('../../lib/toasts', () => toasts);

describe('shared integration settings primitives', () => {
  beforeEach(() => {
    toasts.notifySuccess.mockReset();
    toasts.notifyError.mockReset();
  });

  it('renders header title and description as separate elements with status badge', () => {
    renderWithProviders(
      <IntegrationTabHeader
        title="UIS Телефония"
        description="Журнал звонков"
        status="not_configured"
        statusHint="Не задан токен"
      />,
    );
    expect(screen.getByRole('heading', { name: 'UIS Телефония' })).toBeInTheDocument();
    expect(screen.getByText('Журнал звонков')).toBeInTheDocument();
    expect(screen.getByText('Не настроено')).toBeInTheDocument();
  });

  it('reports all semantic status labels', () => {
    const { rerender } = renderWithProviders(<IntegrationStatusBadge status="connected" />);
    expect(screen.getByText('Подключено')).toBeInTheDocument();
    rerender(<IntegrationStatusBadge status="error" />);
    expect(screen.getByText('Ошибка')).toBeInTheDocument();
    rerender(<IntegrationStatusBadge status="disabled" />);
    expect(screen.getByText('Отключено')).toBeInTheDocument();
  });

  it('renders secret state, password input and field error', () => {
    renderWithProviders(
      <>
        <SecretField
          id="secret"
          label="API-ключ"
          value=""
          onUpdate={() => undefined}
          configured
          qa="secret-input"
        />
        <SettingsField label="URL" htmlFor="url" error="Некорректный URL">
          <input id="url" readOnly value="bad" />
        </SettingsField>
      </>,
    );
    expect(screen.getByText('Ключ сохранён')).toBeInTheDocument();
    expect(document.querySelector<HTMLInputElement>('#secret')?.type).toBe('password');
    expect(screen.getByRole('alert')).toHaveTextContent('Некорректный URL');
  });

  it('copies value and shows callout action', async () => {
    const writeText = vi.fn().mockResolvedValue(undefined);
    Object.defineProperty(navigator, 'clipboard', {
      configurable: true,
      value: { writeText },
    });
    const onAction = vi.fn();
    renderWithProviders(
      <>
        <CopyableValue value="https://example.ru/hook" qa="webhook" />
        <SettingsCallout tone="warning" actionLabel="Указать токен" onAction={onAction}>
          Токен не задан
        </SettingsCallout>
      </>,
    );
    const input = document.querySelector<HTMLInputElement>('[data-qa="webhook"] input, input[data-qa="webhook"]');
    expect(input?.value).toBe('https://example.ru/hook');
    fireEvent.click(screen.getByRole('button', { name: 'Копировать' }));
    expect(writeText).toHaveBeenCalledWith('https://example.ru/hook');
    fireEvent.click(screen.getByRole('button', { name: 'Указать токен' }));
    expect(onAction).toHaveBeenCalledTimes(1);
  });
});
