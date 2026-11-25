'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { Card, Text } from '@gravity-ui/uikit';
import type { Document } from '../../../entities/document';
import { formatDateRu } from '../../../shared/lib/date';
import { navigateToDocument } from '../../../app/router';
import { useModuleEnabled } from '../../modules/ui/module-gate';
import {
  Dash,
  DocumentAmount,
  DocumentKindLabel,
  DocumentNumber,
  DocumentStatusLabel,
  DocumentTitle,
} from './document-display';
import styles from './documents.module.css';

/** Карточный вид реестра для узких экранов. */
export function DocumentsCards({ documents }: { documents: Document[] }) {
  const counterpartyEnabled = useModuleEnabled('counterparty');
  return (
    <div className={styles.cards}>
      {documents.map((item) => (
        <Card
          key={item.id}
          view="outlined"
          type="action"
          className={styles.card}
          onClick={() => navigateToDocument(item.id)}
          qa="documents-card"
        >
          <div className={styles.cardHeader}>
            <div className={styles.cardTitle}>
              <DocumentTitle title={item.title} />
            </div>
            <DocumentStatusLabel status={item.status} label={item.statusLabel} />
          </div>
          <div className={styles.cardMeta}>
            <div className={styles.cardRow}>
              <Text variant="caption-2" color="secondary">
                Номер
              </Text>
              <DocumentNumber number={item.number} />
            </div>
            <div className={styles.cardRow}>
              <Text variant="caption-2" color="secondary">
                Вид
              </Text>
              <DocumentKindLabel label={item.kindLabel} />
            </div>
            <div className={styles.cardRow}>
              <Text variant="caption-2" color="secondary">
                Дата
              </Text>
              {item.issuedAt === '' ? <Dash /> : <span>{formatDateRu(item.issuedAt)}</span>}
            </div>
            {counterpartyEnabled ? (
              <div className={styles.cardRow}>
                <Text variant="caption-2" color="secondary">
                  Контрагент
                </Text>
                {item.counterpartyName ?? <Dash />}
              </div>
            ) : null}
            <div className={styles.cardRow}>
              <Text variant="caption-2" color="secondary">
                Сумма
              </Text>
              <DocumentAmount amount={item.amount} />
            </div>
          </div>
        </Card>
      ))}
    </div>
  );
}
