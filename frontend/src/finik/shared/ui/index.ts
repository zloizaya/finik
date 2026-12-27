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

export { PageHeader, FilterBar, SectionLoader, EmptyState, ErrorState, ContentCard, StatRow } from './shared-ui';
export { BoardScroll } from './board-scroll';
export type { BoardScrollProps } from './board-scroll';
export { MoneyInput, moneyErrorOrNull } from './money-input';
export { ConfirmDialog } from './confirm-dialog';
export { DataPagination } from './data-pagination';
export { ReportWarnings } from './report-warnings';
export { LegalEntityName } from './legal-entity-name';
export type { ConfirmDialogProps } from './confirm-dialog';
export { ColumnsSettingsPopover, useVisibleColumns, type ColumnOption } from './columns-settings';
export { AppTabs } from './app-tabs';
export { FormSelect } from './form-select';
export type { FormSelectOption, FormSelectProps } from './form-select';
export type { AppTabItem, AppTabsProps } from './app-tabs';
export {
  ConnectionTestResult,
  CopyableValue,
  DirtyIndicator,
  EnabledSwitch,
  formatIntegrationDateTime,
  IntegrationActions,
  IntegrationSettingsLayout,
  IntegrationSettingsSkeleton,
  IntegrationStatusBadge,
  IntegrationTabHeader,
  SecretField,
  SettingsCallout,
  SettingsCard,
  SettingsDirtyContext,
  SettingsField,
  SettingsGrid,
  useReportSettingsDirty,
  useSettingsDirtyContext,
} from './integration-settings/integration-settings';
export type { ConnectionTestState, IntegrationStatus, SettingsCalloutTone, SettingsDirtyContextValue } from './integration-settings/integration-settings';
