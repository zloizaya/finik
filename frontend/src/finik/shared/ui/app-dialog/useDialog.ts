'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useCallback, useState } from 'react';

export interface UseDialogResult {
  open: boolean;
  setOpen: (open: boolean) => void;
  openDialog: () => void;
  closeDialog: () => void;
  toggleDialog: () => void;
}

/** Удобное локальное состояние открытия AppDialog. */
export function useDialog(initialOpen = false): UseDialogResult {
  const [open, setOpen] = useState(initialOpen);
  const openDialog = useCallback(() => setOpen(true), []);
  const closeDialog = useCallback(() => setOpen(false), []);
  const toggleDialog = useCallback(() => setOpen((value) => !value), []);

  return { open, setOpen, openDialog, closeDialog, toggleDialog };
}
