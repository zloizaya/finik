'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

/* Обратная совместимость: секция дополнительных полей сделки. */

import {
  CustomFieldsSection,
  type CustomFieldsSectionProps,
} from '../../custom-fields/ui/custom-fields-section';

export type DealCustomFieldsSectionProps = Omit<CustomFieldsSectionProps, 'entityType'>;

export function DealCustomFieldsSection(props: DealCustomFieldsSectionProps) {
  return <CustomFieldsSection {...props} entityType="deal" />;
}
