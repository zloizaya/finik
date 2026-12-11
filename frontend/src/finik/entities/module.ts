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

/** Module key from the backend registry (`config/common/modules.php`). */
export type ModuleKey = string;

/** Module map from `GET /auth/me`; a missing key means the module is enabled. */
export type ModuleMap = Record<ModuleKey, boolean>;

export interface ModulePackage {
  name: string;
  version: string;
  ref: string;
  frontendPackage: string;
  frontendPath: string;
  migrations: string;
  slots: string[];
}

export interface ModuleDefinition {
  key: ModuleKey;
  title: string;
  description: string;
  group: string;
  enabled: boolean;
  core: boolean;
  softDeps: ModuleKey[];
  hardDeps: ModuleKey[];
  /** Present for modules installed as build-time Composer packages. */
  package?: ModulePackage | null;
}

/** A module is enabled unless the backend explicitly says otherwise. */
export function isModuleEnabled(modules: ModuleMap | undefined, key: ModuleKey): boolean {
  return modules?.[key] !== false;
}
