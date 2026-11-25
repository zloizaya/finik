'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { ReactNode } from 'react';
import { Text } from '@gravity-ui/uikit';
import type { Document, DocumentCompleteness } from '../../../entities/document';
import { formatDateRu } from '../../../shared/lib/date';
import { asKopecks, formatKopecks } from '../../../shared/lib/money';
import { DocumentKindLabel, DocumentStatusLabel } from './document-display';
import { useModuleEnabled } from '../../modules/ui/module-gate';
import styles from './document-detail.module.css';

function MetaItem({ label, children }: { label: string; children: ReactNode }) {
  return (
    <div className={styles.metaItem}>
      <span className={styles.metaLabel}>{label}</span>
      <div className={styles.metaValue}>{children}</div>
    </div>
  );
}

function EmptyValue({ children }: { children: ReactNode }) {
  return <Text color="secondary">{children}</Text>;
}

function sourceLabel(document: Document): ReactNode {
  if (!document.sourceEntityType) return <EmptyValue>Не указан</EmptyValue>;
  const id = document.sourceEntityId === null ? '' : ` #${document.sourceEntityId}`;
  return `${document.sourceEntityType}${id}`;
}

function completenessLabel(completeness: DocumentCompleteness | undefined): ReactNode {
  if (!completeness) return <EmptyValue>Не указана</EmptyValue>;
  if (completeness.complete) return 'Полный';
  if (completeness.missing.length === 0) return 'Неполный';
  return `Нет: ${completeness.missing.join(', ')}`;
}

interface DocumentMetadataProps {
  document: Document;
  completeness: DocumentCompleteness | undefined;
}

export function DocumentMetadata({ document, completeness }: DocumentMetadataProps) {
  const counterpartyEnabled = useModuleEnabled('counterparty');
  return (
    <div className={styles.metaGrid}>
      <MetaItem label="Вид">
        <DocumentKindLabel label={document.kindLabel} />
      </MetaItem>
      <MetaItem label="Статус">
        <DocumentStatusLabel status={document.status} label={document.statusLabel} />
      </MetaItem>
      <MetaItem label="Дата">{formatDateRu(document.issuedAt)}</MetaItem>
      {counterpartyEnabled ? (
        <MetaItem label="Контрагент">
          {document.counterpartyName ? (
            document.counterpartyName
          ) : (
            <EmptyValue>Не указан</EmptyValue>
          )}
        </MetaItem>
      ) : null}
      <MetaItem label="Сумма">
        {document.amount === null ? (
          <EmptyValue>Не указана</EmptyValue>
        ) : (
          formatKopecks(asKopecks(document.amount))
        )}
      </MetaItem>
      <MetaItem label="Валюта">{document.currency || <EmptyValue>Не указана</EmptyValue>}</MetaItem>
      <MetaItem label="Источник">{sourceLabel(document)}</MetaItem>
      <MetaItem label="Комплектность">{completenessLabel(completeness)}</MetaItem>
    </div>
  );
}
