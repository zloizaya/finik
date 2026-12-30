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
import { Button, Checkbox, Icon, Label, Text, TextInput, Tooltip } from '@gravity-ui/uikit';
import { ArrowRotateRight, Check, PlugConnection, TriangleExclamation } from '@gravity-ui/icons';
import type { Bizon365Settings } from '@/finik/entities/bizon365';
import { ErrorState, SectionLoader } from '@/finik/shared/ui';
import { errorToMessage } from '@/finik/shared/lib/form';
import { notifyError, notifySuccess } from '@/finik/shared/lib/toasts';
import { PERMISSIONS, usePermission } from '@/finik/shared/lib/permissions';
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
  useBizon365SettingsQuery,
  useBizon365SyncStatusQuery,
  useSyncBizon365WebinarsMutation,
  useTestBizon365ConnectionMutation,
  useUpdateBizon365SettingsMutation,
} from '../api/bizon365-api';

function formatDateTime(value: string | null): string {
  if (!value) return '—';
  const date = new Date(value);
  if (Number.isNaN(date.getTime())) return value;
  return new Intl.DateTimeFormat('ru-RU', {
    day: '2-digit',
    month: '2-digit',
    year: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
  }).format(date);
}

export function Bizon365SettingsTab({
  onDirtyChange,
}: {
  onDirtyChange?: (dirty: boolean) => void;
} = {}) {
  const settingsQuery = useBizon365SettingsQuery();
  if (settingsQuery.isLoading) return <SectionLoader />;
  if (settingsQuery.isError || !settingsQuery.data) {
    return (
      <ErrorState
        message={settingsQuery.error ? errorToMessage(settingsQuery.error) : 'Настройки Bizon365 недоступны'}
        onRetry={() => void settingsQuery.refetch()}
      />
    );
  }

  return <Bizon365SettingsForm settings={settingsQuery.data} onDirtyChange={onDirtyChange} />;
}

