'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { Flex, Icon, Select, TextInput } from '@gravity-ui/uikit';
import { Magnifier } from '@gravity-ui/icons';
import {
  DOCUMENT_KIND_LABELS,
  DOCUMENT_STATUS_LABELS,
  type DocumentKind,
  type DocumentStatus,
} from '../../../entities/document';
import styles from './documents.module.css';

const KIND_OPTIONS = [
  { value: '', content: 'Все виды' },
  ...(Object.entries(DOCUMENT_KIND_LABELS) as Array<[DocumentKind, string]>).map(([value, content]) => ({
    value,
    content,
  })),
];

const STATUS_OPTIONS = [
  { value: '', content: 'Все статусы' },
  ...(Object.entries(DOCUMENT_STATUS_LABELS) as Array<[DocumentStatus, string]>).map(([value, content]) => ({
    value,
    content,
  })),
];

/** Панель поиска и фильтров реестра документов. */
export function DocumentsToolbar({
  kind,
  status,
  search,
  onKindChange,
  onStatusChange,
  onSearchChange,
}: {
  kind: DocumentKind | '';
  status: DocumentStatus | '';
  search: string;
  onKindChange: (value: DocumentKind | '') => void;
  onStatusChange: (value: DocumentStatus | '') => void;
  onSearchChange: (value: string) => void;
}) {
  return (
    <Flex gap="3" wrap className={styles.toolbar}>
      <div className={styles.search}>
        <TextInput
          size="m"
          value={search}
          onUpdate={onSearchChange}
          hasClear
          placeholder="Поиск по номеру или названию"
          aria-label="Поиск документов"
          startContent={<Icon data={Magnifier} size={16} />}
          qa="document-search"
        />
      </div>
      <Select
        size="m"
        label="Вид"
        width={220}
        value={[kind]}
        options={KIND_OPTIONS}
        onUpdate={(value) => onKindChange((value[0] ?? '') as DocumentKind | '')}
        qa="document-kind-filter"
      />
      <Select
        size="m"
        label="Статус"
        width={220}
        value={[status]}
        options={STATUS_OPTIONS}
        onUpdate={(value) => onStatusChange((value[0] ?? '') as DocumentStatus | '')}
        qa="document-status-filter"
      />
    </Flex>
  );
}
