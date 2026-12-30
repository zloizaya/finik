/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { Alert, Button, Icon, Label, Link, Skeleton, Text, Tooltip } from '@gravity-ui/uikit';
import { AppDrawer as Drawer } from '@/finik/shared/ui/app-dialog';
import { ArrowUpRightFromSquare, Copy, Xmark } from '@gravity-ui/icons';
import {
  auditActionLabel,
  auditActionTheme,
  type AuditLog,
} from '../../../entities/audit';
import { useAuthStore } from '../../auth/model/auth-store';
import {
  auditEntityDescriptor,
  auditEntityGroupLabel,
  buildAuditDiff,
} from '../model/audit-descriptions';
import { formatAuditDateTime } from '../model/audit-dates';
import { resolveAuditEntityLink } from '../model/audit-entity-links';
import { AuditChangesDetails } from './audit-changes';
import { copyAuditText } from './audit-copy';
import styles from './audit.module.css';

/** ID контейнера деталей — на него ссылаются кнопки строк через `aria-controls`. */
export const AUDIT_DETAILS_ID = 'audit-details-panel';
const DETAILS_TITLE_ID = 'audit-detail-title';
const DETAILS_PANEL_WIDTH = 'min(560px, 80vw)';

interface AuditDetailsOverlayProps {
  log: AuditLog;
  onClose: () => void;
  loading?: boolean;
  errorMessage?: string | null;
  onRetry?: () => void;
}

function useAuditEntityLink(log: AuditLog) {
  const roles = useAuthStore((state) => state.roles);
  const permissions = useAuthStore((state) => state.permissions);
  return resolveAuditEntityLink({
    entityType: log.entityType,
    entityId: log.entityId,
    roles,
    permissions,
  });
}

/** Детали записи в offcanvas: фиксированные шапка/футер и прокручиваемое тело. */
export function AuditDetailsOverlay({
  log,
  onClose,
  loading = false,
  errorMessage = null,
  onRetry,
}: AuditDetailsOverlayProps) {
  const entityLink = useAuditEntityLink(log);
  const actionLabel = auditActionLabel(log.action);
  const actionTheme = auditActionTheme(log.action);

  return (
    <Drawer
      open
      placement="right"
      size={DETAILS_PANEL_WIDTH}
      contentOverflow="visible"
      contentClassName={styles.detailsDrawerContent}
      className={styles.detailsDrawerRoot}
      onOpenChange={(open) => {
        if (!open) onClose();
      }}
      aria-labelledby={DETAILS_TITLE_ID}
      qa="audit-detail-drawer"
    >
      <div id={AUDIT_DETAILS_ID} className={styles.detailsInner}>
        <header className={styles.detailsHeader}>
          <div className={styles.detailsHeading}>
            <div className={styles.detailsTitleRow}>
              <Text variant="subheader-2" as="h2" id={DETAILS_TITLE_ID}>
                Событие аудита
              </Text>
              <Label size="xs" theme={actionTheme} qa="audit-detail-action-badge">
                {actionLabel}
              </Label>
            </div>
            <div className={styles.detailsIdRow}>
              <Text variant="caption-1" color="secondary">
                Запись #{log.id}
              </Text>
              <Tooltip content="Скопировать ID события">
                <Button
                  view="flat"
                  size="s"
                  aria-label="Скопировать ID события"
                  onClick={() => void copyAuditText(String(log.id), 'ID события скопирован')}
                  qa="audit-copy-id"
                >
                  <Icon data={Copy} size={14} aria-hidden />
                </Button>
              </Tooltip>
            </div>
          </div>
          <Button
            view="flat"
            size="l"
            className={styles.detailsCloseButton}
            onClick={onClose}
            aria-label="Закрыть детали события"
            qa="audit-detail-close"
          >
            <Icon data={Xmark} size={20} aria-hidden />
          </Button>
        </header>

        <div className={styles.detailsBody} data-qa="audit-details-body">
          <AuditRowDetails
            log={log}
            loading={loading}
            errorMessage={errorMessage}
            onRetry={onRetry}
          />
        </div>

        <footer className={styles.detailsFooter}>
          <Button
            view="outlined"
            size="m"
            onClick={() => void copyAuditText(String(log.id), 'ID события скопирован')}
            qa="audit-copy-id-footer"
          >
            <Icon data={Copy} size={16} aria-hidden />
            Скопировать ID
          </Button>
          <Tooltip content={entityLink.reason ?? 'Перейти к сущности'} disabled={entityLink.available}>
            <span
              className={styles.tooltipWrap}
              tabIndex={!entityLink.available ? 0 : undefined}
              aria-label={!entityLink.available ? entityLink.reason ?? undefined : undefined}
            >
              <Button
                view="action"
                size="m"
                disabled={!entityLink.available}
                onClick={() => {
                  if (entityLink.href) window.location.hash = entityLink.href;
                }}
                qa="audit-entity-open"
              >
                <Icon data={ArrowUpRightFromSquare} size={16} aria-hidden />
                Перейти к сущности
              </Button>
            </span>
          </Tooltip>
          <Button
            view="outlined"
            size="m"
            onClick={onClose}
            qa="audit-detail-close-footer"
          >
            Закрыть
          </Button>
        </footer>
      </div>
    </Drawer>
  );
}

