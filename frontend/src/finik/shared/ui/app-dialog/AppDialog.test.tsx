/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useState } from 'react';
import { Select } from '@gravity-ui/uikit';
import { fireEvent, screen, waitFor } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';
import { renderWithProviders } from '../../../../test/render';
import { AppDialog, AppDrawer } from './AppDialog';
import { ConfirmDialog } from './ConfirmDialog';
import { useDialog } from './useDialog';

function DialogHarness({
  onCloseSpy,
  preventClose = false,
  disableEscapeKeyDown = false,
  disableOutsideClick = false,
  variant = 'modal' as const,
}: {
  onCloseSpy?: () => void;
  preventClose?: boolean;
  disableEscapeKeyDown?: boolean;
  disableOutsideClick?: boolean;
  variant?: 'modal' | 'offcanvas';
}) {
  const [open, setOpen] = useState(false);
  const close = () => {
    setOpen(false);
    onCloseSpy?.();
  };
  return (
    <>
      <button type="button" onClick={() => setOpen(true)}>
        Открыть
      </button>
      <AppDialog
        open={open}
        onClose={close}
        title="Тестовый диалог"
        qa="test-dialog"
        variant={variant}
        preventClose={preventClose}
        disableEscapeKeyDown={disableEscapeKeyDown}
        disableOutsideClick={disableOutsideClick}
        footer={
          <button type="button" onClick={close}>
            Готово
          </button>
        }
      >
        <label>
          Поле
          <input aria-label="Поле" />
        </label>
      </AppDialog>
    </>
  );
}

