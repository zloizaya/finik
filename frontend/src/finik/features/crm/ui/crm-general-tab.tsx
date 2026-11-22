'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

/* eslint-disable react-hooks/set-state-in-effect -- форма сбрасывается при открытии модалки/загрузке данных */

import { useEffect, useState } from 'react';
import { Button, Select, Text, TextInput } from '@gravity-ui/uikit';
import { errorToMessage } from '../../../shared/lib/form';
import { notifyError, notifySuccess } from '../../../shared/lib/toasts';
import { ContentCard, SectionLoader } from '../../../shared/ui';
import { useSettingsQuery, useUpdateSettingMutation } from '../../settings/api/settings-api';
import { useCurrencyCodesQuery, defaultCurrencyCode } from '../../currency/api/currencies-api';
import styles from './crm-dictionaries.module.css';

/** Вкладка «Основные»: валюта CRM по умолчанию и дни авто-провала. */
export function CrmGeneralTab() {
  const settingsQuery = useSettingsQuery();
  const currenciesQuery = useCurrencyCodesQuery();
  const updateMutation = useUpdateSettingMutation();

  const [currency, setCurrency] = useState('');
  const [days, setDays] = useState('0');

  const settings = settingsQuery.data ?? [];
  const currencySetting = settings.find((setting) => setting.key === 'crm.default_currency');
  const daysSetting = settings.find((setting) => setting.key === 'crm.auto_lose_overdue_days');

  const currencySettingValue =
    currencySetting === undefined ? undefined : String(currencySetting.value ?? '');
  const daysSettingValue = daysSetting === undefined ? undefined : String(daysSetting.value ?? '0');

  useEffect(() => {
    if (currencySettingValue !== undefined) setCurrency(currencySettingValue);
  }, [currencySettingValue]);

  useEffect(() => {
    if (daysSettingValue !== undefined) setDays(daysSettingValue);
  }, [daysSettingValue]);

  const save = async () => {
    const parsedDays = Number.parseInt(days, 10);
    if (Number.isNaN(parsedDays) || parsedDays < 0) {
      notifyError('Некорректный срок', 'Укажите целое число дней (0 или больше)');
      return;
    }
    try {
      await updateMutation.mutateAsync({
        key: 'crm.default_currency',
        value: currency === '' ? defaultCurrencyCode(currenciesQuery.data) : currency,
      });
      await updateMutation.mutateAsync({ key: 'crm.auto_lose_overdue_days', value: parsedDays });
      notifySuccess('Настройки CRM сохранены');
    } catch (error) {
      notifyError('Не удалось сохранить настройки', errorToMessage(error));
    }
  };

  if (settingsQuery.isLoading || currenciesQuery.isLoading) return <SectionLoader />;

  return (
    <div className={styles.page}>
      <ContentCard className={styles.section}>
        <div className={styles.sectionHeader}>
          <Text className={styles.sectionTitle}>Основные настройки</Text>
          <Button view="action" onClick={() => void save()} loading={updateMutation.isPending} qa="crm-general-save">
            Сохранить
          </Button>
        </div>
        <div className={styles.formGrid}>
          <div>
            <Select
              label="Валюта CRM по умолчанию"
              width="max"
              value={currency === '' ? [defaultCurrencyCode(currenciesQuery.data)] : [currency]}
              onUpdate={(values) => setCurrency(values[0] ?? '')}
              qa="crm-default-currency"
            >
              {(currenciesQuery.data ?? []).map((code) => (
                <Select.Option key={code.code} value={code.code}>
                  {code.code} — {code.name}
                </Select.Option>
              ))}
            </Select>
            <Text className={styles.hint}>
              Используется для новых сделок и kanban-конвертации. Базовая валюта отчётов —{' '}
              {'currency.default'}.
            </Text>
          </div>
          <div>
            <TextInput
              label="Дней просрочки для авто-провала"
              type="number"
              value={days}
              onUpdate={setDays}
              qa="crm-auto-lose-days"
            />
            <Text className={styles.hint}>
              Сделка с просроченным счётом дольше этого срока будет переведена в «Провал» при включённой
              автоматизации и назначенной auto-lost стадии.
            </Text>
          </div>
        </div>
      </ContentCard>
    </div>
  );
}
