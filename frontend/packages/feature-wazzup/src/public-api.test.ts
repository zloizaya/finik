/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Affero General Public License as published
 * by the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU Affero General Public License for more details.
 *
 * You should have received a copy of the GNU Affero General Public License
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 */

import { describe, expect, it } from 'vitest';
import {
  WazzupSettingsTab,
  useSyncWazzupChannelsMutation,
  useUpdateWazzupSettingsMutation,
  useWazzupChannelsQuery,
  useWazzupSettingsQuery,
} from '@finik/feature-wazzup';

describe('@finik/feature-wazzup public API', () => {
  it('exports settings slot component and hooks', () => {
    expect(WazzupSettingsTab).toBeTypeOf('function');
    expect(useWazzupSettingsQuery).toBeTypeOf('function');
    expect(useUpdateWazzupSettingsMutation).toBeTypeOf('function');
    expect(useWazzupChannelsQuery).toBeTypeOf('function');
    expect(useSyncWazzupChannelsMutation).toBeTypeOf('function');
  });
});
