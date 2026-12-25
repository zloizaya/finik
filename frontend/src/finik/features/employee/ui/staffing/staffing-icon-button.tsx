'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { Button, Icon, Tooltip } from '@gravity-ui/uikit';
import type { IconData } from '@gravity-ui/uikit';
import styles from './staffing.module.css';

export interface StaffingIconButtonProps {
  label: string;
  tooltip?: string;
  icon: IconData;
  onClick: () => void;
  disabled?: boolean;
  disabledReason?: string;
  qa?: string;
  view?: 'flat' | 'outlined' | 'flat-danger' | 'outlined-danger';
  showLabel?: boolean;
  buttonLabel?: string;
}

/** Иконная/подписанная кнопка действия с доступным именем и tooltip. */
export function StaffingIconButton({
  label,
  tooltip,
  icon,
  onClick,
  disabled = false,
  disabledReason,
  qa,
  view = 'flat',
  showLabel = false,
  buttonLabel,
}: StaffingIconButtonProps) {
  const content = disabled && disabledReason ? disabledReason : (tooltip ?? label);

  return (
    <Tooltip content={content} openDelay={300}>
      <span
        className={styles.tooltipAnchor}
        title={content}
        tabIndex={disabled ? 0 : undefined}
        aria-label={disabled ? `${label}: ${content}` : undefined}
      >
        <Button
          view={view}
          size="m"
          className={showLabel ? styles.actionButton : styles.iconButton}
          aria-label={disabled ? undefined : label}
          title={content}
          disabled={disabled}
          onClick={onClick}
          qa={qa}
        >
          <Icon data={icon} size={16} aria-hidden />
          {showLabel && buttonLabel ? (
            <span className={styles.actionButtonLabel}>{buttonLabel}</span>
          ) : null}
        </Button>
      </span>
    </Tooltip>
  );
}
