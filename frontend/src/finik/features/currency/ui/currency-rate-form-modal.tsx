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

'use client';

import { useEffect, useMemo } from 'react';
import { useForm } from 'react-hook-form';
import { standardSchemaResolver } from '@hookform/resolvers/standard-schema';
import { z } from 'zod';
import { Select, TextInput } from '@gravity-ui/uikit';
import { Dialog } from '@/finik/shared/ui/app-dialog';
import { DatePicker } from '@gravity-ui/date-components';
import { ApiError } from '../../../shared/api/http-client';
import { applyServerErrors, errorToMessage } from '../../../shared/lib/form';
import { fromApiDate, toApiDate } from '../../../shared/lib/date';
import { notifyError, notifySuccess } from '../../../shared/lib/toasts';
import { asKopecks, formatKopecks, parseRublesInput } from '../../../shared/lib/money';
import { MoneyInput } from '../../../shared/ui';
import type { CurrencyRate } from '../../../entities/currency-rate';
import { useCreateCurrencyRateMutation, useUpdateCurrencyRateMutation } from '../api/currency-api';

const CURRENCY_CODE_REGEX = /^[A-Z]{3}$/;
const RATE_HINT = 'Введите курс, например 92,50 за 1 единицу котируемой валюты';

const rateSchema = z.object({
  currency: z
    .string()
    .trim()
    .toUpperCase()
    .regex(CURRENCY_CODE_REGEX, 'Три буквы кода валюты'),
  baseCurrency: z
    .string()
    .trim()
    .toUpperCase()
    .regex(CURRENCY_CODE_REGEX, 'Три буквы кода валюты'),
  rate: z
    .string()
    .trim()
    .min(1, 'Укажите курс')
    .refine((value) => parseRublesInput(value) !== null, RATE_HINT),
  rateDate: z.string().min(1, 'Укажите дату курса'),
});

type RateFormValues = z.infer<typeof rateSchema>;

export interface CurrencyRateFormModalProps {
  /** Курс для редактирования; null — создание нового. */
  rate: CurrencyRate | null;
  open: boolean;
  /** Дата, подставляемая в форму создания (обычно выбранная в фильтре). */
  defaultDate: string;
  onClose: () => void;
}

/** Диалог курса валюты: POST /currency/rates или PATCH /currency/rates/{id}. */
export function CurrencyRateFormModal({ rate, open, defaultDate, onClose }: CurrencyRateFormModalProps) {
  const createMutation = useCreateCurrencyRateMutation();
  const updateMutation = useUpdateCurrencyRateMutation();

  const form = useForm<RateFormValues>({
    resolver: standardSchemaResolver(rateSchema),
    defaultValues: { currency: '', baseCurrency: '', rate: '', rateDate: defaultDate },
  });

  useEffect(() => {
    if (!open) return;
    if (rate) {
      form.reset({
        currency: rate.currency,
        baseCurrency: rate.baseCurrency,
        rate: (rate.rate / 100).toFixed(2).replace('.', ','),
        rateDate: rate.rateDate,
      });
      return;
    }
    form.reset({ currency: '', baseCurrency: '', rate: '', rateDate: defaultDate });
  }, [open, rate, defaultDate, form]);

  const isEdit = rate !== null;

  const submit = form.handleSubmit(async (values) => {
    const parsedRate = parseRublesInput(values.rate);
    if (parsedRate === null || parsedRate <= 0) {
      form.setError('rate', { type: 'manual', message: RATE_HINT });
      return;
    }

    const payload = {
      currency: values.currency,
      baseCurrency: values.baseCurrency,
      rate: asKopecks(parsedRate),
      rateDate: values.rateDate,
      source: 'manual' as const,
    };

    try {
      if (isEdit && rate) {
        await updateMutation.mutateAsync({ id: rate.id, payload });
        notifySuccess('Курс обновлён', `${payload.currency}/${payload.baseCurrency}`);
      } else {
        await createMutation.mutateAsync(payload);
        notifySuccess('Курс сохранён', `${payload.currency}/${payload.baseCurrency}`);
      }
      onClose();
    } catch (error) {
      if (error instanceof ApiError && error.isValidationError) {
        applyServerErrors(error, form.setError);
        return;
      }
      notifyError('Не удалось сохранить курс', errorToMessage(error));
    }
  });

  // eslint-disable-next-line react-hooks/incompatible-library -- RHF watch() drives controlled Gravity inputs; useWatch migration is tracked separately.
  const baseCurrency = form.watch('baseCurrency');
  const ratePreview = useMemo(() => {
    const parsed = parseRublesInput(form.watch('rate'));
    if (parsed === null || parsed <= 0) return null;
    return formatKopecks(asKopecks(parsed), baseCurrency || 'RUB');
  }, [form, baseCurrency]);

  return (
    <Dialog open={open} onClose={onClose} qa="currency-rate-modal">
      <Dialog.Header caption={isEdit ? 'Изменить курс' : 'Новый курс валюты'} />
      <Dialog.Body>
        <form onSubmit={submit} className="g-4 g-flex g-flex-direction-column">
          <div className="g-flex g-gap-2">
            <TextInput
              label="Котируемая валюта"
              placeholder="USD"
              value={form.watch('currency')}
              onUpdate={(value) => form.setValue('currency', value.toUpperCase(), { shouldValidate: true })}
              validationState={form.formState.errors.currency ? 'invalid' : undefined}
              errorMessage={form.formState.errors.currency?.message}
              disabled={isEdit}
              qa="currency-rate-currency"
            />
            <TextInput
              label="Базовая валюта"
              placeholder="RUB"
              value={form.watch('baseCurrency')}
              onUpdate={(value) => form.setValue('baseCurrency', value.toUpperCase(), { shouldValidate: true })}
              validationState={form.formState.errors.baseCurrency ? 'invalid' : undefined}
              errorMessage={form.formState.errors.baseCurrency?.message}
              disabled={isEdit}
              qa="currency-rate-base-currency"
            />
          </div>

          <MoneyInput
            label={`Курс за 1 ${form.watch('currency') || 'единицу котируемой валюты'}`}
            placeholder="92,50"
            value={form.watch('rate')}
            onUpdate={(value) => form.setValue('rate', value, { shouldValidate: true })}
            validationState={form.formState.errors.rate ? 'invalid' : undefined}
            errorMessage={form.formState.errors.rate?.message}
            qa="currency-rate-value"
          />

          {ratePreview && (
            <span data-qa="currency-rate-preview">
              1 {form.watch('currency') || '—'} = {ratePreview}
            </span>
          )}

          <DatePicker
            label="Дата курса"
            value={fromApiDate(form.watch('rateDate'))}
            onUpdate={(value) =>
              form.setValue('rateDate', value ? toApiDate(value) : '', { shouldValidate: true })
            }
            validationState={form.formState.errors.rateDate ? 'invalid' : undefined}
            errorMessage={form.formState.errors.rateDate?.message}
            disabled={isEdit}
          />

          <Select
            label="Источник"
            width="max"
            value={['manual']}
            options={[{ value: 'manual', content: 'Вручную' }]}
            disabled
          />
        </form>
      </Dialog.Body>
      <Dialog.Footer
        onClickButtonCancel={onClose}
        onClickButtonApply={() => void submit()}
        textButtonApply={isEdit ? 'Сохранить' : 'Создать'}
        loading={createMutation.isPending || updateMutation.isPending}
        propsButtonApply={{ view: 'action' }}
      />
    </Dialog>
  );
}
