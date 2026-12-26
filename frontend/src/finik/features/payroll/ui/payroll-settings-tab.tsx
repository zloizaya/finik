'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useState } from 'react';
import { Button, Checkbox, Select, Text } from '@gravity-ui/uikit';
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

function settingValue(settings: Setting[], key: string, fallback: string): string {
  const raw = settings.find((item) => item.key === key)?.value;
  return raw === undefined ? fallback : String(raw);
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
  const [paymentDay, setPaymentDay] = useState(settingValue(settings, KEYS.paymentDay, '10'));
  const [paymentDay2, setPaymentDay2] = useState(settingValue(settings, KEYS.paymentDay2, '25'));
  const [paymentWeekday, setPaymentWeekday] = useState(
    settingValue(settings, KEYS.paymentWeekday, '5'),
  );

  const save = async (): Promise<void> => {
    const day = Number(paymentDay);
    const day2 = Number(paymentDay2);
    const weekday = Number(paymentWeekday);
    if (!Number.isInteger(day) || day < 1 || day > 31) {
      notifyError('Некорректный день выплаты', 'День выплаты должен быть от 1 до 31');
      return;
    }
    if (payoutFrequency === 'twice_monthly' && (!Number.isInteger(day2) || day2 < 1 || day2 > 31 || day2 === day)) {
      notifyError('Некорректный второй день выплаты', 'Укажите число от 1 до 31, отличное от первого дня');
      return;
    }
    if (payoutFrequency === 'weekly' && (!Number.isInteger(weekday) || weekday < 1 || weekday > 7)) {
      notifyError('Некорректный день недели', 'Укажите число от 1 (понедельник) до 7 (воскресенье)');
      return;
    }
    try {
      await updateMutation.mutateAsync({ key: KEYS.amountDisplay, value: amountGross ? 'gross' : 'net' });
      await updateMutation.mutateAsync({ key: KEYS.ndflPayer, value: ndflPayer });
      await updateMutation.mutateAsync({ key: KEYS.payoutFrequency, value: payoutFrequency });
      await updateMutation.mutateAsync({ key: KEYS.paymentDay, value: day });
      await updateMutation.mutateAsync({ key: KEYS.paymentDay2, value: day2 });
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
          Переключает колонки «Начислено» и «К выплате» в таблице начислений между grossAmount и
          netAmount. Тот же переключатель доступен на странице «Зарплата → Начисления».
        </Text>
        <Checkbox
          checked={amountGross}
          onUpdate={setAmountGross}
          qa="payroll-settings-amount-gross"
        >
          Показывать grossAmount (с НДФЛ); иначе — netAmount (на руки)
        </Checkbox>
      </div>

      <div className={styles.card}>
        <Text variant="subheader-2">Настройки по умолчанию для новых сотрудников</Text>
        <Text color="secondary">
          Применяются при создании сотрудника. Для уже существующих сотрудников значения задаются в
          карточке.
        </Text>
        <div className={styles.grid}>
          <div className={styles.field}>
            <span className={styles.label}>Плательщик НДФЛ</span>
            <Select
              width="max"
              value={[ndflPayer]}
              options={(Object.keys(NDFL_PAYER_LABEL) as NdflPayer[]).map((value) => ({
                value,
                content: NDFL_PAYER_LABEL[value],
              }))}
              onUpdate={(values) => setNdflPayer((values[0] ?? 'company') as NdflPayer)}
              qa="payroll-settings-ndfl-payer"
            />
          </div>
          <div className={styles.field}>
            <span className={styles.label}>Периодичность выплат</span>
            <Select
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
          </div>
          <div className={styles.field}>
            <span className={styles.label}>День выплаты (1–31)</span>
            <input
              className={styles.input}
              value={paymentDay}
              onChange={(event) => setPaymentDay(event.target.value)}
              inputMode="numeric"
              aria-label="День выплаты по умолчанию"
              data-qa="payroll-settings-payment-day"
            />
          </div>
          <div className={styles.field}>
            <span className={styles.label}>Второй день выплаты (для выплат 2 раза в месяц)</span>
            <input
              className={styles.input}
              value={paymentDay2}
              onChange={(event) => setPaymentDay2(event.target.value)}
              inputMode="numeric"
              aria-label="Второй день выплаты по умолчанию"
              data-qa="payroll-settings-payment-day2"
            />
          </div>
          <div className={styles.field}>
            <span className={styles.label}>День недели (1=пн … 7=вс, для еженедельных выплат)</span>
            <input
              className={styles.input}
              value={paymentWeekday}
              onChange={(event) => setPaymentWeekday(event.target.value)}
              inputMode="numeric"
              aria-label="День недели выплаты по умолчанию"
              data-qa="payroll-settings-payment-weekday"
            />
          </div>
        </div>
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
