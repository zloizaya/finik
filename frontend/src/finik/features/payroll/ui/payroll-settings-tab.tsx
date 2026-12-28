'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useState } from 'react';
import { Button, Checkbox, NumberInput, Select, Text } from '@gravity-ui/uikit';
import { useSettingsQuery, useUpdateSettingMutation } from '../../settings/api/settings-api';
import { notifyError, notifySuccess } from '../../../shared/lib/toasts';
import { ErrorState, SectionLoader } from '../../../shared/ui';
import type { Setting } from '../../../entities/setting';
import type { NdflPayer, PayoutFrequency } from '../../../entities/employee';
import { NDFL_PAYER_LABEL, PAYOUT_FREQUENCY_LABEL } from '../../../entities/employee';
import styles from './payroll-settings-tab.module.css';

const KEYS = {
  amountDisplay: 'payroll.amount_display',
  ndflPayer: 'payroll.default_ndfl_payer',
  payoutFrequency: 'payroll.default_payout_frequency',
  paymentDay: 'payroll.default_payment_day',
  paymentDay2: 'payroll.default_payment_day_2',
  paymentWeekday: 'payroll.default_payment_weekday',
} as const;

const WEEKDAY_OPTIONS = [
  { value: '1', content: 'Понедельник' },
  { value: '2', content: 'Вторник' },
  { value: '3', content: 'Среда' },
  { value: '4', content: 'Четверг' },
  { value: '5', content: 'Пятница' },
  { value: '6', content: 'Суббота' },
  { value: '7', content: 'Воскресенье' },
];

function settingValue(settings: Setting[], key: string, fallback: string): string {
  const raw = settings.find((item) => item.key === key)?.value;
  return raw === undefined ? fallback : String(raw);
}

function settingNumber(settings: Setting[], key: string, fallback: number): number | null {
  const value = Number(settingValue(settings, key, String(fallback)));
  return Number.isFinite(value) ? value : null;
}

function weekdayValue(settings: Setting[], fallback: number): string {
  const value = Number(settingValue(settings, KEYS.paymentWeekday, String(fallback)));
  return value >= 1 && value <= 7 ? String(value) : String(fallback);
}

export function PayrollSettingsTab() {
  const settingsQuery = useSettingsQuery();

  if (settingsQuery.isLoading) return <SectionLoader />;
  if (settingsQuery.isError) {
    return (
      <ErrorState
        message={settingsQuery.error.message}
        onRetry={() => void settingsQuery.refetch()}
      />
    );
  }

  return <PayrollSettingsForm settings={settingsQuery.data ?? []} />;
}

