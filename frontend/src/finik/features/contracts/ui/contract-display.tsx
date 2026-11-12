/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { Label, Text } from '@gravity-ui/uikit';
import type { LabelProps } from '@gravity-ui/uikit';
import {
  CONTRACT_STATUS_LABELS,
  type Contract,
  type ContractStatus,
} from '../../../entities/contract';
import { formatDateRu, today } from '../../../shared/lib/date';
import { asKopecks, formatKopecks } from '../../../shared/lib/money';
import styles from './contracts.module.css';

type StatusTheme = NonNullable<LabelProps['theme']>;

/** Статусные темы договоров: действует — зелёный, черновик — жёлтый, архивные — серый. */
const STATUS_THEME: Record<ContractStatus, StatusTheme> = {
  active: 'success',
  draft: 'warning',
  expired: 'danger',
  terminated: 'unknown',
};

/** Договор считается истекающим, если до конца срока осталось не больше 30 дней. */
export const EXPIRING_SOON_DAYS = 30;

/** Приглушённый прочерк для пустых значений. */
export function MutedDash() {
  return <Text color="secondary">—</Text>;
}

export function ContractStatusLabel({ status, qa }: { status: ContractStatus; qa?: string }) {
  return (
    <Label size="xs" theme={STATUS_THEME[status]} qa={qa}>
      {CONTRACT_STATUS_LABELS[status]}
    </Label>
  );
}

export function ContractAmount({ amount }: { amount: Contract['amount'] }) {
  if (amount === null) return <MutedDash />;
  return <span className={styles.amount}>{formatKopecks(asKopecks(amount))}</span>;
}

/** Сколько дней осталось до даты `YYYY-MM-DD` (может быть отрицательным). */
export function daysUntil(isoDate: string): number {
  const toUtc = (value: string): number => {
    const [year, month, day] = value.split('-').map(Number);
    return Date.UTC(year, month - 1, day);
  };
  return Math.round((toUtc(isoDate) - toUtc(today())) / 86_400_000);
}

/** Дата окончания срока с акцентом «Истекает», если осталось ≤ 30 дней. */
export function ContractExpiry({ validTo }: { validTo: string | null }) {
  if (!validTo) return <MutedDash />;
  const remaining = daysUntil(validTo);
  const expiring = remaining >= 0 && remaining <= EXPIRING_SOON_DAYS;

  return (
    <span className={styles.expiry}>
      <Text>{formatDateRu(validTo)}</Text>
      {expiring ? (
        <Label size="xs" theme="warning">
          Истекает
        </Label>
      ) : null}
    </span>
  );
}
