'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { Text } from '@gravity-ui/uikit';
import type { DealCustomField } from '../../../entities/deal-custom-field';
import {
  formatDealCustomFieldValue,
  isDealCustomFieldApiValueEmpty,
} from '../lib/deal-custom-fields';
import type { DealCustomReferenceData } from '../lib/use-deal-custom-reference-data';
import styles from './deal-detail.module.css';

export interface DealCustomFieldsCardProps {
  fields: DealCustomField[];
  values: Record<string, unknown>;
  referenceData: DealCustomReferenceData;
  currency: string;
}

/** Блок «Дополнительно» в сайдбаре карточки сделки. */
export function DealCustomFieldsCard({
  fields,
  values,
  referenceData,
  currency,
}: DealCustomFieldsCardProps) {
  const rows = fields
    .map((field) => {
      const value = values[field.code];
      const empty = isDealCustomFieldApiValueEmpty(field, value);
      if (empty && !field.isRequired) return null;
      return {
        field,
        formatted: empty
          ? null
          : formatDealCustomFieldValue(field, value, {
              currency,
              resolveReference: referenceData.resolveReference,
            }),
      };
    })
    .filter(
      (row): row is { field: DealCustomField; formatted: string | null } => row !== null,
    );

  if (rows.length === 0) return null;

  return (
    <div className={styles.customFieldsBlock} data-qa="deal-custom-fields-card">
      <Text variant="subheader-1" as="h3" className={styles.customFieldsTitle}>
        Дополнительно
      </Text>
      {rows.map(({ field, formatted }) => (
        <div
          key={field.code}
          className={styles.sidebarField}
          data-qa={`deal-custom-field-value-${field.code}`}
        >
          <span className={styles.sidebarLabel}>{field.name}</span>
          <span className={styles.sidebarValue}>
            {formatted ?? <span className={styles.muted}>Не заполнено</span>}
          </span>
        </div>
      ))}
    </div>
  );
}
