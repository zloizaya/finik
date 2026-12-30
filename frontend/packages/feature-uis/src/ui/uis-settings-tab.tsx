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

import { useEffect, useMemo, useState } from 'react';
import { Button, Checkbox, Icon, Table, Text, TextInput } from '@gravity-ui/uikit';
import type { TableColumnConfig } from '@gravity-ui/uikit';
import { Check, Copy, Magnifier, PlugConnection, TriangleExclamation } from '@gravity-ui/icons';
import type { UisSettings } from '../entities';
import type { User } from '@/finik/entities/user';
import { useUsersQuery } from '@/finik/features/auth/api/auth-api';
import { EmptyState, ErrorState, SectionLoader } from '@/finik/shared/ui';
import { errorToMessage } from '@/finik/shared/lib/form';
import { notifyError, notifySuccess } from '@/finik/shared/lib/toasts';
import {
  IntegrationSettingsHeader,
  SecretField,
  SettingsCallout,
  SettingsField,
  SettingsFieldGrid,
  SettingsSectionCard,
  type IntegrationStatus,
} from '@/finik/features/settings/ui/integration-settings';
import styles from '@/finik/features/settings/ui/integration-settings.module.css';
import {
  useTestUisConnectionMutation,
  useUisSettingsQuery,
  useUpdateUisSettingsMutation,
} from '../api/uis-api';

const EXTENSION_RE = /^\d{2,10}$/;

function userName(user: User): string {
  return [user.lastName, user.firstName, user.middleName].filter(Boolean).join(' ') || user.email;
}

function normalizedMap(map: Record<string, string>): Record<string, string> {
  const result: Record<string, string> = {};
  for (const [userId, extension] of Object.entries(map)) {
    if (extension.trim() !== '') result[userId] = extension.trim();
  }
  return result;
}

export function UisSettingsTab({
  onDirtyChange,
}: {
  onDirtyChange?: (dirty: boolean) => void;
} = {}) {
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

  return <UisSettingsForm settings={settingsQuery.data} onDirtyChange={onDirtyChange} />;
}

