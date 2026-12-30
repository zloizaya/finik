/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { beforeEach, describe, expect, it, vi } from 'vitest';
import { fireEvent, screen, waitFor } from '@testing-library/react';
import { renderWithProviders } from '../../../../test/render';
import type { AuditLog } from '../../../entities/audit';
import { useAuthStore } from '../../auth/model/auth-store';
import { AuditDetailsOverlay, AuditRowDetails } from './audit-row-details';

const { copyAuditText } = vi.hoisted(() => ({
  copyAuditText: vi.fn().mockResolvedValue(undefined),
}));

vi.mock('./audit-copy', () => ({ copyAuditText }));

function makeLog(overrides: Partial<AuditLog> = {}): AuditLog {
  return {
    id: 168,
    entityType: 'deal',
    entityId: '42',
    action: 'update',
    userId: '2',
    userName: 'Абрамов Алексей Викторович',
    userEmail: 'admin@finik.local',
    changes: {
      status: { old: 'open', new: 'won' },
      title: 'Новый заголовок',
    },
    createdAt: '2026-12-30 10:00:00',
    ...overrides,
  };
}

describe('AuditRowDetails', () => {
  beforeEach(() => {
    copyAuditText.mockClear();
    useAuthStore.setState({ roles: ['admin'], permissions: [] });
  });

  it('renders grouped metadata card, header badges and changes count', () => {
    renderWithProviders(<AuditDetailsOverlay log={makeLog()} onClose={vi.fn()} />);

    expect(document.querySelector('[data-qa="audit-detail-drawer"]')).not.toBeNull();
    expect(screen.getByText('Событие аудита')).toBeInTheDocument();
    expect(screen.getByText('Запись #168')).toBeInTheDocument();
    expect(document.querySelector('[data-qa="audit-detail-action-badge"]')).toHaveTextContent(
      'Изменение',
    );

    const meta = document.querySelector('[data-qa="audit-details-meta"]') as HTMLElement;
    expect(meta).toHaveTextContent('Основное');
    expect(meta).toHaveTextContent('Сделка');
    expect(meta).toHaveTextContent('ID сущности');
    expect(meta).toHaveTextContent('42');
    expect(meta).toHaveTextContent('Действие');
    expect(meta).toHaveTextContent('Пользователь');
    expect(meta).toHaveTextContent('Абрамов Алексей Викторович');
    expect(meta).toHaveTextContent('admin@finik.local');
    expect(meta).toHaveTextContent('Дата и время');
    expect(meta).not.toHaveTextContent('Запись #168');

    expect(document.querySelector('[data-qa="audit-changes-count"]')).toHaveTextContent('2');
    expect(screen.getByRole('table', { name: 'Изменённые поля' })).toBeInTheDocument();
    expect(screen.getByText('Было')).toBeInTheDocument();
    expect(screen.getByText('Стало')).toBeInTheDocument();
  });

  it('copies event id, entity id and user via toasts helper', async () => {
    renderWithProviders(<AuditDetailsOverlay log={makeLog()} onClose={vi.fn()} />);

    fireEvent.click(screen.getByRole('button', { name: 'Скопировать ID события' }));
    await waitFor(() => expect(copyAuditText).toHaveBeenCalledWith('168', 'ID события скопирован'));

    fireEvent.click(screen.getByRole('button', { name: 'Скопировать ID сущности' }));
    expect(copyAuditText).toHaveBeenCalledWith('42', 'ID сущности скопирован');

    fireEvent.click(screen.getByRole('button', { name: 'Скопировать пользователя' }));
    expect(copyAuditText).toHaveBeenCalledWith(
      'Абрамов Алексей Викторович <admin@finik.local>',
      'Пользователь скопирован',
    );
  });

  it('shows disabled entity action with reason and enabled action for admin', () => {
    useAuthStore.setState({ roles: ['manager'], permissions: [] });
    const { unmount } = renderWithProviders(
      <AuditDetailsOverlay log={makeLog()} onClose={vi.fn()} />,
    );
    const disabled = screen.getByRole('button', { name: /Перейти к сущности/ });
    expect(disabled).toBeDisabled();
    expect(document.querySelector('[data-qa="audit-entity-open"]')?.parentElement).toHaveAttribute(
      'aria-label',
      'Недостаточно прав для открытия карточки',
    );
    unmount();

    useAuthStore.setState({ roles: ['admin'], permissions: [] });
    window.location.hash = '#/audit';
    renderWithProviders(<AuditDetailsOverlay log={makeLog()} onClose={vi.fn()} />);
    const enabled = screen.getByRole('button', { name: /Перейти к сущности/ });
    expect(enabled).toBeEnabled();
    fireEvent.click(enabled);
    expect(window.location.hash).toBe('#/deals/42');
  });

  it('shows error alert with retry action', () => {
    const onRetry = vi.fn();
    renderWithProviders(
      <AuditRowDetails
        log={makeLog({ changes: {} })}
        errorMessage="Показаны данные из журнала."
        onRetry={onRetry}
      />,
    );

    expect(screen.getByText('Не удалось загрузить полную запись')).toBeInTheDocument();
    fireEvent.click(screen.getByRole('button', { name: 'Повторить' }));
    expect(onRetry).toHaveBeenCalledTimes(1);
    expect(screen.getByText('Изменений нет')).toBeInTheDocument();
  });

  it('shows changes skeleton while full record is loading without row changes', () => {
    renderWithProviders(<AuditRowDetails log={makeLog({ changes: {} })} loading />);

    expect(document.querySelector('[data-qa="audit-changes-loading"]')).not.toBeNull();
    expect(screen.getByRole('status')).toHaveTextContent('Загрузка полных данных');
    expect(screen.queryByText('Изменений нет')).not.toBeInTheDocument();
  });

  it('closes from header and footer buttons', () => {
    const onClose = vi.fn();
    renderWithProviders(<AuditDetailsOverlay log={makeLog()} onClose={onClose} />);

    fireEvent.click(document.querySelector('[data-qa="audit-detail-close"]') as HTMLElement);
    fireEvent.click(document.querySelector('[data-qa="audit-detail-close-footer"]') as HTMLElement);
    expect(onClose).toHaveBeenCalledTimes(2);
  });
});
