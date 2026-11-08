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
import { Dialog, Select, Text, TextInput } from '@gravity-ui/uikit';
import { kopecksToRubles, parseRublesInput } from '../../../shared/lib/money';
import { notifyError, notifySuccess } from '../../../shared/lib/toasts';
import { MoneyInput } from '../../../shared/ui';
import type { Fund } from '../../../entities/fund';
import { useAllLegalEntitiesQuery } from '../../legal-entity/api/legal-entity-api';
import { useWalletsQuery } from '../../wallets/api/wallet-api';
import { useCreateFundMutation, useUpdateFundMutation } from '../api/fund-api';

export interface FundFormModalProps {
  open: boolean;
  fund?: Fund | null;
  onClose: () => void;
}

export function FundFormModal({ open, fund, onClose }: FundFormModalProps) {
  const isEdit = fund !== null && fund !== undefined;
  const walletsQuery = useWalletsQuery({ page: 1, perPage: 200 }, { enabled: open });
  const legalEntitiesQuery = useAllLegalEntitiesQuery(open);
  const createMutation = useCreateFundMutation();
  const updateMutation = useUpdateFundMutation();

  const [name, setName] = useState(fund?.name ?? '');
  const [description, setDescription] = useState(fund?.description ?? '');
  const [targetAmount, setTargetAmount] = useState(
    fund?.targetAmount === null || fund?.targetAmount === undefined
      ? ''
      : kopecksToRubles(fund.targetAmount).toFixed(2).replace('.', ','),
  );
  const [walletId, setWalletId] = useState(fund?.walletId ? String(fund.walletId) : '');
  const [legalEntityId, setLegalEntityId] = useState(
    fund?.legalEntityId ? String(fund.legalEntityId) : '',
  );
  const [sortOrder, setSortOrder] = useState(String(fund?.sortOrder ?? 0));
  const [error, setError] = useState<string | null>(null);

  const submit = (): void => {
    const trimmedName = name.trim();

    if (trimmedName === '') {
      setError('Укажите название фонда');
      return;
    }

    let target: number | null = null;
    if (targetAmount.trim() !== '') {
      target = parseRublesInput(targetAmount);
      if (target === null || target < 0) {
        setError('Целевая сумма должна быть неотрицательной');
        return;
      }
    }

    const payload = {
      name: trimmedName,
      description: description.trim() === '' ? null : description.trim(),
      targetAmount: target,
      walletId: walletId === '' ? null : Number(walletId),
      legalEntityId: legalEntityId === '' ? null : Number(legalEntityId),
      sortOrder: Number(sortOrder) || 0,
    };

    const onSuccess = (): void => {
      notifySuccess(isEdit ? 'Фонд обновлён' : 'Фонд создан');
      onClose();
    };
    const onError = (mutationError: Error): void => {
      setError(mutationError.message);
      notifyError('Не удалось сохранить фонд', mutationError.message);
    };

    if (isEdit && fund) {
      updateMutation.mutate({ id: fund.id, payload }, { onSuccess, onError });
      return;
    }

    createMutation.mutate(payload, { onSuccess, onError });
  };

  const pending = createMutation.isPending || updateMutation.isPending;

  return (
    <Dialog open={open} onClose={onClose} size="s" aria-label="Фонд">
      <Dialog.Header caption={isEdit ? 'Редактировать фонд' : 'Новый фонд'} />
      <Dialog.Body>
        <div style={{ display: 'grid', gap: 12 }}>
          <TextInput
            label="Название"
            value={name}
            onUpdate={setName}
            qa="fund-name"
            autoFocus
          />
          <TextInput
            label="Описание"
            value={description}
            onUpdate={setDescription}
            qa="fund-description"
          />
          <MoneyInput
            label="Целевая сумма (необязательно)"
            value={targetAmount}
            onUpdate={setTargetAmount}
            qa="fund-target-amount"
          />
          <Select
            label="Кошелёк (валюта фонда)"
            placeholder="Базовая валюта"
            value={walletId === '' ? [] : [walletId]}
            options={[
              { value: '', content: 'Базовая валюта' },
              ...(walletsQuery.data?.items ?? []).map((wallet) => ({
                value: String(wallet.id),
                content: `${wallet.name} · ${wallet.currency}`,
              })),
            ]}
            filterable
            onUpdate={(value) => setWalletId(value[0] ?? '')}
            width="max"
            qa="fund-wallet"
          />
          <Select
            label="Юрлицо"
            placeholder="Не указано"
            value={legalEntityId === '' ? [] : [legalEntityId]}
            options={[
              { value: '', content: 'Не указано' },
              ...(legalEntitiesQuery.data ?? []).map((entity) => ({
                value: String(entity.id),
                content: entity.name,
              })),
            ]}
            filterable
            onUpdate={(value) => setLegalEntityId(value[0] ?? '')}
            width="max"
            qa="fund-legal-entity"
          />
          <TextInput
            label="Порядок сортировки"
            value={sortOrder}
            onUpdate={setSortOrder}
            qa="fund-sort-order"
          />
          {error !== null ? <Text color="danger">{error}</Text> : null}
          <Text color="secondary">
            Фонд не двигает деньги между кошельками — он только закрепляет часть остатка.
          </Text>
        </div>
      </Dialog.Body>
      <Dialog.Footer
        onClickButtonCancel={onClose}
        onClickButtonApply={submit}
        textButtonApply={isEdit ? 'Сохранить' : 'Создать'}
        textButtonCancel="Отмена"
        loading={pending}
      />
    </Dialog>
  );
}
