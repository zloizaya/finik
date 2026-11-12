'use client';

import { ApiError } from '../../../shared/api/http-client';
import { errorToMessage } from '../../../shared/lib/form';
import { notifyConflict, notifyError, notifySuccess } from '../../../shared/lib/toasts';
import { ConfirmDialog } from '../../../shared/ui';
import type { Account } from '../../../entities/accounting';
import { useDeleteAccountMutation } from '../api/accounting-api';

export interface DeleteAccountDialogProps {
  account: Account | null;
  onClose: () => void;
}

/** Подтверждение удаления счёта. */
export function DeleteAccountDialog({ account, onClose }: DeleteAccountDialogProps) {
  const deleteMutation = useDeleteAccountMutation();

  const confirmDelete = async () => {
    if (!account) return;
    try {
      await deleteMutation.mutateAsync(account.id);
      notifySuccess('Счёт удалён', account.code);
      onClose();
    } catch (error) {
      if (error instanceof ApiError && error.status === 409) notifyConflict(error.message);
      else notifyError('Не удалось удалить счёт', errorToMessage(error));
    }
  };

  return (
    <ConfirmDialog
      open={account !== null}
      title="Удалить счёт?"
      message={<>Счёт {account?.code ?? ''} будет удалён, если не используется в проводках и правилах.</>}
      confirmLabel="Удалить"
      danger
      loading={deleteMutation.isPending}
      onConfirm={() => void confirmDelete()}
      onClose={onClose}
    />
  );
}