function PayrollSettingsForm({ settings }: { settings: Setting[] }) {
  const updateMutation = useUpdateSettingMutation();
  const [amountGross, setAmountGross] = useState(
    settingValue(settings, KEYS.amountDisplay, 'gross') !== 'net',
  );
  const [ndflPayer, setNdflPayer] = useState<NdflPayer>(
    settingValue(settings, KEYS.ndflPayer, 'company') === 'employee' ? 'employee' : 'company',
  );
  const initialFrequency = settingValue(settings, KEYS.payoutFrequency, 'monthly');
  const [payoutFrequency, setPayoutFrequency] = useState<PayoutFrequency>(
    initialFrequency === 'twice_monthly' || initialFrequency === 'weekly'
      ? initialFrequency
      : 'monthly',
  );
  const [paymentDay, setPaymentDay] = useState<number | null>(() =>
    settingNumber(settings, KEYS.paymentDay, 10),
  );
  const [paymentDay2, setPaymentDay2] = useState<number | null>(() =>
    settingNumber(settings, KEYS.paymentDay2, 25),
  );
  const [paymentWeekday, setPaymentWeekday] = useState(() =>
    weekdayValue(settings, 5),
  );

  const save = async (): Promise<void> => {
    const day = paymentDay;
    const day2 = paymentDay2;
    const weekday = Number(paymentWeekday);
    if (day === null || !Number.isInteger(day) || day < 1 || day > 31) {
      notifyError('Некорректный день выплаты', 'Укажите число месяца от 1 до 31');
      return;
    }
    if (
      payoutFrequency === 'twice_monthly' &&
      (day2 === null || !Number.isInteger(day2) || day2 < 1 || day2 > 31 || day2 === day)
    ) {
      notifyError(
        'Некорректный второй день выплаты',
        'Укажите число от 1 до 31, отличное от первого дня',
      );
      return;
    }
    if (
      payoutFrequency === 'weekly' &&
      (!Number.isInteger(weekday) || weekday < 1 || weekday > 7)
    ) {
      notifyError('Некорректный день недели', 'Выберите день недели из списка');
      return;
    }
    try {
      await updateMutation.mutateAsync({
        key: KEYS.amountDisplay,
        value: amountGross ? 'gross' : 'net',
      });
      await updateMutation.mutateAsync({ key: KEYS.ndflPayer, value: ndflPayer });
      await updateMutation.mutateAsync({ key: KEYS.payoutFrequency, value: payoutFrequency });
      await updateMutation.mutateAsync({ key: KEYS.paymentDay, value: day });
      await updateMutation.mutateAsync({
        key: KEYS.paymentDay2,
        value: day2 ?? day,
      });
      await updateMutation.mutateAsync({ key: KEYS.paymentWeekday, value: weekday });
      notifySuccess('Настройки зарплаты сохранены');
    } catch (error) {
      notifyError(
        'Не удалось сохранить настройки зарплаты',
        error instanceof Error ? error.message : 'Повторите попытку позже.',
      );
    }
  };

  return (
    <div className={styles.stack} data-qa="payroll-settings-tab">
      <div className={styles.card}>
        <Text variant="subheader-2">Отображение сумм в начислениях</Text>
        <Text color="secondary">
          Колонка «Начислено» всегда показывает сумму до НДФЛ. Настройка определяет, что показывать в колонке «К выплате»: сумму до НДФЛ (gross) или сумму на руки после НДФЛ и удержаний (net). Действует на странице «Зарплата → Начисления», в отчёте по ФОТ, деталях начисления, разделе «Задолженности» и истории сотрудника.
        </Text>
        <Checkbox
          checked={amountGross}
          onUpdate={setAmountGross}
          qa="payroll-settings-amount-gross"
        >
          Показывать в «К выплате» сумму до НДФЛ (gross); иначе — на руки (net)
        </Checkbox>
      </div>

      <div className={styles.card}>
        <Text variant="subheader-2">Настройки по умолчанию для новых сотрудников</Text>
        <Text color="secondary">
          Эти значения подставляются при создании нового сотрудника. При изменении плательщика
          НДФЛ он обновляется у существующих сотрудников, а рассчитанные начисления пересчитываются
          (выплаченные и частично выплаченные не меняются). Остальные параметры для уже созданных
          сотрудников можно изменить в карточке сотрудника.
        </Text>
        <div className={styles.grid}>
          <Select
            label="Кто платит НДФЛ по умолчанию"
            width="max"
            value={[ndflPayer]}
            options={(Object.keys(NDFL_PAYER_LABEL) as NdflPayer[]).map((value) => ({
              value,
              content: NDFL_PAYER_LABEL[value],
            }))}
            onUpdate={(values) => setNdflPayer((values[0] ?? 'company') as NdflPayer)}
            qa="payroll-settings-ndfl-payer"
          />
          <Select
            label="Периодичность выплат по умолчанию"
            width="max"
            value={[payoutFrequency]}
            options={(Object.keys(PAYOUT_FREQUENCY_LABEL) as PayoutFrequency[]).map((value) => ({
              value,
              content: PAYOUT_FREQUENCY_LABEL[value],
            }))}
            onUpdate={(values) =>
              setPayoutFrequency((values[0] ?? 'monthly') as PayoutFrequency)
            }
            qa="payroll-settings-payout-frequency"
          />
          {payoutFrequency === 'twice_monthly' ? (
            <>
              <NumberInput
                label="Первый день месяца"
                value={paymentDay}
                onUpdate={setPaymentDay}
                min={1}
                max={31}
                step={1}
                allowDecimal={false}
                qa="payroll-settings-payment-day"
              />
              <NumberInput
                label="Второй день месяца"
                value={paymentDay2}
                onUpdate={setPaymentDay2}
                min={1}
                max={31}
                step={1}
                allowDecimal={false}
                qa="payroll-settings-payment-day2"
              />
            </>
          ) : null}
          {payoutFrequency === 'monthly' ? (
            <NumberInput
              label="День выплаты (число месяца)"
              value={paymentDay}
              onUpdate={setPaymentDay}
              min={1}
              max={31}
              step={1}
              allowDecimal={false}
              qa="payroll-settings-payment-day"
            />
          ) : null}
          {payoutFrequency === 'weekly' ? (
            <Select
              label="День недели выплаты"
              width="max"
              value={[paymentWeekday]}
              options={WEEKDAY_OPTIONS}
              onUpdate={(values) => setPaymentWeekday(values[0] ?? '5')}
              qa="payroll-settings-payment-weekday"
            />
          ) : null}
        </div>
        <Text color="secondary">
          Если НДФЛ удерживает компания, она рассчитывает и перечисляет налог и включает доход в
          отчётность 6-НДФЛ/2-НДФЛ. Если сотрудник платит НДФЛ самостоятельно, компания не
          удерживает налог, выплачивает сумму полностью и не включает доход в отчётность;
          страховые взносы при этом начисляются как обычно.
        </Text>
      </div>

      <div>
        <Button
          view="action"
          size="l"
          loading={updateMutation.isPending}
          onClick={() => void save()}
          qa="payroll-settings-save"
        >
          Сохранить настройки
        </Button>
      </div>
    </div>
  );
}
