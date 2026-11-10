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
import { Button, Card, Flex, Icon, Text } from '@gravity-ui/uikit';
import { ArrowRight, CircleInfo } from '@gravity-ui/icons';
import styles from './dashboard-ui.module.css';

export type DashboardTone = 'success' | 'danger' | 'muted';

/**
 * Единый заголовок секции дашборда: смысловой заголовок + необязательная
 * подпись (период/дата) + слот действия справа.
 */
export function SectionHeader({
  title,
  caption,
  action,
  qa,
  as = 'h2',
}: {
  title: string;
  caption?: string;
  action?: ReactNode;
  qa?: string;
  as?: 'h2' | 'h3';
}) {
  return (
    <Flex
      alignItems="center"
      justifyContent="space-between"
      gap="2"
      wrap
      className={styles.sectionHeader}
      qa={qa}
    >
      <Flex direction="column" gap="1" className={styles.sectionHeaderText}>
        <Text as={as} variant="subheader-2" className={styles.sectionTitle}>
          {title}
        </Text>
        {caption ? (
          <Text variant="caption-1" color="secondary">
            {caption}
          </Text>
        ) : null}
      </Flex>
      {action ? <div className={styles.sectionHeaderAction}>{action}</div> : null}
    </Flex>
  );
}

/**
 * Универсальная ссылка-действие карточки: flat-кнопка с ArrowRight,
 * прижатая к правому нижнему углу flex-колонки карточки.
 */
export function CardLink({
  children,
  onClick,
  qa,
  className,
  block = false,
  ariaLabel,
}: {
  children: ReactNode;
  onClick: () => void;
  qa?: string;
  className?: string;
  block?: boolean;
  ariaLabel?: string;
}) {
  return (
    <Button
      view="flat"
      size="s"
      onClick={onClick}
      qa={qa}
      aria-label={ariaLabel}
      width={block ? 'max' : undefined}
      className={[styles.cardLink, block ? styles.cardLinkBlock : '', className]
        .filter(Boolean)
        .join(' ')}
    >
      <span className={styles.cardLinkText}>{children}</span>
      <Icon data={ArrowRight} size={14} className={styles.cardLinkIcon} />
    </Button>
  );
}

/** Компактная KPI-карточка второго уровня (нейтральный фон, tabular-nums). */
export function KpiCard({
  qa,
  valueQa,
  title,
  value,
  caption,
  tone,
  loading = false,
  unavailable = false,
}: {
  qa: string;
  valueQa?: string;
  title: string;
  value: string;
  caption?: string;
  tone?: DashboardTone;
  loading?: boolean;
  unavailable?: boolean;
}) {
  const toneClass =
    tone === 'success'
      ? styles.valueSuccess
      : tone === 'danger'
        ? styles.valueDanger
        : tone === 'muted'
          ? styles.valueMuted
          : '';

  return (
    <Card view="outlined" className={styles.kpiCard} qa={qa}>
      <Flex direction="column" justifyContent="space-between" gap="2" className={styles.cardFill}>
        <Text as="h3" variant="caption-1" color="secondary">
          {title}
        </Text>
        <div className={styles.valueSlot}>
          {loading ? (
            <Text variant="body-2" color="secondary">
              Загрузка…
            </Text>
          ) : unavailable ? (
            <>
              <Text variant="subheader-3" className={styles.valueMuted}>
                —
              </Text>
              <Text variant="caption-2" color="secondary">
                Недоступно
              </Text>
            </>
          ) : (
            <Text
              variant="header-1"
              className={`${styles.kpiValue} ${toneClass}`}
              qa={valueQa}
            >
              {value}
            </Text>
          )}
        </div>
        {caption ? (
          <Text variant="caption-2" color="secondary">
            {caption}
          </Text>
        ) : null}
      </Flex>
    </Card>
  );
}

/** Мини-карточка «Контроля сроков»: число + пояснение + единая ссылка. */
export function ControlCard({
  qa,
  title,
  value,
  caption,
  actionLabel,
  onAction,
  muted = false,
}: {
  qa: string;
  title: string;
  value: string;
  caption: string;
  actionLabel: string;
  onAction: () => void;
  muted?: boolean;
}) {
  return (
    <Card view="outlined" className={styles.controlCard} qa={qa}>
      <Flex direction="column" justifyContent="space-between" gap="2" className={styles.cardFill}>
        <Flex direction="column" gap="1" className={styles.controlBody}>
          <Text as="h3" variant="caption-1" color="secondary">
            {title}
          </Text>
          <Text
            variant="header-1"
            className={muted ? styles.valueMuted : undefined}
          >
            {value}
          </Text>
          <Text variant="caption-1" color="secondary" ellipsisLines={2} className={styles.controlCaption}>
            {caption}
          </Text>
        </Flex>
        <CardLink block onClick={onAction}>
          {actionLabel}
        </CardLink>
      </Flex>
    </Card>
  );
}

/** Компактное пустое состояние одной строкой — вместо полноширинной карточки. */
export function EmptyRow({
  qa,
  children,
  actionLabel,
  onAction,
  actionQa,
}: {
  qa?: string;
  children: ReactNode;
  actionLabel?: string;
  onAction?: () => void;
  actionQa?: string;
}) {
  return (
    <Flex alignItems="center" gap="2" wrap className={styles.emptyRow} qa={qa}>
      <Icon data={CircleInfo} size={16} className={styles.emptyIcon} />
      <Text variant="body-1" color="secondary" className={styles.emptyText}>
        {children}
      </Text>
      {actionLabel && onAction ? (
        <div className={styles.emptyAction}>
          <CardLink onClick={onAction} qa={actionQa}>
            {actionLabel}
          </CardLink>
        </div>
      ) : null}
    </Flex>
  );
}
