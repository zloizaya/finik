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

import { Dialog, Label, Text } from '@gravity-ui/uikit';
import {
  AUDIT_ACTION_LABELS,
  AUDIT_ACTION_THEMES,
  type AuditLog,
} from '../../../entities/audit';
import { formatDateTimeRu } from '../../../shared/lib/date';
import { ChangesList } from './audit-changes';
import styles from './audit.module.css';

function MetaItem({ label, value }: { label: string; value: React.ReactNode }) {
  return (
    <div className={styles.metaItem}>
      <span className={styles.metaLabel}>{label}</span>
      <span className={styles.metaValue}>{value}</span>
    </div>
  );
}

/** Детальный просмотр записи журнала аудита: метаданные + полный дифф. */
export function AuditLogModal({
  log,
  onClose,
}: {
  log: AuditLog | null;
  onClose: () => void;
}) {
  return (
    <Dialog open={log !== null} onClose={onClose} aria-labelledby="audit-log-title">
      <Dialog.Header
        id="audit-log-title"
        caption={log ? `Запись аудита #${log.id}` : 'Запись аудита'}
      />
      {log ? (
        <Dialog.Body>
          <div className={styles.modalStack}>
            <div className={styles.metaGrid}>
              <MetaItem label="Сущность" value={log.entityType} />
              <MetaItem label="ID сущности" value={log.entityId} />
              <MetaItem
                label="Действие"
                value={
                  <Label size="xs" theme={AUDIT_ACTION_THEMES[log.action]}>
                    {AUDIT_ACTION_LABELS[log.action]}
                  </Label>
                }
              />
              <MetaItem label="Пользователь" value={log.userId ?? <Text color="secondary">—</Text>} />
              <MetaItem
                label="Дата и время"
                value={<span className={styles.metaValue}>{formatDateTimeRu(log.createdAt)}</span>}
              />
            </div>

            <div className={styles.changesCard}>
              <div className={styles.changesTitle}>Изменения</div>
              <ChangesList changes={log.changes} />
            </div>
          </div>
        </Dialog.Body>
      ) : null}
      <Dialog.Footer
        onClickButtonCancel={onClose}
        textButtonCancel="Закрыть"
      />
    </Dialog>
  );
}