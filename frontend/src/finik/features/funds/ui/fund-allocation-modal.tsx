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
import { Dialog, SegmentedRadioGroup, Text, TextInput } from '@gravity-ui/uikit';
import { DatePicker } from '@gravity-ui/date-components';
import type { DateTime } from '@gravity-ui/date-utils';
import {
  UI_DATE_FORMAT,
  fromApiDate,
  toApiDate,
  today,
} from '../../../shared/lib/date';
import { formatKopecks, parseRublesInput } from '../../../shared/lib/money';
import { notifyError, notifySuccess } from '../../../shared/lib/toasts';
import { MoneyInput } from '../../../shared/ui';
import type { Fund } from '../../../entities/fund';
import { useAllocateFundMutation } from '../api/fund-api';

export type AllocationMode = 'deposit' | 'withdraw';

export interface FundAllocationModalProps {
  open: boolean;
  fund: Fund | null;
  mode: AllocationMode;
  onClose: () => void;
}

export function FundAllocationModal({ open, fund, mode, onClose }: FundAllocationModalProps) {
  const mutation = useAllocateFundMutation();
  const [currentMode, setCurrentMode] = useState<AllocationMode>(mode);
  const [amount, setAmount] = useState('');
  const [date, setDate] = useState(today());
  const [description, setDescription] = useState('');
  const [error, setError] = useState<string | null>(null);

  const submit = (): void => {
    if (!fund) return;

    const kopecks = parseRublesInput(amount);
    if (kopecks === null || kopecks <= 0) {
      setError('Введите сумму больше нуля');
      return;
    }

    if (currentMode === 'withdraw' && kopecks > fund.balance) {
      setError(`Нельзя изъять больше остатка фонда (${formatKopecks(fund.balance)})`);
      return;
    }

    mutation.mutate(
      {
        fundId: fund.id,
        payload: {
          amount: currentMode === 'withdraw' ? -kopecks : kopecks,
          date,
          description: description.trim() === '' ? null : description.trim(),
        },
      },
      {
        onSuccess: () => {
          notifySuccess(currentMode === 'withdraw' ? 'Средства изъяты' : 'Фонд пополнен');
          onClose();
        },
        onError: (mutationError) => {
          setError(mutationError.message);
          notifyError('Не удалось изменить фонд', mutationError.message);
        },
      },
    );
  };

  return (
    <Dialog open={open} onClose={onClose} size="s" aria-label="Пополнить или изъять">
      <Dialog.Header caption={fund ? `Фонд «${fund.name}»` : 'Фонд'} />
      <Dialog.Body>
        <div style={{ display: 'grid', gap: 12 }}>
          <Text color="secondary">Остаток фонда: {fund ? formatKopecks(fund.balance) : '—'}</Text>
          <SegmentedRadioGroup
            value={currentMode}
            onUpdate={(value) => setCurrentMode(value as AllocationMode)}
            qa="fund-allocation-mode"
          >
            <SegmentedRadioGroup.Option value="deposit">Пополнить</SegmentedRadioGroup.Option>
            <SegmentedRadioGroup.Option value="withdraw">Изъять</SegmentedRadioGroup.Option>
          </SegmentedRadioGroup>
          <MoneyInput
            label="Сумма"
            value={amount}
            onUpdate={setAmount}
            qa="fund-allocation-amount"
          />
          <DatePicker
            label="Дата"
            value={fromApiDate(date)}
            format={UI_DATE_FORMAT}
            onUpdate={(value: DateTime | null) => {
              if (value !== null) setDate(toApiDate(value));
            }}
          />
          <TextInput
            label="Комментарий"
            value={description}
            onUpdate={setDescription}
            qa="fund-allocation-description"
          />
          {error !== null ? <Text color="danger">{error}</Text> : null}
        </div>
      </Dialog.Body>
      <Dialog.Footer
        onClickButtonCancel={onClose}
        onClickButtonApply={submit}
        textButtonApply={currentMode === 'withdraw' ? 'Изъять' : 'Пополнить'}
        textButtonCancel="Отмена"
        loading={mutation.isPending}
      />
    </Dialog>
  );
}
