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
import { Card, Icon, Loader, PlaceholderContainer, Text } from '@gravity-ui/uikit';
import { TriangleExclamation } from '@gravity-ui/icons';
import styles from './shared-ui.module.css';

/** Standard page header: title, subtitle, actions and content below. */
export function PageHeader({
  title,
  subtitle,
  actions,
  titleAddon,
}: {
  title: string;
  subtitle?: string;
  actions?: ReactNode;
  /** Дополнительный элемент рядом с заголовком (например, статус-бейдж). */
  titleAddon?: ReactNode;
}) {
  return (
    <header className={styles.pageHeader}>
      <div className={styles.headerText}>
        <div className={styles.titleRow}>
          <Text as="h1" variant="header-2" className={styles.pageTitle}>
            {title}
          </Text>
          {titleAddon ? <div className={styles.titleAddon}>{titleAddon}</div> : null}
        </div>
        {subtitle ? (
          <Text variant="body-2" color="complementary" className={styles.pageSubtitle}>
            {subtitle}
          </Text>
        ) : null}
      </div>
      {actions ? <div className={styles.headerActions}>{actions}</div> : null}
    </header>
  );
}

/** Horizontal filter bar above tables. */
export function FilterBar({ children }: { children: ReactNode }) {
  return (
    <div className={styles.filterBar} role="search">
      {children}
    </div>
  );
}

/** Full-page centered loader. */
export function SectionLoader({ label = 'Загрузка…' }: { label?: string }) {
  return (
    <div className={styles.centered} role="status" aria-label={label}>
      <Loader size="m" />
      <span className={styles.visuallyHidden}>{label}</span>
    </div>
  );
}

/** Placeholder for empty lists. */
export function EmptyState({
  title,
  description,
  action,
  icon,
}: {
  title: string;
  description?: string;
  action?: ReactNode;
  icon?: ReactNode;
}) {
  return (
    <PlaceholderContainer
      image={icon ?? <Icon data={TriangleExclamation} size={40} aria-hidden />}
      title={title}
      description={description}
      actions={action}
      size="m"
      maxWidth={420}
      align="center"
      qa="empty-state"
    />
  );
}

/** Error message with an optional retry action. */
export function ErrorState({ message, onRetry }: { message: string; onRetry?: () => void }) {
  return (
    <PlaceholderContainer
      image={<Icon data={TriangleExclamation} size={40} aria-hidden />}
      title="Не удалось загрузить данные"
      description={message}
      actions={
        onRetry
          ? [{ text: 'Повторить', view: 'outlined', onClick: () => onRetry() }]
          : undefined
      }
      size="m"
      maxWidth={420}
      align="center"
      qa="error-state"
    />
  );
}

/** Card wrapper with consistent paddings. */
export function ContentCard({
  children,
  className,
  role,
  ariaLabel,
  id,
}: {
  children: ReactNode;
  className?: string;
  role?: string;
  ariaLabel?: string;
  id?: string;
}) {
  return (
    <Card
      id={id}
      view="raised"
      className={className}
      role={role}
      aria-label={ariaLabel}
      qa="content-card"
    >
      {children}
    </Card>
  );
}

/** Label/value row used across reports and dashboard. */
export function StatRow({
  label,
  value,
  tone = 'default',
}: {
  label: string;
  value: string;
  tone?: 'default' | 'success' | 'danger';
}) {
  const valueClass =
    tone === 'success' ? styles.statValueSuccess : tone === 'danger' ? styles.statValueDanger : styles.statValue;
  return (
    <div className={styles.statRow}>
      <span className={styles.statLabel}>{label}</span>
      <span className={valueClass}>{value}</span>
    </div>
  );
}
