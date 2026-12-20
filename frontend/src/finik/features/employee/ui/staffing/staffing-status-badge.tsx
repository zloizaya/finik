'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { Label } from '@gravity-ui/uikit';
import type { StaffPosition, StaffUnit } from '../../api/staffing-api';
import {
  positionStatusPresentation,
  unitStatusPresentation,
  type BadgeTone,
} from '../../lib/staffing-view-model';
import styles from './staffing.module.css';

const LABEL_THEME: Record<BadgeTone, 'success' | 'warning' | 'info' | 'danger' | 'unknown'> = {
  success: 'success',
  warning: 'warning',
  info: 'info',
  danger: 'danger',
  neutral: 'unknown',
};

/** Единый семантический бейдж статуса для должностей и штатных единиц. */
export function StaffingStatusBadge({
  tone,
  children,
  qa,
}: {
  tone: BadgeTone;
  children: React.ReactNode;
  qa?: string;
}) {
  return (
    <Label size="xs" theme={LABEL_THEME[tone]} className={styles.badge} qa={qa}>
      {children}
    </Label>
  );
}

export function PositionStatusBadge({
  position,
  qa,
}: {
  position: StaffPosition;
  qa?: string;
}) {
  const presentation = positionStatusPresentation(position);
  return (
    <StaffingStatusBadge tone={presentation.tone} qa={qa}>
      {presentation.label}
    </StaffingStatusBadge>
  );
}

export function UnitStatusBadge({ unit, qa }: { unit: StaffUnit; qa?: string }) {
  const presentation = unitStatusPresentation(unit);
  return (
    <StaffingStatusBadge tone={presentation.tone} qa={qa}>
      {presentation.label}
    </StaffingStatusBadge>
  );
}
