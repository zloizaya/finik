'use client';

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

import type { ComponentType, ReactNode } from 'react';

import { MODULE_EXPORTS } from './module-exports.generated';

type ModuleSlotComponent = ComponentType<Record<string, unknown>>;

/**
 * Generated registry maps a module key to its frontend package namespace.
 * The cast is contained here: package exports are runtime components, while
 * core pages only know the module key and export name.
 */
const moduleNamespaces = MODULE_EXPORTS as unknown as Record<
  string,
  Record<string, unknown> | undefined
>;

export interface ModuleSlotProps {
  /** Module key from `extra.finik-module` (e.g. `uis`). */
  module: string;
  /** Named export of the frontend package (e.g. `UisCallButton`). */
  exportName: string;
  /** Props passed to the registered component. */
  props?: Record<string, unknown>;
  /** Rendered when the module package or export is not installed. */
  fallback?: ReactNode;
}

/**
 * Renders a component from an installed frontend module package.
 *
 * Core pages do not import module packages directly: the generated registry
 * contains only packages that opt in via `frontendPath`, so an absent package
 * turns the slot into `fallback` (null by default) without breaking the build.
 */
export function ModuleSlot({ module, exportName, props, fallback = null }: ModuleSlotProps) {
  const component = moduleNamespaces[module]?.[exportName];
  if (component === undefined || component === null) {
    return <>{fallback}</>;
  }

  const SlotComponent = component as ModuleSlotComponent;
  return <SlotComponent {...(props ?? {})} />;
}
