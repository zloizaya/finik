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

import { useState } from 'react';
import { Button, Table, Text } from '@gravity-ui/uikit';
import type { TableColumnConfig } from '@gravity-ui/uikit';
import { Link as LinkIcon, LinkSlash } from '@gravity-ui/icons';
import type { BotLinkCode, BotUserLink } from '../../../entities/bot';
import { ConfirmDialog, ContentCard } from '../../../shared/ui';
import { formatDateRu } from '../../../shared/lib/date';
import { errorToMessage } from '../../../shared/lib/form';
import { notifyError, notifySuccess } from '../../../shared/lib/toasts';
import {
  useBotLinksQuery,
  useCreateBotLinkCodeMutation,
  useDeleteBotLinksMutation,
} from '../api/bot-api';
import styles from './bot-link-card.module.css';

/**
 * Карточка «Привязать мессенджер» на странице профиля: выдача одноразового
 * кода, отвязка и (для admin) список привязанных аккаунтов.
 */
export function BotLinkCard({ roles }: { roles: string[] }) {
  const isAdmin = roles.includes('admin');
  const codeMutation = useCreateBotLinkCodeMutation();
  const unlinkMutation = useDeleteBotLinksMutation();
  const linksQuery = useBotLinksQuery(isAdmin);

  const [code, setCode] = useState<BotLinkCode | null>(null);
  const [confirmUnlink, setConfirmUnlink] = useState(false);

  const issueCode = async () => {
    try {
      setCode(await codeMutation.mutateAsync());
      notifySuccess('Код выдан', 'Отправьте его боту командой /link <код>');
    } catch (error) {
      notifyError('Не удалось выдать код', errorToMessage(error));
    }
  };

  const unlink = async () => {
    setConfirmUnlink(false);
    try {
      const result = await unlinkMutation.mutateAsync();
      setCode(null);
      notifySuccess('Мессенджеры отвязаны', `Удалено привязок: ${result.removed}`);
    } catch (error) {
      notifyError('Не удалось отвязать', errorToMessage(error));
    }
  };

  return (
    <>
      <ContentCard className={styles.card} ariaLabel="Привязка мессенджеров">
        <Text variant="subheader-1" qa="bot-link-title">
          Привязать мессенджер
        </Text>

        <ol className={styles.steps}>
          <li>Попросите администратора включить бота и задать токен (Настройки → Мессенджеры).</li>
          <li>Нажмите «Получить код привязки».</li>
          <li>Отправьте боту в мессенджере: /link 123456</li>
        </ol>

        {code ? (
          <div className={styles.codeRow} data-qa="bot-link-code">
            <span className={styles.code}>{code.code}</span>
            <Text variant="body-1" color="secondary">
              действует {code.expiresInMinutes} мин
            </Text>
          </div>
        ) : null}

        <div className={styles.actions}>
          <Button
            view="action"
            loading={codeMutation.isPending}
            onClick={() => void issueCode()}
            qa="bot-link-code-request"
          >
            <LinkIcon width={16} height={16} />
            Получить код привязки
          </Button>
          <Button
            view="outlined"
            disabled={!code}
            loading={unlinkMutation.isPending}
            onClick={() => setConfirmUnlink(true)}
            qa="bot-link-unlink"
          >
            <LinkSlash width={16} height={16} />
            Отвязать мессенджеры
          </Button>
        </div>
      </ContentCard>

      {isAdmin ? (
        <ContentCard className={styles.tableCard} ariaLabel="Привязанные аккаунты">
          <Table
            width="max"
            data={linksQuery.data?.items ?? []}
            columns={linkColumns}
            qa="bot-links-table"
          />
        </ContentCard>
      ) : null}

      <ConfirmDialog
        open={confirmUnlink}
        title="Отвязать мессенджеры"
        message="Аккаунт во всех мессенджерах будет отвязан. Чтобы вводить операции снова, потребуется новый код привязки."
        confirmLabel="Отвязать"
        danger
        loading={unlinkMutation.isPending}
        onConfirm={() => void unlink()}
        onClose={() => setConfirmUnlink(false)}
      />
    </>
  );
}

const linkColumns: TableColumnConfig<BotUserLink>[] = [
  {
    id: 'provider',
    name: 'Мессенджер',
    template: (link) => <Text>{link.providerLabel}</Text>,
  },
  {
    id: 'external',
    name: 'Аккаунт',
    template: (link) => <Text variant="code-2">{link.externalUserId}</Text>,
  },
  {
    id: 'user',
    name: 'Сотрудник',
    template: (link) => <Text>{link.userName ?? link.userEmail ?? '—'}</Text>,
  },
  {
    id: 'linkedAt',
    name: 'Привязан',
    template: (link) => <Text>{formatDateRu(link.linkedAt)}</Text>,
  },
];
