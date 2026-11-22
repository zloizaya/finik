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

import { useState, type ReactNode } from 'react';
import {
  Button,
  DropdownMenu,
  Flex,
  Icon,
  Label,
  Pagination,
  Table,
  Text,
} from '@gravity-ui/uikit';
import type { TableColumnConfig } from '@gravity-ui/uikit';
import { CreditCard, Pencil, Plus, TrashBin, Wallet as WalletIcon } from '@gravity-ui/icons';
import { navigateToWallet } from '../../app/router';
import { ApiError } from '../../shared/api/http-client';
import { MEDIA_MOBILE, useMediaQuery } from '../../shared/lib/use-media-query';
import { usePageState } from '../../shared/lib/use-pagination';
import { formatKopecks } from '../../shared/lib/money';
import { notifyConflict, notifyError, notifySuccess } from '../../shared/lib/toasts';
import {
  ConfirmDialog,
  ContentCard,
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
import { useLegalEntityNameMap } from '../../features/legal-entity/api/legal-entity-api';
import { WalletFormModal } from '../../features/wallets/ui/wallet-form-modal';
import { WalletsSummary } from '../../features/wallets/ui/wallets-summary';
import { formatWalletCount } from '../../features/wallets/ui/wallet-format';
import styles from './wallets-page.module.css';

const PAGE_SIZE_OPTIONS = [20, 50, 100, 200];

function currencyTheme(currency: string): 'normal' | 'success' | 'warning' | 'info' {
  switch (currency) {
    case 'RUB':
      return 'normal';
    case 'USD':
      return 'success';
    case 'EUR':
      return 'warning';
    default:
      return 'info';
  }
}

function currencyIconClass(currency: string): string {
  switch (currency) {
    case 'RUB':
      return styles.iconRub;
    case 'USD':
      return styles.iconUsd;
    case 'EUR':
      return styles.iconEur;
    default:
      return styles.iconOther;
  }
}

function WalletBalanceCell({ walletId, currency }: { walletId: number; currency: string }) {
  const { data, isLoading, isError } = useWalletBalanceQuery(walletId);
  if (isLoading) return <Text color="secondary">…</Text>;
  if (isError || !data) return <Text color="secondary">—</Text>;

  const tone =
    data.balance === 0
      ? styles.balanceZero
      : data.balance < 0
        ? styles.balanceNegative
        : styles.balancePositive;

  return (
    <Text className={`${styles.balanceCell} ${tone}`} qa={`wallet-balance-${walletId}`}>
      {formatKopecks(data.balance, currency)}
    </Text>
  );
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
  const isMobile = useMediaQuery(MEDIA_MOBILE);
  const walletsQuery = useWalletsQuery(paging.params);
  const legalEntityNames = useLegalEntityNameMap(
    (walletsQuery.data?.items ?? [])
      .map((wallet) => wallet.legalEntityId)
      .filter((id): id is number => id !== null),
  );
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

  const hasInactive = walletsQuery.data?.items.some((wallet) => !wallet.isActive) ?? false;
  const statusColumn: TableColumnConfig<Wallet> = {
    id: 'status',
    name: 'Статус',
    template: (wallet) =>
      wallet.isActive ? null : (
        <Label size="xs" theme="normal" qa={`wallet-inactive-${wallet.id}`}>
          Архив
        </Label>
      ),
  };
  const columns: TableColumnConfig<Wallet>[] = [
    {
      id: 'name',
      name: 'Название',
      template: (wallet) => {
        const name = wallet.name.trim();
        const hasName = name !== '';
        return (
          <Flex alignItems="center" gap="2" className={styles.walletNameCell}>
            <Icon
              data={wallet.currency === 'RUB' ? CreditCard : WalletIcon}
              size={18}
              className={currencyIconClass(wallet.currency)}
            />
            <Text
              variant="body-1"
              ellipsis
              color={hasName ? undefined : 'secondary'}
              className={hasName ? styles.walletName : styles.walletNameEmpty}
              qa={`wallet-name-${wallet.id}`}
            >
              {hasName ? name : 'Без названия'}
            </Text>
          </Flex>
        );
      },
    },
    {
      id: 'currency',
      name: 'Валюта',
      template: (wallet) => (
        <Label
          size="xs"
          theme={currencyTheme(wallet.currency)}
          qa={`wallet-currency-${wallet.id}`}
        >
          {wallet.currency}
        </Label>
      ),
    },
    {
      id: 'legalEntityId',
      name: 'Юрлицо',
      template: (wallet) => (
        <LegalEntityName
          legalEntityId={wallet.legalEntityId}
          name={
            wallet.legalEntityId === null
              ? null
              : legalEntityNames.get(wallet.legalEntityId)
          }
        />
      ),
    },
    ...(hasInactive ? [statusColumn] : []),
    {
      id: 'balance',
      name: 'Баланс',
      align: 'end',
      template: (wallet) => <WalletBalanceCell walletId={wallet.id} currency={wallet.currency} />,
    },
    {
      id: 'actions',
      name: '',
      align: 'end',
      template: (wallet) => (
        <Flex
          justifyContent="end"
          className={styles.rowActions}
          qa={`wallet-actions-${wallet.id}`}
          onClick={(event) => event.stopPropagation()}
        >
          <RowActions
            wallet={wallet}
            onEdit={setEditing}
            onDelete={setDeleting}
            onToggleActive={handleToggleActive}
          />
        </Flex>
      ),
    },
  ];

  const visibleColumns = isMobile
    ? columns.filter((column) => column.id !== 'legalEntityId' && column.id !== 'status')
    : columns;

  let content: ReactNode;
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
        title="Кошельков нет"
        description="Создайте первый кошелёк, чтобы учитывать операции"
        action={
          <Button view="action" onClick={() => setCreating(true)} qa="wallet-empty-create">
            <Plus width={16} height={16} aria-hidden />
            Создать
          </Button>
        }
      />
    );
  } else {
    const { items, total } = walletsQuery.data;
    content = (
      <>
        <div className={styles.tableScroll}>
          <Table
            columns={visibleColumns}
            data={items}
            qa="wallets-table"
            width="max"
            wordWrap
            className={styles.table}
            onRowClick={(wallet) => navigateToWallet(wallet.id)}
            getRowDescriptor={(wallet) => ({
              id: String(wallet.id),
              classNames: [styles.tableRow],
              interactive: true,
            })}
          />
        </div>
        <Flex
          className={styles.footer}
          justifyContent="space-between"
          alignItems="center"
          gap="4"
          wrap
        >
          <Text color="secondary">Найдено: {formatWalletCount(total)}</Text>
          <Pagination
            page={paging.page}
            pageSize={paging.perPage}
            total={total}
            pageSizeOptions={PAGE_SIZE_OPTIONS}
            onUpdate={paging.onPageChange}
            size="m"
          />
        </Flex>
      </>
    );
  }

  return (
    <div className={styles.page}>
      <div className={styles.header}>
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
      </div>
      <div className={styles.summary}>
        <WalletsSummary />
      </div>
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
