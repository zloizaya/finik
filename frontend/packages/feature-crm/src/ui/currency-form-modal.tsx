'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

/* eslint-disable react-hooks/set-state-in-effect -- форма сбрасывается при открытии модалки/загрузке данных */

import { useEffect, useState } from 'react';
import { Checkbox, Select, TextInput } from '@gravity-ui/uikit';
import { Dialog } from '@/finik/shared/ui/app-dialog';
import type { Currency } from '@/finik/entities/currency';
import { errorToMessage } from '@/finik/shared/lib/form';
import { notifyError, notifySuccess } from '@/finik/shared/lib/toasts';
import { useCreateCurrencyMutation, useUpdateCurrencyMutation } from '@/finik/features/currency/api/currencies-api';
import styles from '@/finik/shared/ui/crm-dictionaries.module.css';

export function CurrencyFormModal({
  open,
  currency,
  onClose,
}: {
  open: boolean;
  currency: Currency | null;
  onClose: () => void;
}) {
  const createMutation = useCreateCurrencyMutation();
  const updateMutation = useUpdateCurrencyMutation();
  const [code, setCode] = useState('');
  const [name, setName] = useState('');
  const [symbol, setSymbol] = useState('');
  const [minorUnits, setMinorUnits] = useState('2');
  const [isActive, setIsActive] = useState(true);

  useEffect(() => {
    if (!open) return;
    setCode(currency?.code ?? '');
    setName(currency?.name ?? '');
    setSymbol(currency?.symbol ?? '');
    setMinorUnits(String(currency?.minorUnits ?? 2));
    setIsActive(currency?.isActive ?? true);
  }, [open, currency]);

  const save = async () => {
    const units = Number(minorUnits);
    if (name.trim() === '' || code.trim().length !== 3 || !Number.isInteger(units)) return;
    try {
      if (currency) {
        await updateMutation.mutateAsync({
          code: currency.code,
          payload: { name: name.trim(), symbol: symbol === '' ? null : symbol, minorUnits: units, isActive },
        });
        notifySuccess('Валюта обновлена', currency.code);
      } else {
        await createMutation.mutateAsync({
          code: code.trim().toUpperCase(),
          name: name.trim(),
          symbol: symbol === '' ? null : symbol,
          minorUnits: units,
          isActive,
        });
        notifySuccess('Валюта создана', code.trim().toUpperCase());
      }
      onClose();
    } catch (error) {
      notifyError('Не удалось сохранить валюту', errorToMessage(error));
    }
  };

  return (
    <Dialog open={open} onClose={onClose} size="s" qa="crm-currency-dialog">
      <Dialog.Header caption={currency ? `Валюта ${currency.code}` : 'Новая валюта'} />
      <Dialog.Body>
        <div className={styles.formGrid}>
          <TextInput
            label="Код ISO 4217"
            value={code}
            onUpdate={(value) => setCode(value.toUpperCase().slice(0, 3))}
            disabled={currency !== null}
            placeholder="USD"
            qa="crm-currency-code"
          />
          <TextInput label="Название" value={name} onUpdate={setName} qa="crm-currency-name" />
          <TextInput label="Символ" value={symbol} onUpdate={setSymbol} placeholder="$" qa="crm-currency-symbol" />
          <Select
            label="Знаков после запятой"
            width="max"
            value={[minorUnits]}
            onUpdate={(values) => setMinorUnits(values[0] ?? '2')}
            qa="crm-currency-minor-units"
          >
            <Select.Option value="0">0 — JPY</Select.Option>
            <Select.Option value="1">1</Select.Option>
            <Select.Option value="2">2 — RUB/USD/EUR</Select.Option>
            <Select.Option value="3">3 — KWD</Select.Option>
            <Select.Option value="4">4</Select.Option>
          </Select>
          <div className={styles.span2}>
            <Checkbox checked={isActive} onUpdate={setIsActive} content="Активная" qa="crm-currency-active" />
          </div>
          {currency ? (
            <div className={styles.span2}>
              <span className={styles.hint}>Код валюты изменить нельзя; удаление используемой валюты запрещено.</span>
            </div>
          ) : null}
        </div>
      </Dialog.Body>
      <Dialog.Footer
        onClickButtonCancel={onClose}
        textButtonCancel="Отмена"
        textButtonApply="Сохранить"
        onClickButtonApply={() => void save()}
        propsButtonApply={{
          loading: createMutation.isPending || updateMutation.isPending,
          disabled: name.trim() === '' || code.trim().length !== 3,
          qa: 'crm-currency-submit',
        }}
      />
    </Dialog>
  );
}
