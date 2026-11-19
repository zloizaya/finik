'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useMemo, useState } from 'react';
import {
  Button,
  Dialog,
  Flex,
  Icon,
  Select,
  Text,
  TextArea,
  TextInput,
  Tooltip,
} from '@gravity-ui/uikit';
import { CircleInfo } from '@gravity-ui/icons';
import { kopecksToRubles, parseRublesInput, type Kopecks } from '../../../shared/lib/money';
import { notifyError, notifySuccess } from '../../../shared/lib/toasts';
import { MoneyInput } from '../../../shared/ui';
import type { Fund } from '../../../entities/fund';
import { useAllLegalEntitiesQuery } from '../../legal-entity/api/legal-entity-api';
import { useWalletsQuery } from '../../wallets/api/wallet-api';
import {
  useCreateFundMutation,
  useUpdateFundMutation,
  type FundPayload,
} from '../api/fund-api';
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
  baseCurrency?: string;
  onClose: () => void;
}

interface FormErrors {
  name?: string;
  target?: string;
}

export function FundFormModal({ open, fund, baseCurrency, onClose }: FundFormModalProps) {
  const isEdit = fund !== null && fund !== undefined;
  const walletsQuery = useWalletsQuery({ page: 1, perPage: 200 }, { enabled: open });
  const legalEntitiesQuery = useAllLegalEntitiesQuery(open);
  const createMutation = useCreateFundMutation();
  const updateMutation = useUpdateFundMutation();

  const wallets = walletsQuery.data?.items ?? [];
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
  const [currency, setCurrency] = useState(
    fund?.currency ?? fund?.walletCurrency ?? baseCurrency ?? 'RUB',
  );
  const [touched, setTouched] = useState<{ name?: boolean; target?: boolean }>({});
  const [serverError, setServerError] = useState<string | null>(null);

  const pending = createMutation.isPending || updateMutation.isPending;

  const currencyOptions = useMemo(() => {
    const values = new Set<string>();
    for (const wallet of wallets) values.add(wallet.currency);
    if (baseCurrency) values.add(baseCurrency);
    if (fund?.currency) values.add(fund.currency);
    if (values.size === 0) values.add('RUB');
    return [...values].sort().map((value) => ({ value, content: value }));
  }, [wallets, baseCurrency, fund]);

  const walletOptions = useMemo(
    () =>
      wallets
        .filter((wallet) => wallet.currency === currency)
        .map((wallet) => ({
          value: String(wallet.id),
          content: `${wallet.name} · ${wallet.currency}`,
        })),
    [wallets, currency],
  );

  const errors: FormErrors = {};
  const trimmedName = name.trim();
  if (trimmedName === '') errors.name = 'Укажите название фонда';
  else if (trimmedName.length < 2) errors.name = 'Название должно содержать минимум 2 символа';
  else if (trimmedName.length > 80) errors.name = 'Название должно быть не длиннее 80 символов';

  const parsedTarget = targetAmount.trim() === '' ? null : parseRublesInput(targetAmount);
  if (targetAmount.trim() !== '' && (parsedTarget === null || parsedTarget <= 0)) {
    errors.target = 'Цель фонда должна быть больше нуля';
  }

  const hasErrors = Object.keys(errors).length > 0;

  const selectCurrency = (value: string) => {
    setCurrency(value);
    const selectedWallet = wallets.find((wallet) => String(wallet.id) === walletId);
    if (selectedWallet && selectedWallet.currency !== value) setWalletId('');
  };

  const selectWallet = (value: string) => {
    setWalletId(value);
    const selectedWallet = wallets.find((wallet) => String(wallet.id) === value);
    if (selectedWallet) setCurrency(selectedWallet.currency);
  };

  const submit = (): void => {
    setTouched({ name: true, target: true });
    if (hasErrors || pending) return;

    const payload: FundPayload = {
      name: trimmedName,
      description: description.trim() === '' ? null : description.trim(),
      targetAmount: parsedTarget,
      walletId: walletId === '' ? null : Number(walletId),
      legalEntityId: legalEntityId === '' ? null : Number(legalEntityId),
      sortOrder: fund?.sortOrder ?? 0,
    };

    const onSuccess = (): void => {
      notifySuccess(isEdit ? 'Фонд обновлён' : 'Фонд создан');
      onClose();
    };
    const onError = (mutationError: Error): void => {
      setServerError(mutationError.message);
      notifyError('Не удалось сохранить фонд', mutationError.message);
    };

    if (isEdit && fund) {
      updateMutation.mutate({ id: fund.id, payload }, { onSuccess, onError });
      return;
    }
    createMutation.mutate(payload, { onSuccess, onError });
  };

  return (
    <Dialog
      open={open}
      onClose={() => {
        if (!pending) onClose();
      }}
      size="m"
      aria-label={isEdit ? 'Редактировать фонд' : 'Новый фонд'}
      className={styles.dialog}
      qa="fund-form-dialog"
    >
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
          <div className={styles.field}>
            <TextInput
              label="Название"
              size="l"
              value={name}
              onUpdate={setName}
              onBlur={() => setTouched((current) => ({ ...current, name: true }))}
              validationState={touched.name && errors.name ? 'invalid' : undefined}
              errorMessage={touched.name ? errors.name : undefined}
              autoFocus
              qa="fund-name"
            />
          </div>

          <div className={styles.field}>
            <Text variant="caption-1" color="secondary">
              Описание и цель
            </Text>
            <TextArea
              placeholder="Например, подушка безопасности на 6 месяцев"
              minRows={2}
              maxRows={4}
              value={description}
              onUpdate={(value) => setDescription(value.slice(0, 500))}
              qa="fund-description"
            />
            <Text variant="caption-2" color="hint">
              {description.length}/500
            </Text>
          </div>

          <div className={styles.grid}>
            <MoneyInput
              label="Целевая сумма"
              placeholder="Необязательно"
              value={targetAmount}
              onUpdate={(value) => setTargetAmount(formatAmountInput(value))}
              onBlur={() => setTouched((current) => ({ ...current, target: true }))}
              validationState={touched.target && errors.target ? 'invalid' : undefined}
              errorMessage={touched.target ? errors.target : undefined}
              qa="fund-target-amount"
            />
            <Select
              label="Валюта"
              value={[currency]}
              options={currencyOptions}
              onUpdate={(values) => selectCurrency(values[0] ?? 'RUB')}
              width="max"
              qa="fund-currency"
            />
          </div>
          <Text variant="caption-2" color="hint">
            Валюта определяется кошельком. Без привязки к кошельку используется базовая валюта.
          </Text>

          <Select
            label="Кошелёк"
            placeholder={walletOptions.length === 0 ? 'Нет кошельков в этой валюте' : 'Базовая валюта'}
            value={walletId === '' ? [] : [walletId]}
            options={walletOptions}
            filterable
            onUpdate={(values) => selectWallet(values[0] ?? '')}
            width="max"
            disabled={walletOptions.length === 0}
            qa="fund-wallet"
          />

          <Select
            label="Юрлицо"
            placeholder="Все юрлица"
            value={legalEntityId === '' ? [] : [legalEntityId]}
            options={(legalEntitiesQuery.data ?? []).map((entity) => ({
              value: String(entity.id),
              content: entity.name,
            }))}
            filterable
            hasClear
            onUpdate={(values) => setLegalEntityId(values[0] ?? '')}
            width="max"
            qa="fund-legal-entity"
          />

          {serverError && (
            <Text color="danger" role="alert">
              {serverError}
            </Text>
          )}
        </div>
      </Dialog.Body>
      <Dialog.Footer
        onClickButtonCancel={() => {
          if (!pending) onClose();
        }}
        onClickButtonApply={submit}
        textButtonCancel="Отмена"
        textButtonApply={isEdit ? 'Сохранить' : 'Создать фонд'}
        loading={pending}
        propsButtonApply={{ disabled: hasErrors || pending }}
      />
    </Dialog>
  );
}
