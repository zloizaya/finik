/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest';
import { CrmAutomationPage, CrmAutomationRuleEditorPage } from '@finik/feature-crm-automation';

describe('@finik/feature-crm-automation public API', () => {
  it('exports CRM automation pages', () => {
    expect(CrmAutomationPage).toBeTypeOf('function');
    expect(CrmAutomationRuleEditorPage).toBeTypeOf('function');
  });
});
