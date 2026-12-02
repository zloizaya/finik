'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

/* Обратная совместимость: контрол пользовательского поля сделки. */

import {
  CustomFieldControl,
  type CustomFieldControlProps,
} from '../../custom-fields/ui/custom-field-control';

export type DealCustomFieldControlProps = Omit<CustomFieldControlProps, 'entityType'>;

export function DealCustomFieldControl(props: DealCustomFieldControlProps) {
  return <CustomFieldControl {...props} entityType="deal" />;
}
