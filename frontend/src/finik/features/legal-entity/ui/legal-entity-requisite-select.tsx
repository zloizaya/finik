'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useEffect, useMemo } from 'react';
import { Select } from '@gravity-ui/uikit';
import { useLegalEntityRequisitesQuery } from '../api/legal-entity-api';

export interface LegalEntityRequisiteSelectProps {
  value: number | null;
  legalEntityId: number | null;
  onChange: (value: number | null) => void;
  label?: string;
  placeholder?: string;
  disabled?: boolean;
  enabled?: boolean;
  qa?: string;
}

/**
 * Выбор банковских реквизитов юрлица. Пустое значение — реквизиты по
 * умолчанию (их подставит сервер); при смене юрлица выбор сбрасывается.
 */
export function LegalEntityRequisiteSelect({
  value,
  legalEntityId,
  onChange,
  label = 'Реквизиты',
  placeholder = 'По умолчанию',
  disabled = false,
  enabled = true,
  qa = 'legal-entity-requisite-select',
}: LegalEntityRequisiteSelectProps) {
  const requisitesQuery = useLegalEntityRequisitesQuery(legalEntityId, {
    enabled: enabled && legalEntityId !== null,
  });
  const requisites = useMemo(() => requisitesQuery.data ?? [], [requisitesQuery.data]);

  useEffect(() => {
    if (value !== null && !requisites.some((requisite) => requisite.id === value)) {
      // При смене юрлица или удалении реквизита сбрасываем устаревший выбор.
      if (!requisitesQuery.isLoading) onChange(null);
    }
  }, [value, requisites, requisitesQuery.isLoading, onChange]);

  const noEntity = legalEntityId === null;
  const selectValue = noEntity ? [] : [value === null ? 'default' : String(value)];
  const defaultRequisite = requisites.find((requisite) => requisite.isDefault);
  const options = [
    ...(noEntity
      ? []
      : [
          <Select.Option key="default" value="default">
            {defaultRequisite ? `По умолчанию — ${defaultRequisite.name}` : 'По умолчанию'}
          </Select.Option>,
        ]),
    ...requisites.map((requisite) => (
      <Select.Option key={requisite.id} value={String(requisite.id)}>
        {requisite.name}
        {requisite.isDefault ? ' (по умолчанию)' : ''}
      </Select.Option>
    )),
  ];

  return (
    <Select
      label={label}
      width="max"
      value={selectValue}
      disabled={disabled || noEntity}
      loading={requisitesQuery.isLoading}
      placeholder={noEntity ? 'Сначала выберите юрлицо' : placeholder}
      onUpdate={(values) => {
        const next = values[0];
        if (!next || next === 'default') {
          onChange(null);
          return;
        }
        const id = Number(next);
        onChange(Number.isFinite(id) ? id : null);
      }}
      qa={qa}
    >
      {options}
    </Select>
  );
}
