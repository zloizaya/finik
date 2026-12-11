'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

/* Обратная совместимость: только поля сделки без переключателя сущностей. */

import { CrmCustomFieldsTab } from '@/finik/features/custom-fields/ui/crm-custom-fields-tab';

export function CrmDealFieldsTab() {
  return <CrmCustomFieldsTab entityTypes={['deal']} />;
}