describe('AppDialog', () => {
  it('uses native showModal(), exposes dialog semantics and closes via close button', () => {
    const showModal = vi.spyOn(HTMLDialogElement.prototype, 'showModal');
    const onClose = vi.fn();
    renderWithProviders(<DialogHarness onCloseSpy={onClose} />);

    fireEvent.click(screen.getByRole('button', { name: 'Открыть' }));
    const dialog = screen.getByRole('dialog', { name: 'Тестовый диалог' });
    expect(showModal).toHaveBeenCalled();
    expect(dialog).toHaveAttribute('open');
    expect(dialog).toHaveAttribute('aria-modal', 'true');
    expect(dialog).toHaveAttribute('data-qa', 'test-dialog');

    fireEvent.click(screen.getByRole('button', { name: 'Закрыть' }));
    expect(onClose).toHaveBeenCalledTimes(1);
    expect(screen.getByRole('button', { name: 'Открыть' })).toBeInTheDocument();
    expect(dialog).not.toHaveAttribute('open');
    showModal.mockRestore();
  });

  it('closes by Escape and backdrop click, returns focus to the trigger', async () => {
    const onClose = vi.fn();
    renderWithProviders(<DialogHarness onCloseSpy={onClose} />);
    const trigger = screen.getByRole('button', { name: 'Открыть' });
    trigger.focus();
    fireEvent.click(trigger);
    const dialog = screen.getByRole('dialog', { name: 'Тестовый диалог' });
    expect(dialog).toHaveAttribute('open');

    fireEvent.keyDown(dialog, { key: 'Escape' });
    await waitFor(() => expect(onClose).toHaveBeenCalledTimes(1));
    await waitFor(() => expect(trigger).toHaveFocus());

    fireEvent.click(trigger);
    const reopened = screen.getByRole('dialog', { name: 'Тестовый диалог' });
    expect(reopened).toHaveAttribute('open');
    fireEvent.click(reopened);
    await waitFor(() => expect(onClose).toHaveBeenCalledTimes(2));

    // Клик внутри содержимого не считается кликом по backdrop.
    fireEvent.click(trigger);
    const third = screen.getByRole('dialog', { name: 'Тестовый диалог' });
    fireEvent.click(screen.getByLabelText('Поле'));
    expect(third).toHaveAttribute('open');
    expect(onClose).toHaveBeenCalledTimes(2);
  });

  it('respects preventClose and disableEscapeKeyDown/disableOutsideClick', () => {
    const onClose = vi.fn();
    renderWithProviders(<DialogHarness onCloseSpy={onClose} preventClose />);
    fireEvent.click(screen.getByRole('button', { name: 'Открыть' }));
    const dialog = screen.getByRole('dialog', { name: 'Тестовый диалог' });
    fireEvent.keyDown(dialog, { key: 'Escape' });
    fireEvent.click(dialog);
    expect(onClose).not.toHaveBeenCalled();
    expect(dialog).toHaveAttribute('open');

    // Close button по-прежнему позволяет закрыть окно контролируемо.
    fireEvent.click(screen.getByRole('button', { name: 'Закрыть' }));
    expect(onClose).toHaveBeenCalledTimes(1);
  });

  it('supports offcanvas variant, native cancel and nested dialogs', async () => {
    function NestedHarness() {
      const [parent, setParent] = useState(true);
      const [child, setChild] = useState(false);
      return (
        <>
          <AppDialog
            open={parent}
            onClose={() => setParent(false)}
            title="Родитель"
            variant="offcanvas"
            placement="right"
            qa="parent-dialog"
          >
            <button type="button" onClick={() => setChild(true)}>
              Открыть вложенный
            </button>
          </AppDialog>
          <AppDialog open={child} onClose={() => setChild(false)} title="Вложенный">
            <span>Вложенное содержимое</span>
          </AppDialog>
        </>
      );
    }

    renderWithProviders(<NestedHarness />);
    const parent = screen.getByRole('dialog', { name: 'Родитель' });
    expect(parent).toHaveAttribute('data-variant', 'offcanvas');
    expect(parent).toHaveAttribute('data-placement', 'right');

    fireEvent.click(screen.getByRole('button', { name: 'Открыть вложенный' }));
    const child = screen.getByRole('dialog', { name: 'Вложенный' });
    expect(child).toHaveAttribute('open');
    expect(parent).toHaveAttribute('open');

    fireEvent.keyDown(child, { key: 'Escape' });
    await waitFor(() => expect(screen.queryByRole('dialog', { name: 'Вложенный' })).not.toBeInTheDocument());
    expect(parent).toHaveAttribute('open');
  });


  it('traps Tab focus inside the dialog and supports AppDrawer offcanvas wrapper', async () => {
    function DrawerHarness() {
      const [open, setOpen] = useState(true);
      return (
        <AppDrawer open={open} onOpenChange={(next) => setOpen(next)} placement="left" size={320} qa="test-drawer">
          <button type="button">Первый</button>
          <button type="button">Последний</button>
        </AppDrawer>
      );
    }
    renderWithProviders(<DrawerHarness />);
    const drawer = screen.getByRole('dialog');
    expect(drawer).toHaveAttribute('data-variant', 'offcanvas');
    expect(drawer).toHaveAttribute('data-placement', 'left');
    const first = screen.getByRole('button', { name: 'Первый' });
    const last = screen.getByRole('button', { name: 'Последний' });
    last.focus();
    fireEvent.keyDown(drawer, { key: 'Tab' });
    expect(first).toHaveFocus();
    first.focus();
    fireEvent.keyDown(drawer, { key: 'Tab', shiftKey: true });
    expect(last).toHaveFocus();
    fireEvent.keyDown(window, { key: 'Escape' });
    await waitFor(() => expect(screen.queryByRole('dialog')).not.toBeInTheDocument());
  });

  it('places Gravity Select popups inside the native dialog and handles Escape precedence', async () => {
    const onClose = vi.fn();
    function SelectHarness() {
      const [open, setOpen] = useState(true);
      const [value, setValue] = useState<string[]>([]);
      return (
        <AppDialog
          open={open}
          onClose={() => {
            setOpen(false);
            onClose();
          }}
          title="Выбор в диалоге"
          qa="select-dialog"
        >
          <Select
            value={value}
            onUpdate={setValue}
            placeholder="Выберите вариант"
            qa="inner-select"
          >
            <Select.Option value="a">Вариант А</Select.Option>
            <Select.Option value="b">Вариант Б</Select.Option>
          </Select>
          <div data-qa="selected-value">{value[0] ?? 'none'}</div>
        </AppDialog>
      );
    }

    renderWithProviders(<SelectHarness />);
    const dialog = screen.getByRole('dialog', { name: 'Выбор в диалоге' });
    const control = dialog.querySelector('[data-qa="inner-select"]') as HTMLElement;
    expect(control).toBeTruthy();
    expect(control).toHaveAttribute('aria-expanded', 'false');

    fireEvent.click(control);
    const listbox = await screen.findByRole('listbox');
    expect(dialog.contains(listbox)).toBe(true);
    expect(control).toHaveAttribute('aria-expanded', 'true');
    expect(control.getAttribute('aria-controls')).toBe(listbox.id);

    fireEvent.click(screen.getByRole('option', { name: 'Вариант Б' }));
    await waitFor(() =>
      expect(screen.queryByRole('listbox')).not.toBeInTheDocument(),
    );
    expect(screen.getByText('Вариант Б')).toBeInTheDocument();

    // Клавиатура: открыть список, закрыть первый Escape только список, второй — диалог.
    fireEvent.keyDown(control, { key: 'ArrowDown' });
    await screen.findByRole('listbox');
    fireEvent.keyDown(control, { key: 'Escape' });
    await waitFor(() =>
      expect(screen.queryByRole('listbox')).not.toBeInTheDocument(),
    );
    expect(onClose).not.toHaveBeenCalled();
    expect(dialog).toHaveAttribute('open');

    fireEvent.keyDown(dialog, { key: 'Escape' });
    await waitFor(() => expect(onClose).toHaveBeenCalledTimes(1));
  });

  it('provides useDialog open/close helpers', () => {
    function HookHarness() {
      const dialog = useDialog();
      return (
        <>
          <button type="button" onClick={dialog.openDialog}>
            Открыть
          </button>
          <AppDialog open={dialog.open} onClose={dialog.closeDialog} title="Хук">
            <span>Содержимое</span>
          </AppDialog>
        </>
      );
    }
    renderWithProviders(<HookHarness />);
    fireEvent.click(screen.getByRole('button', { name: 'Открыть' }));
    expect(screen.getByRole('dialog', { name: 'Хук' })).toHaveAttribute('open');
    fireEvent.keyDown(screen.getByRole('dialog', { name: 'Хук' }), { key: 'Escape' });
    expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
  });
});

