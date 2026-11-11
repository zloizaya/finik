'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { Select } from '@gravity-ui/uikit';
import type { DealTag } from '../../../entities/deal';

export interface DealTagSelectProps {
  tags: DealTag[];
  value: number[];
  onUpdate: (value: number[]) => void;
  disabled?: boolean;
}

/** Мультивыбор тегов сделки (только активные теги). */
export function DealTagSelect({ tags, value, onUpdate, disabled }: DealTagSelectProps) {
  return (
    <Select
      label="Теги"
      width="max"
      multiple
      filterable
      placeholder="Без тегов"
      value={value.map(String)}
      onUpdate={(next) => onUpdate(next.map(Number).filter((id) => Number.isInteger(id) && id > 0))}
      disabled={disabled}
      qa="deal-tags-select"
    >
      {tags
        .filter((tag) => tag.isActive || value.includes(tag.id))
        .map((tag) => (
          <Select.Option key={tag.id} value={String(tag.id)}>
            {tag.name}
          </Select.Option>
        ))}
    </Select>
  );
}
