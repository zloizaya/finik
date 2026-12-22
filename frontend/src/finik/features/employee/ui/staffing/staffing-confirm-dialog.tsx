'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useId, type ReactNode } from 'react';
import { Dialog } from '@/finik/shared/ui/app-dialog';
import styles from './staffing.module.css';

export interface StaffingConfirmDialogProps {
  open: boolean;
  title: string;
  message: ReactNode;
  confirmLabel?: string;
  cancelLabel?: string;
  danger?: boolean;
  loading?: boolean;
  confirmDisabled?: boolean;
  onConfirm?: () => void;
  onClose: () => void;
  children?: ReactNode;
  qa?: string;
}

/** Диалог подтверждения для удаления, архивирования и освобождения единицы. */
export function StaffingConfirmDialog({
  open,
  title,
  message,
  confirmLabel = 'Подтвердить',
  cancelLabel = 'Отмена',
  danger = false,
  loading = false,
  confirmDisabled = false,
  onConfirm,
  onClose,
  children,
  qa = 'staffing-confirm-dialog',
}: StaffingConfirmDialogProps) {
  const titleId = useId();

  return (
    <Dialog
      open={open}
      onClose={() => {
        if (!loading) onClose();
      }}
      aria-labelledby={titleId}
      qa={qa}
      disableEscapeKeyDown={loading}
      disableOutsideClick={loading}
    >
      <Dialog.Header id={titleId} caption={title} />
      <Dialog.Body>
        <div className={styles.confirmBody}>
          {typeof message === 'string' ? (
            <p className={styles.confirmMessage}>{message}</p>
          ) : (
            message
          )}
          {children}
        </div>
      </Dialog.Body>
      <Dialog.Footer
        onClickButtonCancel={onClose}
        onClickButtonApply={confirmDisabled || loading ? undefined : onConfirm}
        textButtonCancel={cancelLabel}
        textButtonApply={onConfirm ? confirmLabel : undefined}
        loading={loading}
        preset={danger ? 'danger' : 'default'}
        propsButtonApply={{
          disabled: confirmDisabled || loading,
          view: danger ? 'action' : 'action',
          qa: `${qa}-confirm`,
        }}
        propsButtonCancel={{
          disabled: loading,
          qa: `${qa}-cancel`,
        }}
      />
    </Dialog>
  );
}
