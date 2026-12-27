'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useState } from 'react';
import { Button, Text, TextInput } from '@gravity-ui/uikit';
import type { DaDataSettings } from '../../../entities/counterparty';
import {
  DirtyIndicator,
  EnabledSwitch,
  ErrorState,
  IntegrationActions,
  IntegrationSettingsLayout,
  IntegrationSettingsSkeleton,
  IntegrationStatus,
  IntegrationTabHeader,
  SecretField,
  SettingsCallout,
  SettingsCard,
  SettingsField,
  SettingsGrid,
  useReportSettingsDirty,
} from '../../../shared/ui';
import { errorToMessage } from '../../../shared/lib/form';
import { notifyError, notifySuccess } from '../../../shared/lib/toasts';
import { useAuthStore } from '../../auth/model/auth-store';
import { isModuleEnabled, type ModuleMap } from '../../../entities/module';
import {
  useDaDataSettingsQuery,
  useUpdateDaDataSettingsMutation,
} from '../api/counterparties-api';
import styles from './dadata-settings-tab.module.css';

interface DaDataDraft {
  enabled: boolean;
  suggestionsUrl: string;
  cleanerUrl: string;
}

function draftFromSettings(settings: DaDataSettings): DaDataDraft {
  return {
    enabled: settings.enabled,
    suggestionsUrl: settings.suggestionsUrl,
    cleanerUrl: settings.cleanerUrl,
  };
}

function isHttpUrl(value: string): boolean {
  try {
    const url = new URL(value);
    return url.protocol === 'http:' || url.protocol === 'https:';
  } catch {
    return false;
  }
}

function deriveStatus(settings: DaDataSettings): { status: IntegrationStatus; hint: string } {
  if (!settings.apiKeyConfigured || !settings.secretConfigured) {
    return { status: 'not_configured', hint: 'Не заданы API-ключ или Secret DaData' };
  }
  if (!settings.enabled) {
    return { status: 'disabled', hint: 'Интеграция выключена' };
  }
  return { status: 'connected', hint: 'Интеграция настроена и включена' };
}

function focusField(id: string): void {
  const element = document.getElementById(id);
  element?.scrollIntoView({ block: 'center', behavior: 'smooth' });
  element?.focus();
}

/** Вкладка «DaData»: включение интеграции, ключи и URL сервисов. */
export function DaDataSettingsTab({ moduleEnabled = true }: { moduleEnabled?: boolean }) {
  const settingsQuery = useDaDataSettingsQuery();
  if (settingsQuery.isLoading) return <IntegrationSettingsSkeleton cards={1} />;
  if (settingsQuery.isError || !settingsQuery.data) {
    return (
      <ErrorState
        message={settingsQuery.error ? errorToMessage(settingsQuery.error) : 'Настройки DaData недоступны'}
        onRetry={() => void settingsQuery.refetch()}
      />
    );
  }
  return <DaDataSettingsForm settings={settingsQuery.data} moduleEnabled={moduleEnabled} />;
}

