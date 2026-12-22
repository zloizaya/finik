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

import { ActionTooltip, Button, DropdownMenu, Icon, useThemeValue, type IconData } from '@gravity-ui/uikit';
import {
  Bars,
  Bell,
  BellFill,
  BellSlash,
  Book,
  ChevronsCollapseHorizontal,
  ChevronsExpandHorizontal,
  Eye,
  Gear,
  Moon,
  Person,
  Persons,
  ShieldKeyhole,
  Sun,
  Xmark,
} from '@gravity-ui/icons';
import { useLogoutMutation, useMeQuery } from '../features/auth/api/auth-api';
import { useUnreadNotificationsCountQuery } from '../features/notifications/api/notifications-api';
import { useAuthStore, type SectionKey } from '../features/auth/model/auth-store';
import { LegalEntityScopeSelect } from '../features/legal-entity/ui/legal-entity-scope-select';
import { navigate, type RouteName } from './router';
import { SWAGGER_URL } from '../shared/config/env';
import { setThemePreference } from '../shared/lib/theme';
import styles from './app.module.css';

/** Menu of the gear button in the top navbar: sections that are NOT in the sidebar. */
const NAVBAR_SECTIONS: {
  section: Extract<SectionKey, 'settings' | 'audit' | 'users' | 'rbac' | 'notification-rules'>;
  target: RouteName;
  text: string;
  icon: IconData;
}[] = [
  { section: 'settings', target: 'settings', text: 'Настройки', icon: Gear },
  { section: 'audit', target: 'audit', text: 'Аудит', icon: Eye },
  { section: 'notification-rules', target: 'notification-rules', text: 'Правила уведомлений', icon: Bell },
  { section: 'rbac', target: 'rbac', text: 'Роли (RBAC)', icon: ShieldKeyhole },
  { section: 'users', target: 'users', text: 'Пользователи', icon: Persons },
];

/**
 * Top navbar: API-документация (Swagger) + user profile on the right, plus a
 * gear button with the sections that were moved out of the sidebar. The gear
 * is hidden entirely when the current user has neither grant (consistent with
 * the sidebar, which also does not render unavailable sections at all instead
 * of disabling them).
 *
 * Clicking the user name opens a dropdown: «Профиль» and «Выход».
 *
 * On desktop the left side keeps a toggle for the sidebar rail (sticky, unlike
 * the AsideHeader's own bottom collapse control which scrolls with the page).
 * On mobile the sidebar is an off-canvas drawer, so a hamburger button is
 * rendered instead.
 */
