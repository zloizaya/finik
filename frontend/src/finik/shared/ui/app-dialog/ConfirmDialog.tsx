'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { Button } from '@gravity-ui/uikit';
import { AppDialog } from './AppDialog';
import type { ReactNode } from 'react';

export interface ConfirmDialogProps {
  open: boolean;
  title: string;
  message: ReactNode;
  confirmLabel?: string;
  cancelLabel?: string;
  danger?: boolean;
  loading?: boolean;
  onConfirm: () => void;
  onClose: () => void;
  qa?: string;
}

/**
 * Подтверждение действия на базе нативного AppDialog.
 * Используется для удалений и других разрушительных операций.
 */
export function ConfirmDialog({
  open,
  title,
  message,
  confirmLabel = 'Подтвердить',
  cancelLabel = 'Отмена',
  danger = false,
  loading = false,
  onConfirm,
  onClose,
  qa = 'confirm-dialog',
}: ConfirmDialogProps) {
  return (
    <AppDialog
      open={open}
      onClose={onClose}
      title={title}
      qa={qa}
      size="s"
      titleId="confirm-dialog-title"
      disableEscapeKeyDown={loading}
      disableOutsideClick={loading}
      footer={
        <>
          <Button
            type="button"
            view="normal"
            size="l"
            width="max"
            onClick={onClose}
            disabled={loading}
          >
            {cancelLabel}
          </Button>
          <Button
            type="button"
            view={danger ? 'outlined-danger' : 'action'}
            size="l"
            width="max"
            onClick={onConfirm}
            loading={loading}
          >
            {confirmLabel}
          </Button>
        </>
      }
    >
      {message}
    </AppDialog>
  );
}
