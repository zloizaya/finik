/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest';
import { CounterpartyCrmEventsTab, CrmSettingsTab } from '@finik/feature-crm';

describe('@finik/feature-crm public API', () => {
  it('exports CRM slot components', () => {
    expect(CrmSettingsTab).toBeTypeOf('function');
    expect(CounterpartyCrmEventsTab).toBeTypeOf('function');
  });
});