export function AppNavbar({
  menuOpen = false,
  onMenuClick,
  sidebarCompact,
  onToggleSidebar,
}: {
  menuOpen?: boolean;
  onMenuClick?: () => void;
  /** Current rail state; when provided, renders the sidebar toggle on the left. */
  sidebarCompact?: boolean;
  /** Toggles the desktop sidebar rail; used together with {@link sidebarCompact}. */
  onToggleSidebar?: () => void;
}) {
  const grants = useAuthStore((s) => s.grants);
  const sessionActive = useAuthStore((s) => s.sessionActive);
  const meQuery = useMeQuery(true);
  const logout = useLogoutMutation();
  const themeValue = useThemeValue();
  const isDarkTheme = themeValue.startsWith('dark');
  // the bell is shown to every authenticated user, so the badge is polled while a session is alive
  const unreadQuery = useUnreadNotificationsCountQuery(sessionActive);
  const unread = unreadQuery.data ?? 0;

  // GET /auth/me payload: prefer the full name, fall back to the email.
  const { firstName = null, lastName = null, email = null } = meQuery.data ?? {};
  const displayName = [firstName, lastName].filter(Boolean).join(' ') || email || '';

  const gearItems = NAVBAR_SECTIONS.filter(({ section }) => grants[section] === true).map(
    ({ target, text, icon }) => ({
      action: () => navigate(target),
      text,
      iconStart: <Icon data={icon} size={16} aria-hidden />,
      qa: `navbar-${target}`,
    }),
  );

  const showGear = gearItems.length > 0;

  const handleLogout = () => {
    logout.mutate();
    navigate('login');
  };

  const profileItems = [
    {
      text: 'Профиль',
      action: () => navigate('profile'),
      iconStart: <Icon data={Person} size={16} aria-hidden />,
      qa: 'navbar-profile-link',
    },
    {
      text: 'Выйти',
      action: handleLogout,
      iconStart: <Icon data={Xmark} size={16} aria-hidden />,
      disabled: logout.isPending,
      qa: 'navbar-logout',
    },
  ];

  return (
    <div className={styles.navbar}>
      <div className={styles.navbarLeft}>
        {onMenuClick ? (
          <Button
            className={styles.menuButton}
            view="flat"
            size="m"
            title="Навигация"
            onClick={onMenuClick}
            aria-label={menuOpen ? 'Закрыть навигацию' : 'Открыть навигацию'}
            aria-expanded={menuOpen}
            aria-controls="finik-mobile-nav"
            qa="navbar-menu"
          >
            <Icon data={Bars} size={16} aria-hidden />
          </Button>
        ) : null}
        {!onMenuClick && onToggleSidebar && sidebarCompact !== undefined ? (
          <Button
            view="flat"
            size="m"
            title={sidebarCompact ? 'Развернуть сайдбар' : 'Свернуть сайдбар'}
            onClick={onToggleSidebar}
            aria-label={sidebarCompact ? 'Развернуть сайдбар' : 'Свернуть сайдбар'}
            qa="navbar-sidebar-toggle"
          >
            <Icon
              data={sidebarCompact ? ChevronsExpandHorizontal : ChevronsCollapseHorizontal}
              size={16}
              aria-hidden
            />
          </Button>
        ) : null}
      </div>
      <div className={styles.navbarRight}>
        {grants['legal-entities'] === true ? <LegalEntityScopeSelect /> : null}
        <Button
          view="flat"
          size="m"
          title={unread > 0 ? `Уведомления (непрочитанных: ${unread})` : 'Уведомления'}
          onClick={() => navigate('notifications')}
          aria-label={
            unread > 0 ? `Уведомления, непрочитанных: ${unread}` : 'Уведомления'
          }
          qa="navbar-notifications"
        >
          <span className={styles.bellWrap}>
            <Icon data={unread > 0 ? BellFill : BellSlash} size={16} aria-hidden />
            {unread > 0 ? (
              <span className={styles.badge} data-qa="navbar-notifications-badge">
                {unread > 99 ? '99+' : unread}
              </span>
            ) : null}
          </span>
        </Button>
        <Button
          view="flat"
          size="m"
          title="API-документация"
          href={SWAGGER_URL}
          target="_blank"
          rel="noreferrer"
          aria-label="API-документация (Swagger), откроется в новой вкладке"
          qa="navbar-docs"
        >
          <Icon data={Book} size={16} aria-hidden />
        </Button>
        <ActionTooltip
          title={isDarkTheme ? 'Включить светлую тему' : 'Включить тёмную тему'}
        >
          <Button
            view="flat"
            size="m"
            onClick={() => setThemePreference(isDarkTheme ? 'light' : 'dark')}
            aria-label={isDarkTheme ? 'Включить светлую тему' : 'Включить тёмную тему'}
            qa="navbar-theme-toggle"
          >
            <Icon data={isDarkTheme ? Sun : Moon} size={16} aria-hidden />
          </Button>
        </ActionTooltip>
        {showGear && (
          <DropdownMenu
            aria-label="Разделы"
            items={gearItems}
            renderSwitcher={({ onClick, onKeyDown }) => (
              <Button
                view="flat"
                size="m"
                title="Разделы"
                onClick={onClick}
                onKeyDown={onKeyDown}
                aria-label="Разделы"
              >
                <Icon data={Gear} size={16} aria-hidden />
              </Button>
            )}
          />
        )}
        <DropdownMenu
          aria-label="Пользователь"
          items={profileItems}
          renderSwitcher={({ onClick, onKeyDown }) => (
            <Button
              view="flat"
              size="m"
              title="Профиль"
              onClick={onClick}
              onKeyDown={onKeyDown}
              aria-label="Профиль"
              qa="navbar-profile"
            >
              <Icon data={Person} size={16} aria-hidden />
              {displayName ? <span className={styles.profileName}>{displayName}</span> : null}
            </Button>
          )}
        />
      </div>
    </div>
  );
}