function UisSettingsForm({
  settings,
  onDirtyChange,
}: {
  settings: UisSettings;
  onDirtyChange?: (dirty: boolean) => void;
}) {
  const updateMutation = useUpdateUisSettingsMutation();
  const testMutation = useTestUisConnectionMutation();
  const usersQuery = useUsersQuery();
  const [enabled, setEnabled] = useState(settings.enabled);
  const [apiEndpoint, setApiEndpoint] = useState(settings.apiEndpoint);
  const [accessToken, setAccessToken] = useState('');
  const [employeeMap, setEmployeeMap] = useState<Record<string, string>>(settings.employeeMap);
  const [search, setSearch] = useState('');
  const [saveError, setSaveError] = useState<string | null>(null);
  const [savedMessage, setSavedMessage] = useState(false);
  const [testResult, setTestResult] = useState<{ ok: boolean; message: string } | null>(null);
  const [employeeError, setEmployeeError] = useState<string | null>(null);

  const dirty =
    enabled !== settings.enabled ||
    apiEndpoint.trim() !== settings.apiEndpoint.trim() ||
    accessToken.trim() !== '' ||
    JSON.stringify(normalizedMap(employeeMap)) !== JSON.stringify(normalizedMap(settings.employeeMap));

  useEffect(() => {
    onDirtyChange?.(dirty);
  }, [dirty, onDirtyChange]);

  useEffect(() => {
    if (!dirty) return;
    const handler = (event: BeforeUnloadEvent) => {
      event.preventDefault();
      event.returnValue = '';
    };
    window.addEventListener('beforeunload', handler);
    return () => window.removeEventListener('beforeunload', handler);
  }, [dirty]);

  useEffect(() => () => onDirtyChange?.(false), [onDirtyChange]);

  const status = useMemo<IntegrationStatus>(() => {
    if (saveError) return { label: 'Ошибка', theme: 'danger' };
    if (settings.enabled && settings.tokenConfigured) return { label: 'Настроено', theme: 'success' };
    return { label: 'Не настроено', theme: 'warning' };
  }, [saveError, settings.enabled, settings.tokenConfigured]);

  const users = useMemo(() => usersQuery.data ?? [], [usersQuery.data]);
  const filteredUsers = useMemo(() => {
    const query = search.trim().toLowerCase();
    if (query === '') return users;
    return users.filter((user) => {
      const haystack = `${userName(user)} ${user.email} ${employeeMap[user.userId] ?? ''}`.toLowerCase();
      return haystack.includes(query);
    });
  }, [employeeMap, search, users]);

  const extensionErrors = useMemo(() => {
    const errors: Record<string, string> = {};
    for (const [userId, extension] of Object.entries(employeeMap)) {
      const trimmed = extension.trim();
      if (trimmed !== '' && !EXTENSION_RE.test(trimmed)) {
        errors[userId] = 'SIP-номер должен содержать 2–10 цифр';
      }
    }
    return errors;
  }, [employeeMap]);

  const setExtension = (userId: string, extension: string) => {
    setEmployeeMap((current) => ({ ...current, [userId]: extension }));
    setEmployeeError(null);
  };

  const save = async () => {
    setSaveError(null);
    setSavedMessage(false);
    setEmployeeError(null);
    if (Object.keys(extensionErrors).length > 0) {
      setEmployeeError('Исправьте некорректные SIP-номера сотрудников.');
      notifyError('Проверьте SIP-номера', 'SIP-номер должен содержать 2–10 цифр');
      return;
    }
    try {
      await updateMutation.mutateAsync({
        enabled,
        apiEndpoint: apiEndpoint.trim(),
        employeeMap: normalizedMap(employeeMap),
        ...(accessToken.trim() === '' ? {} : { accessToken: accessToken.trim() }),
      });
      setAccessToken('');
      setSavedMessage(true);
      notifySuccess('Настройки UIS сохранены');
    } catch (error) {
      const message = errorToMessage(error);
      setSaveError(message);
      notifyError('Не удалось сохранить настройки UIS', message);
    }
  };

  const test = async () => {
    setTestResult(null);
    try {
      const result = await testMutation.mutateAsync();
      const message = result.ok ? 'Подключение к UIS работает' : 'UIS не подтвердил подключение';
      setTestResult({ ok: result.ok, message });
      if (result.ok) notifySuccess(message);
      else notifyError(message);
    } catch (error) {
      const message = errorToMessage(error);
      setTestResult({ ok: false, message });
      notifyError('Не удалось подключиться к UIS', message);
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

  const focusToken = () => document.getElementById('uis-access-token')?.focus();

  const columns: TableColumnConfig<User>[] = [
    {
      id: 'employee',
      name: 'Сотрудник',
      template: (user) => (
        <div>
          <Text variant="body-2">{userName(user)}</Text>
          <Text color="secondary" variant="caption-1">{user.email}</Text>
        </div>
      ),
    },
    {
      id: 'extension',
      name: 'SIP-номер',
      width: 260,
      template: (user) => {
        const error = extensionErrors[user.userId];
        return (
          <div style={{ minWidth: 180 }}>
            <TextInput
              value={employeeMap[user.userId] ?? ''}
              onUpdate={(value) => setExtension(user.userId, value ?? '')}
              placeholder="например, 1001"
              validationState={error ? 'invalid' : undefined}
              errorMessage={error}
              aria-label={`SIP-номер сотрудника ${userName(user)}`}
              qa={`uis-employee-extension-${user.userId}`}
            />
          </div>
        );
      },
    },
  ];

  return (
    <div className={styles.root} data-qa="uis-settings-tab">
      <IntegrationSettingsHeader
        title="UIS Телефония"
        subtitle="Журнал звонков, сопоставление с контрагентами и исходящие звонки с внутреннего номера."
        status={status}
        dirty={dirty}
        statusQa="uis-status-badge"
        dirtyQa="uis-unsaved-indicator"
      />

      {!settings.tokenConfigured ? (
        <SettingsCallout
          theme="warning"
          title="Токен не задан"
          actionLabel="Указать токен"
          onAction={focusToken}
          actionQa="uis-focus-token"
          qa="uis-missing-token-warning"
        >
          Токен не задан — синхронизация и звонки недоступны.
        </SettingsCallout>
      ) : null}

      {saveError ? (
        <SettingsCallout theme="danger" title="Не удалось сохранить" qa="uis-save-error">
          {saveError}
        </SettingsCallout>
      ) : null}

      <SettingsSectionCard
        qa="uis-card-connection"
        title="Подключение"
        description="Укажите адрес API и токен доступа из личного кабинета UIS. Токен хранится в зашифрованном виде и не возвращается через API."
      >
        <Checkbox checked={enabled} onUpdate={setEnabled} qa="uis-enabled">
          Интеграция включена
        </Checkbox>

        <SettingsFieldGrid>
          <SettingsField
            label="API Endpoint"
            htmlFor="uis-api-endpoint"
            required
            helper="Например, https://your-domain.uiscom.ru"
          >
            <TextInput
              id="uis-api-endpoint"
              value={apiEndpoint}
              onUpdate={setApiEndpoint}
              placeholder="https://your-domain.uiscom.ru"
              qa="uis-api-endpoint"
            />
          </SettingsField>

          <SecretField
            id="uis-access-token"
            label="Access Token"
            value={accessToken}
            onUpdate={setAccessToken}
            configured={settings.tokenConfigured}
            qa="uis-access-token"
            toggleQa="uis-toggle-access-token"
            savedQa="uis-token-saved"
            savedLabel="Токен сохранён"
            placeholder={settings.tokenConfigured ? 'Токен сохранён — оставьте пустым, чтобы не менять' : 'Вставьте токен UIS'}
            required
          />
        </SettingsFieldGrid>

        <div className={styles.actions}>
          <Button
            view="action"
            loading={updateMutation.isPending}
            onClick={() => void save()}
            qa="uis-save"
          >
            Сохранить
          </Button>
          <Button
            view="outlined"
            loading={testMutation.isPending}
            onClick={() => void test()}
            qa="uis-test"
          >
            <Icon data={PlugConnection} size={16} aria-hidden />
            Проверить подключение
          </Button>
          {savedMessage && !dirty ? (
            <Text className={styles.feedback} color="positive" qa="uis-save-feedback">
              Изменения сохранены
            </Text>
          ) : null}
          {testResult ? (
            <Text
              className={styles.feedback}
              color={testResult.ok ? 'positive' : 'danger'}
              role="status"
              qa="uis-test-result"
            >
              <Icon data={testResult.ok ? Check : TriangleExclamation} size={14} aria-hidden />{' '}
              {testResult.message}
            </Text>
          ) : null}
        </div>
      </SettingsSectionCard>

      <SettingsSectionCard
        qa="uis-card-webhook"
        title="Webhook"
        description="Добавьте этот URL в личном кабинете UIS для HTTP-уведомлений о звонках."
      >
        <div className={styles.urlRow}>
          <TextInput
            value={settings.webhookUrl ?? ''}
            readOnly
            controlProps={{ 'aria-label': 'URL webhook UIS' }}
            qa="uis-webhook-url"
          />
          <Button
            view="outlined"
            onClick={() => void copyWebhook()}
            disabled={!settings.webhookUrl}
            qa="uis-copy-webhook"
          >
            <Icon data={Copy} size={16} aria-hidden />
            Копировать
          </Button>
        </div>
        {settings.webhookConfigured === false ? (
          <SettingsCallout theme="warning" qa="uis-webhook-warning">
            Webhook недоступен: не настроен CREDENTIALS_MASTER_KEY. Задайте ключ в окружении и перезапустите приложение.
          </SettingsCallout>
        ) : null}
      </SettingsSectionCard>

      <SettingsSectionCard
        qa="uis-card-employees"
        title="Сотрудники и номера"
        description="Укажите SIP-номер, с которого сотрудник звонит через UIS. По нему определяется автор звонка."
      >
        <TextInput
          value={search}
          onUpdate={setSearch}
          placeholder="Поиск сотрудников"
          hasClear
          startContent={<Icon data={Magnifier} size={16} aria-hidden />}
          controlProps={{ 'aria-label': 'Поиск сотрудников по имени или SIP-номеру' }}
          qa="uis-employees-search"
        />
        {employeeError || Object.keys(extensionErrors).length > 0 ? (
          <Text color="danger" role="alert" qa="uis-employees-error">
            {employeeError ?? 'Исправьте некорректные SIP-номера сотрудников.'}
          </Text>
        ) : null}
        {usersQuery.isLoading ? (
          <SectionLoader />
        ) : usersQuery.isError ? (
          <ErrorState
            message={usersQuery.error ? errorToMessage(usersQuery.error) : 'Не удалось загрузить сотрудников'}
            onRetry={() => void usersQuery.refetch()}
          />
        ) : filteredUsers.length === 0 ? (
          <div data-qa="uis-employees-empty">
            <EmptyState
              title={users.length === 0 ? 'Сотрудники не найдены' : 'Ничего не найдено'}
              description={
                users.length === 0
                  ? 'Добавьте сотрудников в разделе «Сотрудники», чтобы назначить SIP-номера.'
                  : 'Попробуйте изменить поисковый запрос.'
              }
              action={
                search.trim() !== '' ? (
                  <Button view="outlined" onClick={() => setSearch('')} qa="uis-employees-search-reset">
                    Сбросить поиск
                  </Button>
                ) : undefined
              }
            />
          </div>
        ) : (
          <div className={styles.tableWrap}>
            <Table
              columns={columns}
              data={filteredUsers}
              getRowId={(user) => String(user.userId)}
              width="max"
              qa="uis-employees-table"
            />
          </div>
        )}
      </SettingsSectionCard>
    </div>
  );
}
