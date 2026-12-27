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
import { Button, Text, TextInput, Tooltip } from '@gravity-ui/uikit';
import { ArrowRotateRight, PlugConnection } from '@gravity-ui/icons';
import type { Bizon365Settings } from '@/finik/entities/bizon365';
import {
  ConnectionTestResult,
  ConnectionTestState,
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
  formatIntegrationDateTime,
  useReportSettingsDirty,
} from '@/finik/shared/ui';
import { errorToMessage } from '@/finik/shared/lib/form';
import { PERMISSIONS, usePermission } from '@/finik/shared/lib/permissions';
import { notifyError, notifySuccess } from '@/finik/shared/lib/toasts';
import { useAuthStore } from '@/finik/features/auth/model/auth-store';
import { isModuleEnabled, type ModuleMap } from '@/finik/entities/module';
import {
  useBizon365SettingsQuery,
  useBizon365SyncStatusQuery,
  useSyncBizon365AllMutation,
  useTestBizon365ConnectionMutation,
  useUpdateBizon365SettingsMutation,
} from '../api/bizon365-api';
import type { Bizon365SyncSummary } from '../api/bizon365-api';
import styles from './bizon365-settings-tab.module.css';

function deriveStatus(
  settings: Bizon365Settings,
  testResult: ConnectionTestState | null,
): { status: IntegrationStatus; hint: string } {
  if (testResult?.status === 'error') {
    return { status: 'error', hint: testResult.message };
  }
  if (!settings.tokenConfigured || settings.projectId.trim() === '') {
    return { status: 'not_configured', hint: 'Не заданы Project ID или API-токен' };
  }
  if (!settings.enabled) {
    return { status: 'disabled', hint: 'Интеграция выключена' };
  }
  if (testResult?.status === 'success') {
    return { status: 'connected', hint: testResult.message };
  }
  return { status: 'connected', hint: 'Интеграция настроена и включена' };
}

function focusField(id: string): void {
  const element = document.getElementById(id);
  element?.scrollIntoView({ block: 'center', behavior: 'smooth' });
  element?.focus();
}

export function Bizon365SettingsTab({ moduleEnabled = true }: { moduleEnabled?: boolean }) {
  const settingsQuery = useBizon365SettingsQuery();
  if (settingsQuery.isLoading) return <IntegrationSettingsSkeleton cards={2} />;
  if (settingsQuery.isError || !settingsQuery.data) {
    return (
      <ErrorState
        message={settingsQuery.error ? errorToMessage(settingsQuery.error) : 'Настройки Bizon365 недоступны'}
        onRetry={() => void settingsQuery.refetch()}
      />
    );
  }
  return <Bizon365SettingsForm settings={settingsQuery.data} moduleEnabled={moduleEnabled} />;
}

