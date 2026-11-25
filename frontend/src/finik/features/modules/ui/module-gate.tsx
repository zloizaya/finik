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

import type { ReactNode } from 'react';
import { Text } from '@gravity-ui/uikit';
import { ContentCard, PageHeader } from '../../../shared/ui';
import { useAuthStore } from '../../auth/model/auth-store';
import { isModuleEnabled, type ModuleKey } from '../../../entities/module';

export function useModuleEnabled(moduleKey: ModuleKey): boolean {
  const modules = useAuthStore((state) => state.modules);
  return isModuleEnabled(modules, moduleKey);
}

/** Renders children only when the module is enabled. */
export function ModuleGate({
  module,
  children,
  fallback = null,
}: {
  module: ModuleKey;
  children: ReactNode;
  fallback?: ReactNode;
}) {
  return useModuleEnabled(module) ? <>{children}</> : <>{fallback}</>;
}

/** Shown when a route belongs to a disabled module. */
export function ModuleDisabledPage({ module }: { module: ModuleKey }) {
  return (
    <div>
      <PageHeader
        title="Модуль отключён"
        subtitle="Этот раздел недоступен, пока администратор не включит модуль в настройках."
      />
      <ContentCard>
        <Text variant="body-1" color="secondary">
          Модуль «{module}» выключен. Включить его можно в разделе «Настройки» → «Модули».
        </Text>
      </ContentCard>
    </div>
  );
}
