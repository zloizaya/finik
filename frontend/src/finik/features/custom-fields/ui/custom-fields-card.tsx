'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { Text } from '@gravity-ui/uikit';
import type { CustomField, CustomFieldEntityType } from '../../../entities/custom-field';
import {
  formatCustomFieldValue,
  isCustomFieldApiValueEmpty,
} from '../lib/custom-fields';
import type { CustomReferenceData } from '../lib/use-custom-reference-data';
import styles from './custom-fields.module.css';

export interface CustomFieldsCardProps {
  entityType: CustomFieldEntityType;
  fields: CustomField[];
  values: Record<string, unknown>;
  referenceData: CustomReferenceData;
  currency: string;
  standalone?: boolean;
}

/** Блок «Дополнительно» в карточке/сайдбаре сущности. */
export function CustomFieldsCard({
  entityType,
  fields,
  values,
  referenceData,
  currency,
  standalone = false,
}: CustomFieldsCardProps) {
  const rows = fields
    .map((field) => {
      const value = values[field.code];
      const empty = isCustomFieldApiValueEmpty(field, value);
      if (empty && !field.isRequired) return null;
      return {
        field,
        formatted: empty
          ? null
          : formatCustomFieldValue(field, value, {
              currency,
              resolveReference: referenceData.resolveReference,
            }),
      };
    })
    .filter(
      (row): row is { field: CustomField; formatted: string | null } => row !== null,
    );

  if (rows.length === 0) return null;

  return (
    <div
      className={standalone ? `${styles.card} ${styles.cardStandalone}` : styles.card}
      data-qa={`${entityType}-custom-fields-card`}
    >
      <Text variant="subheader-1" as="h3" className={styles.cardTitle}>
        Дополнительно
      </Text>
      <div className={styles.cardGrid}>
        {rows.map(({ field, formatted }) => (
          <div
            key={field.code}
            className={styles.cardRow}
            data-qa={`${entityType}-custom-field-value-${field.code}`}
          >
            <span className={styles.cardLabel}>{field.name}</span>
            <span className={styles.cardValue}>
              {formatted ?? <span className={styles.muted}>Не заполнено</span>}
            </span>
          </div>
        ))}
      </div>
    </div>
  );
}
