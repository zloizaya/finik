'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

/* Обратная совместимость: модалка поля сделки. */

import type { DealCustomField } from '@/finik/entities/deal-custom-field';
import { CustomFieldFormModal } from '@/finik/features/custom-fields/ui/custom-field-form-modal';

export function DealCustomFieldFormModal({
  open,
  field,
  onClose,
}: {
  open: boolean;
  field: DealCustomField | null;
  onClose: () => void;
}) {
  return (
    <CustomFieldFormModal
      entityType="deal"
      open={open}
      field={field}
      onClose={onClose}
    />
  );
}
