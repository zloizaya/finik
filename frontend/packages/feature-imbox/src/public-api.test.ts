/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest';
import {
  ImboxDealSummary,
  ImboxPage,
  ImboxRecentConversations,
} from '@finik/feature-imbox';

describe('@finik/feature-imbox public API', () => {
  it('exports Imbox page, recent conversations and deal summary slots', () => {
    expect(ImboxPage).toBeTypeOf('function');
    expect(ImboxRecentConversations).toBeTypeOf('function');
    expect(ImboxDealSummary).toBeTypeOf('function');
  });
});
