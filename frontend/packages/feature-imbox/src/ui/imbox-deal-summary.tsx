'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { Button, Skeleton } from '@gravity-ui/uikit';
import { navigate, navigateToImboxConversation } from '@/finik/app/router';
import { formatDateTimeRu } from '@/finik/shared/lib/date';
import { useImboxRecentConversationsQuery } from '../api/imbox-api';
import styles from './imbox-deal-summary.module.css';

export interface ImboxDealSummaryProps {
  dealId?: number | null;
  title?: string;
}

/** Компактная строка последнего диалога Imbox по сделке. */
export function ImboxDealSummary({ dealId = null, title = 'Диалоги' }: ImboxDealSummaryProps) {
  const query = useImboxRecentConversationsQuery(
    { dealId, limit: 1 },
    { enabled: dealId !== null },
  );
  const conversation = query.data?.[0] ?? null;

  return (
    <div className={styles.summary} data-qa="imbox-deal-summary" aria-label={title}>
      <div className={styles.info}>
        {query.isLoading ? (
          <Skeleton width={170} height={16} />
        ) : query.isError ? (
          <>
            <span className={styles.muted}>Не удалось загрузить диалоги</span>
            <Button
              view="flat"
              size="s"
              onClick={() => void query.refetch()}
              qa="deal-dialogs-retry"
            >
              Повторить
            </Button>
          </>
        ) : conversation === null ? (
          <span className={styles.muted}>Диалогов нет</span>
        ) : (
          <>
            <button
              type="button"
              className={styles.conversationButton}
              onClick={() => navigateToImboxConversation(conversation.id)}
              title={conversation.lastMessagePreview ?? undefined}
            >
              <span className={styles.primaryText}>
                {conversation.contactName ??
                  conversation.counterpartyName ??
                  conversation.subject ??
                  `Диалог #${conversation.id}`}
              </span>
              <span className={styles.meta}>
                {conversation.channelLabel}
                {conversation.lastMessageAt
                  ? ` · ${formatDateTimeRu(conversation.lastMessageAt)}`
                  : ''}
              </span>
              {conversation.lastMessagePreview ? (
                <span className={styles.preview}>{conversation.lastMessagePreview}</span>
              ) : null}
            </button>
            {conversation.unreadCount > 0 ? (
              <span className={styles.unread} aria-label={`Непрочитанных: ${conversation.unreadCount}`}>
                {conversation.unreadCount}
              </span>
            ) : null}
          </>
        )}
      </div>
      <Button
        view="flat"
        size="s"
        onClick={() => navigate('imbox')}
        qa="deal-imbox-open"
      >
        Imbox
      </Button>
    </div>
  );
}
