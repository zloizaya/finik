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

import type { Metadata, Viewport } from "next";
import "@gravity-ui/uikit/styles/fonts.css";
import "@gravity-ui/uikit/styles/styles.css";
import "../styles/brand.css";
import "./globals.css";

export const metadata: Metadata = {
  title: "Finik — управленческий финансовый учёт",
  description:
    "Finik: кошельки, транзакции, бюджеты и отчёты для оперативного управления деньгами малого бизнеса.",
  icons: {
    icon: "/icon.svg"
  },
};

// nonce-based CSP (proxy.ts) работает только при рантайм-рендере: статический
// пререндер инлайн-бутстрап Next делает на этапе сборки, где nonce ещё нет,
// и CSP блокирует гидрацию. Приложение — hash-SPA с единственной страницей,
// динамический рендер ничего не стоит.
export const dynamic = "force-dynamic";

export const viewport: Viewport = {
  width: "device-width",
  initialScale: 1,
};

export default function RootLayout({
  children,
}: Readonly<{
  children: React.ReactNode;
}>) {
  return (
    <html lang="ru" suppressHydrationWarning>
      <body>
        {children}
      </body>
    </html>
  );
}
