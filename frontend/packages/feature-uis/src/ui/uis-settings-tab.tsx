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

import { useMemo, useState } from 'react';
import { Button, Text, TextInput, Tooltip } from '@gravity-ui/uikit';
import { PlugConnection } from '@gravity-ui/icons';
import type { UisSettings } from '../entities';
import type { User } from '@/finik/entities/user';
import { useUsersQuery } from '@/finik/features/auth/api/auth-api';
import {
  ConnectionTestResult,
  ConnectionTestState,
  CopyableValue,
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
} from '@/finik/shared/ui';
import { useAuthStore } from '@/finik/features/auth/model/auth-store';
import { isModuleEnabled, type ModuleMap } from '@/finik/entities/module';
import { errorToMessage } from '@/finik/shared/lib/form';
import { notifyError, notifySuccess } from '@/finik/shared/lib/toasts';
import {
  useTestUisConnectionMutation,
  useUisSettingsQuery,
  useUpdateUisSettingsMutation,
} from '../api/uis-api';
import styles from './uis-settings-tab.module.css';

const SIP_EXTENSION_RE = /^\d{3,6}$/;

function isHttpUrl(value: string): boolean {
  try {
    const url = new URL(value);
    return url.protocol === 'http:' || url.protocol === 'https:';
  } catch {
    return false;
  }
}

function normalizeMap(map: Record<string, string>): Record<string, string> {
  const result: Record<string, string> = {};
  for (const [key, value] of Object.entries(map)) {
    if (value.trim() !== '') result[key] = value.trim();
  }
  return result;
}

function mapsEqual(left: Record<string, string>, right: Record<string, string>): boolean {
  const a = normalizeMap(left);
  const b = normalizeMap(right);
  const aKeys = Object.keys(a).sort();
  const bKeys = Object.keys(b).sort();
  return aKeys.length === bKeys.length && aKeys.every((key, index) => key === bKeys[index] && a[key] === b[key]);
}

function deriveStatus(settings: UisSettings): { status: IntegrationStatus; hint: string } {
  if (!settings.tokenConfigured || settings.apiEndpoint.trim() === '') {
    return { status: 'not_configured', hint: 'Не заданы API Endpoint или Access Token' };
  }
  if (settings.webhookConfigured === false || settings.webhookError) {
    return { status: 'error', hint: settings.webhookError ?? 'Webhook недоступен' };
  }
  if (!settings.enabled) {
    return { status: 'disabled', hint: 'Интеграция выключена' };
  }
  return { status: 'connected', hint: 'Интеграция настроена и включена' };
}

export function UisSettingsTab({ moduleEnabled = true }: { moduleEnabled?: boolean }) {
  const settingsQuery = useUisSettingsQuery();
  if (settingsQuery.isLoading) return <IntegrationSettingsSkeleton cards={3} />;
  if (settingsQuery.isError || !settingsQuery.data) {
    return (
      <ErrorState
        message={settingsQuery.error ? errorToMessage(settingsQuery.error) : 'Настройки UIS недоступны'}
        onRetry={() => void settingsQuery.refetch()}
      />
    );
  }
  return <UisSettingsForm settings={settingsQuery.data} moduleEnabled={moduleEnabled} />;
}

function focusField(id: string): void {
  const element = document.getElementById(id);
  element?.scrollIntoView({ block: 'center', behavior: 'smooth' });
  element?.focus();
}

