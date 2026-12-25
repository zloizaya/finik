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

import { useCallback, useEffect, useMemo, useRef } from 'react';
import { useForm, useWatch } from 'react-hook-form';
import { standardSchemaResolver } from '@hookform/resolvers/standard-schema';
import type { UseFormSetError } from 'react-hook-form';
import { z } from 'zod';
import { Button, Select, TextInput } from '@gravity-ui/uikit';
import { Dialog } from '@/finik/shared/ui/app-dialog';
import { DatePicker } from '@gravity-ui/date-components';
import { ApiError } from '../../../shared/api/http-client';
import { asKopecks, kopecksToRubles, parseRublesInput } from '../../../shared/lib/money';
import { fromApiDate, toApiDate, today } from '../../../shared/lib/date';
import { applyServerErrors } from '../../../shared/lib/form';
import { notifyError, notifySuccess } from '../../../shared/lib/toasts';
import { MoneyInput } from '../../../shared/ui';
import { useCreateTransferMutation } from '../api/transaction-api';
import type { CreateTransferPayload } from '../api/transaction-api';
import { useWalletsQuery } from '../../wallets/api/wallet-api';
import { useCurrencyConversionQuery } from '../../currency/api/currency-api';
import { MoneyWithBase } from '../../currency/ui/money-with-base';
import styles from './transfer-form-modal.module.css';

const MAX_DESCRIPTION_LENGTH = 500;
const AMOUNT_HINT = 'Введите сумму в рублях, например 1500 или 1500,50';
const TO_AMOUNT_HINT = 'Укажите сумму зачисления в валюте кошелька получателя';
const RATE_HINT = 'Укажите курс, например 92,50 за 1 единицу исходной валюты';

const transferSchema = z
  .object({
    fromWalletId: z.string().min(1, 'Выберите кошелёк списания'),
    toWalletId: z.string().min(1, 'Выберите кошелёк зачисления'),
    amount: z
      .string()
      .trim()
      .min(1, 'Введите сумму')
      .refine((value) => parseRublesInput(value) !== null, AMOUNT_HINT),
    date: z.string().min(1, 'Укажите дату'),
    toAmount: z.string(),
    rate: z.string(),
    description: z
      .string()
      .max(MAX_DESCRIPTION_LENGTH, `Не больше ${MAX_DESCRIPTION_LENGTH} символов`),
  })
  .refine((values) => values.fromWalletId !== values.toWalletId, {
    message: 'Кошелёк списания и кошелёк зачисления должны различаться',
    path: ['toWalletId'],
  });

type TransferFormValues = z.infer<typeof transferSchema>;

/** Свежие значения формы по умолчанию (используются и при useForm, и при открытии диалога). */
function makeDefaultValues(): TransferFormValues {
  return {
    fromWalletId: '',
    toWalletId: '',
    amount: '',
    toAmount: '',
    rate: '',
    date: today(),
    description: '',
  };
}

/** Минорные единицы → строка поля ввода: 925000 -> "9250,00". */
function kopecksToInput(kopecks: number): string {
  return kopecksToRubles(asKopecks(kopecks))
    .toFixed(2)
    .replace('.', ',');
}

/** Applies 422 error_data; falls back to the toWalletId field (e.g. transfer to the same wallet). */
function reportSubmitError(error: unknown, setError: UseFormSetError<TransferFormValues>): void {
  if (error instanceof ApiError && error.isValidationError) {
    applyServerErrors(error, setError);
    if (Object.keys(error.errorData ?? {}).length === 0) {
      setError('toWalletId', { type: 'server', message: error.message });
    }
    return;
  }
  notifyError('Не удалось создать перевод', error instanceof Error ? error.message : undefined);
}

export interface TransferFormModalProps {
  open: boolean;
  onClose: () => void;
}

