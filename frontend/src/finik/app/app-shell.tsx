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
import { AsideHeader, type AsideHeaderItem, type MenuGroup } from '@gravity-ui/navigation';
import { useEffect, useMemo, useState } from 'react';
import { useAuthStore } from '../features/auth/model/auth-store';
import { navigate, type RouteName } from './router';
import { AppNavbar } from './app-navbar';
import {
  isNavItemCurrent,
  navGroupForRoute,
  visibleNavGroups,
  visibleNavItems,
} from './nav-config';
import { useNavGroupsStore } from './nav-groups-store';
import { MEDIA_MOBILE, useMediaQuery } from '../shared/lib/use-media-query';
import styles from './app.module.css';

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
 *
 * Navigation items are grouped (см. `nav-config.ts`): each group renders as a
 * collapsible block with its own header — inline in the expanded sidebar and
 * as a single rail item with a popup in the compact one. `menuOverflow="scroll"`
 * is required for the inline collapsible mode (Gravity UI only builds group
 * pages when the menu overflows by scrolling) and also keeps the long menu
 * reachable instead of hiding the tail items behind a "More" popup.
 */
export function AppShell({ route, children }: { route: RouteName; children: ReactNode }) {
  // The rail is collapsed by default on all screens; the user can expand it
  // manually via the collapse button (AsideHeader keeps that state).
  const [compact, setCompact] = useState(true);
  const [mobileNavOpen, setMobileNavOpen] = useState(false);

  const isMobile = useMediaQuery(MEDIA_MOBILE);

  const grants = useAuthStore((s) => s.grants);
  const modules = useAuthStore((s) => s.modules);
  const collapsedGroups = useNavGroupsStore((s) => s.collapsed);
  const toggleGroup = useNavGroupsStore((s) => s.toggle);

  // Раскрываем группу с текущим разделом: после перехода по пункту меню, по
  // прямой ссылке и после перезагрузки страницы. Собственное сворачивание
  // пользователем сохраняется — эффект не перезапускается, пока маршрут тот же.
  useEffect(() => {
    const groupId = navGroupForRoute(route);
    if (groupId) useNavGroupsStore.getState().expand(groupId);
  }, [route]);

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

  const navItems = useMemo(() => visibleNavItems(grants, modules), [grants, modules]);

  // Groups without a single visible item are dropped (RBAC), so an accountant
  // sees no «Склад» header at all.
  const menuGroups: MenuGroup[] = useMemo(
    () =>
      visibleNavGroups(navItems).map((group) => ({
        id: group.id,
        title: group.title,
        icon: group.icon,
        popupTitle: group.title,
      })),
    [navItems],
  );

  // Unavailable sections are not rendered at all (not disabled).
  // 'dashboard' is always available (no RBAC grant required).
  const menuItems: AsideHeaderItem[] = useMemo(
    () =>
      navItems.map((item) => ({
        id: item.route,
        title: item.title,
        icon: item.icon,
        groupId: item.groupId,
        current: isNavItemCurrent(item, route),
        onItemClick: () => {
          navigate(item.route);
          setMobileNavOpen(false);
        },
        menuItemAriaProps: { 'aria-label': item.title },
      })),
    [navItems, route],
  );

  // Controlled collapse state: only the groups the user collapsed stay folded.
  const collapsedMenuGroupIds = useMemo(() => {
    const map: Record<string, boolean> = {};
    for (const group of menuGroups) {
      map[group.id] = collapsedGroups[group.id] === true;
    }
    return map;
  }, [menuGroups, collapsedGroups]);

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
            menuGroups={menuGroups}
            menuItems={menuItems}
            collapsedMenuGroupIds={collapsedMenuGroupIds}
            onToggleMenuGroupCollapsed={toggleGroup}
            menuOverflow="scroll"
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
      menuGroups={menuGroups}
      menuItems={menuItems}
      collapsedMenuGroupIds={collapsedMenuGroupIds}
      onToggleMenuGroupCollapsed={toggleGroup}
      menuOverflow="scroll"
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