function DaDataSettingsForm({
  settings,
  moduleEnabled,
}: {
  settings: DaDataSettings;
  moduleEnabled: boolean;
}) {
  const updateMutation = useUpdateDaDataSettingsMutation();
  const authModules = useAuthStore((state) => state.modules);
  const effectiveModuleEnabled = moduleEnabled && isModuleEnabled(authModules as ModuleMap | undefined, 'dadata');

  const [apiKey, setApiKey] = useState('');
  const [secret, setSecret] = useState('');
  const [draft, setDraft] = useState<DaDataDraft>(() => draftFromSettings(settings));
  const [savedDraft, setSavedDraft] = useState<DaDataDraft>(() => draftFromSettings(settings));
  const [errors, setErrors] = useState<Record<string, string>>({});

  const dirty =
    draft.enabled !== savedDraft.enabled ||
    draft.suggestionsUrl.trim() !== savedDraft.suggestionsUrl.trim() ||
    draft.cleanerUrl.trim() !== savedDraft.cleanerUrl.trim() ||
    apiKey.trim() !== '' ||
    secret.trim() !== '';
  useReportSettingsDirty(dirty);

  const { status, hint } = deriveStatus(settings);

  const save = async (): Promise<void> => {
    const nextErrors: Record<string, string> = {};
    const suggestionsUrl = draft.suggestionsUrl.trim();
    const cleanerUrl = draft.cleanerUrl.trim();
    if (suggestionsUrl !== '' && !isHttpUrl(suggestionsUrl)) {
      nextErrors.suggestionsUrl = 'Укажите URL вида https://suggestions.dadata.ru';
    }
    if (cleanerUrl !== '' && !isHttpUrl(cleanerUrl)) {
      nextErrors.cleanerUrl = 'Укажите URL вида https://cleaner.dadata.ru';
    }
    if (Object.keys(nextErrors).length > 0) {
      setErrors(nextErrors);
      return;
    }
    setErrors({});
    try {
      await updateMutation.mutateAsync({
        enabled: draft.enabled,
        suggestions_url: suggestionsUrl,
        cleaner_url: cleanerUrl,
        ...(apiKey.trim() === '' ? {} : { api_key: apiKey.trim() }),
        ...(secret.trim() === '' ? {} : { secret: secret.trim() }),
      });
      setApiKey('');
      setSecret('');
      const saved = { ...draft, suggestionsUrl, cleanerUrl };
      setDraft(saved);
      setSavedDraft(saved);
      notifySuccess('Настройки DaData сохранены', 'Секреты не возвращаются через API');
    } catch (error) {
      notifyError('Не удалось сохранить настройки DaData', errorToMessage(error));
    }
  };

  const updateDraft = (patch: Partial<DaDataDraft>): void => {
    setDraft((current) => ({ ...current, ...patch }));
  };

  return (
    <IntegrationSettingsLayout>
      <IntegrationTabHeader
        title="DaData"
        description="Подсказки по контрагентам и адресам, стандартизация реквизитов через Suggestions и Cleaner."
        status={status}
        statusHint={hint}
        qa="dadata-settings-header"
      />

      <SettingsCard
        title="Подключение"
        description="Ключи доступа и адреса сервисов DaData."
        qa="dadata-connection-card"
        actions={
          <>
            <DirtyIndicator dirty={dirty} />
            <EnabledSwitch
              checked={draft.enabled}
              onUpdate={(checked) => updateDraft({ enabled: checked })}
              disabled={!effectiveModuleEnabled}
              disabledReason={!effectiveModuleEnabled ? 'Модуль DaData выключен в разделе «Модули»' : undefined}
              qa="dadata-enabled"
            />
          </>
        }
      >
        <Text variant="body-1" color="secondary" className={styles.note}>
          Ключи хранятся в зашифрованном виде. API возвращает только признак наличия: API-ключ{' '}
          {settings.apiKeyConfigured ? 'задан' : 'не задан'}, secret {settings.secretConfigured ? 'задан' : 'не задан'}.
        </Text>
        {(!settings.apiKeyConfigured || !settings.secretConfigured) &&
        apiKey.trim() === '' &&
        secret.trim() === '' ? (
          <SettingsCallout
            tone="warning"
            title="Ключи DaData не заданы"
            actionLabel="Указать ключ"
            onAction={() => focusField(settings.apiKeyConfigured ? 'dadata-secret' : 'dadata-api-key')}
            qa="dadata-keys-callout"
          >
            Укажите API-ключ и Secret DaData, чтобы включить подсказки и стандартизацию реквизитов.
          </SettingsCallout>
        ) : null}
        <SecretField
          id="dadata-api-key"
          label="API-ключ DaData"
          value={apiKey}
          onUpdate={setApiKey}
          configured={settings.apiKeyConfigured}
          configuredLabel="Ключ сохранён"
          notConfiguredLabel="Ключ не задан"
          placeholder={settings.apiKeyConfigured ? 'Ключ сохранён — оставьте пустым, чтобы не менять' : 'Введите API-ключ'}
          helper="Оставьте поле пустым, чтобы не менять сохранённый ключ."
          qa="dadata-api-key"
        />
        <SecretField
          id="dadata-secret"
          label="Secret DaData"
          value={secret}
          onUpdate={setSecret}
          configured={settings.secretConfigured}
          configuredLabel="Secret сохранён"
          notConfiguredLabel="Secret не задан"
          placeholder={settings.secretConfigured ? 'Secret сохранён — оставьте пустым, чтобы не менять' : 'Введите secret'}
          helper="Оставьте поле пустым, чтобы не менять сохранённый secret."
          qa="dadata-secret"
        />
        <SettingsGrid>
          <SettingsField
            label="Suggestions URL"
            htmlFor="dadata-suggestions-url"
            error={errors.suggestionsUrl}
            helper="Адрес API подсказок; пустое значение вернёт значение по умолчанию."
          >
            <TextInput
              id="dadata-suggestions-url"
              type="url"
              value={draft.suggestionsUrl}
              onUpdate={(value) => {
                updateDraft({ suggestionsUrl: value });
                if (errors.suggestionsUrl) setErrors((current) => ({ ...current, suggestionsUrl: '' }));
              }}
              placeholder="https://suggestions.dadata.ru"
              validationState={errors.suggestionsUrl ? 'invalid' : undefined}
              qa="dadata-suggestions-url"
            />
          </SettingsField>
          <SettingsField
            label="Cleaner URL"
            htmlFor="dadata-cleaner-url"
            error={errors.cleanerUrl}
            helper="Адрес API стандартизации; пустое значение вернёт значение по умолчанию."
          >
            <TextInput
              id="dadata-cleaner-url"
              type="url"
              value={draft.cleanerUrl}
              onUpdate={(value) => {
                updateDraft({ cleanerUrl: value });
                if (errors.cleanerUrl) setErrors((current) => ({ ...current, cleanerUrl: '' }));
              }}
              placeholder="https://cleaner.dadata.ru"
              validationState={errors.cleanerUrl ? 'invalid' : undefined}
              qa="dadata-cleaner-url"
            />
          </SettingsField>
        </SettingsGrid>
        <IntegrationActions>
          <Button
            view="action"
            loading={updateMutation.isPending}
            disabled={!effectiveModuleEnabled}
            onClick={() => void save()}
            qa="dadata-save-secrets"
          >
            Сохранить ключи
          </Button>
        </IntegrationActions>
      </SettingsCard>
    </IntegrationSettingsLayout>
  );
}
