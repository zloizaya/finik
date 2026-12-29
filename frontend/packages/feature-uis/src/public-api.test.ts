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
  UisCallButton,
  UisCallLogList,
  UisDealCallSummary,
  UisCounterpartyCallsTab,
  UisSettingsTab,
  useTestUisConnectionMutation,
  useUisCallbackMutation,
  useUisCallLogsQuery,
  useUisMeQuery,
  useUisSettingsQuery,
  useUpdateUisSettingsMutation,
} from '@finik/feature-uis';

describe('@finik/feature-uis public API', () => {
  it('exports UIS slot components', () => {
    expect(UisSettingsTab).toBeTypeOf('function');
    expect(UisCallButton).toBeTypeOf('function');
    expect(UisCallLogList).toBeTypeOf('function');
    expect(UisDealCallSummary).toBeTypeOf('function');
    expect(UisCounterpartyCallsTab).toBeTypeOf('function');
  });

  it('exports UIS API hooks', () => {
    expect(useUisSettingsQuery).toBeTypeOf('function');
    expect(useUpdateUisSettingsMutation).toBeTypeOf('function');
    expect(useTestUisConnectionMutation).toBeTypeOf('function');
    expect(useUisCallLogsQuery).toBeTypeOf('function');
    expect(useUisMeQuery).toBeTypeOf('function');
    expect(useUisCallbackMutation).toBeTypeOf('function');
  });
});
