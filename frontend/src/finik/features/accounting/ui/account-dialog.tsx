'use client';

import { useState } from 'react';
import { Checkbox, Select, TextInput } from '@gravity-ui/uikit';
import { Dialog } from '@/finik/shared/ui/app-dialog';
import { ACCOUNT_TYPE_LABELS, type Account, type AccountType } from '../../../entities/accounting';
import { errorToMessage } from '../../../shared/lib/form';
import { notifyError, notifySuccess } from '../../../shared/lib/toasts';
import { useCreateAccountMutation, useUpdateAccountMutation } from '../api/accounting-api';
import styles from './accounting-ui.module.css';

const EMPTY_ACCOUNT = {
  code: '',
  name: '',
  accountType: 'asset' as AccountType,
  isActive: true,
};

function accountToForm(account: Account | null) {
  return account
    ? { code: account.code, name: account.name, accountType: account.accountType, isActive: account.isActive }
    : EMPTY_ACCOUNT;
}

export interface AccountDialogProps {
  open: boolean;
  account: Account | null;
  onClose: () => void;
}

/** Диалог создания и редактирования счёта. */
export function AccountDialog({ open, account, onClose }: AccountDialogProps) {
  const createMutation = useCreateAccountMutation();
  const updateMutation = useUpdateAccountMutation();
  const [form, setForm] = useState(() => accountToForm(account));

  const save = async () => {
    if (form.code.trim() === '' || form.name.trim() === '') return;
    try {
      if (account) {
        await updateMutation.mutateAsync({ id: account.id, payload: form });
        notifySuccess('Счёт обновлён', form.code);
      } else {
        await createMutation.mutateAsync(form);
        notifySuccess('Счёт создан', form.code);
      }
      onClose();
    } catch (error) {
      notifyError('Не удалось сохранить счёт', errorToMessage(error));
    }
  };

  return (
    <Dialog open={open} onClose={onClose} size="s" qa="accounting-account-dialog">
      <Dialog.Header caption={account ? 'Изменить счёт' : 'Новый счёт'} />
      <Dialog.Body>
        <div className={styles.formGrid}>
          <TextInput label="Код" value={form.code} onUpdate={(value) => setForm({ ...form, code: value })} />
          <TextInput label="Название" value={form.name} onUpdate={(value) => setForm({ ...form, name: value })} />
          <Select
            label="Тип"
            width="max"
            value={[form.accountType]}
            onUpdate={(values) => setForm({ ...form, accountType: (values[0] as AccountType) ?? 'asset' })}
          >
            {(Object.keys(ACCOUNT_TYPE_LABELS) as AccountType[]).map((type) => (
              <Select.Option key={type} value={type}>
                {ACCOUNT_TYPE_LABELS[type]}
              </Select.Option>
            ))}
          </Select>
          <Checkbox
            checked={form.isActive}
            onUpdate={(checked) => setForm({ ...form, isActive: checked })}
            content="Активный"
          />
        </div>
      </Dialog.Body>
      <Dialog.Footer
        onClickButtonCancel={onClose}
        textButtonCancel="Отмена"
        textButtonApply="Сохранить"
        onClickButtonApply={() => void save()}
        propsButtonApply={{ loading: createMutation.isPending || updateMutation.isPending }}
      />
    </Dialog>
  );
}
