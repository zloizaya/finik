'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { Icon, Label, Text, Tooltip } from '@gravity-ui/uikit';
import { FileText } from '@gravity-ui/icons';
import type { DocumentStatus } from '../../../entities/document';
import { asKopecks, formatKopecks } from '../../../shared/lib/money';
import styles from './documents.module.css';

const STATUS_THEME: Record<DocumentStatus, 'warning' | 'success' | 'unknown'> = {
  draft: 'warning',
  ready: 'success',
  signed: 'success',
  archived: 'unknown',
};

/** Серый прочерк для пустого значения. */
export function Dash() {
  return <Text color="secondary">—</Text>;
}

/** Номер документа или прочерк. */
export function DocumentNumber({ number }: { number: string }) {
  const value = number.trim();
  return value === '' ? <Dash /> : <span className={styles.number}>{value}</span>;
}

/** Вид документа в виде нейтрального бейджа. */
export function DocumentKindLabel({ label }: { label: string }) {
  return (
    <Label theme="unknown" size="xs">
      {label}
    </Label>
  );
}

/** Статус документа с цветовым кодом. */
export function DocumentStatusLabel({ status, label }: { status: DocumentStatus; label: string }) {
  return (
    <Label theme={STATUS_THEME[status]} size="xs">
      {label}
    </Label>
  );
}

/** Название файла с иконкой, обрезкой в одну строку и подсказкой. */
export function DocumentTitle({ title }: { title: string | null }) {
  if (title === null || title.trim() === '') return <Dash />;

  return (
    <span className={styles.titleCell}>
      <span className={styles.fileIcon} aria-hidden>
        <Icon data={FileText} size={16} />
      </span>
      <Tooltip content={title}>
        <span className={styles.fileName} tabIndex={0}>
          {title}
        </span>
      </Tooltip>
    </span>
  );
}

/** Сумма документа в копейках или прочерк. */
export function DocumentAmount({ amount }: { amount: number | null }) {
  if (amount === null) return <Dash />;
  return <span className={styles.amount}>{formatKopecks(asKopecks(amount))}</span>;
}
