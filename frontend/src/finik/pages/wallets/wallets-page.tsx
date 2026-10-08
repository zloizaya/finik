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
import { Button, DropdownMenu, Label, Table, Text } from '@gravity-ui/uikit';
import type { TableColumnConfig } from '@gravity-ui/uikit';
import { Pencil, Plus, TrashBin } from '@gravity-ui/icons';
import { ApiError } from '../../shared/api/http-client';
import { usePageState } from '../../shared/lib/use-pagination';
import { formatKopecks } from '../../shared/lib/money';
import { notifyConflict, notifyError, notifySuccess } from '../../shared/lib/toasts';
import {
  ConfirmDialog,
  ContentCard,
  DataPagination,
  EmptyState,
  ErrorState,
  PageHeader,
  SectionLoader,
  LegalEntityName,
} from '../../shared/ui';
import type { Wallet } from '../../entities/wallet';
import {
  useActivateWalletMutation,
  useCreateWalletMutation,
  useDeactivateWalletMutation,
  useDeleteWalletMutation,
  useUpdateWalletMutation,
  useWalletBalanceQuery,
  useWalletsQuery,
} from '../../features/wallets/api/wallet-api';
import { WalletFormModal } from '../../features/wallets/ui/wallet-form-modal';
import styles from './wallets-page.module.css';

function WalletBalanceCell({ walletId }: { walletId: number }) {
  const { data, isLoading } = useWalletBalanceQuery(walletId);
  if (isLoading) return <Text color="secondary">…</Text>;
  if (!data) return <Text color="secondary">—</Text>;
  return <span className={styles.balance}>{formatKopecks(data.balance)}</span>;
}

function RowActions({
  wallet,
  onEdit,
  onDelete,
  onToggleActive,
}: {
  wallet: Wallet;
  onEdit: (wallet: Wallet) => void;
  onDelete: (wallet: Wallet) => void;
  onToggleActive: (wallet: Wallet) => void;
}) {
  return (
    <DropdownMenu
      aria-label={`Действия с кошельком «${wallet.name}»`}
      items={[
        {
          action: () => onEdit(wallet),
          text: 'Переименовать',
          iconStart: <Pencil width={16} height={16} />,
          qa: 'wallet-rename',
        },
        {
          action: () => onToggleActive(wallet),
          text: wallet.isActive ? 'Деактивировать' : 'Активировать',
          qa: 'wallet-toggle-active',
        },
        {
          action: () => onDelete(wallet),
          text: 'Удалить',
          theme: 'danger',
          iconStart: <TrashBin width={16} height={16} />,
          qa: 'wallet-delete',
        },
      ]}
    />
  );
}

