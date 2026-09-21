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

import { Button, DropdownMenu } from '@gravity-ui/uikit';
import { Bars, Gear, Person, Persons, ShieldKeyhole } from '@gravity-ui/icons';
import { useMeQuery } from '../features/auth/api/auth-api';
import { useAuthStore, type SectionKey } from '../features/auth/model/auth-store';
import { navigate } from './router';
import styles from './app.module.css';

/** Menu of the gear button in the top navbar: sections that are NOT in the sidebar. */
const NAVBAR_SECTIONS: {
  section: Extract<SectionKey, 'settings' | 'users' | 'rbac'>;
  text: string;
  icon: React.FunctionComponent<React.SVGProps<SVGSVGElement>>;
}[] = [
  { section: 'settings', text: 'Настройки', icon: Gear },
  { section: 'rbac', text: 'Роли (RBAC)', icon: ShieldKeyhole },
  { section: 'users', text: 'Пользователи', icon: Persons },
];

/**
 * Top navbar: user profile on the right + a gear button with the sections that
 * were moved out of the sidebar. The gear is hidden entirely when the current
 * user has neither grant (consistent with the sidebar, which also does not
 * render unavailable sections at all instead of disabling them).
 *
 * On mobile the sidebar is an off-canvas drawer, so a hamburger button is
 * rendered on the left to toggle it.
 */
export function AppNavbar({
  menuOpen = false,
  onMenuClick,
}: {
  menuOpen?: boolean;
  onMenuClick?: () => void;
}) {
  const grants = useAuthStore((s) => s.grants);
  const meQuery = useMeQuery(true);

  // GET /auth/me payload: prefer the full name, fall back to the email.
  const { firstName = null, lastName = null, email = null } = meQuery.data ?? {};
  const displayName = [firstName, lastName].filter(Boolean).join(' ') || email || '';

  const gearItems = NAVBAR_SECTIONS.filter(({ section }) => grants[section] === true).map(
    ({ section, text, icon: Icon }) => ({
      action: () => navigate(section),
      text,
      iconStart: <Icon width={16} height={16} aria-hidden />,
      qa: `navbar-${section}`,
    }),
  );

  const showGear = gearItems.length > 0;

  return (
    <div className={styles.navbar}>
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
          <Bars width={16} height={16} aria-hidden />
        </Button>
      ) : null}
      <div className={styles.navbarRight}>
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
                <Gear width={16} height={16} aria-hidden />
              </Button>
            )}
          />
        )}
        <Button
          view="flat"
          size="m"
          title="Профиль"
          onClick={() => navigate('profile')}
          aria-label="Профиль"
          qa="navbar-profile"
        >
          <Person width={16} height={16} aria-hidden /> 
          {displayName ? <span className={styles.profileName}>{displayName}</span> : null}
        </Button>
      </div>
    </div>
  );
}