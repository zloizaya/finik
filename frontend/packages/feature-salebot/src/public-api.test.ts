/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest';
import {
  SalebotClientsPage,
  SalebotCounterpartyTab,
  SalebotSettingsTab,
} from '@finik/feature-salebot';

describe('@finik/feature-salebot public API', () => {
  it('exports Salebot slot components and page', () => {
    expect(SalebotSettingsTab).toBeTypeOf('function');
    expect(SalebotCounterpartyTab).toBeTypeOf('function');
    expect(SalebotClientsPage).toBeTypeOf('function');
  });
});
