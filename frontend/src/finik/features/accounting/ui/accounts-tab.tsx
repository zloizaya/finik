'use client';

import type { Account } from '../../../entities/accounting';
import { errorToMessage } from '../../../shared/lib/form';
import { ErrorState, SectionLoader } from '../../../shared/ui';
import { useAccountsQuery } from '../api/accounting-api';
import { AccountingEmpty } from './accounting-empty';
import { AccountsTable } from './accounts-table';

export interface AccountsTabProps {
  canUpdate: boolean;
  canDelete: boolean;
  onEdit: (account: Account) => void;
  onDelete: (account: Account) => void;
}

/** Вкладка «План счетов». */
export function AccountsTab({ canUpdate, canDelete, onEdit, onDelete }: AccountsTabProps) {
  const query = useAccountsQuery();

  if (query.isLoading) return <SectionLoader />;
  if (query.isError) return <ErrorState message={errorToMessage(query.error)} onRetry={() => void query.refetch()} />;

  const accounts = query.data ?? [];
  if (accounts.length === 0) {
    return <AccountingEmpty title="План счетов пуст" description="Добавьте первый счёт, чтобы начать вести учёт." />;
  }

  return (
    <AccountsTable
      accounts={accounts}
      canUpdate={canUpdate}
      canDelete={canDelete}
      onEdit={onEdit}
      onDelete={onDelete}
    />
  );
}
