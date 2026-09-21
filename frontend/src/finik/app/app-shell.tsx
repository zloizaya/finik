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
import { Button, Link } from '@gravity-ui/uikit';
import {
  Book,
  Calculator,
  ChartColumn,
  ChartLine,
  FileArrowDown,
  Folder,
  Receipt,
  Wallet,
  Xmark,
} from '@gravity-ui/icons';
import { AsideHeader, type AsideHeaderItem } from '@gravity-ui/navigation';
import { useEffect, useState } from 'react';
import { useAuthStore, type SectionKey } from '../features/auth/model/auth-store';
import { navigate, type RouteName } from './router';
import { AppNavbar } from './app-navbar';
import { SWAGGER_URL } from '../shared/config/env';
import { useLogoutMutation } from '../features/auth/api/auth-api';
import { MEDIA_MOBILE, MEDIA_TABLET, useMediaQuery } from '../shared/lib/use-media-query';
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
  { route: 'reports', section: 'reports', title: 'Отчёты', icon: ChartLine },
  { route: 'export', section: 'export', title: 'Экспорт', icon: FileArrowDown },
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
  const [compact, setCompact] = useState(false);
  const [compactUserSet, setCompactUserSet] = useState(false);
  const [mobileNavOpen, setMobileNavOpen] = useState(false);

  const isMobile = useMediaQuery(MEDIA_MOBILE);
  const isTablet = useMediaQuery(MEDIA_TABLET);

  const grants = useAuthStore((s) => s.grants);
  const logout = useLogoutMutation();

  // Tablet gets the collapsed rail by default, desktop stays expanded (as before).
  // Once the user toggles the rail manually, the automatic switching stops.
  useEffect(() => {
    if (isMobile || compactUserSet) return;
    // eslint-disable-next-line react-hooks/set-state-in-effect -- collapse the rail on tablet / expand on desktop
    setCompact(isTablet);
  }, [isMobile, isTablet, compactUserSet]);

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
    current: route === item.route,
    onItemClick: () => {
      navigate(item.route);
      setMobileNavOpen(false);
    },
    menuItemAriaProps: { 'aria-label': item.title },
  }));

  const renderFooter = ({ compact: footerCompact }: { compact: boolean }) =>
    footerCompact ? (
      <div className={styles.footer}>
        <Button
          view="flat"
          size="m"
          width="max"
          title="API-документация"
          href={SWAGGER_URL}
          target="_blank"
          aria-label="API-документация (Swagger)"
        >
          <Book width={16} height={16} aria-hidden />
        </Button>
        <Button
          view="flat-danger"
          size="m"
          width="max"
          title="Выйти"
          loading={logout.isPending}
          onClick={() => {
            logout.mutate();
            navigate('login');
          }}
          aria-label="Выйти"
        >
          <Xmark width={16} height={16} aria-hidden />
        </Button>
      </div>
    ) : (
      <div className={styles.footer}>
        <Link
          href={SWAGGER_URL}
          target="_blank"
          rel="noreferrer"
          className={styles.footerLink}
          aria-label="API-документация (Swagger), откроется в новой вкладке"
        >
          <Book width={14} height={14} aria-hidden />
          API-документация
        </Link>
        <Button
          view="flat-danger"
          size="s"
          width="max"
          loading={logout.isPending}
          onClick={() => {
            logout.mutate();
            navigate('login');
          }}
        >
          <Xmark width={14} height={14} aria-hidden />
          Выйти
        </Button>
      </div>
    );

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
            renderFooter={renderFooter}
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
      onChangeCompact={(value) => {
        setCompactUserSet(true);
        setCompact(value);
      }}
      menuItems={menuItems}
      hideCollapseButton={false}
      renderContent={() => (
        <div className={styles.page}>
          <AppNavbar />
          <main className={styles.content}>{children}</main>
        </div>
      )}
      renderFooter={renderFooter}
    />
  );
}