/** Wallets page: GET /wallets, POST /wallets, PATCH, activate/deactivate, DELETE, balance. */
export function WalletsPage() {
  const paging = usePageState();
  const walletsQuery = useWalletsQuery(paging.params);
  const createMutation = useCreateWalletMutation();
  const updateMutation = useUpdateWalletMutation();
  const deleteMutation = useDeleteWalletMutation();
  const activateMutation = useActivateWalletMutation();
  const deactivateMutation = useDeactivateWalletMutation();

  const [creating, setCreating] = useState(false);
  const [editing, setEditing] = useState<Wallet | null>(null);
  const [deleting, setDeleting] = useState<Wallet | null>(null);

  const handleToggleActive = (wallet: Wallet) => {
    const mutation = wallet.isActive ? deactivateMutation : activateMutation;
    mutation.mutate(wallet.id, {
      onSuccess: (updated) =>
        notifySuccess(
          updated?.isActive ? 'Кошелёк активирован' : 'Кошелёк деактивирован',
          updated?.name,
        ),
      onError: (error) => notifyError('Не удалось изменить статус кошелька', error.message),
    });
  };

  const handleDelete = () => {
    if (!deleting) return;
    const target = deleting;
    deleteMutation.mutate(target.id, {
      onSuccess: () => {
        notifySuccess('Кошелёк удалён', target.name);
        setDeleting(null);
      },
      onError: (error) => {
        if (error instanceof ApiError && error.status === 409) {
          notifyConflict(error.message);
        } else {
          notifyError('Не удалось удалить кошелёк', error.message);
        }
        setDeleting(null);
      },
    });
  };

  const columns: TableColumnConfig<Wallet>[] = [
    {
      id: 'name',
      name: 'Название',
      template: (wallet) => <span className={styles.walletName}>{wallet.name}</span>,
    },
    {
      id: 'currency',
      name: 'Валюта',
      template: (wallet) => (
        <Label size="xs" theme="info" qa={`wallet-currency-${wallet.id}`}>{wallet.currency}</Label>
      ),
    },
    {
      id: 'legalEntityId',
      name: 'Юрлицо',
      template: (wallet) => <LegalEntityName legalEntityId={wallet.legalEntityId} />,
    },
    {
      id: 'status',
      name: 'Статус',
      template: (wallet) =>
        wallet.isActive ? (
          <Label size="xs" theme="success" qa={`wallet-active-${wallet.id}`}>Активен</Label>
        ) : (
          <Label size="xs" theme="clear" qa={`wallet-inactive-${wallet.id}`}>Неактивен</Label>
        ),
    },
    {
      id: 'balance',
      name: 'Баланс',
      align: 'end',
      template: (wallet) => <WalletBalanceCell walletId={wallet.id} />,
    },
    {
      id: 'actions',
      name: '',
      align: 'end',
      template: (wallet) => (
        <RowActions
          wallet={wallet}
          onEdit={setEditing}
          onDelete={setDeleting}
          onToggleActive={handleToggleActive}
        />
      ),
    },
  ];

  let content: React.ReactNode;
  if (walletsQuery.isLoading) {
    content = <SectionLoader />;
  } else if (walletsQuery.isError) {
    content = (
      <ErrorState
        message={walletsQuery.error.message}
        onRetry={() => void walletsQuery.refetch()}
      />
    );
  } else if (!walletsQuery.data || walletsQuery.data.items.length === 0) {
    content = (
      <EmptyState
        title="Кошельков пока нет"
        description="Создайте первый кошелёк, чтобы учитывать операции"
        action={
          <Button view="action" onClick={() => setCreating(true)}>
            <Plus width={16} height={16} aria-hidden />
            Создать кошелёк
          </Button>
        }
      />
    );
  } else {
    content = (
      <>
        <Table columns={columns} data={walletsQuery.data.items} qa="wallets-table" width="max" />
        <DataPagination page={walletsQuery.data} onPageChange={paging.onPageChange} />
      </>
    );
  }

  return (
    <div className={styles.page}>
      <PageHeader
        title="Кошельки"
        subtitle="Счета компании и их текущие остатки"
        actions={
          <Button view="action" onClick={() => setCreating(true)} qa="wallet-create">
            <Plus width={16} height={16} aria-hidden />
            Создать кошелёк
          </Button>
        }
      />
      <ContentCard className={styles.tableCard}>{content}</ContentCard>

      <WalletFormModal
        open={creating}
        mode="create"
        onClose={() => setCreating(false)}
        onSubmit={async (values) => {
          await createMutation.mutateAsync(values);
          notifySuccess('Кошелёк создан', values.name);
          setCreating(false);
        }}
      />

      <WalletFormModal
        open={editing !== null}
        mode="edit"
        wallet={editing}
        onClose={() => setEditing(null)}
        onSubmit={async (values) => {
          if (!editing) return;
          await updateMutation.mutateAsync({ id: editing.id, name: values.name });
          notifySuccess('Кошелёк переименован', values.name);
          setEditing(null);
        }}
      />

      <ConfirmDialog
        open={deleting !== null}
        title="Удалить кошелёк?"
        message={
          <>
            Кошелёк «{deleting?.name}» будет удалён безвозвратно. Если по кошельку есть
            транзакции, удаление будет отклонено (код 409).
          </>
        }
        confirmLabel="Удалить"
        danger
        loading={deleteMutation.isPending}
        onConfirm={handleDelete}
        onClose={() => setDeleting(null)}
      />
    </div>
  );
}
