/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest';
import {
  buildDealTaskDescription,
  legacyDealTaskTypeLabel,
} from './deal-task-composer';

describe('deal task composer metadata', () => {
  it('stores only the time in new descriptions and never writes the type', () => {
    expect(buildDealTaskDescription('10:00', 'Позвонить клиенту')).toBe(
      'Позвонить клиенту\n\nВремя: 10:00',
    );
    expect(buildDealTaskDescription('10:00', '   ')).toBe('Время: 10:00');
    expect(buildDealTaskDescription('   ', 'Позвонить клиенту')).toBe('Позвонить клиенту');
    expect(buildDealTaskDescription('   ', '   ')).toBeNull();
  });

  it('reads the legacy type label without changing the description', () => {
    expect(legacyDealTaskTypeLabel('Позвонить клиенту\n\nТип: Звонок · Время: 10:00')).toBe(
      'Звонок',
    );
    expect(legacyDealTaskTypeLabel('Тип: Письмо')).toBe('Письмо');
    expect(legacyDealTaskTypeLabel('Описание без метаданных')).toBeNull();
    expect(legacyDealTaskTypeLabel(null)).toBeNull();
  });
});
