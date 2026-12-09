/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useState } from 'react';
import { Button, ClipboardButton, Disclosure, Label, Text } from '@gravity-ui/uikit';
import type { AuditChange } from '../../../entities/audit';
import {
  auditFieldLabel,
  buildAuditDiff,
  formatAuditCodeValue,
  formatAuditValue,
  isDiffChange,
  summarizeChanges,
  type AuditDiffEntry,
} from '../model/audit-descriptions';
import styles from './audit.module.css';

export { isDiffChange, summarizeChanges };

const VISIBLE_ARRAY_ITEMS = 6;

/** Компактное значение из `{old, new}` (для лент/историй вне журнала). */
export function formatChangeValue(value: unknown): string {
  return formatAuditValue('', value);
}

/** `{old, new}` либо плоское значение (approve/reject пишут скаляры). */
export function formatChangePair(change: unknown): string {
  if (!isDiffChange(change)) {
    return formatChangeValue(change);
  }
  return `${formatChangeValue(change.old)} → ${formatChangeValue(change.new)}`;
}

export function formatChangeField(field: string, change: unknown): string {
  return `${auditFieldLabel(field)}: ${formatChangePair(change)}`;
}

/**
 * Структурированный дифф для панели/модалки: поле → было → стало,
 * добавленные/удалённые элементы и code-блок для длинных значений.
 */
export function AuditChangesDetails({
  changes,
  emptyLabel = 'Изменений нет',
}: {
  changes: Record<string, unknown>;
  emptyLabel?: string;
}) {
  const entries = buildAuditDiff(changes);
  const json = formatAuditCodeValue(changes);

  if (entries.length === 0) {
    return <Text color="secondary">{emptyLabel}</Text>;
  }

  return (
    <div className={styles.changes}>
      <dl className={styles.changeList} aria-label="Изменённые поля">
        {entries.map((entry) => (
          <ChangeRow key={entry.field} entry={entry} />
        ))}
      </dl>

      <Disclosure size="m" className={styles.jsonDisclosure} summary="JSON изменений">
        <div className={styles.codeBlock}>
          <div className={styles.codeBlockHeader}>
            <span className={styles.codeBlockTitle}>audit_logs.changes</span>
            <ClipboardCopy text={json} label="Скопировать JSON изменений" />
          </div>
          <pre className={styles.code}>{json}</pre>
        </div>
      </Disclosure>
    </div>
  );
}

function ChangeRow({ entry }: { entry: AuditDiffEntry }) {
  return (
    <div className={styles.changeRow}>
      <dt className={styles.changeLabel}>{entry.label}</dt>
      <dd className={styles.changeValue}>
        {entry.added.length > 0 || entry.removed.length > 0 ? (
          <div className={styles.complexChanges}>
            <ArrayChanges entry={entry} />
            {entry.isComplex ? <ComplexChanges entry={entry} /> : null}
          </div>
        ) : entry.isComplex ? (
          <ComplexChanges entry={entry} />
        ) : entry.kind === 'changed' ? (
          <span className={styles.changePair}>
            <span className={styles.oldValue}>{entry.oldText}</span>
            <span className={styles.changeArrow} aria-hidden="true">
              →
            </span>
            <span className={styles.newValue}>{entry.newText}</span>
          </span>
        ) : (
          <span className={styles.newValue}>{entry.newText}</span>
        )}
      </dd>
    </div>
  );
}

function ArrayChanges({ entry }: { entry: AuditDiffEntry }) {
  const [expanded, setExpanded] = useState(false);
  const total = entry.added.length + entry.removed.length;
  const visibleAdded = expanded ? entry.added : entry.added.slice(0, VISIBLE_ARRAY_ITEMS);
  const visibleRemoved = expanded
    ? entry.removed
    : entry.removed.slice(0, Math.max(0, VISIBLE_ARRAY_ITEMS - visibleAdded.length));
  const hidden = total - visibleAdded.length - visibleRemoved.length;

  return (
    <div className={styles.arrayChanges}>
      <ul className={styles.changeChips} aria-label={`${entry.label}: изменения`}>
        {visibleAdded.map((item, index) => (
          <li key={`added-${item}-${index}`}>
            <Label size="xs" theme="success">
              + {item}
            </Label>
          </li>
        ))}
        {visibleRemoved.map((item, index) => (
          <li key={`removed-${item}-${index}`}>
            <Label size="xs" theme="danger">
              − {item}
            </Label>
          </li>
        ))}
      </ul>
      {hidden > 0 || expanded ? (
        <Button
          view="flat"
          size="s"
          className={styles.moreButton}
          aria-expanded={expanded}
          onClick={() => setExpanded((value) => !value)}
        >
          {expanded ? 'Свернуть' : `+ ещё ${hidden}`}
        </Button>
      ) : null}
    </div>
  );
}

function ComplexChanges({ entry }: { entry: AuditDiffEntry }) {
  if (entry.kind === 'value') {
    return <CodeValue label={entry.label} value={entry.newValue} text={entry.newText} />;
  }

  return (
    <div className={styles.complexChanges}>
      <CodeValue label={`${entry.label}: было`} value={entry.oldValue} text={entry.oldText} />
      <CodeValue label={`${entry.label}: стало`} value={entry.newValue} text={entry.newText} />
    </div>
  );
}

function CodeValue({ label, value, text }: { label: string; value: unknown; text: string }) {
  const code = formatAuditCodeValue(value);

  return (
    <div className={styles.codeBlock}>
      <div className={styles.codeBlockHeader}>
        <span className={styles.codeBlockTitle}>{label}</span>
        <ClipboardCopy text={code} label={`Скопировать значение поля «${label}»`} />
      </div>
      <pre className={styles.code}>{value === null || value === undefined ? text : code}</pre>
    </div>
  );
}

function ClipboardCopy({ text, label }: { text: string; label: string }) {
  return (
    <ClipboardButton
      text={text}
      size="s"
      view="flat"
      tooltipInitialText={label}
      tooltipSuccessText="Скопировано"
      hasTooltip
      aria-label={label}
      qa="audit-copy"
    />
  );
}

/** Старый API имени: полный список диффов. Оставлен для обратной совместимости. */
export function ChangesList({ changes }: { changes: Record<string, unknown> }) {
  return <AuditChangesDetails changes={changes} />;
}

/** Универсальный тип для внешних потребителей (история документов/сделок). */
export type { AuditChange };
