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
import { Tab, TabList, TabProvider } from '@gravity-ui/uikit';

export interface AppTabItem {
  id: string;
  title: ReactNode;
  disabled?: boolean;
  icon?: ReactNode;
  counter?: number | string;
}

export interface AppTabsProps {
  activeTab: string;
  items: AppTabItem[];
  onSelectTab: (tabId: string) => void;
  size?: 'm' | 'l' | 'xl';
  className?: string;
  qa?: string;
  'aria-label'?: string;
}

/**
 * Обёртка над современными TabProvider/TabList/Tab из Gravity UI.
 * Сохраняет привычный для страниц Finik интерфейс items/activeTab/onSelectTab.
 */
export function AppTabs({
  activeTab,
  items,
  onSelectTab,
  size = 'm',
  className,
  qa,
  'aria-label': ariaLabel,
}: AppTabsProps) {
  return (
    <TabProvider value={activeTab} onUpdate={onSelectTab}>
      <TabList
        size={size}
        className={className}
        qa={qa}
        aria-label={ariaLabel}
      >
        {items.map((item) => (
          <Tab
            key={item.id}
            value={item.id}
            disabled={item.disabled}
            icon={item.icon}
            counter={item.counter}
          >
            {item.title}
          </Tab>
        ))}
      </TabList>
    </TabProvider>
  );
}