describe('ConfirmDialog', () => {
  it('renders title/message and invokes confirm/cancel actions', async () => {
    const onConfirm = vi.fn();
    const onClose = vi.fn();
    renderWithProviders(
      <ConfirmDialog
        open
        title="Удалить запись?"
        message="Действие нельзя отменить."
        confirmLabel="Удалить"
        danger
        onConfirm={onConfirm}
        onClose={onClose}
      />,
    );

    const dialog = screen.getByRole('dialog', { name: 'Удалить запись?' });
    expect(dialog).toHaveAttribute('aria-modal', 'true');
    expect(screen.getByText('Действие нельзя отменить.')).toBeInTheDocument();

    fireEvent.click(screen.getByRole('button', { name: 'Удалить' }));
    expect(onConfirm).toHaveBeenCalledTimes(1);
    fireEvent.click(screen.getByRole('button', { name: 'Отмена' }));
    expect(onClose).toHaveBeenCalledTimes(1);
  });

  it('disables buttons while loading and blocks Esc/backdrop dismissal', () => {
    const onClose = vi.fn();
    renderWithProviders(
      <ConfirmDialog
        open
        title="Удалить?"
        message="Подождите"
        loading
        onConfirm={vi.fn()}
        onClose={onClose}
      />,
    );
    const dialog = screen.getByRole('dialog', { name: 'Удалить?' });
    fireEvent.keyDown(dialog, { key: 'Escape' });
    fireEvent.click(dialog);
    expect(onClose).not.toHaveBeenCalled();
    expect(screen.getByRole('button', { name: 'Отмена' })).toBeDisabled();
  });
});
