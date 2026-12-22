/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

'use client';

import { useState } from 'react';
import { Button, Checkbox, Flex, Icon, Popover, Text, Tooltip } from '@gravity-ui/uikit';
import { Sliders } from '@gravity-ui/icons';
import type { ColumnOption } from './use-visible-columns';
import styles from './columns-settings.module.css';

interface ColumnsSettingsPopoverProps {
  columns: readonly ColumnOption[];
  visibleColumns: readonly string[];
  onChange: (visible: string[]) => void;
  onReset: () => void;
  /** data-qa кнопки, например `counterparties-columns-settings`. */
  qa: string;
}

/** Универсальная кнопка «Настройка столбцов» с поповером чекбоксов. */
export function ColumnsSettingsPopover({
  columns,
  visibleColumns,
  onChange,
  onReset,
  qa,
}: ColumnsSettingsPopoverProps) {
  const [open, setOpen] = useState(false);

  const toggle = (key: string, checked: boolean) => {
    const next = checked
      ? [...visibleColumns, key]
      : visibleColumns.filter((value) => value !== key);
    onChange(next);
  };

  return (
    <Popover
      open={open}
      onOpenChange={setOpen}
      trigger="click"
      placement="bottom-end"
      hasArrow={false}
      content={
        <div className={styles.panel} data-qa="columns-settings-popover">
          <Text variant="subheader-2">Настройка столбцов</Text>
          <div className={styles.list}>
            {columns.map((column) => (
              <Checkbox
                key={column.key}
                checked={visibleColumns.includes(column.key)}
                disabled={column.required === true}
                onUpdate={(checked) => toggle(column.key, checked)}
                content={column.label}
                qa={`column-settings-${column.key}`}
              />
            ))}
          </div>
          <Flex gap="2" justifyContent="flex-end">
            <Button view="flat" size="s" onClick={onReset} qa="columns-settings-reset">
              Сбросить
            </Button>
            <Button view="action" size="s" onClick={() => setOpen(false)} qa="columns-settings-done">
              Готово
            </Button>
          </Flex>
        </div>
      }
    >
      <span className={styles.anchor}>
        <Tooltip content="Настройка столбцов">
          <Button
            view="flat"
            size="m"
            aria-label="Настройка столбцов"
            qa={qa}
          >
            <Button.Icon>
              <Icon data={Sliders} size={16} aria-hidden />
            </Button.Icon>
          </Button>
        </Tooltip>
      </span>
    </Popover>
  );
}
