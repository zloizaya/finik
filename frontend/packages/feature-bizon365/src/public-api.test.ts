/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest';
import {
  Bizon365CounterpartyTab,
  Bizon365SettingsTab,
  Bizon365WebinarsPage,
} from '@finik/feature-bizon365';

describe('@finik/feature-bizon365 public API', () => {
  it('exports Bizon365 slot components and page', () => {
    expect(Bizon365SettingsTab).toBeTypeOf('function');
    expect(Bizon365CounterpartyTab).toBeTypeOf('function');
    expect(Bizon365WebinarsPage).toBeTypeOf('function');
  });
});