function Bizon365SettingsForm({
  settings,
  moduleEnabled,
}: {
  settings: Bizon365Settings;
  moduleEnabled: boolean;
}) {
  const updateMutation = useUpdateBizon365SettingsMutation();
  const testMutation = useTestBizon365ConnectionMutation();
  const syncStatusQuery = useBizon365SyncStatusQuery();
  const syncAllMutation = useSyncBizon365AllMutation();
  const canSync = usePermission(PERMISSIONS.bizon365Sync);
  const authModules = useAuthStore((state) => state.modules);
  const effectiveModuleEnabled = moduleEnabled && isModuleEnabled(authModules as ModuleMap | undefined, 'bizon365');

  const [enabled, setEnabled] = useState(settings.enabled);
  const [projectId, setProjectId] = useState(settings.projectId);
  const [apiToken, setApiToken] = useState('');
  const [projectError, setProjectError] = useState<string | null>(null);
  const [testResult, setTestResult] = useState<ConnectionTestState | null>(null);
  const [syncResult, setSyncResult] = useState<Bizon365SyncSummary | null>(null);
  const [syncError, setSyncError] = useState<string | null>(null);
  const [syncProgress, setSyncProgress] = useState<string | null>(null);

  const dirty =
    enabled !== settings.enabled ||
    projectId.trim() !== settings.projectId.trim() ||
    apiToken.trim() !== '';
  useReportSettingsDirty(dirty);

  const { status, hint } = deriveStatus(settings, testResult);
  const canTest = settings.tokenConfigured;
  const syncStatus = syncStatusQuery.data;
  const lastSyncAt = syncStatus?.lastSyncAt ?? settings.lastSyncAt;
  const counts = syncStatus?.counts;
  const syncDisabledReason = !canSync
    ? 'Недостаточно прав для синхронизации'
    : !effectiveModuleEnabled
      ? 'Модуль Bizon365 выключен'
      : !settings.enabled
        ? 'Сначала включите интеграцию'
        : !settings.tokenConfigured
          ? 'Сначала сохраните API-токен'
          : !settings.projectId.trim()
            ? 'Сначала сохраните Project ID'
            : undefined;

  const save = async (): Promise<void> => {
    if (projectId.trim() === '') {
      setProjectError('Укажите Project ID');
      return;
    }
    setProjectError(null);
    try {
      await updateMutation.mutateAsync({
        enabled,
        projectId: projectId.trim(),
        ...(apiToken.trim() === '' ? {} : { apiToken: apiToken.trim() }),
      });
      setApiToken('');
      setTestResult(null);
      notifySuccess('Настройки Bizon365 сохранены');
    } catch (error) {
      notifyError('Не удалось сохранить настройки Bizon365', errorToMessage(error));
    }
  };

  const test = async (): Promise<void> => {
    setTestResult(null);
    try {
      const result = await testMutation.mutateAsync();
      setTestResult({
        status: 'success',
        message: `Подключение работает, проектов: ${result.projects.length}`,
      });
    } catch (error) {
      setTestResult({ status: 'error', message: errorToMessage(error) });
    }
  };

  const syncNow = async (): Promise<void> => {
    setSyncError(null);
    setSyncResult(null);
    setSyncProgress('Подготовка синхронизации…');
    try {
      const result = await syncAllMutation.mutateAsync({ onProgress: setSyncProgress });
      setSyncResult(result);
      setSyncProgress(null);
      notifySuccess('Синхронизация Bizon365 завершена');
    } catch (error) {
      setSyncProgress(null);
      setSyncError(errorToMessage(error));
      notifyError('Не удалось синхронизировать Bizon365', errorToMessage(error));
    }
  };

  return (
    <IntegrationSettingsLayout>
      <IntegrationTabHeader
        title="Bizon365"
        description="Синхронизация вебинаров, зрителей и заказов. Данные забираются из Bizon365 по API."
        status={status}
        statusHint={hint}
        qa="bizon365-settings-header"
      />

      <SettingsCard
        title="Подключение"
        description="Project ID и API-токен для доступа к Bizon365."
        qa="bizon365-connection-card"
        actions={<DirtyIndicator dirty={dirty} />}
      >
        <EnabledSwitch
          checked={enabled}
          onUpdate={(checked) => {
            setEnabled(checked);
            setTestResult(null);
          }}
          disabled={!effectiveModuleEnabled}
          disabledReason={!effectiveModuleEnabled ? 'Модуль Bizon365 выключен в разделе «Модули»' : undefined}
          description="При выключенной интеграции синхронизация и загрузка данных Bizon365 недоступны."
          qa="bizon365-enabled"
        />
        {!settings.tokenConfigured && apiToken.trim() === '' ? (
          <SettingsCallout
            tone="warning"
            title="API-токен не задан"
            actionLabel="Указать токен"
            onAction={() => focusField('bizon365-api-token')}
            qa="bizon365-token-callout"
          >
            Без API-токена проверка подключения и синхронизация недоступны.
          </SettingsCallout>
        ) : null}
        <SettingsGrid>
          <SettingsField
            label="Project ID"
            htmlFor="bizon365-project-id"
            required
            error={projectError}
            helper="Идентификатор проекта в личном кабинете Bizon365"
          >
            <TextInput
              id="bizon365-project-id"
              value={projectId}
              onUpdate={(value) => {
                setProjectId(value);
                setProjectError(null);
                setTestResult(null);
              }}
              placeholder="Идентификатор проекта Bizon365"
              validationState={projectError ? 'invalid' : undefined}
              qa="bizon365-project-id"
            />
          </SettingsField>
        </SettingsGrid>
        <SecretField
          id="bizon365-api-token"
          label="API-токен"
          value={apiToken}
          onUpdate={(value) => {
            setApiToken(value);
            setTestResult(null);
          }}
          configured={settings.tokenConfigured}
          configuredLabel="Токен сохранён"
          notConfiguredLabel="Токен не задан"
          placeholder={settings.tokenConfigured ? 'Токен сохранён — оставьте пустым, чтобы не менять' : 'Вставьте X-Token'}
          helper="Токен хранится в зашифрованном виде и не возвращается через API."
          qa="bizon365-api-token"
        />
        <IntegrationActions>
          <Button
            view="action"
            loading={updateMutation.isPending}
            disabled={!effectiveModuleEnabled}
            onClick={() => void save()}
            qa="bizon365-save"
          >
            Сохранить
          </Button>
          {canTest ? (
            <Button
              view="outlined"
              loading={testMutation.isPending}
              onClick={() => void test()}
              qa="bizon365-test"
            >
              <PlugConnection width={16} height={16} aria-hidden />
              Проверить подключение
            </Button>
          ) : (
            <Tooltip content="Сначала сохраните API-токен">
              <span>
                <Button view="outlined" disabled qa="bizon365-test">
                  <PlugConnection width={16} height={16} aria-hidden />
                  Проверить подключение
                </Button>
              </span>
            </Tooltip>
          )}
        </IntegrationActions>
        <ConnectionTestResult result={testResult} qa="bizon365-test-result" />
      </SettingsCard>

      <SettingsCard
        title="Синхронизация"
        description="Статус последней синхронизации и запуск обновления данных из Bizon365."
        qa="bizon365-sync-card"
      >
        {syncStatusQuery.isLoading ? (
          <Text variant="body-1" color="secondary">Загрузка статуса синхронизации…</Text>
        ) : syncStatusQuery.isError ? (
          <SettingsCallout
            tone="danger"
            title="Не удалось загрузить статус синхронизации"
            actionLabel="Повторить"
            onAction={() => void syncStatusQuery.refetch()}
          >
            {errorToMessage(syncStatusQuery.error)}
          </SettingsCallout>
        ) : (
          <>
            <Text variant="body-1">
              Последняя синхронизация: {lastSyncAt ? formatIntegrationDateTime(lastSyncAt) : 'ещё не выполнялась'}
            </Text>
            {!lastSyncAt ? (
              <SettingsCallout tone="info" title="Синхронизация ещё не выполнялась" qa="bizon365-sync-empty">
                Нажмите «Синхронизировать сейчас», чтобы загрузить вебинары, зрителей и заказы из Bizon365.
              </SettingsCallout>
            ) : null}
            {counts ? (
              <div className={styles.statsGrid}>
                <div className={styles.statCard}>
                  <Text variant="caption-2" color="secondary">Вебинары</Text>
                  <span className={styles.statValue}>{counts.webinars}</span>
                </div>
                <div className={styles.statCard}>
                  <Text variant="caption-2" color="secondary">Зрители</Text>
                  <span className={styles.statValue}>{counts.viewers}</span>
                </div>
                <div className={styles.statCard}>
                  <Text variant="caption-2" color="secondary">Заказы</Text>
                  <span className={styles.statValue}>{counts.orders}</span>
                </div>
                <div className={styles.statCard}>
                  <Text variant="caption-2" color="secondary">Не сопоставлено зрителей</Text>
                  <span className={styles.statValue}>{counts.unmatchedViewers}</span>
                </div>
                <div className={styles.statCard}>
                  <Text variant="caption-2" color="secondary">Не сопоставлено заказов</Text>
                  <span className={styles.statValue}>{counts.unmatchedOrders}</span>
                </div>
              </div>
            ) : null}
          </>
        )}
        {syncProgress ? (
          <Text variant="body-1" className={styles.progressText} role="status">
            {syncProgress}
          </Text>
        ) : null}
        {syncError ? (
          <SettingsCallout tone="danger" title="Ошибка синхронизации" qa="bizon365-sync-error">
            {syncError}
          </SettingsCallout>
        ) : null}
        {syncResult ? (
          <SettingsCallout tone="success" title="Синхронизация завершена" qa="bizon365-sync-result">
            <span className={styles.syncSummary}>
              <span>Вебинары: обработано {syncResult.webinars.total} (создано {syncResult.webinars.created}, обновлено {syncResult.webinars.updated})</span>
              <span>Зрители: обработано {syncResult.viewers.total} (создано {syncResult.viewers.created}, обновлено {syncResult.viewers.updated})</span>
              <span>Заказы: обработано {syncResult.orders.total} (создано {syncResult.orders.created}, обновлено {syncResult.orders.updated})</span>
              <span>Сопоставление: {syncResult.match.matched}, несопоставлено: {syncResult.match.unmatched}, неоднозначно: {syncResult.match.ambiguous}</span>
            </span>
          </SettingsCallout>
        ) : null}
        <IntegrationActions>
          {syncDisabledReason && !syncAllMutation.isPending ? (
            <Tooltip content={syncDisabledReason}>
              <span>
                <Button view="action" disabled qa="bizon365-sync-now">
                  <ArrowRotateRight width={16} height={16} aria-hidden />
                  Синхронизировать сейчас
                </Button>
              </span>
            </Tooltip>
          ) : (
            <Button
              view="action"
              loading={syncAllMutation.isPending}
              disabled={syncDisabledReason !== undefined}
              onClick={() => void syncNow()}
              qa="bizon365-sync-now"
            >
              <ArrowRotateRight width={16} height={16} aria-hidden />
              Синхронизировать сейчас
            </Button>
          )}
        </IntegrationActions>
      </SettingsCard>
    </IntegrationSettingsLayout>
  );
}
