/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { Button, Icon, Label, Text } from '@gravity-ui/uikit';
import { Dialog, AppDrawer as Drawer } from '@/finik/shared/ui/app-dialog';
import { Xmark } from '@gravity-ui/icons';
import {
  AUDIT_ACTION_LABELS,
  AUDIT_ACTION_THEMES,
  type AuditLog,
} from '../../../entities/audit';
import { useMediaQuery, MEDIA_DESKTOP } from '../../../shared/lib/use-media-query';
import {
  auditEntityDescriptor,
  auditEntityGroupLabel,
} from '../model/audit-descriptions';
import { formatAuditDateTime } from '../model/audit-dates';
import { AuditChangesDetails } from './audit-changes';
import styles from './audit.module.css';

/** ID контейнера деталей — на него ссылаются кнопки строк через `aria-controls`. */
export const AUDIT_DETAILS_ID = 'audit-details-panel';
const DETAILS_TITLE_ID = 'audit-detail-title';
const DETAILS_PANEL_WIDTH = 560;

interface AuditDetailsOverlayProps {
  log: AuditLog;
  onClose: () => void;
  loading?: boolean;
  errorMessage?: string | null;
}

/** Детали записи: Drawer на desktop, Dialog на mobile/tablet. */
export function AuditDetailsOverlay({
  log,
  onClose,
  loading = false,
  errorMessage = null,
}: AuditDetailsOverlayProps) {
  const isDesktop = useMediaQuery(MEDIA_DESKTOP);

  if (isDesktop) {
    return (
      <Drawer
        open
        placement="right"
        size={DETAILS_PANEL_WIDTH}
        contentOverflow="auto"
        onOpenChange={(open) => {
          if (!open) onClose();
        }}
        aria-labelledby={DETAILS_TITLE_ID}
        qa="audit-detail-drawer"
      >
        <div id={AUDIT_DETAILS_ID} className={styles.detailsPanel}>
          <header className={styles.detailsHeader}>
            <div className={styles.detailsHeading}>
              <Text variant="subheader-2" as="h2" id={DETAILS_TITLE_ID}>
                Событие аудита
              </Text>
              <Text variant="caption-1" color="secondary">
                Запись #{log.id}
              </Text>
            </div>
            <Button view="flat" size="m" onClick={onClose} aria-label="Закрыть детали события">
              <Icon data={Xmark} size={16} aria-hidden />
            </Button>
          </header>

          <AuditRowDetails log={log} loading={loading} errorMessage={errorMessage} />
        </div>
      </Drawer>
    );
  }

  return (
    <Dialog
      open
      onClose={onClose}
      aria-labelledby={DETAILS_TITLE_ID}
      maxWidth="l"
      fullWidth
      qa="audit-detail-dialog"
    >
      <Dialog.Header id={DETAILS_TITLE_ID} caption="Событие аудита" />
      <Dialog.Body>
        <div id={AUDIT_DETAILS_ID}>
          <AuditRowDetails log={log} loading={loading} errorMessage={errorMessage} />
        </div>
      </Dialog.Body>
      <Dialog.Footer onClickButtonCancel={onClose} textButtonCancel="Закрыть" />
    </Dialog>
  );
}

/** Содержимое деталей: метаданные + структурированный дифф. */
export function AuditRowDetails({
  log,
  loading = false,
  errorMessage = null,
}: {
  log: AuditLog;
  loading?: boolean;
  errorMessage?: string | null;
}) {
  const entity = auditEntityDescriptor(log.entityType);
  const actorName = log.userName?.trim() || (log.userId ? `Пользователь #${log.userId}` : 'Система');

  return (
    <div className={styles.detailsStack}>
      {errorMessage ? (
        <Text color="danger" variant="body-1">
          {errorMessage}
        </Text>
      ) : null}

      <dl className={styles.metaGrid}>
        <MetaItem
          label="Сущность"
          value={
            <span className={styles.metaEntity}>
              <span>{entity.label}</span>
              <span className={styles.metaMuted}>{auditEntityGroupLabel(log.entityType)}</span>
            </span>
          }
        />
        <MetaItem
          label="ID сущности"
          value={<Text variant="code-2">{log.entityId}</Text>}
        />
        <MetaItem
          label="Действие"
          value={
            <Label size="xs" theme={AUDIT_ACTION_THEMES[log.action]}>
              {AUDIT_ACTION_LABELS[log.action]}
            </Label>
          }
        />
        <MetaItem
          label="Пользователь"
          value={
            <span className={styles.metaUser}>
              <span>{actorName}</span>
              {log.userEmail ? (
                <span className={styles.metaMuted}>{log.userEmail}</span>
              ) : null}
            </span>
          }
        />
        <MetaItem
          label="Дата и время"
          value={
            <time dateTime={log.createdAt.replace(' ', 'T')}>
              {formatAuditDateTime(log.createdAt)}
            </time>
          }
        />
        <MetaItem label="Запись" value={<Text variant="code-2">#{log.id}</Text>} />
      </dl>

      <section className={styles.changesSection} aria-labelledby="audit-changes-title">
        <div className={styles.changesTitleRow}>
          <Text variant="subheader-3" as="h3" id="audit-changes-title">
            Изменения
          </Text>
          {loading ? (
            <Text variant="caption-1" color="secondary" role="status">
              Загрузка полных данных…
            </Text>
          ) : null}
        </div>
        <AuditChangesDetails changes={log.changes} />
      </section>
    </div>
  );
}

function MetaItem({ label, value }: { label: string; value: React.ReactNode }) {
  return (
    <div className={styles.metaItem}>
      <dt className={styles.metaLabel}>{label}</dt>
      <dd className={styles.metaValue}>{value}</dd>
    </div>
  );
}
