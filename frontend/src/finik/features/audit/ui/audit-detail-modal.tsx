/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { AuditLog } from '../../../entities/audit';
import { useAuditLogQuery } from '../api/audit-api';
import { AuditDetailsOverlay } from './audit-row-details';

/**
 * Детальный просмотр записи аудита.
 *
 * Данные строки показываются сразу; полная запись (`GET /audit/{id}`)
 * подгружается и заменяет её, когда приходит ответ.
 */
export function AuditLogModal({ log, onClose }: { log: AuditLog | null; onClose: () => void }) {
  const detailQuery = useAuditLogQuery(log?.id ?? null);

  if (log === null) return null;

  return (
    <AuditDetailsOverlay
      log={detailQuery.data ?? log}
      onClose={onClose}
      loading={detailQuery.isFetching}
      errorMessage={
        detailQuery.isError
          ? 'Показаны данные из журнала. Попробуйте загрузить полную запись ещё раз.'
          : null
      }
      onRetry={() => void detailQuery.refetch()}
    />
  );
}
