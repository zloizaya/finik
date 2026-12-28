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
import { Button, Label, Text, TextInput } from '@gravity-ui/uikit';
import type { WazzupChannel, WazzupSettings } from '../entities';
import { ContentCard, ErrorState, SectionLoader } from '@/finik/shared/ui';
import { errorToMessage } from '@/finik/shared/lib/form';
import { notifyError, notifySuccess } from '@/finik/shared/lib/toasts';
import {
  useSyncWazzupChannelsMutation,
  useUpdateWazzupSettingsMutation,
  useWazzupChannelsQuery,
  useWazzupSettingsQuery,
} from '../api/wazzup-api';

export function WazzupSettingsTab() {
  const settingsQuery = useWazzupSettingsQuery();
  if (settingsQuery.isLoading) return <SectionLoader />;
  if (settingsQuery.isError || !settingsQuery.data) {
    return (
      <ErrorState
        message={settingsQuery.error ? errorToMessage(settingsQuery.error) : 'Настройки Wazzup недоступны'}
        onRetry={() => void settingsQuery.refetch()}
      />
    );
  }
  return <WazzupSettingsForm settings={settingsQuery.data} />;
}

function WazzupSettingsForm({ settings }: { settings: WazzupSettings }) {
  const updateMutation = useUpdateWazzupSettingsMutation();
  const syncMutation = useSyncWazzupChannelsMutation();
  const channelsQuery = useWazzupChannelsQuery();
  const [apiKey, setApiKey] = useState('');

  const save = async () => {
    try {
      const trimmed = apiKey.trim();
      const payload =
        trimmed === '' && settings.apiKeyConfigured
          ? {}
          : { apiKey: trimmed === '' ? null : trimmed };
      await updateMutation.mutateAsync(payload);
      setApiKey('');
      notifySuccess(
        trimmed === '' && !settings.apiKeyConfigured
          ? 'API-ключ Wazzup не задан'
          : 'Настройки Wazzup сохранены',
      );
    } catch (error) {
      notifyError('Не удалось сохранить настройки Wazzup', errorToMessage(error));
    }
  };

  const sync = async () => {
    try {
      await syncMutation.mutateAsync();
      notifySuccess('Каналы Wazzup синхронизированы');
    } catch (error) {
      notifyError('Не удалось синхронизировать каналы Wazzup', errorToMessage(error));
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

  const channels = channelsQuery.data?.items ?? [];

  return (
    <ContentCard>
      <div data-qa="wazzup-settings" style={{ display: 'grid', gap: 'var(--g-spacing-4)', maxWidth: 820 }}>
        <div>
          <Text variant="subheader-2">Wazzup</Text>
          <Text color="secondary">
            Входящие и исходящие сообщения WhatsApp, Telegram, Viber и MAX в ленте Imbox.
            API-ключ хранится в зашифрованном виде; webhook регистрируется автоматически.
          </Text>
        </div>

        <div style={{ display: 'grid', gap: 'var(--g-spacing-2)' }}>
          <Text variant="subheader-1">Подключение</Text>
          <div style={{ display: 'flex', gap: 'var(--g-spacing-2)', flexWrap: 'wrap' }}>
            <Label theme={settings.apiKeyConfigured ? 'success' : 'warning'}>
              API-ключ: {settings.apiKeyConfigured ? 'настроен' : 'не настроен'}
            </Label>
            <Label theme={settings.webhookRegistered ? 'success' : 'warning'}>
              Webhook: {settings.webhookRegistered ? 'зарегистрирован' : 'не зарегистрирован'}
            </Label>
            {settings.webhookError ? (
              <Label theme="danger">Ошибка webhook: {settings.webhookError}</Label>
            ) : null}
          </div>
          <TextInput
            label="API-ключ Wazzup"
            type="password"
            value={apiKey}
            onUpdate={setApiKey}
            placeholder={settings.apiKeyConfigured ? 'Ключ задан, оставьте пустым' : 'Вставьте API-ключ из личного кабинета Wazzup'}
            qa="wazzup-api-key"
          />
          <div style={{ display: 'flex', gap: 'var(--g-spacing-2)', flexWrap: 'wrap' }}>
            <Button
              view="action"
              loading={updateMutation.isPending}
              onClick={() => void save()}
              qa="wazzup-save"
            >
              Сохранить и подключить
            </Button>
            <Button
              view="outlined"
              loading={syncMutation.isPending}
              disabled={!settings.apiKeyConfigured}
              onClick={() => void sync()}
              qa="wazzup-sync"
            >
              Синхронизировать каналы
            </Button>
          </div>
        </div>

        <div style={{ display: 'grid', gap: 'var(--g-spacing-2)' }}>
          <Text variant="subheader-1">Webhook</Text>
          <Text color="secondary">
            URL передаётся в Wazzup при сохранении ключа. Запросы принимаются только с секретом
            в URL и заголовком Authorization.
          </Text>
          <div style={{ display: 'flex', gap: 'var(--g-spacing-2)', alignItems: 'center', flexWrap: 'wrap' }}>
            <TextInput
              value={settings.webhookUrl ?? ''}
              readOnly
              placeholder="Будет сформирован после сохранения API-ключа"
              qa="wazzup-webhook-url"
            />
            <Button view="outlined" onClick={() => void copyWebhook()} disabled={!settings.webhookUrl} qa="wazzup-copy-webhook">
              Копировать
            </Button>
          </div>
        </div>

        <div style={{ display: 'grid', gap: 'var(--g-spacing-2)' }}>
          <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', gap: 'var(--g-spacing-2)', flexWrap: 'wrap' }}>
            <Text variant="subheader-1">Каналы</Text>
            {settings.lastSyncAt ? (
              <Text color="complementary" variant="caption-1">
                Последняя синхронизация: {settings.lastSyncAt}
              </Text>
            ) : null}
          </div>
          {channelsQuery.isLoading ? <SectionLoader /> : null}
          {channelsQuery.isError ? (
            <ErrorState
              message={errorToMessage(channelsQuery.error)}
              onRetry={() => void channelsQuery.refetch()}
            />
          ) : null}
          {!channelsQuery.isLoading && !channelsQuery.isError && channels.length === 0 ? (
            <Text color="secondary">Каналы не найдены. Нажмите «Синхронизировать каналы».</Text>
          ) : null}
          {!channelsQuery.isLoading && !channelsQuery.isError ? (
            <div data-qa="wazzup-channels" style={{ display: 'grid', gap: 'var(--g-spacing-2)' }}>
              {channels.map((channel) => (
                <WazzupChannelRow key={channel.channelId} channel={channel} />
              ))}
            </div>
          ) : null}
        </div>
      </div>
    </ContentCard>
  );
}

function WazzupChannelRow({ channel }: { channel: WazzupChannel }) {
  const labelTheme = channel.needsAttention ? 'warning' : 'success';
  return (
    <div
      data-qa={`wazzup-channel-${channel.channelId}`}
      style={{
        border: '1px solid var(--g-color-line-generic)',
        borderRadius: 'var(--g-border-radius-m)',
        padding: 'var(--g-spacing-3)',
        display: 'grid',
        gap: 'var(--g-spacing-1)',
      }}
    >
      <div style={{ display: 'flex', gap: 'var(--g-spacing-2)', alignItems: 'center', flexWrap: 'wrap' }}>
        <Text variant="subheader-2">{channel.name || channel.transport || channel.channelId}</Text>
        <Label theme={labelTheme}>{channel.statusLabel}</Label>
        <Text color="complementary" variant="caption-1">
          {channel.transport || 'канал'} · {channel.channelId}
        </Text>
      </div>
      {channel.needsAttention ? (
        <Text color="warning" variant="caption-1" data-qa="wazzup-channel-warning">
          {channel.status === 'qr' || channel.status === 'unauthorized'
            ? 'Требуется пересканировать QR-код в личном кабинете Wazzup.'
            : 'Канал требует внимания: проверьте подключение в личном кабинете Wazzup.'}
        </Text>
      ) : null}
      {channel.reason ? <Text color="secondary" variant="caption-1">{channel.reason}</Text> : null}
      {channel.updatedAt ? (
        <Text color="complementary" variant="caption-2">
          Обновлён: {channel.updatedAt}
        </Text>
      ) : null}
    </div>
  );
}