/** Содержимое деталей: метаданные + структурированный дифф. */
export function AuditRowDetails({
  log,
  loading = false,
  errorMessage = null,
  onRetry,
}: {
  log: AuditLog;
  loading?: boolean;
  errorMessage?: string | null;
  onRetry?: () => void;
}) {
  const entity = auditEntityDescriptor(log.entityType);
  const actorName = log.userName?.trim() || (log.userId ? `Пользователь #${log.userId}` : 'Система');
  const actionLabel = auditActionLabel(log.action);
  const actionTheme = auditActionTheme(log.action);
  const entityLink = useAuditEntityLink(log);
  const changesCount = buildAuditDiff(log.changes).length;
  const hasChanges = changesCount > 0;

  return (
    <div className={styles.detailsStack}>
      {errorMessage ? (
        <Alert
          theme="danger"
          view="outlined"
          title="Не удалось загрузить полную запись"
          message={errorMessage}
          actions={
            onRetry ? (
              <Button view="outlined" size="s" onClick={onRetry} qa="audit-detail-retry">
                Повторить
              </Button>
            ) : undefined
          }
        />
      ) : null}

      <section
        className={styles.metaCard}
        aria-labelledby="audit-meta-title"
        data-qa="audit-details-meta"
      >
        <div className={styles.sectionHeader}>
          <Text variant="subheader-3" as="h3" id="audit-meta-title">
            Основное
          </Text>
        </div>
        <dl className={styles.metaList}>
          <MetaRow
            label="Сущность"
            value={
              <span className={styles.metaEntity}>
                <span className={styles.metaEntityMain}>
                  {entityLink.available && entityLink.href ? (
                    <Link href={entityLink.href} className={styles.entityLink} qa="audit-entity-link">
                      {entity.label}
                    </Link>
                  ) : (
                    <span className={styles.entityName}>{entity.label}</span>
                  )}
                  <Label size="xs" theme="clear">
                    {auditEntityGroupLabel(log.entityType)}
                  </Label>
                </span>
              </span>
            }
          />
          <MetaRow
            label="ID сущности"
            value={<Text variant="code-2">{log.entityId}</Text>}
            action={
              <Tooltip content="Скопировать ID сущности">
                <Button
                  view="flat"
                  size="s"
                  aria-label="Скопировать ID сущности"
                  onClick={() => void copyAuditText(log.entityId, 'ID сущности скопирован')}
                  qa="audit-copy-entity-id"
                >
                  <Icon data={Copy} size={14} aria-hidden />
                </Button>
              </Tooltip>
            }
          />
          <MetaRow
            label="Действие"
            value={
              <Label size="xs" theme={actionTheme}>
                {actionLabel}
              </Label>
            }
          />
          <MetaRow
            label="Пользователь"
            value={
              <span className={styles.metaUser}>
                <Tooltip content={actorName}>
                  <span className={styles.ellipsisText} tabIndex={0}>
                    {actorName}
                  </span>
                </Tooltip>
                {log.userEmail ? (
                  <Tooltip content={log.userEmail}>
                    <span className={`${styles.metaMuted} ${styles.ellipsisText}`} tabIndex={0}>
                      {log.userEmail}
                    </span>
                  </Tooltip>
                ) : null}
              </span>
            }
            action={
              <Tooltip content="Скопировать пользователя">
                <Button
                  view="flat"
                  size="s"
                  aria-label="Скопировать пользователя"
                  onClick={() =>
                    void copyAuditText(
                      log.userEmail ? `${actorName} <${log.userEmail}>` : actorName,
                      'Пользователь скопирован',
                    )
                  }
                  qa="audit-copy-user"
                >
                  <Icon data={Copy} size={14} aria-hidden />
                </Button>
              </Tooltip>
            }
          />
          <MetaRow
            label="Дата и время"
            value={
              <time dateTime={log.createdAt.replace(' ', 'T')}>
                {formatAuditDateTime(log.createdAt)}
              </time>
            }
          />
        </dl>
      </section>

      <section className={styles.changesSection} aria-labelledby="audit-changes-title">
        <div className={styles.changesTitleRow}>
          <div className={styles.changesTitleGroup}>
            <Text variant="subheader-3" as="h3" id="audit-changes-title">
              Изменения
            </Text>
            {!loading && hasChanges ? (
              <Label size="xs" theme="clear" qa="audit-changes-count">
                {changesCount}
              </Label>
            ) : null}
          </div>
          {loading ? (
            <Text variant="caption-1" color="secondary" role="status">
              Загрузка полных данных…
            </Text>
          ) : null}
        </div>

        {loading && !hasChanges ? (
          <div className={styles.changesSkeleton} aria-busy="true" data-qa="audit-changes-loading">
            <Skeleton width="35%" height={18} />
            <Skeleton width="100%" height={44} />
            <Skeleton width="100%" height={44} />
            <Skeleton width="75%" height={44} />
          </div>
        ) : (
          <AuditChangesDetails changes={log.changes} />
        )}
      </section>
    </div>
  );
}

function MetaRow({
  label,
  value,
  action,
}: {
  label: string;
  value: React.ReactNode;
  action?: React.ReactNode;
}) {
  return (
    <div className={styles.metaRow}>
      <dt className={styles.metaLabel}>{label}</dt>
      <dd className={styles.metaValue}>
        <div className={styles.metaValueContent}>{value}</div>
        {action ? <div className={styles.metaAction}>{action}</div> : null}
      </dd>
    </div>
  );
}
