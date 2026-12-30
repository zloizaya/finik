/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useState } from 'react';
import { Button, Disclosure, Icon, Label, Text, Tooltip } from '@gravity-ui/uikit';
import { Copy } from '@gravity-ui/icons';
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
import { copyAuditText } from './audit-copy';
import styles from './audit.module.css';

export { isDiffChange, summarizeChanges };

const VISIBLE_ARRAY_ITEMS = 6;
const MAX_VISIBLE_CHANGES = 8;
const LONG_VALUE_LENGTH = 90;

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
  const [showAll, setShowAll] = useState(false);

  if (entries.length === 0) {
    return (
      <div className={styles.changesEmpty} data-qa="audit-changes-empty">
        <Text color="secondary">{emptyLabel}</Text>
        <Text color="secondary" variant="body-1">
          Запись не содержит изменённых полей.
        </Text>
      </div>
    );
  }

  const visibleEntries = showAll ? entries : entries.slice(0, MAX_VISIBLE_CHANGES);
  const hiddenCount = entries.length - visibleEntries.length;

  return (
    <div className={styles.changes} data-qa="audit-changes">
      <div className={styles.changesTableWrap}>
        <div className={styles.changesTable} role="table" aria-label="Изменённые поля">
          <div className={`${styles.changeRow} ${styles.changeHeaderRow}`} role="row">
            <span className={styles.changeHeaderCell} role="columnheader">Поле</span>
            <span className={styles.changeHeaderCell} role="columnheader">Было</span>
            <span className={styles.changeHeaderCell} role="columnheader">Стало</span>
          </div>
          {visibleEntries.map((entry) => (
            <ChangeRow key={entry.field} entry={entry} />
          ))}
        </div>
      </div>

      {entries.length > MAX_VISIBLE_CHANGES ? (
        <div>
          <Button
            view="flat"
            size="s"
            onClick={() => setShowAll((value) => !value)}
            aria-expanded={showAll}
            qa="audit-changes-show-all"
          >
            {showAll ? 'Свернуть' : `Показать все (${entries.length})`}
            {!showAll && hiddenCount > 0 ? ` · ещё ${hiddenCount}` : ''}
          </Button>
        </div>
      ) : null}

      <Disclosure size="m" className={styles.jsonDisclosure} summary="JSON изменений">
        <div className={styles.codeBlock} data-qa="audit-changes-json">
          <div className={styles.codeBlockHeader}>
            <span className={styles.codeBlockTitle}>audit_logs.changes</span>
            <CopyButton text={json} label="Скопировать JSON изменений" />
          </div>
          <pre className={styles.code}>{json}</pre>
        </div>
      </Disclosure>
    </div>
  );
}

function ChangeRow({ entry }: { entry: AuditDiffEntry }) {
  const hasComplexValue =
    entry.added.length > 0 || entry.removed.length > 0 || entry.isComplex;

  return (
    <div className={styles.changeRow} role="row" data-qa={`audit-change-${entry.field}`}>
      <div className={styles.changeLabelCell} role="rowheader">
        <span className={styles.changeLabel}>{entry.label}</span>
      </div>

      {hasComplexValue ? (
        <div className={styles.changeComplexCell} role="cell">
          {entry.added.length > 0 || entry.removed.length > 0 ? (
            <div className={styles.complexChanges}>
              <ArrayChanges entry={entry} />
              {entry.isComplex ? <ComplexChanges entry={entry} /> : null}
            </div>
          ) : (
            <ComplexChanges entry={entry} />
          )}
        </div>
      ) : entry.kind === 'changed' ? (
        <>
          <div className={`${styles.changeCell} ${styles.oldValue}`} role="cell">
            <ChangeText text={entry.oldText} />
          </div>
          <div className={`${styles.changeCell} ${styles.newValue}`} role="cell">
            <ChangeText text={entry.newText} />
          </div>
        </>
      ) : (
        <>
          <div className={`${styles.changeCell} ${styles.changeCellEmpty}`} role="cell">
            —
          </div>
          <div className={`${styles.changeCell} ${styles.newValue}`} role="cell">
            <ChangeText text={entry.newText} />
          </div>
        </>
      )}
    </div>
  );
}

function ChangeText({ text }: { text: string }) {
  const [expanded, setExpanded] = useState(false);
  const isLong = text.length > LONG_VALUE_LENGTH || text.includes('\n');

  if (!isLong) {
    return <span className={styles.changeText}>{text}</span>;
  }

  return (
    <div className={styles.longValue}>
      <Tooltip content={text} disabled={expanded}>
        <span
          className={`${styles.changeText} ${expanded ? '' : styles.changeTextClamped}`}
          tabIndex={expanded ? undefined : 0}
        >
          {text}
        </span>
      </Tooltip>
      <Button
        view="flat"
        size="s"
        onClick={() => setExpanded((value) => !value)}
        aria-expanded={expanded}
      >
        {expanded ? 'Свернуть' : 'Показать полностью'}
      </Button>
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
        <CopyButton text={code} label={`Скопировать значение поля «${label}»`} />
      </div>
      <pre className={styles.code}>{value === null || value === undefined ? text : code}</pre>
    </div>
  );
}

function CopyButton({ text, label }: { text: string; label: string }) {
  return (
    <Button
      view="flat"
      size="s"
      aria-label={label}
      onClick={() => void copyAuditText(text, 'Скопировано')}
      qa="audit-copy"
    >
      <Icon data={Copy} size={16} aria-hidden />
    </Button>
  );
}

/** Старый API имени: полный список диффов. Оставлен для обратной совместимости. */
export function ChangesList({ changes }: { changes: Record<string, unknown> }) {
  return <AuditChangesDetails changes={changes} />;
}

/** Универсальный тип для внешних потребителей (история документов/сделок). */
export type { AuditChange };
