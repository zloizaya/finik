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
import { PlugConnection } from '@gravity-ui/icons';
import type { UisSettings } from '../entities';
import type { User } from '@/finik/entities/user';
import { useUsersQuery } from '@/finik/features/auth/api/auth-api';
import { ContentCard, ErrorState, SectionLoader } from '@/finik/shared/ui';
import { errorToMessage } from '@/finik/shared/lib/form';
import { notifyError, notifySuccess } from '@/finik/shared/lib/toasts';
import {
  useTestUisConnectionMutation,
  useUisSettingsQuery,
  useUpdateUisSettingsMutation,
} from '../api/uis-api';

export function UisSettingsTab() {
  const settingsQuery = useUisSettingsQuery();
  if (settingsQuery.isLoading) return <SectionLoader />;
  if (settingsQuery.isError || !settingsQuery.data) {
    return (
      <ErrorState
        message={settingsQuery.error ? errorToMessage(settingsQuery.error) : 'Настройки UIS недоступны'}
        onRetry={() => void settingsQuery.refetch()}
      />
    );
  }

  return <UisSettingsForm settings={settingsQuery.data} />;
}

function UisSettingsForm({ settings }: { settings: UisSettings }) {
  const updateMutation = useUpdateUisSettingsMutation();
  const testMutation = useTestUisConnectionMutation();
  const usersQuery = useUsersQuery();
  const [enabled, setEnabled] = useState(settings.enabled);
  const [apiEndpoint, setApiEndpoint] = useState(settings.apiEndpoint);
  const [accessToken, setAccessToken] = useState('');
  const [employeeMap, setEmployeeMap] = useState<Record<string, string>>(settings.employeeMap);

  const setExtension = (userId: string, extension: string) => {
    setEmployeeMap((current) => ({ ...current, [userId]: extension }));
  };

  const save = async () => {
    try {
      const map: Record<string, string> = {};
      for (const [userId, extension] of Object.entries(employeeMap)) {
        if (extension.trim() !== '') map[userId] = extension.trim();
      }

      await updateMutation.mutateAsync({
        enabled,
        apiEndpoint: apiEndpoint.trim(),
        employeeMap: map,
        ...(accessToken.trim() === '' ? {} : { accessToken: accessToken.trim() }),
      });
      setAccessToken('');
      notifySuccess('Настройки UIS сохранены');
    } catch (error) {
      notifyError('Не удалось сохранить настройки UIS', errorToMessage(error));
    }
  };

  const test = async () => {
    try {
      const result = await testMutation.mutateAsync();
      notifySuccess(result.ok ? 'Подключение к UIS работает' : 'UIS не подтвердил подключение');
    } catch (error) {
      notifyError('Не удалось подключиться к UIS', errorToMessage(error));
    }
  };

  const copyWebhook = async () => {
    if (!settings.webhookUrl) return;
    try {
      await navigator.clipboard.writeText(settings.webhookUrl);
      notifySuccess('URL webhook скопирован');
    } catch {
      notifyError('Не удалось скопировать URL');
    }
  };

  const users = usersQuery.data ?? [];

  return (
    <ContentCard>
      <div style={{ display: 'grid', gap: 16, maxWidth: 760 }}>
        <div>
          <Text variant="subheader-2">UIS Телефония</Text>
          <Text color="secondary">
            Журнал звонков, сопоставление с контрагентами и исходящие звонки с внутреннего номера.
          </Text>
        </div>

        <Checkbox checked={enabled} onUpdate={setEnabled} qa="uis-enabled">
          Интеграция включена
        </Checkbox>

        <TextInput
          label="API Endpoint"
          value={apiEndpoint}
          onUpdate={setApiEndpoint}
          placeholder="https://your-domain.uiscom.ru"
          qa="uis-api-endpoint"
        />

        <TextInput
          label="Access Token"
          type="password"
          value={accessToken}
          onUpdate={setAccessToken}
          placeholder={settings.tokenConfigured ? 'Токен задан, оставьте пустым' : 'Вставьте токен UIS'}
          qa="uis-access-token"
        />

        <div>
          <Text variant="subheader-1">Webhook</Text>
          <Text color="secondary">
            Добавьте этот URL в личном кабинете UIS для HTTP-уведомлений о звонках.
          </Text>
          <div style={{ display: 'flex', gap: 8, alignItems: 'center', marginTop: 8 }}>
            <TextInput value={settings.webhookUrl ?? ''} readOnly qa="uis-webhook-url" />
            <Button view="outlined" onClick={() => void copyWebhook()} disabled={!settings.webhookUrl}>
              Копировать
            </Button>
          </div>
          {settings.webhookConfigured === false ? (
            <div style={{ marginTop: 8 }}>
              <Label theme="warning">
                Webhook недоступен: не настроен CREDENTIALS_MASTER_KEY. Задайте ключ в окружении и перезапустите приложение.
              </Label>
            </div>
          ) : null}
        </div>

        <div>
          <Text variant="subheader-1">Внутренние номера сотрудников</Text>
          <Text color="secondary">
            Укажите SIP-номер, с которого сотрудник звонит через UIS. По нему определяется автор звонка.
          </Text>
          <div style={{ display: 'grid', gap: 8, marginTop: 8 }}>
            {users.map((user: User) => (
              <div key={user.userId} style={{ display: 'flex', gap: 12, alignItems: 'center' }}>
                <div style={{ minWidth: 260 }}>
                  <Text>{userName(user)}</Text>
                  <Text color="secondary" variant="caption-2">{user.email}</Text>
                </div>
                <TextInput
                  value={employeeMap[user.userId] ?? ''}
                  onUpdate={(value) => setExtension(user.userId, value ?? '')}
                  placeholder="например, 1001"
                  qa={`uis-employee-extension-${user.userId}`}
                />
              </div>
            ))}
          </div>
        </div>

        <div style={{ display: 'flex', gap: 8 }}>
          <Button view="action" loading={updateMutation.isPending} onClick={() => void save()} qa="uis-save">
            Сохранить
          </Button>
          <Button
            view="outlined"
            loading={testMutation.isPending}
            onClick={() => void test()}
            qa="uis-test"
          >
            <PlugConnection width={16} height={16} />
            Проверить подключение
          </Button>
        </div>

        {!settings.tokenConfigured ? (
          <Label theme="warning">Токен не задан — синхронизация и звонки недоступны.</Label>
        ) : null}
      </div>
    </ContentCard>
  );
}

function userName(user: User): string {
  return [user.lastName, user.firstName, user.middleName].filter(Boolean).join(' ') || user.email;
}
