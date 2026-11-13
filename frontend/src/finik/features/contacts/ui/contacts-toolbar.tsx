/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { Flex, Icon, Select, TextInput } from '@gravity-ui/uikit';
import { Magnifier } from '@gravity-ui/icons';
import type { ContactStatus } from '../../../entities/contact';
import { ContactsColumnsSettings } from './contacts-columns-settings';
import type { ContactColumnKey } from './use-visible-columns';
import styles from './contacts.module.css';

export const ALL_CONTACT_STATUSES = 'all';

const STATUS_OPTIONS = [
  { value: ALL_CONTACT_STATUSES, content: 'Все контакты' },
  { value: 'active', content: 'Активные' },
  { value: 'archived', content: 'В архиве' },
];

interface ContactsToolbarProps {
  search: string;
  status: ContactStatus | null;
  onSearchChange: (value: string) => void;
  onStatusChange: (value: ContactStatus | null) => void;
  visibleColumns: ContactColumnKey[];
  onToggleColumn: (key: ContactColumnKey) => void;
  onResetColumns: () => void;
}

export function ContactsToolbar({
  search,
  status,
  onSearchChange,
  onStatusChange,
  visibleColumns,
  onToggleColumn,
  onResetColumns,
}: ContactsToolbarProps) {
  return (
    <Flex gap="3" alignItems="center" wrap="wrap" className={styles.toolbar}>
      <TextInput
        size="m"
        placeholder="ФИО, телефон или email"
        aria-label="Поиск контактов"
        hasClear
        startContent={<Icon data={Magnifier} size={16} />}
        value={search}
        onUpdate={onSearchChange}
        className={styles.search}
        qa="contact-search"
      />
      <Select
        size="m"
        label="Статус"
        width={220}
        value={[status ?? ALL_CONTACT_STATUSES]}
        options={STATUS_OPTIONS}
        onUpdate={(value) => {
          const next = value[0] ?? ALL_CONTACT_STATUSES;
          onStatusChange(next === ALL_CONTACT_STATUSES ? null : (next as ContactStatus));
        }}
        qa="contact-status-filter"
        className={styles.statusSelect}
      />
      <ContactsColumnsSettings
        visibleColumns={visibleColumns}
        onToggle={onToggleColumn}
        onReset={onResetColumns}
      />
    </Flex>
  );
}
