/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Affero General Public License as published
 * by the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU Affero General Public License for more details.
 *
 * You should have received a copy of the GNU Affero General Public License
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 */

import type { AuditChange, AuditLog } from '../../../entities/audit';
import styles from './audit.module.css';

/** Compact human-readable value from the {old, new} diff payload. */
export function formatChangeValue(value: unknown): string {
  if (value === null || value === undefined || value === '') return '—';
  if (typeof value === 'boolean') return value ? 'да' : 'нет';
  if (typeof value === 'object') {
    try {
      return JSON.stringify(value);
    } catch {
      return String(value);
    }
  }
  return String(value);
}

/** Дифф `{old, new}` либо плоское значение (записи approve/reject пишут скаляры). */
export function isDiff(change: unknown): change is AuditChange {
  return typeof change === 'object' && change !== null && ('old' in change || 'new' in change);
}

export function formatChangePair(change: unknown): string {
  if (!isDiff(change)) {
    return formatChangeValue(change);
  }
  const from = formatChangeValue(change.old);
  const to = formatChangeValue(change.new);
  return `${from} → ${to}`;
}

/** Диффовое поле: `{old, new}` — старый/новый текст одной строкой. */
export function formatChangeField(field: string, change: unknown): string {
  return `${field}: ${formatChangePair(change)}`;
}

/** Краткое резюме из всех диффов (для колонки таблицы): первые 2 поля + счётчик. */
export function summarizeChanges(log: AuditLog): string {
  const entries = Object.entries(log.changes);
  if (entries.length === 0) return '—';
  const head = entries.slice(0, 2).map(([field, change]) => formatChangeField(field, change));
  const rest = entries.length > 2 ? ` +${entries.length - 2}` : '';
  return `${head.join('; ')}${rest}`;
}

/** Полный список диффов: старый → новый по каждому полю. */
export function ChangesList({ changes }: { changes: Record<string, unknown> }) {
  const entries = Object.entries(changes);
  if (entries.length === 0) {
    return <span className={styles.noChanges}>Изменений нет</span>;
  }

  return (
    <div className={styles.changes}>
      {entries.map(([field, change]) => (
        <div key={field} className={styles.changeRow}>
          <span className={styles.changeField}>{field}</span>
          <span className={styles.changeValue}>
            {isDiff(change) ? (
              <>
                <span className={styles.emptyOld}>{formatChangeValue(change.old)}</span>
                <span className={styles.changeArrow}>  →  </span>
                {formatChangeValue(change.new)}
              </>
            ) : (
              formatChangeValue(change)
            )}
          </span>
        </div>
      ))}
    </div>
  );
}