/** Transfer dialog: POST /transactions/transfer — creates a transfer group (two rows). */
export function TransferFormModal({ open, onClose }: TransferFormModalProps) {
  const walletsQuery = useWalletsQuery(undefined, { enabled: open });
  const createTransferMutation = useCreateTransferMutation();

  const form = useForm<TransferFormValues>({
    resolver: standardSchemaResolver(transferSchema),
    defaultValues: makeDefaultValues(),
  });

  // зеркало defaultValues: form.formState.defaultValues читается из снапшота
  // и устаревает в пределах одного тика (два applyAutoValue подряд)
  const defaultValuesRef = useRef<TransferFormValues>(makeDefaultValues());

  useEffect(() => {
    if (!open) return;
    const defaults = makeDefaultValues();
    defaultValuesRef.current = defaults;
    form.reset(defaults);
  }, [open, form]);

  /** Подстановка авто-значения: валюта уже совпадает с default — поле не становится «ручным» (dirty=false). */
  const applyAutoValue = useCallback(
    (name: 'rate' | 'toAmount', value: string): void => {
      if (defaultValuesRef.current[name] === value && form.getValues(name) === value) return;
      defaultValuesRef.current = { ...defaultValuesRef.current, [name]: value };
      form.setValue(name, value, { shouldValidate: true });
      // сдвиг default вровень со значением — иначе resetDefaultValues откатил бы default
      form.resetDefaultValues({ ...defaultValuesRef.current });
    },
    [form],
  );

  /** Ручное правление поля: dirty=true отключает автозаполнение; очистка ('') сбрасывает флаг (TZ-5). */
  const setManualValue = useCallback(
    (name: 'rate' | 'toAmount', value: string): void => {
      if (value === '') {
        applyAutoValue(name, '');
        return;
      }
      form.setValue(name, value, { shouldValidate: true, shouldDirty: true });
    },
    [applyAutoValue, form],
  );

  // eslint-disable-next-line react-hooks/incompatible-library -- RHF watch() drives controlled Gravity inputs; useWatch migration is tracked separately.
  const fromWalletId = form.watch('fromWalletId');
  const toWalletId = form.watch('toWalletId');
  const date = form.watch('date');
  const amountValue = useWatch({ control: form.control, name: 'amount' });

  const wallets = useMemo(() => walletsQuery.data?.items ?? [], [walletsQuery.data]);
  const amountKopecks = useMemo(() => parseRublesInput(amountValue), [amountValue]);

  const walletOptions = useMemo(
    () => wallets.map((wallet) => ({ value: String(wallet.id), content: `${wallet.name} · ${wallet.currency}` })),
    [wallets],
  );

  const fromWallet = useMemo(
    () => wallets.find((wallet) => String(wallet.id) === fromWalletId) ?? null,
    [wallets, fromWalletId],
  );
  const toWallet = useMemo(
    () => wallets.find((wallet) => String(wallet.id) === toWalletId) ?? null,
    [wallets, toWalletId],
  );
  const isCrossCurrency = Boolean(
    fromWallet && toWallet && fromWallet.id !== toWallet.id && fromWallet.currency !== toWallet.currency,
  );
  const conversionQuery = useCurrencyConversionQuery(
    isCrossCurrency ? fromWallet?.currency ?? null : null,
    isCrossCurrency ? toWallet?.currency ?? null : null,
    date || null,
  );
  const crossRate = conversionQuery.data?.conversion?.rate ?? null;

  const fillByRate = useCallback(() => {
    if (crossRate === null) return;
    // курс известен всегда, сумма зачисления — только если уже введена сумма списания;
    // кнопка сбрасывает «ручность» обоих полей (dirty=false → автозаполнение продолжает работать)
    if (amountKopecks !== null) {
      applyAutoValue('toAmount', kopecksToInput(Math.round((amountKopecks * crossRate) / 100)));
    }
    applyAutoValue('rate', kopecksToInput(crossRate));
  }, [crossRate, amountKopecks, applyAutoValue]);

  const rateValue = form.watch('rate');
  const rateDirty = form.formState.dirtyFields.rate === true;
  const toAmountDirty = form.formState.dirtyFields.toAmount === true;
  // курс для расчёта: ручной ввод приоритетнее биржевого (иначе toAmount рассинхронизируется с rate → 422)
  const effectiveRate = rateDirty ? parseRublesInput(rateValue) : crossRate;

  // автозаполнение курса и суммы зачисления; ручные значения (dirty) не перезаписываются
  useEffect(() => {
    if (!isCrossCurrency) {
      applyAutoValue('rate', '');
      applyAutoValue('toAmount', '');
      return;
    }
    if (!rateDirty) {
      // нет курса на дату — авто-значение (со старой даты) чистим, оставляем предупреждение
      applyAutoValue('rate', crossRate !== null ? kopecksToInput(crossRate) : '');
    }
    if (toAmountDirty) return;
    if (amountKopecks === null || effectiveRate === null) {
      applyAutoValue('toAmount', '');
      return;
    }
    applyAutoValue('toAmount', kopecksToInput(Math.round((amountKopecks * effectiveRate) / 100)));
  }, [isCrossCurrency, crossRate, amountKopecks, effectiveRate, rateDirty, toAmountDirty, applyAutoValue]);

  const submit = form.handleSubmit(async (values) => {
    const parsed = parseRublesInput(values.amount);
    if (parsed === null) {
      form.setError('amount', { type: 'manual', message: AMOUNT_HINT });
      return;
    }

    let toAmount: number | undefined;
    let rate: number | undefined;
    if (isCrossCurrency) {
      const parsedToAmount = parseRublesInput(values.toAmount);
      const parsedRate = parseRublesInput(values.rate);
      if (parsedToAmount === null || parsedToAmount <= 0) {
        form.setError('toAmount', { type: 'manual', message: TO_AMOUNT_HINT });
        return;
      }
      if (parsedRate === null || parsedRate <= 0) {
        form.setError('rate', { type: 'manual', message: RATE_HINT });
        return;
      }
      toAmount = asKopecks(parsedToAmount);
      rate = asKopecks(parsedRate);
    }
    // parseRublesInput already returns integer kopecks — no further conversion
    const amount = asKopecks(parsed);
    const description = values.description.trim();

    try {
      const payload: CreateTransferPayload = {
        fromWalletId: Number(values.fromWalletId),
        toWalletId: Number(values.toWalletId),
        amount,
        ...(toAmount !== undefined ? { toAmount } : {}),
        ...(rate !== undefined ? { rate } : {}),
        date: values.date,
        description: description === '' ? null : description,
      };
      await createTransferMutation.mutateAsync(payload);
      const fromName = wallets.find((wallet) => wallet.id === payload.fromWalletId)?.name ?? '';
      const toName = wallets.find((wallet) => wallet.id === payload.toWalletId)?.name ?? '';
      notifySuccess('Перевод создан', `${fromName} → ${toName}`);
      onClose();
    } catch (error) {
      reportSubmitError(error, form.setError);
    }
  });

  const dateValue = useMemo(() => (date ? fromApiDate(date) : null), [date]);

  return (
    <Dialog open={open} onClose={onClose} aria-labelledby="transfer-form-title">
      <Dialog.Header id="transfer-form-title" caption="Перевод между кошельками" />
      <Dialog.Body>
        <form onSubmit={submit} noValidate aria-label="Форма перевода между кошельками">
          <div className={styles.stack}>
            <Select
              label="Кошелёк списания"
              placeholder="Выберите кошелёк"
              value={fromWalletId === '' ? [] : [fromWalletId]}
              options={walletOptions}
              loading={walletsQuery.isLoading}
              onUpdate={(value) => {
                const next = value[0] ?? '';
                form.setValue('fromWalletId', next, { shouldValidate: true });
              }}
              validationState={form.formState.errors.fromWalletId ? 'invalid' : undefined}
              errorMessage={form.formState.errors.fromWalletId?.message}
              width="max"
              qa="transfer-from-select"
            />

            <Select
              label="Кошелёк зачисления"
              placeholder="Выберите кошелёк"
              value={toWalletId === '' ? [] : [toWalletId]}
              options={walletOptions}
              loading={walletsQuery.isLoading}
              onUpdate={(value) => {
                const next = value[0] ?? '';
                form.setValue('toWalletId', next, { shouldValidate: true });
              }}
              validationState={form.formState.errors.toWalletId ? 'invalid' : undefined}
              errorMessage={form.formState.errors.toWalletId?.message}
              width="max"
              qa="transfer-to-select"
            />

            <MoneyInput
              label="Сумма"
              placeholder="0,00"
              value={form.watch('amount')}
              onUpdate={(value) => form.setValue('amount', value, { shouldValidate: true })}
              validationState={form.formState.errors.amount ? 'invalid' : undefined}
              errorMessage={form.formState.errors.amount?.message}
              qa="transfer-amount-input"
            />

            <MoneyWithBase
              amount={amountKopecks}
              currency={fromWallet?.currency ?? null}
              date={date || null}
              qa="transfer-amount-base"
            />

            {isCrossCurrency && (
              <>
                <span className={styles.crossCurrencyHint} data-qa="transfer-cross-currency">
                  Валюты кошельков различаются: укажите сумму зачисления и курс
                </span>

                <MoneyInput
                  label={`Сумма зачисления (${toWallet?.currency ?? ''})`}
                  placeholder="0,00"
                  value={form.watch('toAmount')}
                  onUpdate={(value) => setManualValue('toAmount', value)}
                  validationState={form.formState.errors.toAmount ? 'invalid' : undefined}
                  errorMessage={form.formState.errors.toAmount?.message ?? undefined}
                  endContent={<span aria-hidden>{toWallet?.currency}</span>}
                  qa="transfer-to-amount-input"
                />

                <MoneyInput
                  label={`Курс за 1 ${fromWallet?.currency ?? ''}`}
                  placeholder="92,50"
                  value={rateValue}
                  onUpdate={(value) => setManualValue('rate', value)}
                  validationState={form.formState.errors.rate ? 'invalid' : undefined}
                  errorMessage={form.formState.errors.rate?.message ?? undefined}
                  endContent={<span aria-hidden>{toWallet?.currency}</span>}
                  qa="transfer-rate-input"
                />

                {crossRate !== null ? (
                  <Button
                    view="flat"
                    size="s"
                    onClick={fillByRate}
                    disabled={amountKopecks === null || crossRate === null}
                    qa="transfer-fill-by-rate"
                  >
                    Пересчитать по курсу
                  </Button>
                ) : (
                  <span className={styles.crossCurrencyWarning} data-qa="transfer-rate-missing">
                    Курс {fromWallet?.currency}/{toWallet?.currency} на дату перевода не найден —
                    укажите его вручную или добавьте в разделе «Настройки → Валюты»
                  </span>
                )}
              </>
            )}

            <div className={styles.dateField} data-qa="transfer-date-picker">
              <DatePicker
                label="Дата"
                format="DD.MM.YYYY"
                className={styles.stretch}
                value={dateValue}
                onUpdate={(value) =>
                  form.setValue('date', value ? toApiDate(value) : '', { shouldValidate: true })
                }
                validationState={form.formState.errors.date ? 'invalid' : undefined}
                errorMessage={form.formState.errors.date?.message}
              />
            </div>

            <TextInput
              label="Описание"
              placeholder="Например, пополнение карты"
              controlProps={{ maxLength: MAX_DESCRIPTION_LENGTH }}
              value={form.watch('description')}
              onUpdate={(value) => form.setValue('description', value)}
              validationState={form.formState.errors.description ? 'invalid' : undefined}
              errorMessage={form.formState.errors.description?.message}
              qa="transfer-description-input"
            />
          </div>
        </form>
      </Dialog.Body>
      <Dialog.Footer
        onClickButtonCancel={onClose}
        textButtonCancel="Отмена"
        textButtonApply="Создать перевод"
        onClickButtonApply={() => void submit()}
        loading={form.formState.isSubmitting}
        propsButtonApply={{ qa: 'transfer-submit' }}
      />
    </Dialog>
  );
}
