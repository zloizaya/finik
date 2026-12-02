'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { Button, Text } from '@gravity-ui/uikit';
import type { DealCustomField } from '../../../entities/deal-custom-field';
import { SectionLoader } from '../../../shared/ui';
import type { DealCustomReferenceData } from '../lib/use-deal-custom-reference-data';
import { DealCustomFieldControl } from './deal-custom-field-control';
import styles from './deal-form-modal.module.css';

export interface DealCustomFieldsSectionProps {
  fields: DealCustomField[];
  values: Record<string, unknown>;
  errors: Record<string, string>;
  onChange: (code: string, value: unknown) => void;
  referenceData: DealCustomReferenceData;
  currency: string;
  loading?: boolean;
  loadError?: string | null;
  onRetry?: () => void;
  disabled?: boolean;
}

/** Секция «Дополнительные поля» в форме сделки. */
export function DealCustomFieldsSection({
  fields,
  values,
  errors,
  onChange,
  referenceData,
  currency,
  loading = false,
  loadError = null,
  onRetry,
  disabled = false,
}: DealCustomFieldsSectionProps) {
  if (loading) {
    return (
      <div className={styles.customFieldsSection} data-qa="deal-custom-fields-section">
        <div className={styles.customFieldsHeader}>
          <Text variant="subheader-2" as="h3">
            Дополнительные поля
          </Text>
        </div>
        <SectionLoader />
      </div>
    );
  }

  if (loadError) {
    return (
      <div className={styles.customFieldsSection} data-qa="deal-custom-fields-section">
        <div className={styles.customFieldsHeader}>
          <Text variant="subheader-2" as="h3">
            Дополнительные поля
          </Text>
        </div>
        <div className={styles.customFieldsLoadError}>
          <Text color="danger">{loadError}</Text>
          {onRetry ? (
            <Button view="outlined" size="s" onClick={onRetry}>
              Повторить
            </Button>
          ) : null}
        </div>
      </div>
    );
  }

  if (fields.length === 0) return null;

  return (
    <div className={styles.customFieldsSection} data-qa="deal-custom-fields-section">
      <div className={styles.customFieldsHeader}>
        <Text variant="subheader-2" as="h3">
          Дополнительные поля
        </Text>
        <Text variant="caption-2" color="complementary">
          Настраиваются в «Настройки → CRM → Поля сделки».
        </Text>
      </div>
      <div className={styles.customFieldsGrid}>
        {fields.map((field) => (
          <DealCustomFieldControl
            key={field.code}
            field={field}
            value={values[field.code]}
            onChange={(value) => onChange(field.code, value)}
            error={errors[field.code]}
            referenceOptions={referenceData.optionsFor(field.referenceTarget)}
            currency={currency}
            disabled={disabled}
          />
        ))}
      </div>
    </div>
  );
}
