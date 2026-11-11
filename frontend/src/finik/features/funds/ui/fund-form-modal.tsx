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
import { Button, Dialog, Flex, Icon, Select, Text, TextArea, TextInput, Tooltip } from '@gravity-ui/uikit';
import { ChevronDown, ChevronUp, CircleInfo } from '@gravity-ui/icons';
import { kopecksToRubles, parseRublesInput, type Kopecks } from '../../../shared/lib/money';
import { notifyError, notifySuccess } from '../../../shared/lib/toasts';
import { MoneyInput } from '../../../shared/ui';
import type { Fund } from '../../../entities/fund';
import { useAllLegalEntitiesQuery } from '../../legal-entity/api/legal-entity-api';
import { useWalletsQuery } from '../../wallets/api/wallet-api';
import { useCreateFundMutation, useUpdateFundMutation } from '../api/fund-api';
import styles from './fund-form-modal.module.css';

function groupThousands(value: string): string {
  const [integer, decimals] = value.split(',');
  const grouped = integer.replace(/\B(?=(\d{3})+(?!\d))/g, ' ');
  return decimals === undefined ? grouped : `${grouped},${decimals.slice(0, 2)}`;
}

function formatAmountInput(value: string): string {
  const cleaned = value.replace(/[^\d,.]/g, '').replace('.', ',');
  return groupThousands(cleaned);
}

function amountFromKopecks(value: Kopecks): string {
  return groupThousands(kopecksToRubles(value).toFixed(2).replace('.', ','));
}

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
      : amountFromKopecks(fund.targetAmount),
  );
  const [walletId, setWalletId] = useState(fund?.walletId ? String(fund.walletId) : '');
  const [legalEntityId, setLegalEntityId] = useState(
    fund?.legalEntityId ? String(fund.legalEntityId) : '',
  );
  const [sortOrder, setSortOrder] = useState(String(fund?.sortOrder ?? 0));
  const [error, setError] = useState<string | null>(null);
  const [advancedOpen, setAdvancedOpen] = useState(false);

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
    <Dialog open={open} onClose={onClose} size="m" aria-label="Фонд" className={styles.dialog}>
      <Dialog.Header
        caption={
          <Flex alignItems="center" gap="1">
            <Text variant="header-2">{isEdit ? 'Редактировать фонд' : 'Новый фонд'}</Text>
            <Tooltip content="Фонд не двигает деньги между кошельками — он только закрепляет часть остатка.">
              <button type="button" className={styles.infoButton} aria-label="Что такое фонд">
                <Icon data={CircleInfo} size={16} />
              </button>
            </Tooltip>
          </Flex>
        }
      />
      <Dialog.Body>
        <div className={styles.form}>
          <TextInput
            label="Название"
            size="l"
            value={name}
            onUpdate={setName}
            qa="fund-name"
            autoFocus
          />
          <div className={styles.field}>
            <Text variant="caption-1" color="secondary">Описание</Text>
            <TextArea
              placeholder="Например, подушка безопасности на 6 месяцев"
              minRows={2}
              maxRows={4}
              value={description}
              onUpdate={setDescription}
              qa="fund-description"
            />
          </div>
          <MoneyInput
            label="Целевая сумма"
            placeholder="0,00"
            value={targetAmount}
            onUpdate={(value) => setTargetAmount(formatAmountInput(value))}
            qa="fund-target-amount"
          />
          <Select
            label="Кошелёк"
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
          <Button
            view="flat"
            size="s"
            onClick={() => setAdvancedOpen((value) => !value)}
            qa="fund-advanced-toggle"
          >
            {advancedOpen ? <ChevronUp width={16} height={16} /> : <ChevronDown width={16} height={16} />}
            {advancedOpen ? 'Скрыть дополнительно' : 'Дополнительно'}
          </Button>
          {advancedOpen ? (
            <TextInput
              label="Порядок сортировки"
              type="number"
              value={sortOrder}
              onUpdate={setSortOrder}
              qa="fund-sort-order"
            />
          ) : null}
          {error !== null ? <Text color="danger">{error}</Text> : null}
        </div>
      </Dialog.Body>
      <Dialog.Footer
        onClickButtonCancel={onClose}
        onClickButtonApply={submit}
        textButtonApply={isEdit ? 'Сохранить' : 'Создать'}
        textButtonCancel="Отмена"
        loading={pending}
        propsButtonApply={{ qa: 'fund-submit', disabled: name.trim() === '' }}
      />
    </Dialog>
  );
}
