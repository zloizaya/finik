'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { Button, Text } from '@gravity-ui/uikit';
import {
  CUSTOM_FIELD_ENTITY_LABELS,
  type CustomField,
  type CustomFieldEntityType,
} from '../../../entities/custom-field';
import { SectionLoader } from '../../../shared/ui';
import type { CustomReferenceData } from '../lib/use-custom-reference-data';
import { CustomFieldControl } from './custom-field-control';
import styles from './custom-fields.module.css';

export interface CustomFieldsSectionProps {
  entityType: CustomFieldEntityType;
  fields: CustomField[];
  values: Record<string, unknown>;
  errors: Record<string, string>;
  onChange: (code: string, value: unknown) => void;
  referenceData: CustomReferenceData;
  currency: string;
  loading?: boolean;
  loadError?: string | null;
  rootError?: string | null;
  onRetry?: () => void;
  disabled?: boolean;
}

/** Секция «Дополнительные поля» в форме сущности. */
export function CustomFieldsSection({
  entityType,
  fields,
  values,
  errors,
  onChange,
  referenceData,
  currency,
  loading = false,
  loadError = null,
  rootError = null,
  onRetry,
  disabled = false,
}: CustomFieldsSectionProps) {
  const qa = `${entityType}-custom-fields-section`;

  if (loading) {
    return (
      <div className={styles.section} data-qa={qa}>
        <div className={styles.sectionHeader}>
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
      <div className={styles.section} data-qa={qa}>
        <div className={styles.sectionHeader}>
          <Text variant="subheader-2" as="h3">
            Дополнительные поля
          </Text>
        </div>
        <div className={styles.loadError}>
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
    <div className={styles.section} data-qa={qa}>
      <div className={styles.sectionHeader}>
        <Text variant="subheader-2" as="h3">
          Дополнительные поля
        </Text>
        <Text variant="caption-2" color="complementary">
          {`Настраиваются в «Настройки → CRM → Дополнительные поля», вкладка «${CUSTOM_FIELD_ENTITY_LABELS[entityType]}».`}
        </Text>
      </div>
      {rootError ? (
        <Text className={styles.rootError} role="alert">
          {rootError}
        </Text>
      ) : null}
      <div className={styles.grid}>
        {fields.map((field) => (
          <CustomFieldControl
            key={field.code}
            field={field}
            entityType={entityType}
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