function UisSettingsForm({
  settings,
  moduleEnabled,
}: {
  settings: UisSettings;
  moduleEnabled: boolean;
}) {
  const updateMutation = useUpdateUisSettingsMutation();
  const testMutation = useTestUisConnectionMutation();
  const usersQuery = useUsersQuery();
  const authModules = useAuthStore((state) => state.modules);
  const effectiveModuleEnabled = moduleEnabled && isModuleEnabled(authModules as ModuleMap | undefined, 'uis');

  const [enabled, setEnabled] = useState(settings.enabled);
  const [apiEndpoint, setApiEndpoint] = useState(settings.apiEndpoint);
  const [accessToken, setAccessToken] = useState('');
  const [employeeMap, setEmployeeMap] = useState<Record<string, string>>(settings.employeeMap);
  const [endpointError, setEndpointError] = useState<string | null>(null);
  const [extensionErrors, setExtensionErrors] = useState<Record<string, string>>({});
  const [testResult, setTestResult] = useState<ConnectionTestState | null>(null);
  const [search, setSearch] = useState('');

  const connectionDirty =
    enabled !== settings.enabled ||
    apiEndpoint.trim() !== settings.apiEndpoint.trim() ||
    accessToken.trim() !== '';
  const employeesDirty = !mapsEqual(employeeMap, settings.employeeMap);
  useReportSettingsDirty(connectionDirty || employeesDirty);

  const { status, hint } = deriveStatus(settings);
  const users = useMemo(() => usersQuery.data ?? [], [usersQuery.data]);
  const filteredUsers = useMemo(() => {
    const query = search.trim().toLowerCase();
    if (query === '') return users;
    return users.filter((user) => {
      const name = userName(user).toLowerCase();
      return name.includes(query) || user.email.toLowerCase().includes(query);
    });
  }, [users, search]);

  const saveConnection = async (): Promise<void> => {
    const trimmedEndpoint = apiEndpoint.trim();
    if (trimmedEndpoint !== '' && !isHttpUrl(trimmedEndpoint)) {
      setEndpointError('Укажите URL вида https://your-domain.uiscom.ru');
      return;
    }
    setEndpointError(null);
    try {
      await updateMutation.mutateAsync({
        isEnabled: enabled,
        apiEndpoint: trimmedEndpoint,
        ...(accessToken.trim() === '' ? {} : { accessToken: accessToken.trim() }),
      });
      setAccessToken('');
      setTestResult(null);
      notifySuccess('Настройки UIS сохранены');
    } catch (error) {
      notifyError('Не удалось сохранить настройки UIS', errorToMessage(error));
    }
  };

  const saveEmployees = async (): Promise<void> => {
    const errors: Record<string, string> = {};
    for (const [userId, extension] of Object.entries(employeeMap)) {
      const trimmed = extension.trim();
      if (trimmed !== '' && !SIP_EXTENSION_RE.test(trimmed)) {
        errors[userId] = 'Укажите 3–6 цифр, например 1001';
      }
    }
    if (Object.keys(errors).length > 0) {
      setExtensionErrors(errors);
      const first = Object.keys(errors)[0];
      if (first) focusField(`uis-employee-extension-${first}`);
      return;
    }
    setExtensionErrors({});
    try {
      await updateMutation.mutateAsync({ employeeMap: normalizeMap(employeeMap) });
      notifySuccess('Внутренние номера сохранены');
    } catch (error) {
      notifyError('Не удалось сохранить внутренние номера', errorToMessage(error));
    }
  };

  const testConnection = async (): Promise<void> => {
    setTestResult(null);
    try {
      const result = await testMutation.mutateAsync();
      setTestResult(
        result.ok
          ? { status: 'success', message: 'Подключение к UIS работает' }
          : { status: 'error', message: 'UIS не подтвердил подключение' },
      );
    } catch (error) {
      setTestResult({ status: 'error', message: errorToMessage(error) });
    }
  };

  const canTest = settings.tokenConfigured && settings.apiEndpoint.trim() !== '';
  const webhookValue = settings.webhookUrl ?? settings.webhookPath ?? '';

  return (
    <IntegrationSettingsLayout>
      <IntegrationTabHeader
        title="UIS Телефония"
        description="Журнал звонков, сопоставление с контрагентами и исходящие звонки с внутреннего номера."
        status={status}
        statusHint={hint}
        qa="uis-settings-header"
      />

      <SettingsCard
        title="Подключение"
        description="Параметры доступа к API UIS и включение интеграции."
        qa="uis-connection-card"
        actions={<DirtyIndicator dirty={connectionDirty} />}
      >
        <EnabledSwitch
          checked={enabled}
          onUpdate={(checked) => {
            setEnabled(checked);
            setTestResult(null);
          }}
          disabled={!effectiveModuleEnabled}
          disabledReason={!effectiveModuleEnabled ? 'Модуль UIS выключен в разделе «Модули»' : undefined}
          description="При выключенной интеграции синхронизация звонков и исходящие звонки недоступны."
          qa="uis-enabled"
        />
        {!settings.tokenConfigured && accessToken.trim() === '' ? (
          <SettingsCallout
            tone="warning"
            title="Токен не задан"
            actionLabel="Указать токен"
            onAction={() => focusField('uis-access-token')}
            qa="uis-token-callout"
          >
            Синхронизация и звонки недоступны, пока не сохранён Access Token.
          </SettingsCallout>
        ) : null}
        <SettingsGrid>
          <SettingsField
            label="API Endpoint"
            htmlFor="uis-api-endpoint"
            required
            error={endpointError}
            helper="Базовый URL API UIS, например https://your-domain.uiscom.ru"
            fullWidth
          >
            <TextInput
              id="uis-api-endpoint"
              type="url"
              value={apiEndpoint}
              onUpdate={(value) => {
                setApiEndpoint(value);
                setEndpointError(null);
                setTestResult(null);
              }}
              placeholder="https://your-domain.uiscom.ru"
              validationState={endpointError ? 'invalid' : undefined}
              qa="uis-api-endpoint"
            />
          </SettingsField>
        </SettingsGrid>
        <SecretField
          id="uis-access-token"
          label="Access Token"
          value={accessToken}
          onUpdate={(value) => {
            setAccessToken(value);
            setTestResult(null);
          }}
          configured={settings.tokenConfigured}
          configuredLabel="Токен сохранён"
          notConfiguredLabel="Токен не задан"
          placeholder={settings.tokenConfigured ? 'Токен сохранён — оставьте пустым, чтобы не менять' : 'Вставьте токен UIS'}
          helper="Токен хранится в зашифрованном виде и не возвращается через API."
          qa="uis-access-token"
        />
        <IntegrationActions>
          <Button
            view="action"
            loading={updateMutation.isPending}
            disabled={!effectiveModuleEnabled}
            onClick={() => void saveConnection()}
            qa="uis-save"
          >
            Сохранить
          </Button>
          {canTest ? (
            <Button
              view="outlined"
              loading={testMutation.isPending}
              onClick={() => void testConnection()}
              qa="uis-test"
            >
              <PlugConnection width={16} height={16} aria-hidden />
              Проверить подключение
            </Button>
          ) : (
            <Tooltip content="Сначала сохраните API Endpoint и Access Token">
              <span>
                <Button view="outlined" disabled qa="uis-test">
                  <PlugConnection width={16} height={16} aria-hidden />
                  Проверить подключение
                </Button>
              </span>
            </Tooltip>
          )}
        </IntegrationActions>
        <ConnectionTestResult result={testResult} qa="uis-test-result" />
      </SettingsCard>

      <SettingsCard
        title="Webhook"
        description="URL для HTTP-уведомлений о звонках из личного кабинета UIS."
        qa="uis-webhook-card"
      >
        {settings.webhookConfigured === false ? (
          <SettingsCallout tone="warning" title="Webhook недоступен" qa="uis-webhook-callout">
            {settings.webhookError ?? 'Не настроен CREDENTIALS_MASTER_KEY. Задайте ключ в окружении и перезапустите приложение.'}
          </SettingsCallout>
        ) : null}
        <CopyableValue
          value={webhookValue}
          disabled={settings.webhookConfigured === false}
          qa="uis-webhook-url"
        />
        <Text variant="body-1" color="secondary" className={styles.webhookHint}>
          Добавьте этот URL в личном кабинете UIS для HTTP-уведомлений о звонках.
          {settings.webhookConfigured !== false && !settings.webhookUrl
            ? ' Показан относительный путь: задайте APP_PUBLIC_BASE_URL, чтобы получить полный URL.'
            : ''}
        </Text>
      </SettingsCard>

      <SettingsCard
        title="Внутренние номера сотрудников"
        description="Укажите SIP-номер, с которого сотрудник звонит через UIS — по нему определяется автор звонка."
        qa="uis-employees-card"
        actions={<DirtyIndicator dirty={employeesDirty} />}
      >
        <TextInput
          type="search"
          value={search}
          onUpdate={setSearch}
          placeholder="Поиск по ФИО или email"
          className={styles.search}
          qa="uis-employee-search"
          controlProps={{ 'aria-label': 'Поиск сотрудника по ФИО или email' }}
        />
        {usersQuery.isLoading ? (
          <Text variant="body-1" color="secondary">Загрузка сотрудников…</Text>
        ) : usersQuery.isError ? (
          <SettingsCallout tone="danger" title="Не удалось загрузить сотрудников" actionLabel="Повторить" onAction={() => void usersQuery.refetch()}>
            {errorToMessage(usersQuery.error)}
          </SettingsCallout>
        ) : filteredUsers.length === 0 ? (
          <div className={styles.empty}>
            <Text variant="body-1" color="secondary">
              {users.length === 0 ? 'Сотрудники не найдены.' : 'По вашему запросу сотрудники не найдены.'}
            </Text>
          </div>
        ) : (
          <div className={styles.employeeList}>
            {filteredUsers.map((user: User) => (
              <div key={user.userId} className={styles.employeeRow}>
                <div className={styles.employeeInfo}>
                  <Text className={styles.employeeName}>{userName(user)}</Text>
                  <Text variant="caption-2" color="secondary" className={styles.employeeEmail}>
                    {user.email}
                  </Text>
                </div>
                <div className={styles.employeeInput}>
                  <SettingsField
                    label="SIP-номер"
                    htmlFor={`uis-employee-extension-${user.userId}`}
                    error={extensionErrors[user.userId]}
                    helper="Цифры, например 1001"
                  >
                    <TextInput
                      id={`uis-employee-extension-${user.userId}`}
                      value={employeeMap[user.userId] ?? ''}
                      onUpdate={(value) => {
                        setEmployeeMap((current) => ({ ...current, [user.userId]: value ?? '' }));
                        if (extensionErrors[user.userId]) {
                          setExtensionErrors((current) => {
                            const next = { ...current };
                            delete next[user.userId];
                            return next;
                          });
                        }
                      }}
                      placeholder="например, 1001"
                      validationState={extensionErrors[user.userId] ? 'invalid' : undefined}
                      disabled={!effectiveModuleEnabled}
                      qa={`uis-employee-extension-${user.userId}`}
                    />
                  </SettingsField>
                </div>
              </div>
            ))}
          </div>
        )}
        <IntegrationActions>
          <Button
            view="action"
            loading={updateMutation.isPending}
            disabled={!effectiveModuleEnabled || !employeesDirty}
            onClick={() => void saveEmployees()}
            qa="uis-save-employees"
          >
            Сохранить номера
          </Button>
        </IntegrationActions>
      </SettingsCard>
    </IntegrationSettingsLayout>
  );
}

function userName(user: User): string {
  return [user.lastName, user.firstName, user.middleName].filter(Boolean).join(' ') || user.email;
}
