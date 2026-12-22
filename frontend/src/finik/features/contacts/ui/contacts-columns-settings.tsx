/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

'use client';

import { useState } from 'react';
import { Button, Checkbox, Flex, Icon, Popover, Text, Tooltip } from '@gravity-ui/uikit';
import { Sliders } from '@gravity-ui/icons';
import {
  CONTACT_COLUMN_OPTIONS,
  type ContactColumnKey,
} from './use-visible-columns';
import styles from './contacts.module.css';

interface ContactsColumnsSettingsProps {
  visibleColumns: ContactColumnKey[];
  onToggle: (key: ContactColumnKey) => void;
  onReset: () => void;
}

/** Кнопка «Настройка столбцов» с поповером чекбоксов. */
export function ContactsColumnsSettings({
  visibleColumns,
  onToggle,
  onReset,
}: ContactsColumnsSettingsProps) {
  const [open, setOpen] = useState(false);

  return (
    <Popover
      open={open}
      onOpenChange={setOpen}
      trigger="click"
      placement="bottom-end"
      hasArrow={false}
      content={
        <div className={styles.columnsPanel} data-qa="contacts-columns-popover">
          <Text variant="subheader-2">Настройка столбцов</Text>
          <div className={styles.columnsList}>
            {CONTACT_COLUMN_OPTIONS.map((option) => (
              <Checkbox
                key={option.key}
                checked={visibleColumns.includes(option.key)}
                disabled={option.required === true}
                onUpdate={() => onToggle(option.key)}
                content={option.label}
                qa={`contact-column-${option.key}`}
              />
            ))}
          </div>
          <Flex gap="2" justifyContent="flex-end">
            <Button
              view="flat"
              size="s"
              onClick={() => onReset()}
              qa="contacts-columns-reset"
            >
              Сбросить
            </Button>
            <Button
              view="action"
              size="s"
              onClick={() => setOpen(false)}
              qa="contacts-columns-done"
            >
              Готово
            </Button>
          </Flex>
        </div>
      }
    >
      <span className={styles.columnsAnchor}>
        <Tooltip content="Настройка столбцов">
          <Button
            view="flat"
            size="m"
            aria-label="Настройка столбцов"
            qa="contacts-columns-settings"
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
