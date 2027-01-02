'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useEffect, useMemo } from 'react';
import { Select } from '@gravity-ui/uikit';
import { useCounterpartyRequisitesQuery } from '../api/counterparties-api';

export interface CounterpartyRequisiteSelectProps {
  value: number | null;
  counterpartyId: number | null;
  onChange: (value: number | null) => void;
  label?: string;
  placeholder?: string;
  disabled?: boolean;
  enabled?: boolean;
  qa?: string;
}

/**
 * Выбор банковских реквизитов контрагента. Пустое значение — реквизиты по
 * умолчанию (их подставит сервер); при смене контрагента выбор сбрасывается.
 */
export function CounterpartyRequisiteSelect({
  value,
  counterpartyId,
  onChange,
  label = 'Реквизиты контрагента',
  placeholder = 'По умолчанию',
  disabled = false,
  enabled = true,
  qa = 'counterparty-requisite-select',
}: CounterpartyRequisiteSelectProps) {
  const requisitesQuery = useCounterpartyRequisitesQuery(counterpartyId, {
    enabled: enabled && counterpartyId !== null,
  });
  const requisites = useMemo(() => requisitesQuery.data ?? [], [requisitesQuery.data]);

  useEffect(() => {
    if (value !== null && !requisites.some((requisite) => requisite.id === value)) {
      if (!requisitesQuery.isLoading) onChange(null);
    }
  }, [value, requisites, requisitesQuery.isLoading, onChange]);

  const noEntity = counterpartyId === null;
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
      placeholder={noEntity ? 'Сначала выберите контрагента' : placeholder}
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
