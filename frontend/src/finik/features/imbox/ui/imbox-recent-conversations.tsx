'use client';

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

import { Button, Text } from '@gravity-ui/uikit';
import { navigate, navigateToImboxConversation } from '../../../app/router';
import { useImboxRecentConversationsQuery } from '../api/imbox-api';
import { formatDateTimeRu } from '../../../shared/lib/date';
import { EmptyState, SectionLoader } from '../../../shared/ui';
import styles from './imbox-recent-conversations.module.css';

interface ImboxRecentConversationsProps {
  counterpartyId?: number | null;
  contactId?: number | null;
  dealId?: number | null;
  title?: string;
  limit?: number;
}

export function ImboxRecentConversations({
  counterpartyId = null,
  contactId = null,
  dealId = null,
  title = 'Последние диалоги',
  limit = 5,
}: ImboxRecentConversationsProps) {
  const query = useImboxRecentConversationsQuery(
    { counterpartyId, contactId, dealId, limit },
    { enabled: counterpartyId !== null || contactId !== null || dealId !== null },
  );

  if (query.isLoading) {
    return <SectionLoader />;
  }

  if (!query.data || query.data.length === 0) {
    return <EmptyState title="Диалогов нет" description="История переписки появится после синхронизации." />;
  }

  return (
    <div className={styles.card} data-qa="imbox-recent">
      <div className={styles.head}>
        <Text variant="subheader-2">{title}</Text>
        <Button view="flat" size="s" onClick={() => navigate('imbox')} qa="imbox-open-all">
          Все диалоги
        </Button>
      </div>
      <div className={styles.list}>
        {query.data.map((conversation) => (
          <button
            key={conversation.id}
            type="button"
            className={styles.row}
            onClick={() => navigateToImboxConversation(conversation.id)}
          >
            <span className={styles.main}>
              <span className={styles.title}>
                {conversation.contactName ??
                  conversation.counterpartyName ??
                  conversation.dealTitle ??
                  conversation.subject ??
                  `Диалог #${conversation.id}`}
              </span>
              <span className={styles.preview}>{conversation.lastMessagePreview ?? 'Нет сообщений'}</span>
            </span>
            <span className={styles.meta}>
              <span>{conversation.channelLabel}</span>
              <span>{conversation.lastMessageAt ? formatDateTimeRu(conversation.lastMessageAt) : '—'}</span>
            </span>
            {conversation.unreadCount > 0 ? (
              <span className={styles.unread}>{conversation.unreadCount}</span>
            ) : null}
          </button>
        ))}
      </div>
    </div>
  );
}
