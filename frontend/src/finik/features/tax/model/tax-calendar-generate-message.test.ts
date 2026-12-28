/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest';
import { taxCalendarGenerateNotification } from './tax-calendar-generate-message';

describe('taxCalendarGenerateNotification', () => {
  it('reports created obligations', () => {
    expect(taxCalendarGenerateNotification({ year: 2026, created: 29, skipped: 0 })).toEqual({
      tone: 'success',
      title: 'Календарь сгенерирован',
      content: 'Создано: 29',
    });
  });

  it('reports created and skipped obligations', () => {
    expect(taxCalendarGenerateNotification({ created: 3, skipped: 2 })).toEqual({
      tone: 'success',
      title: 'Календарь сгенерирован',
      content: 'Создано: 3, пропущено: 2',
    });
  });

  it('explains idempotent rerun', () => {
    expect(taxCalendarGenerateNotification({ created: 0, skipped: 29 })).toEqual({
      tone: 'success',
      title: 'Календарь уже сформирован',
      content: 'Все обязательства уже есть (пропущено: 29)',
    });
  });

  it('explains empty rules as an error', () => {
    expect(taxCalendarGenerateNotification({ created: 0, skipped: 0 })).toEqual({
      tone: 'error',
      title: 'Календарь не сформирован',
      content: 'Нет активных правил налогового календаря',
    });
  });

  it('explains missing active profile', () => {
    expect(taxCalendarGenerateNotification({ created: 0, skipped: 0, reason: 'no_active_profiles' })).toEqual({
      tone: 'error',
      title: 'Календарь не сформирован',
      content: 'Настройте налоговый профиль и сгенерируйте правила налогового календаря',
    });
  });
});
