'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useMemo } from 'react';
import { isCustomFieldVisible, type CustomField } from '../../../entities/custom-field';
import type { Contact } from '../../../entities/contact';
import { useCustomFieldsQuery } from '../../custom-fields/api/custom-fields-api';
import { useCustomReferenceData } from '../../custom-fields/lib/use-custom-reference-data';
import { CustomFieldsCard } from '../../custom-fields/ui/custom-fields-card';
import { useModuleEnabled } from '../../modules/ui/module-gate';

const EMPTY_CUSTOM_FIELD_VALUES: Record<string, unknown> = {};

export interface ContactCustomFieldsProps {
  contact: Contact;
}

/**
 * Дополнительные поля контакта.
 *
 * Значения из `GET /contacts/{id}` показываются даже без определения:
 * например, после импорта из amoCRM поле может быть архивировано или
 * недоступно текущей роли. Для таких значений подпись строится из code,
 * а не скрывается вся секция.
 */
export function ContactCustomFields({ contact }: ContactCustomFieldsProps) {
  const contactEnabled = useModuleEnabled('contact');
  const customFieldsQuery = useCustomFieldsQuery('contact', { enabled: contactEnabled });
  const values = contact.customFields ?? EMPTY_CUSTOM_FIELD_VALUES;

  const cardFields = useMemo<CustomField[]>(
    () =>
      (customFieldsQuery.data ?? []).filter((field) => isCustomFieldVisible(field, 'card')),
    [customFieldsQuery.data],
  );

  const knownCodes = useMemo(
    () => new Set((customFieldsQuery.data ?? []).map((field) => field.code)),
    [customFieldsQuery.data],
  );

  const valuesWithoutDefinitions = useMemo(() => {
    const result: Record<string, unknown> = {};
    for (const [code, value] of Object.entries(values)) {
      if (!knownCodes.has(code)) result[code] = value;
    }
    return result;
  }, [knownCodes, values]);

  const customReferenceData = useCustomReferenceData(cardFields, values);

  if (!contactEnabled) return null;
  if (cardFields.length === 0 && Object.keys(values).length === 0) return null;

  return (
    <CustomFieldsCard
      entityType="contact"
      title="Дополнительные поля"
      fields={cardFields}
      values={values}
      valuesWithoutDefinitions={valuesWithoutDefinitions}
      referenceData={customReferenceData}
      currency="RUB"
      loading={customFieldsQuery.isLoading}
      loadError={customFieldsQuery.isError ? customFieldsQuery.error.message : null}
      onRetry={() => void customFieldsQuery.refetch()}
    />
  );
}
