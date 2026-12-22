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

import { useState, type ReactNode } from 'react';
import { ThemeProvider, ToasterComponent, ToasterProvider, configure } from '@gravity-ui/uikit';
import { toaster } from '@gravity-ui/uikit/toaster-singleton';
import { settings as dateSettings } from '@gravity-ui/date-utils';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { useThemePreference } from '../shared/lib/theme';

// Gravity UI i18n: russian locale for built-in phrases
configure({ lang: 'ru' });
// date-utils locale: russian month names (async load is required by the lib)
void dateSettings
  .loadLocale('ru')
  .then(() => dateSettings.setLocale('ru'))
  .catch(() => undefined);

/** App-wide providers: Gravity UI theme + TanStack Query + toasts. */
export function FinikProviders({ children }: { children: ReactNode }) {
  const theme = useThemePreference();
  // Создаём кэш на инстанс провайдера, а не на модуль: иначе SSR-запросы
  // делят один QueryClient и могут увидеть данные другого пользователя.
  const [queryClient] = useState(
    () =>
      new QueryClient({
        defaultOptions: {
          queries: {
            retry: 1,
            refetchOnWindowFocus: false,
            staleTime: 30_000,
          },
          mutations: {
            retry: 0,
          },
        },
      }),
  );

  return (
    <QueryClientProvider client={queryClient}>
      <ThemeProvider theme={theme} systemLightTheme="light" systemDarkTheme="dark">
        <ToasterProvider toaster={toaster}>
          {children}
          <ToasterComponent />
        </ToasterProvider>
      </ThemeProvider>
    </QueryClientProvider>
  );
}
