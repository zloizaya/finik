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

import type { ReactNode } from 'react';
import {
  Box,
  Briefcase,
  Calculator,
  Calendar,
  ChartColumn,
  ChartLine,
  ClockArrowRotateLeft,
  Cube,
  FileArrowDown,
  FileCheck,
  FileText,
  Folder,
  Layers,
  Persons,
  Receipt,
  Person,
  Wallet,
} from '@gravity-ui/icons';
import { AsideHeader, type AsideHeaderItem } from '@gravity-ui/navigation';
import { useEffect, useState } from 'react';
import { useAuthStore, type SectionKey } from '../features/auth/model/auth-store';
import { navigate, type RouteName } from './router';
import { AppNavbar } from './app-navbar';
import { MEDIA_MOBILE, useMediaQuery } from '../shared/lib/use-media-query';
import styles from './app.module.css';

interface NavDefinition {
  route: RouteName;
  section: SectionKey;
  title: string;
  icon: React.FunctionComponent<React.SVGProps<SVGSVGElement>>;
}

const NAV_ITEMS: NavDefinition[] = [
  { route: 'dashboard', section: 'dashboard', title: 'Дашборд', icon: ChartColumn },
  { route: 'wallets', section: 'wallets', title: 'Кошельки', icon: Wallet },
  { route: 'categories', section: 'categories', title: 'Категории', icon: Folder },
  { route: 'transactions', section: 'transactions', title: 'Транзакции', icon: Receipt },
  { route: 'budgets', section: 'budgets', title: 'Бюджеты', icon: Calculator },
  {
    route: 'recurring',
    section: 'recurring',
    title: 'Повторяющиеся операции',
    icon: ClockArrowRotateLeft,
  },
  {
    route: 'payment-calendar',
    section: 'payment-calendar',
    title: 'Платёжный календарь',
    icon: Calendar,
  },
  { route: 'reports', section: 'reports', title: 'Отчёты', icon: ChartLine },
  { route: 'export', section: 'export', title: 'Экспорт', icon: FileArrowDown },
  { route: 'counterparties', section: 'counterparties', title: 'Контрагенты', icon: Persons },
  { route: 'contracts', section: 'contracts', title: 'Договоры', icon: FileCheck },
  { route: 'invoices', section: 'invoices', title: 'Счета', icon: FileText },
  { route: 'fixed-assets', section: 'fixed-assets', title: 'Основные средства', icon: Cube },
  { route: 'products', section: 'products', title: 'Товары', icon: Box },
  { route: 'warehouses', section: 'warehouses', title: 'Склады', icon: Cube },
  { route: 'stock', section: 'stock', title: 'Складские остатки', icon: Layers },
  { route: 'employees', section: 'employees', title: 'Сотрудники', icon: Person },
  { route: 'payroll', section: 'payroll', title: 'Зарплата', icon: Briefcase },
];

/**
 * Application shell.
 *
 * Desktop/tablet: the Gravity UI AsideHeader owns both the sidebar and the
 * content area.
 *
 * Mobile (<= 767px): the sidebar is hidden and shown as an off-canvas drawer
 * over the content. We keep rendering the same AsideHeader (nav-only, no
 * collapse button) inside the drawer so no navigation styles are duplicated;
 * its `renderContent` is empty and the page content lives outside.
 */
export function AppShell({ route, children }: { route: RouteName; children: ReactNode }) {
  // The rail is collapsed by default on all screens; the user can expand it
  // manually via the collapse button (AsideHeader keeps that state).
  const [compact, setCompact] = useState(true);
  const [mobileNavOpen, setMobileNavOpen] = useState(false);

  const isMobile = useMediaQuery(MEDIA_MOBILE);

  const grants = useAuthStore((s) => s.grants);

  // Keep the drawer closed when the viewport grows past the mobile breakpoint.
  useEffect(() => {
    if (isMobile) return;
    // eslint-disable-next-line react-hooks/set-state-in-effect -- close the mobile drawer when leaving mobile layout
    setMobileNavOpen(false);
  }, [isMobile]);

  // Lock the page scroll while the mobile drawer is open.
  useEffect(() => {
    if (!isMobile || !mobileNavOpen) return;
    const previous = document.body.style.overflow;
    document.body.style.overflow = 'hidden';
    return () => {
      document.body.style.overflow = previous;
    };
  }, [isMobile, mobileNavOpen]);

  // Close the drawer on Escape.
  useEffect(() => {
    if (!mobileNavOpen) return;
    const onKeyDown = (event: KeyboardEvent) => {
      if (event.key === 'Escape') setMobileNavOpen(false);
    };
    window.addEventListener('keydown', onKeyDown);
    return () => window.removeEventListener('keydown', onKeyDown);
  }, [mobileNavOpen]);

  // Unavailable sections are not rendered at all (not disabled).
  // 'dashboard' is always available (no RBAC grant required).
  const menuItems: AsideHeaderItem[] = NAV_ITEMS.filter(
    (item) => item.section === 'dashboard' || grants[item.section] === true,
  ).map((item) => ({
    id: item.route,
    title: item.title,
    icon: item.icon,
    current:
      route === item.route ||
      (item.route === 'counterparties' && route === 'counterparty') ||
      (item.route === 'contracts' && route === 'contract') ||
      (item.route === 'invoices' && route === 'invoice') ||
      (item.route === 'reports' && (route === 'receivables' || route === 'payables')),
    onItemClick: () => {
      navigate(item.route);
      setMobileNavOpen(false);
    },
    menuItemAriaProps: { 'aria-label': item.title },
  }));

  if (isMobile) {
    return (
      <>
        {mobileNavOpen ? (
          <button
            type="button"
            className={styles.backdrop}
            aria-label="Закрыть навигацию"
            tabIndex={-1}
            onClick={() => setMobileNavOpen(false)}
          />
        ) : null}
        <div
          id="finik-mobile-nav"
          className={`${styles.drawer} ${mobileNavOpen ? styles.drawerOpen : ''}`}
          aria-hidden={!mobileNavOpen}
        >
          <AsideHeader
            logo={{
              text: () => 'Finik',
              iconSrc: '/finik-icon.svg',
              onClick: () => {
                navigate('dashboard');
                setMobileNavOpen(false);
              },
            }}
            compact={false}
            menuItems={menuItems}
            hideCollapseButton
            renderContent={() => null}
          />
        </div>
        <div className={styles.page}>
          <AppNavbar menuOpen={mobileNavOpen} onMenuClick={() => setMobileNavOpen((v) => !v)} />
          <main className={styles.content}>{children}</main>
        </div>
      </>
    );
  }

  return (
    <AsideHeader
      logo={{
        text: () => (compact ? 'F' : 'Finik'),
        iconSrc: '/finik-icon.svg',
        onClick: () => navigate('dashboard'),
      }}
      compact={compact}
      onChangeCompact={setCompact}
      menuItems={menuItems}
      hideCollapseButton
      renderContent={() => (
        <div className={styles.page}>
          <AppNavbar
            sidebarCompact={compact}
            onToggleSidebar={() => setCompact((value) => !value)}
          />
          <main className={styles.content}>{children}</main>
        </div>
      )}
    />
  );
}
