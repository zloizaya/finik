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

import { useMemo, useState } from 'react';
import { Button, DropdownMenu, Label, Table, Text } from '@gravity-ui/uikit';
import type { TableColumnConfig } from '@gravity-ui/uikit';
import { CloudArrowUpIn, Pencil, Play, TrashBin, TriangleExclamation, PlugConnection } from '@gravity-ui/icons';
import { notifyError, notifySuccess } from '../../../shared/lib/toasts';
import { ConfirmDialog, ContentCard, EmptyState, ErrorState, SectionLoader } from '../../../shared/ui';
import type { BankConnection } from '../../../entities/bank';
import { errorToMessage } from '../../../shared/lib/form';
import { formatDateRu } from '../../../shared/lib/date';
import {
  useBankConnectionsQuery,
  useBankProvidersQuery,
  useDeleteBankConnectionMutation,
  useSyncBankCorrespondentsMutation,
  useTestBankConnectionMutation,
} from '../api/bank-api';
import { BankConnectionFormModal } from './bank-connection-form-modal';
import { BankSyncModal } from './bank-sync-modal';
import { IntegrationSettingsHeader, type IntegrationStatus } from '../../settings/ui/integration-settings';
import styles from './bank-connections-tab.module.css';

/** Вкладка «Банки» на странице настроек: подключения к банкам. */
export function BankConnectionsTab() {
  const connectionsQuery = useBankConnectionsQuery();
  const providersQuery = useBankProvidersQuery();
  const deleteMutation = useDeleteBankConnectionMutation();
  const testMutation = useTestBankConnectionMutation();
  const correspondentsMutation = useSyncBankCorrespondentsMutation();

  const [editing, setEditing] = useState<BankConnection | null>(null);
  const [creating, setCreating] = useState(false);
  const [syncing, setSyncing] = useState<BankConnection | null>(null);
  const [deleting, setDeleting] = useState<BankConnection | null>(null);
  const [syncingCorrespondents, setSyncingCorrespondents] = useState<BankConnection | null>(null);

  const status = useMemo<IntegrationStatus>(() => {
    if (connectionsQuery.isError) return { label: 'Ошибка', theme: 'danger' };
    if ((connectionsQuery.data?.length ?? 0) > 0) return { label: 'Настроено', theme: 'success' };
    return { label: 'Не настроено', theme: 'warning' };
  }, [connectionsQuery.data, connectionsQuery.isError]);

  const handleTest = async (connection: BankConnection) => {
    try {
      await testMutation.mutateAsync(connection.id);
      notifySuccess('Подключение проверено', connection.displayName ?? connection.externalAccountNumber);
    } catch (error) {
      notifyError('Проверка не удалась', errorToMessage(error));
    }
  };

  const handleSyncCorrespondents = async (connection: BankConnection) => {
    setSyncingCorrespondents(null);
    try {
      const result = await correspondentsMutation.mutateAsync(connection.id);
      notifySuccess(
        'Контрагенты синхронизированы',
        `Контрагенты: создано ${result.created}, обновлено ${result.updated}; контакты: создано ${result.contactsCreated ?? 0}, обновлено ${result.contactsUpdated ?? 0}; ошибок: ${result.failed}`,
      );
    } catch (error) {
      notifyError('Не удалось синхронизировать контрагентов', errorToMessage(error));
    }
  };

  const handleDelete = async (connection: BankConnection) => {
    setDeleting(null);
    try {
      await deleteMutation.mutateAsync(connection.id);
      notifySuccess('Подключение удалено', connection.displayName ?? connection.externalAccountNumber);
    } catch (error) {
      notifyError('Не удалось удалить подключение', errorToMessage(error));
    }
  };

  const actions = (connection: BankConnection) => (
    <DropdownMenu
      aria-label={`Действия с подключением «${connection.externalAccountNumber}»`}
      items={[
        {
          action: () => setEditing(connection),
          text: 'Изменить',
          iconStart: <Pencil width={16} height={16} />,
          qa: `bank-edit-${connection.id}`,
        },
        {
          action: () => void handleTest(connection),
          text: 'Проверить подключение',
          iconStart: <Play width={16} height={16} />,
          qa: `bank-test-${connection.id}`,
        },
        {
          action: () => setSyncing(connection),
          text: 'Синхронизировать выписку…',
          iconStart: <CloudArrowUpIn width={16} height={16} />,
          qa: `bank-sync-${connection.id}`,
        },
        {
          action: () => setSyncingCorrespondents(connection),
          text: 'Синхронизировать контрагентов',
          iconStart: <PlugConnection width={16} height={16} />,
          qa: `bank-sync-correspondents-${connection.id}`,
        },
        {
          action: () => setDeleting(connection),
          text: 'Удалить',
          iconStart: <TrashBin width={16} height={16} />,
          disabled: !connectionsQuery.data || connectionsQuery.data.length <= 1,
          qa: `bank-delete-${connection.id}`,
        },
      ]}
    />
  );

  const columns: TableColumnConfig<BankConnection>[] = [
    {
      id: 'displayName',
      name: 'Подключение',
      template: (connection) => (
        <div className={styles.connectionCell}>
          <Text variant="body-2">{connection.displayName ?? '—'}</Text>
          <Text variant="body-2" color="secondary" className={styles.account}>
            {connection.externalAccountNumber}
          </Text>
        </div>
      ),
    },
    {
      id: 'provider',
      name: 'Банк',
      template: (connection) => <span>{providersQuery.data?.find((provider) => provider.code === connection.providerCode)?.displayName ?? connection.providerCode}</span>,
    },
    {
      id: 'wallet',
      name: 'Кошелёк',
      template: (connection) => connection.walletName,
    },
    {
      id: 'isActive',
      name: 'Статус',
      template: (connection) =>
        connection.isActive ? (
          <Label theme="success" size="xs" qa={`bank-active-${connection.id}`}>активно</Label>
        ) : (
          <Label theme="danger" size="xs" qa={`bank-inactive-${connection.id}`}>неактивно</Label>
        ),
    },
    {
      id: 'createdAt',
      name: 'Создано',
      template: (connection) => (
        <Text variant="body-2" color="secondary">
          {formatDateRu(connection.createdAt.slice(0, 10))}
        </Text>
      ),
    },
    {
      id: 'actions',
      name: '',
      align: 'end',
      sticky: 'end',
      template: actions,
    },
  ];

  let content: React.ReactNode;
  if (connectionsQuery.isLoading || providersQuery.isLoading) {
    content = <SectionLoader />;
  } else if (connectionsQuery.isError) {
    content = (
      <ErrorState
        message={connectionsQuery.error.message}
        onRetry={() => void connectionsQuery.refetch()}
      />
    );
  } else if (!connectionsQuery.data || connectionsQuery.data.length === 0) {
    content = (
      <EmptyState
        title="Подключения не найдены"
        description="Добавьте первое подключение к банковскому счёту, чтобы синхронизировать выписки."
      />
    );
  } else {
    content = <Table columns={columns} data={connectionsQuery.data} qa="bank-connections-table" width="max" />;
  }

  return (
    <div className={styles.page} data-qa="bank-settings-tab">
      <IntegrationSettingsHeader
        title="Банки"
        subtitle="Подключения к банковским счетам и синхронизация выписок."
        status={status}
        statusQa="bank-status-badge"
      />
      <div className={styles.toolbar}>
        <div className={styles.toolbarHint}>
          <TriangleExclamation width={16} height={16} className={styles.toolbarIcon} />
          <Text variant="body-2" color="secondary">
            Выписки синхронизируются в привязанный кошелёк. Юридические лица и ИП попадают в справочник контрагентов, физические лица — в контакты.
          </Text>
        </div>
        <Button
          view="action"
          onClick={() => setCreating(true)}
          disabled={!providersQuery.data || providersQuery.data.length === 0}
          qa="bank-create-button"
        >
          Создать подключение
        </Button>
      </div>

      <ContentCard className={styles.tableCard} ariaLabel="Таблица банковских подключений">
        {content}
      </ContentCard>

      <BankConnectionFormModal
        open={creating || editing !== null}
        connection={editing}
        onClose={() => {
          setCreating(false);
          setEditing(null);
        }}
      />

      <BankSyncModal
        key={syncing?.id ?? 'none'}
        open={syncing !== null}
        connection={syncing}
        onClose={() => setSyncing(null)}
      />

      <ConfirmDialog
        open={syncingCorrespondents !== null}
        title="Синхронизировать контрагентов?"
        message={
          <>
            Будут загружены контрагенты банка{' '}
            «{syncingCorrespondents?.displayName ?? syncingCorrespondents?.externalAccountNumber ?? ''}».
            Юридические лица и ИП будут созданы или обновлены в справочнике контрагентов, физические лица — в справочнике контактов.
          </>
        }
        confirmLabel="Синхронизировать"
        loading={correspondentsMutation.isPending}
        onConfirm={() => {
          if (syncingCorrespondents) void handleSyncCorrespondents(syncingCorrespondents);
        }}
        onClose={() => setSyncingCorrespondents(null)}
      />

      <ConfirmDialog
        open={deleting !== null}
        title="Удалить подключение?"
        message={
          <>
            Подключение «{deleting?.displayName ?? deleting?.externalAccountNumber ?? ''}» будет удалено.
            Ранее импортированные транзакции и контрагенты не будут затронуты.
          </>
        }
        confirmLabel="Удалить"
        danger
        loading={deleteMutation.isPending}
        onConfirm={() => {
          if (deleting) void handleDelete(deleting);
        }}
        onClose={() => setDeleting(null)}
      />
    </div>
  );
}