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
import { Button, Checkbox, Label, Text, TextInput } from '@gravity-ui/uikit';
import { ContentCard, ErrorState, SectionLoader } from '../../../shared/ui';
import { errorToMessage } from '../../../shared/lib/form';
import { notifyError, notifySuccess } from '../../../shared/lib/toasts';
import {
  useDaDataSettingsQuery,
  useUpdateDaDataSettingsMutation,
} from '../api/counterparties-api';

/** Вкладка «DaData»: включение интеграции, ключи и URL сервисов. */
export function DaDataSettingsTab() {
  const settingsQuery = useDaDataSettingsQuery();
  const updateMutation = useUpdateDaDataSettingsMutation();
  const [apiKey, setApiKey] = useState('');
  const [secret, setSecret] = useState('');

  if (settingsQuery.isLoading) return <SectionLoader />;
  if (settingsQuery.isError || !settingsQuery.data) {
    return (
      <ErrorState
        message={settingsQuery.error ? errorToMessage(settingsQuery.error) : 'Настройки DaData недоступны'}
        onRetry={() => void settingsQuery.refetch()}
      />
    );
  }

  const settings = settingsQuery.data;

  const save = async (payload: Record<string, unknown>) => {
    try {
      await updateMutation.mutateAsync(payload);
      notifySuccess('Настройки DaData сохранены', 'Секреты не возвращаются через API');
      setApiKey('');
      setSecret('');
    } catch (error) {
      notifyError('Не удалось сохранить настройки DaData', errorToMessage(error));
    }
  };

  return (
    <ContentCard ariaLabel="Настройки DaData">
      <div style={{ display: 'grid', gap: 16, maxWidth: 720 }}>
        <div style={{ display: 'flex', gap: 12, alignItems: 'center' }}>
          <Checkbox
            checked={settings.enabled}
            onUpdate={(checked) => void save({ enabled: checked })}
            qa="dadata-enabled"
          >
            Интеграция включена
          </Checkbox>
          <Label theme={settings.configured ? 'success' : 'warning'} size="xs">
            {settings.configured ? 'настроена' : 'не настроена'}
          </Label>
        </div>

        <Text color="secondary">
          Ключи хранятся в зашифрованном виде. API возвращает только признак
          наличия: ключ {settings.apiKeyConfigured ? 'задан' : 'не задан'}, secret{' '}
          {settings.secretConfigured ? 'задан' : 'не задан'}.
        </Text>

        <TextInput
          label="API-ключ DaData"
          value={apiKey}
          onUpdate={setApiKey}
          placeholder={settings.apiKeyConfigured ? 'задан — введите новый, чтобы заменить' : 'введите API-ключ'}
          qa="dadata-api-key"
        />
        <TextInput
          label="Secret DaData"
          value={secret}
          onUpdate={setSecret}
          placeholder={settings.secretConfigured ? 'задан — введите новый, чтобы заменить' : 'введите secret'}
          qa="dadata-secret"
        />
        <TextInput
          label="Suggestions URL"
          value={settings.suggestionsUrl}
          onUpdate={(value) => void save({ suggestions_url: value })}
          qa="dadata-suggestions-url"
        />
        <TextInput
          label="Cleaner URL"
          value={settings.cleanerUrl}
          onUpdate={(value) => void save({ cleaner_url: value })}
          qa="dadata-cleaner-url"
        />

        <div style={{ display: 'flex', gap: 8 }}>
          <Button
            view="action"
            loading={updateMutation.isPending}
            onClick={() => void save({ api_key: apiKey || null, secret: secret || null })}
            qa="dadata-save-secrets"
          >
            Сохранить ключи
          </Button>
        </div>
      </div>
    </ContentCard>
  );
}
