/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { Flex, Icon, Select, TextInput } from '@gravity-ui/uikit';
import { Magnifier } from '@gravity-ui/icons';
import { CONTRACT_STATUS_LABELS, type ContractStatus } from '../../../entities/contract';
import styles from './contracts.module.css';

/** Значение фильтра «Все статусы». */
export const ALL_STATUSES = 'all';

const STATUS_OPTIONS = [
  { value: ALL_STATUSES, content: 'Все статусы' },
  ...(Object.keys(CONTRACT_STATUS_LABELS) as ContractStatus[]).map((value) => ({
    value,
    content: CONTRACT_STATUS_LABELS[value],
  })),
];

interface ContractsToolbarProps {
  search: string;
  status: ContractStatus | null;
  onSearchChange: (value: string) => void;
  onStatusChange: (value: ContractStatus | null) => void;
}

/** Компактная панель фильтров: поиск фиксированной ширины и статус. */
export function ContractsToolbar({
  search,
  status,
  onSearchChange,
  onStatusChange,
}: ContractsToolbarProps) {
  return (
    <Flex gap="3" alignItems="center" wrap="wrap" className={styles.toolbar}>
      <TextInput
        size="m"
        placeholder="Поиск по номеру или предмету"
        value={search}
        onUpdate={onSearchChange}
        hasClear
        startContent={<Icon data={Magnifier} size={16} />}
        className={styles.search}
        qa="contract-search"
      />
      <Select
        size="m"
        label="Статус"
        width={220}
        value={[status ?? ALL_STATUSES]}
        options={STATUS_OPTIONS}
        onUpdate={(value) => {
          const next = value[0] ?? ALL_STATUSES;
          onStatusChange(next === ALL_STATUSES ? null : (next as ContractStatus));
        }}
        className={styles.statusSelect}
        qa="contract-status-select"
      />
    </Flex>
  );
}
