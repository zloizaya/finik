'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { Button, Text } from '@gravity-ui/uikit';
import type { CustomField, CustomFieldEntityType } from '../../../entities/custom-field';
import {
  customFieldFallbackLabel,
  formatCustomFieldValue,
  formatCustomFieldValueWithoutDefinition,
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
  /** Заголовок секции; по умолчанию «Дополнительно». */
  title?: string;
  /** Скрыть встроенный заголовок, когда секция обёрнута в Accordion. */
  hideTitle?: boolean;
  /**
   * Значения без доступного определения. Подпись строится из кода поля,
   * значение показывается без угадывания типа.
   */
  valuesWithoutDefinitions?: Record<string, unknown>;
  /** Определения ещё загружаются — значения временно показываются с fallback-подписями. */
  loading?: boolean;
  /** Ошибка загрузки определений; сами значения остаются доступными. */
  loadError?: string | null;
  onRetry?: () => void;
}

interface CustomFieldCardRow {
  code: string;
  label: string;
  formatted: string | null;
  fallback: boolean;
}

/** Блок «Дополнительно» в карточке/сайдбаре сущности. */
export function CustomFieldsCard({
  entityType,
  fields,
  values,
  referenceData,
  currency,
  standalone = false,
  title = 'Дополнительно',
  hideTitle = false,
  valuesWithoutDefinitions,
  loading = false,
  loadError = null,
  onRetry,
}: CustomFieldsCardProps) {
  const rows: CustomFieldCardRow[] = [];
  const knownCodes = new Set<string>();

  for (const field of fields) {
    knownCodes.add(field.code);
    const value = values[field.code];
    const empty = isCustomFieldApiValueEmpty(field, value);
    if (empty && !field.isRequired) continue;
    rows.push({
      code: field.code,
      label:
        field.name.trim() !== '' ? field.name : customFieldFallbackLabel(field.code),
      formatted: empty
        ? null
        : formatCustomFieldValue(field, value, {
            currency,
            resolveReference: referenceData.resolveReference,
          }),
      fallback: false,
    });
  }

  const fallbackRows = Object.entries(valuesWithoutDefinitions ?? {})
    .filter(([code]) => !knownCodes.has(code))
    .map(([code, value]) => ({
      code,
      label: customFieldFallbackLabel(code),
      formatted: formatCustomFieldValueWithoutDefinition(value),
      fallback: true,
    }))
    .filter((row): row is CustomFieldCardRow => row.formatted !== null)
    .sort((left, right) => left.label.localeCompare(right.label, 'ru'));

  rows.push(...fallbackRows);

  if (rows.length === 0) return null;

  return (
    <section
      className={standalone ? `${styles.card} ${styles.cardStandalone}` : styles.card}
      data-qa={`${entityType}-custom-fields-card`}
      aria-label={title}
    >
      {hideTitle ? null : (
        <Text variant="subheader-1" as="h3" className={styles.cardTitle}>
          {title}
        </Text>
      )}
      <div className={styles.cardGrid}>
        {rows.map((row) => (
          <div
            key={row.code}
            className={styles.cardRow}
            data-qa={`${entityType}-custom-field-value-${row.code}`}
            data-fallback={row.fallback ? 'true' : undefined}
          >
            <span
              className={styles.cardLabel}
              title={row.fallback ? `Код поля: ${row.code}` : undefined}
            >
              {row.label}
            </span>
            <span className={styles.cardValue}>
              {row.formatted ?? <span className={styles.muted}>Не заполнено</span>}
            </span>
          </div>
        ))}
      </div>
      {loadError ? (
        <div className={styles.loadError} role="alert">
          <Text variant="caption-2" color="danger">
            {`Названия полей недоступны: ${loadError}`}
          </Text>
          {onRetry ? (
            <Button view="outlined" size="s" onClick={onRetry}>
              Повторить
            </Button>
          ) : null}
        </div>
      ) : loading ? (
        <Text variant="caption-2" color="secondary" role="status">
          Загружаем названия полей…
        </Text>
      ) : null}
    </section>
  );
}
