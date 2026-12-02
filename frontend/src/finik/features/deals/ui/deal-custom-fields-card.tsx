'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

/* Обратная совместимость: карточка дополнительных полей сделки. */

import {
  CustomFieldsCard,
  type CustomFieldsCardProps,
} from '../../custom-fields/ui/custom-fields-card';

export type DealCustomFieldsCardProps = Omit<CustomFieldsCardProps, 'entityType'>;

export function DealCustomFieldsCard(props: DealCustomFieldsCardProps) {
  return <CustomFieldsCard {...props} entityType="deal" />;
}
