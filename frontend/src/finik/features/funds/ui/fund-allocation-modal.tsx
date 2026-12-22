'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useState } from 'react';
import { Flex, SegmentedRadioGroup, Text, TextArea } from '@gravity-ui/uikit';
import { Dialog } from '@/finik/shared/ui/app-dialog';
import { DatePicker } from '@gravity-ui/date-components';
import type { DateTime } from '@gravity-ui/date-utils';
import { UI_DATE_FORMAT, fromApiDate, toApiDate, today } from '../../../shared/lib/date';
import { asKopecks, formatKopecks, parseRublesInput } from '../../../shared/lib/money';
import { notifyError, notifySuccess } from '../../../shared/lib/toasts';
import { ConfirmDialog, MoneyInput } from '../../../shared/ui';
import type { Fund } from '../../../entities/fund';
import { useAllocateFundMutation } from '../api/fund-api';
import styles from './fund-modals.module.css';

export type AllocationMode = 'deposit' | 'withdraw';

export interface FundAllocationModalProps {
  open: boolean;
  fund: Fund;
  mode: AllocationMode;
  onClose: () => void;
}

export function FundAllocationModal({ open, fund, mode, onClose }: FundAllocationModalProps) {
  const mutation = useAllocateFundMutation();
  const [currentMode, setCurrentMode] = useState<AllocationMode>(mode);
  const [amount, setAmount] = useState('');
  const [date, setDate] = useState(today());
  const [description, setDescription] = useState('');
  const [touched, setTouched] = useState(false);
  const [serverError, setServerError] = useState<string | null>(null);
  const [confirmOpen, setConfirmOpen] = useState(false);

  const parsedAmount = amount.trim() === '' ? null : parseRublesInput(amount);
  let amountError: string | undefined;
  if (parsedAmount === null || parsedAmount <= 0) {
    amountError = 'Укажите сумму больше нуля';
  } else if (currentMode === 'withdraw' && parsedAmount > fund.balance) {
    amountError = `Сумма изъятия превышает остаток фонда (${formatKopecks(fund.balance)})`;
  }

  const invalid = amountError !== undefined || !/^\d{4}-\d{2}-\d{2}$/.test(date);
  const pending = mutation.isPending;
  const isWithdraw = currentMode === 'withdraw';
  const dateValue = fromApiDate(date);

  const execute = (): void => {
    if (parsedAmount === null || invalid) return;
    setServerError(null);
    mutation.mutate(
      {
        fundId: fund.id,
        payload: {
          amount: isWithdraw ? -Math.abs(parsedAmount) : Math.abs(parsedAmount),
          date,
          description: description.trim() === '' ? undefined : description.trim(),
        },
      },
      {
        onSuccess: () => {
          notifySuccess(isWithdraw ? 'Средства изъяты' : 'Фонд пополнен');
          setConfirmOpen(false);
          onClose();
        },
        onError: (error) => {
          setConfirmOpen(false);
          setServerError(error.message);
          notifyError('Не удалось выполнить операцию', error.message);
        },
      },
    );
  };

  const submit = (): void => {
    setTouched(true);
    if (invalid || pending) return;
    if (isWithdraw) {
      setConfirmOpen(true);
      return;
    }
    execute();
  };

  return (
    <>
      <Dialog
        open={open}
        onClose={() => {
          if (!pending) onClose();
        }}
        size="s"
        className={styles.dialog}
        aria-label={isWithdraw ? 'Изъять из фонда' : 'Пополнить фонд'}
        qa="fund-allocation-dialog"
      >
        <Dialog.Header
          caption={isWithdraw ? 'Изъять из фонда' : 'Пополнить фонд'}
        />
        <Dialog.Body>
          <div className={styles.form}>
            <div className={styles.balanceBox}>
              <Flex justifyContent="space-between" alignItems="baseline" gap="2">
                <Text color="secondary">Остаток фонда</Text>
                <Text variant="subheader-2" className={styles.mono}>
                  {formatKopecks(fund.balance)}
                </Text>
              </Flex>
              <Text variant="caption-2" color="secondary">
                {fund.name}
              </Text>
            </div>

            <SegmentedRadioGroup
              value={currentMode}
              onUpdate={(value) => {
                setCurrentMode(value as AllocationMode);
                setTouched(false);
              }}
              width="max"
              qa="fund-allocation-mode"
            >
              <SegmentedRadioGroup.Option value="deposit">Пополнить</SegmentedRadioGroup.Option>
              <SegmentedRadioGroup.Option value="withdraw">Изъять</SegmentedRadioGroup.Option>
            </SegmentedRadioGroup>

            <MoneyInput
              label="Сумма"
              value={amount}
              onUpdate={setAmount}
              onBlur={() => setTouched(true)}
              validationState={touched && amountError ? 'invalid' : undefined}
              errorMessage={touched ? amountError : undefined}
              autoFocus
              qa="fund-allocation-amount"
            />

            <DatePicker
              label="Дата операции"
              value={dateValue}
              onUpdate={(value: DateTime | null) => {
                if (value && value.isValid()) setDate(toApiDate(value));
              }}
              format={UI_DATE_FORMAT}
            />

            {isWithdraw && (
              <div className={styles.sourceWallet}>
                <Text variant="caption-1" color="secondary">
                  Кошелёк-источник
                </Text>
                <Text>{fund.walletName ?? 'Кошелёк фонда не указан'}</Text>
                <Text variant="caption-2" color="hint">
                  Изъятие уменьшает закреплённую за фондом сумму, но не создаёт расход.
                </Text>
              </div>
            )}

            <div className={styles.field}>
              <Text variant="caption-1" color="secondary">
                Комментарий
              </Text>
              <TextArea
                value={description}
                onUpdate={setDescription}
                minRows={2}
                maxRows={3}
                placeholder="Необязательно"
                qa="fund-allocation-description"
              />
            </div>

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
          textButtonApply={isWithdraw ? 'Изъять' : 'Пополнить'}
          loading={pending}
          propsButtonApply={{
            view: isWithdraw ? 'outlined-danger' : 'action',
            disabled: invalid || pending,
          }}
        />
      </Dialog>

      <ConfirmDialog
        open={confirmOpen}
        title="Изъять средства из фонда?"
        message={`Из фонда «${fund.name}» будет изъято ${formatKopecks(
          asKopecks(Math.abs(parsedAmount ?? 0)),
          fund.currency,
        )}. Остаток фонда уменьшится, но расход в операциях не появится.`}
        confirmLabel="Изъять"
        cancelLabel="Отмена"
        danger
        loading={pending}
        onConfirm={execute}
        onClose={() => {
          if (!pending) setConfirmOpen(false);
        }}
      />
    </>
  );
}