function Bizon365SettingsForm({
  settings,
  onDirtyChange,
}: {
  settings: Bizon365Settings;
  onDirtyChange?: (dirty: boolean) => void;
}) {
  const updateMutation = useUpdateBizon365SettingsMutation();
  const testMutation = useTestBizon365ConnectionMutation();
  const syncStatusQuery = useBizon365SyncStatusQuery();
  const syncMutation = useSyncBizon365WebinarsMutation();
  const canSync = usePermission(PERMISSIONS.bizon365Sync);

  const [enabled, setEnabled] = useState(settings.enabled);
  const [projectId, setProjectId] = useState(settings.projectId);
  const [apiToken, setApiToken] = useState('');
  const [saveError, setSaveError] = useState<string | null>(null);
  const [savedMessage, setSavedMessage] = useState(false);
  const [testResult, setTestResult] = useState<{ ok: boolean; message: string } | null>(null);
  const [syncResult, setSyncResult] = useState<string | null>(null);
  const [syncError, setSyncError] = useState<string | null>(null);

  const dirty =
    enabled !== settings.enabled ||
    projectId.trim() !== settings.projectId.trim() ||
    apiToken.trim() !== '';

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

  const lastSyncAt = syncStatusQuery.data?.lastSyncAt ?? settings.lastSyncAt;
  const counts = syncStatusQuery.data?.counts;
  const configured = settings.enabled && settings.tokenConfigured;

  const save = async () => {
    setSaveError(null);
    setSavedMessage(false);
    if (projectId.trim() === '') {
      setSaveError('Укажите Project ID.');
      return;
    }
    try {
      const payload: { enabled: boolean; projectId: string; apiToken?: string } = {
        enabled,
        projectId: projectId.trim(),
      };
      if (apiToken.trim() !== '') payload.apiToken = apiToken.trim();
      await updateMutation.mutateAsync(payload);
      setApiToken('');
      setSavedMessage(true);
      notifySuccess('Настройки Bizon365 сохранены');
    } catch (error) {
      const message = errorToMessage(error);
      setSaveError(message);
      notifyError('Не удалось сохранить настройки Bizon365', message);
    }
  };

  const test = async () => {
    setTestResult(null);
    try {
      const result = await testMutation.mutateAsync();
      const message = `Подключение работает, проектов: ${result.projects.length}`;
      setTestResult({ ok: result.ok, message });
      notifySuccess(message);
    } catch (error) {
      const message = errorToMessage(error);
      setTestResult({ ok: false, message });
      notifyError('Не удалось подключиться к Bizon365', message);
    }
  };

  const syncNow = async () => {
    setSyncError(null);
    setSyncResult(null);
    try {
      const response = await syncMutation.mutateAsync();
      const created = response.result?.created ?? response.result?.webinars ?? null;
      const processed = Object.values(response.result ?? {}).reduce((sum, value) => sum + value, 0);
      const message =
        created !== null
          ? `Синхронизация завершена: обработано ${processed}`
          : `Синхронизация завершена: обработано ${processed}`;
      setSyncResult(message);
      notifySuccess('Синхронизация Bizon365 завершена', message);
      void syncStatusQuery.refetch();
    } catch (error) {
      const message = errorToMessage(error);
      setSyncError(message);
      notifyError('Не удалось синхронизировать Bizon365', message);
    }
  };

  const focusToken = () => document.getElementById('bizon365-api-token')?.focus();

  const syncButton = (
    <Tooltip content="Недостаточно прав для синхронизации" disabled={canSync}>
      <span tabIndex={!canSync ? 0 : undefined} aria-label={!canSync ? 'Недостаточно прав для синхронизации' : undefined}>
        <Button
          view="action"
          loading={syncMutation.isPending}
          disabled={!canSync || !configured}
          onClick={() => void syncNow()}
          qa="bizon365-sync-now"
        >
          <Icon data={ArrowRotateRight} size={16} aria-hidden />
          Синхронизировать сейчас
        </Button>
      </span>
    </Tooltip>
  );

  return (
    <div className={styles.root} data-qa="bizon365-settings-tab">
      <IntegrationSettingsHeader
        title="Bizon365"
        subtitle="Синхронизация вебинаров, зрителей и заказов. Данные забираются из Bizon365 по API."
        status={status}
        dirty={dirty}
        statusQa="bizon365-status-badge"
        dirtyQa="bizon365-unsaved-indicator"
      />

      {saveError ? (
        <SettingsCallout theme="danger" title="Не удалось сохранить" qa="bizon365-save-error">
          {saveError}
        </SettingsCallout>
      ) : null}

      {!settings.tokenConfigured && apiToken.trim() === '' ? (
        <SettingsCallout
          theme="warning"
          title="API-токен не задан"
          actionLabel="Указать токен"
          onAction={focusToken}
          actionQa="bizon365-focus-token"
          qa="bizon365-missing-token-warning"
        >
          Без токена синхронизация вебинаров, зрителей и заказов недоступна.
        </SettingsCallout>
      ) : null}

      <SettingsSectionCard
        qa="bizon365-card-connection"
        title="Подключение"
        description="Включите интеграцию и укажите Project ID и API-токен из личного кабинета Bizon365."
      >
        <Checkbox checked={enabled} onUpdate={setEnabled} qa="bizon365-enabled">
          Интеграция включена
        </Checkbox>

        <SettingsFieldGrid>
          <SettingsField
            label="Project ID"
            htmlFor="bizon365-project-id"
            required
            helper="Идентификатор проекта Bizon365."
          >
            <TextInput
              id="bizon365-project-id"
              value={projectId}
              onUpdate={setProjectId}
              placeholder="Идентификатор проекта Bizon365"
              qa="bizon365-project-id"
            />
          </SettingsField>

          <SecretField
            id="bizon365-api-token"
            label="API-токен"
            value={apiToken}
            onUpdate={setApiToken}
            configured={settings.tokenConfigured}
            qa="bizon365-api-token"
            toggleQa="bizon365-api-token-toggle"
            savedQa="bizon365-token-saved"
            savedLabel="Токен сохранён"
            placeholder={settings.tokenConfigured ? 'Токен сохранён — оставьте пустым, чтобы не менять' : 'Вставьте X-Token'}
            required
          />
        </SettingsFieldGrid>

        <div className={styles.actions}>
          <Button
            view="action"
            loading={updateMutation.isPending}
            onClick={() => void save()}
            qa="bizon365-save"
          >
            Сохранить
          </Button>
          <Button
            view="outlined"
            loading={testMutation.isPending}
            onClick={() => void test()}
            qa="bizon365-test"
          >
            <Icon data={PlugConnection} size={16} aria-hidden />
            Проверить подключение
          </Button>
          {settings.tokenConfigured ? <Label theme="success">Токен настроен</Label> : null}
          {savedMessage && !dirty ? (
            <Text className={styles.feedback} color="positive" qa="bizon365-save-feedback">
              Изменения сохранены
            </Text>
          ) : null}
          {testResult ? (
            <Text
              className={styles.feedback}
              color={testResult.ok ? 'positive' : 'danger'}
              role="status"
              qa="bizon365-test-result"
            >
              <Icon data={testResult.ok ? Check : TriangleExclamation} size={14} aria-hidden />{' '}
              {testResult.message}
            </Text>
          ) : null}
        </div>
      </SettingsSectionCard>

      <SettingsSectionCard
        qa="bizon365-card-sync"
        title="Синхронизация"
        description="Загружает вебинары, зрителей и заказы из Bizon365. Сопоставление с CRM выполняется после загрузки."
        actions={syncButton}
      >
        <div className={styles.statusGrid}>
          <div className={styles.statusTile} data-qa="bizon365-last-sync">
            <Text color="secondary" variant="caption-2">Последняя синхронизация</Text>
            <Text variant="subheader-3">{formatDateTime(lastSyncAt)}</Text>
            <Label theme={lastSyncAt ? 'success' : 'warning'} size="xs">
              {lastSyncAt ? 'Синхронизация выполнена' : 'Синхронизация ещё не выполнялась'}
            </Label>
          </div>
          <div className={styles.statusTile} data-qa="bizon365-sync-counts">
            <Text color="secondary" variant="caption-2">Данные</Text>
            {syncStatusQuery.isLoading ? (
              <Text color="secondary">Загрузка статистики…</Text>
            ) : counts ? (
              <Text variant="body-2">
                Вебинаров: {counts.webinars} · зрителей: {counts.viewers} · заказов: {counts.orders}
              </Text>
            ) : (
              <Text color="secondary">Статистика недоступна</Text>
            )}
            <Text color="secondary" variant="caption-1">
              Несопоставлено: зрителей {counts?.unmatchedViewers ?? 0}, заказов {counts?.unmatchedOrders ?? 0}
            </Text>
          </div>
        </div>

        {!canSync ? (
          <Text color="secondary" variant="body-1">
            Запуск синхронизации недоступен: недостаточно прав.
          </Text>
        ) : null}

        {syncResult ? (
          <Text color="positive" variant="body-1" role="status" qa="bizon365-sync-result">
            {syncResult}
          </Text>
        ) : null}
        {syncError ? (
          <SettingsCallout theme="danger" title="Ошибка синхронизации" qa="bizon365-sync-error">
            {syncError}
          </SettingsCallout>
        ) : null}
      </SettingsSectionCard>
    </div>
  );
}
