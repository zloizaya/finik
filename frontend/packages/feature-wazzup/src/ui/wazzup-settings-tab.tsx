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

import { useEffect, useId, useMemo, useRef, useState } from 'react';
import {
  Alert,
  Button,
  Icon,
  Label,
  Link,
  Select,
  Skeleton,
  Table,
  Text,
  TextInput,
  Tooltip,
} from '@gravity-ui/uikit';
import type { TableColumnConfig } from '@gravity-ui/uikit';
import {
  ArrowRotateRight,
  ArrowUpRightFromSquare,
  Copy,
  Eye,
  EyeSlash,
  TriangleExclamation,
} from '@gravity-ui/icons';
import type { WazzupChannel, WazzupSettings } from '../entities';
import { ContentCard, EmptyState, ErrorState } from '@/finik/shared/ui';
import { AppDialog } from '@/finik/shared/ui/app-dialog';
import { useModuleEnabled } from '@/finik/features/modules/ui/module-gate';
import { errorToMessage } from '@/finik/shared/lib/form';
import { notifyError, notifySuccess } from '@/finik/shared/lib/toasts';
import {
  useSyncWazzupChannelsMutation,
  useUpdateWazzupSettingsMutation,
  useWazzupChannelsQuery,
  useWazzupSettingsQuery,
} from '../api/wazzup-api';
import styles from './wazzup-settings-tab.module.css';

type ChannelSort = 'priority' | 'name' | 'transport';

const EMPTY_CHANNELS: WazzupChannel[] = [];

const CHANNEL_SORT_OPTIONS = [
  { value: 'priority', content: 'Сначала требующие внимания' },
  { value: 'name', content: 'По названию' },
  { value: 'transport', content: 'По каналу' },
];

const TRANSPORT_LABELS: Record<string, string> = {
  whatsapp: 'WhatsApp',
  wa: 'WhatsApp',
  telegram: 'Telegram',
  tg: 'Telegram',
  viber: 'Viber',
  max: 'MAX',
  maxbot: 'MAX',
  instagram: 'Instagram',
  vk: 'ВКонтакте',
  avito: 'Avito',
  site: 'Сайт',
  website: 'Сайт',
};

interface SaveFeedback {
  theme: 'success' | 'warning' | 'danger';
  title: string;
  message: string;
}

function transportLabel(transport: string): string {
  const normalized = transport.trim().toLowerCase();
  return TRANSPORT_LABELS[normalized] ?? (transport.trim() || 'Другое');
}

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

function channelAttentionText(channel: WazzupChannel): string | null {
  if (!channel.needsAttention) return null;
  const status = channel.status.toLowerCase();
  if (status === 'qr' || channel.hasQr || status === 'unauthorized') {
    return 'Требуется пересканировать QR-код в личном кабинете Wazzup.';
  }
  if (status === 'disabled') return 'Канал отключён в личном кабинете Wazzup.';
  if (status === 'phoneunavailable' || status === 'phone_unavailable') {
    return 'Телефон канала недоступен. Проверьте подключение в Wazzup.';
  }
  if (status === 'openelsewhere' || status === 'open_elsewhere') {
    return 'Канал открыт в другом приложении или на другом устройстве.';
  }
  if (status === 'notenoughmoney' || status === 'not_enough_money') {
    return 'Недостаточно средств на балансе Wazzup.';
  }
  return 'Канал требует внимания: проверьте подключение в личном кабинете Wazzup.';
}

function channelStatusTheme(channel: WazzupChannel): 'success' | 'warning' | 'danger' {
  const status = channel.status.toLowerCase();
  if (status === 'active') return 'success';
  if (status === 'unauthorized' || status === 'disabled' || status === 'phoneunavailable' || status === 'notenoughmoney') {
    return 'danger';
  }
  return channel.needsAttention ? 'warning' : 'success';
}

function channelStatusLabel(channel: WazzupChannel): string {
  return channel.statusLabel.trim() || channel.status;
}

function WazzupSettingsSkeleton() {
  return (
    <div className={styles.root} data-qa="wazzup-settings-loading" aria-busy="true" aria-label="Загрузка настроек Wazzup">
      <div className={styles.header}>
        <div className={styles.headerText}>
          <Skeleton width={140} height={28} />
          <Skeleton width={360} height={18} />
        </div>
        <Skeleton width={120} height={24} />
      </div>
      {[0, 1, 2].map((item) => (
        <ContentCard key={item} className={styles.card}>
          <div className={styles.skeletonBlock} aria-hidden="true">
            <Skeleton width={180} height={22} />
            <Skeleton width="65%" height={16} />
            <Skeleton width="100%" height={40} />
            <Skeleton width="40%" height={32} />
          </div>
        </ContentCard>
      ))}
    </div>
  );
}

export interface WazzupSettingsTabProps {
  onDirtyChange?: (dirty: boolean) => void;
}

export function WazzupSettingsTab({ onDirtyChange }: WazzupSettingsTabProps = {}) {
  const settingsQuery = useWazzupSettingsQuery();

  if (settingsQuery.isLoading) {
    return <WazzupSettingsSkeleton />;
  }

  if (settingsQuery.isError || !settingsQuery.data) {
    return (
      <div className={styles.root} data-qa="wazzup-settings">
        <ErrorState
          message={settingsQuery.error ? errorToMessage(settingsQuery.error) : 'Настройки Wazzup недоступны'}
          onRetry={() => void settingsQuery.refetch()}
        />
      </div>
    );
  }

  return <WazzupSettingsForm settings={settingsQuery.data} onDirtyChange={onDirtyChange} />;
}

function WazzupSettingsForm({
  settings,
  onDirtyChange,
}: {
  settings: WazzupSettings;
  onDirtyChange?: (dirty: boolean) => void;
}) {
  const updateMutation = useUpdateWazzupSettingsMutation();
  const syncMutation = useSyncWazzupChannelsMutation();
  const channelsQuery = useWazzupChannelsQuery();
  const imboxEnabled = useModuleEnabled('imbox');
  const apiKeyInputId = useId();
  const apiKeyHelpId = useId();
  const connectionRef = useRef<HTMLElement>(null);
  const [apiKey, setApiKey] = useState('');
  const [showApiKey, setShowApiKey] = useState(false);
  const [keyError, setKeyError] = useState<string | null>(null);
  const [saveFeedback, setSaveFeedback] = useState<SaveFeedback | null>(null);
  const [syncError, setSyncError] = useState<string | null>(null);
  const [instructionsOpen, setInstructionsOpen] = useState(false);
  const [channelsSearch, setChannelsSearch] = useState('');
  const [channelsSort, setChannelsSort] = useState<ChannelSort>('priority');

  const dirty = apiKey.trim() !== '';

  useEffect(() => {
    onDirtyChange?.(dirty);
  }, [dirty, onDirtyChange]);

  useEffect(
    () => () => {
      onDirtyChange?.(false);
    },
    [onDirtyChange],
  );

  useEffect(() => {
    if (!dirty) return;
    const handleBeforeUnload = (event: BeforeUnloadEvent) => {
      event.preventDefault();
      event.returnValue = '';
    };
    window.addEventListener('beforeunload', handleBeforeUnload);
    return () => window.removeEventListener('beforeunload', handleBeforeUnload);
  }, [dirty]);

  const overallStatus = !settings.apiKeyConfigured
    ? { theme: 'warning' as const, label: 'Не настроено' }
    : settings.webhookError
      ? { theme: 'danger' as const, label: 'Ошибка' }
      : settings.webhookRegistered
        ? { theme: 'success' as const, label: 'Подключено' }
        : { theme: 'warning' as const, label: 'Webhook не зарегистрирован' };

  const focusConnection = () => {
    if (typeof connectionRef.current?.scrollIntoView === 'function') {
      connectionRef.current.scrollIntoView({ block: 'center' });
    }
    const element = document.getElementById(apiKeyInputId);
    const input =
      element instanceof HTMLInputElement
        ? element
        : element?.querySelector<HTMLInputElement>('input');
    input?.focus();
  };

  const save = async () => {
    setSaveFeedback(null);
    const trimmed = apiKey.trim();
    if (!settings.apiKeyConfigured && trimmed === '') {
      setKeyError('Введите API-ключ Wazzup, чтобы подключить интеграцию.');
      focusConnection();
      return;
    }
    setKeyError(null);

    try {
      const payload =
        trimmed === '' && settings.apiKeyConfigured
          ? {}
          : { apiKey: trimmed === '' ? null : trimmed };
      const updated = await updateMutation.mutateAsync(payload);
      setApiKey('');
      const webhookError = updated?.webhookError ?? null;
      if (webhookError) {
        const feedback: SaveFeedback = {
          theme: 'warning',
          title: 'API-ключ сохранён, но webhook не зарегистрирован',
          message: webhookError,
        };
        setSaveFeedback(feedback);
        notifyError(feedback.title, webhookError);
      } else {
        const feedback: SaveFeedback = {
          theme: 'success',
          title: 'Настройки сохранены',
          message:
            trimmed === '' && settings.apiKeyConfigured
              ? 'Webhook перерегистрирован в Wazzup.'
              : 'API-ключ сохранён, webhook зарегистрирован в Wazzup.',
        };
        setSaveFeedback(feedback);
        notifySuccess(feedback.title, feedback.message);
      }
    } catch (error) {
      const message = errorToMessage(error);
      setSaveFeedback({ theme: 'danger', title: 'Не удалось сохранить настройки', message });
      notifyError('Не удалось сохранить настройки Wazzup', message);
    }
  };

  const sync = async () => {
    if (!settings.apiKeyConfigured) return;
    setSyncError(null);
    try {
      const result = await syncMutation.mutateAsync();
      const count = result?.items?.length ?? channelsQuery.data?.items.length ?? 0;
      notifySuccess('Каналы Wazzup синхронизированы', `Получено каналов: ${count}`);
    } catch (error) {
      const message = errorToMessage(error);
      setSyncError(message);
      notifyError('Не удалось синхронизировать каналы Wazzup', message);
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

  const syncButton = (qa: string, showIcon = true) => (
    <Tooltip content="Сначала сохраните API-ключ" disabled={settings.apiKeyConfigured}>
      <span
        className={styles.tooltipWrap}
        tabIndex={!settings.apiKeyConfigured ? 0 : undefined}
        aria-label={!settings.apiKeyConfigured ? 'Сначала сохраните API-ключ' : undefined}
      >
        <Button
          view="outlined"
          size="m"
          loading={syncMutation.isPending}
          disabled={!settings.apiKeyConfigured}
          onClick={() => void sync()}
          qa={qa}
        >
          {showIcon ? <Icon data={ArrowRotateRight} size={16} aria-hidden="true" /> : null}
          Синхронизировать каналы
        </Button>
      </span>
    </Tooltip>
  );

  return (
    <div className={styles.root} data-qa="wazzup-settings">
      <header className={styles.header}>
        <div className={styles.headerText}>
          <Text as="h2" variant="header-2">
            Wazzup
          </Text>
          <Text color="secondary" variant="body-2">
            Входящие и исходящие сообщения WhatsApp, Telegram, Viber и MAX в ленте Imbox
          </Text>
        </div>
        <div className={styles.headerBadges} role="status" aria-label="Статус интеграции Wazzup">
          <Label theme={overallStatus.theme} size="m" qa="wazzup-overall-status">
            {overallStatus.label}
          </Label>
          {dirty ? (
            <Label theme="info" size="m" qa="wazzup-unsaved-indicator">
              Есть несохранённые изменения
            </Label>
          ) : null}
        </div>
      </header>

      <section ref={connectionRef} aria-labelledby="wazzup-connection-title" data-qa="wazzup-card-connection">
        <ContentCard className={styles.card}>
          <div className={styles.cardBody}>
            <div className={styles.cardHead}>
              <div className={styles.cardHeadText}>
                <Text as="h3" id="wazzup-connection-title" variant="subheader-2">
                  Подключение
                </Text>
                <Text color="secondary" variant="body-2">
                  Укажите API-ключ из личного кабинета Wazzup. Finik сохранит его в зашифрованном
                  виде и автоматически зарегистрирует webhook.
                </Text>
              </div>
            </div>

            <div className={styles.statusGrid}>
              <div className={styles.statusTile} data-qa="wazzup-api-key-status">
                <Text color="secondary" variant="caption-2">
                  API-ключ
                </Text>
                <div>
                  <Label theme={settings.apiKeyConfigured ? 'success' : 'warning'} size="s">
                    {settings.apiKeyConfigured ? 'Настроен' : 'Не настроен'}
                  </Label>
                </div>
                <Text color="secondary" variant="caption-1">
                  Ключ хранится в зашифрованном виде и не возвращается через API.
                </Text>
              </div>
              <div className={styles.statusTile} data-qa="wazzup-webhook-status">
                <Text color="secondary" variant="caption-2">
                  Webhook
                </Text>
                <div>
                  <Label theme={settings.webhookRegistered ? 'success' : 'warning'} size="s">
                    {settings.webhookRegistered ? 'Зарегистрирован' : 'Не зарегистрирован'}
                  </Label>
                </div>
                <Text color="secondary" variant="caption-1">
                  {settings.webhookRegistered
                    ? `Последняя регистрация: ${formatDateTime(settings.webhookRegisteredAt)}`
                    : 'Регистрация выполняется автоматически при сохранении ключа.'}
                </Text>
              </div>
            </div>

            {settings.webhookError ? (
              <Alert
                theme="danger"
                view="outlined"
                title="Ошибка подключения Wazzup"
                message={
                  <div className={styles.errorMessage} data-qa="wazzup-error-message">
                    {settings.webhookError}
                  </div>
                }
                actions={
                  <div className={styles.alertActions}>
                    <Button
                      view="outlined"
                      size="s"
                      loading={updateMutation.isPending}
                      onClick={() => void save()}
                      qa="wazzup-retry"
                    >
                      Повторить
                    </Button>
                    <Button
                      view="flat"
                      size="s"
                      onClick={() => setInstructionsOpen(true)}
                      qa="wazzup-open-instructions"
                    >
                      Открыть инструкцию
                    </Button>
                  </div>
                }
                qa="wazzup-connection-error"
              />
            ) : null}

            <div className={styles.field}>
              <div className={styles.keyRow}>
                <div className={styles.keyInput}>
                  <TextInput
                    id={apiKeyInputId}
                    label={settings.apiKeyConfigured ? 'API-ключ Wazzup' : 'API-ключ Wazzup *'}
                    type={showApiKey ? 'text' : 'password'}
                    value={apiKey}
                    onUpdate={(value) => {
                      setApiKey(value);
                      if (keyError) setKeyError(null);
                    }}
                    placeholder={settings.apiKeyConfigured ? 'Оставьте пустым, чтобы не менять' : 'Вставьте API-ключ из личного кабинета Wazzup'}
                    validationState={keyError ? 'invalid' : undefined}
                    errorMessage={keyError ? <span data-qa="wazzup-api-key-error">{keyError}</span> : undefined}
                    controlProps={{
                      'aria-required': !settings.apiKeyConfigured,
                      'aria-invalid': keyError ? true : undefined,
                      'aria-describedby': apiKeyHelpId,
                    }}
                    qa="wazzup-api-key"
                  />
                </div>
                <Tooltip content={showApiKey ? 'Скрыть ключ' : 'Показать ключ'}>
                  <Button
                    view="outlined"
                    size="l"
                    className={styles.toggleButton}
                    aria-label={showApiKey ? 'Скрыть API-ключ' : 'Показать API-ключ'}
                    aria-pressed={showApiKey}
                    onClick={() => setShowApiKey((visible) => !visible)}
                    qa="wazzup-api-key-toggle"
                  >
                    <Icon data={showApiKey ? EyeSlash : Eye} size={16} aria-hidden="true" />
                  </Button>
                </Tooltip>
              </div>
              <div className={styles.fieldMeta} id={apiKeyHelpId}>
                {settings.apiKeyConfigured ? (
                  <Label theme="success" size="xs" qa="wazzup-key-saved">
                    Ключ сохранён
                  </Label>
                ) : null}
                <Text color="secondary" variant="caption-1">
                  Ключ хранится в зашифрованном виде и не возвращается через API.
                </Text>
              </div>
            </div>

            {saveFeedback ? (
              <Alert
                theme={saveFeedback.theme}
                view="outlined"
                title={saveFeedback.title}
                message={
                  <div className={styles.errorMessage} data-qa="wazzup-save-feedback-message">
                    {saveFeedback.message}
                  </div>
                }
                qa="wazzup-save-feedback"
              />
            ) : null}

            <div className={styles.actions}>
              <Button
                view="action"
                size="m"
                loading={updateMutation.isPending}
                onClick={() => void save()}
                qa="wazzup-save"
              >
                Сохранить и подключить
              </Button>
              {syncButton('wazzup-sync')}
            </div>
          </div>
        </ContentCard>
      </section>

      <section aria-labelledby="wazzup-webhook-title" data-qa="wazzup-card-webhook">
        <ContentCard className={styles.card}>
          <div className={styles.cardBody}>
            <div className={styles.cardHead}>
              <div className={styles.cardHeadText}>
                <Text as="h3" id="wazzup-webhook-title" variant="subheader-2">
                  Webhook
                </Text>
                <Text color="secondary" variant="body-2">
                  Адрес для событий Wazzup. URL передаётся в Wazzup при сохранении API-ключа.
                </Text>
              </div>
              <Label theme={settings.webhookRegistered ? 'success' : 'warning'} size="s">
                {settings.webhookRegistered ? 'Зарегистрирован' : 'Не зарегистрирован'}
              </Label>
            </div>

            {settings.webhookUrl ? (
              <div className={styles.webhookUrlRow}>
                <Tooltip content={settings.webhookUrl}>
                  <div
                    className={styles.webhookUrl}
                    role="textbox"
                    aria-readonly="true"
                    aria-label="URL webhook Wazzup"
                    tabIndex={0}
                    data-qa="wazzup-webhook-url"
                  >
                    {settings.webhookUrl}
                  </div>
                </Tooltip>
                <Button
                  view="outlined"
                  size="m"
                  onClick={() => void copyWebhook()}
                  disabled={!settings.webhookUrl}
                  qa="wazzup-copy-webhook"
                >
                  <Icon data={Copy} size={16} aria-hidden="true" />
                  Копировать
                </Button>
              </div>
            ) : (
              <Text color="secondary" variant="body-1">
                URL будет сформирован после сохранения API-ключа и настройки мастер-ключа шифрования.
              </Text>
            )}

            <Alert
              theme="info"
              view="outlined"
              message="Wazzup принимает события только при совпадении секрета в URL и заголовка Authorization: Bearer с сохранённым секретом или API-ключом."
              qa="wazzup-webhook-info"
            />

            {!settings.webhookRegistered ? (
              <Alert
                theme="warning"
                view="outlined"
                title="Webhook не зарегистрирован"
                message="Сохраните API-ключ и подключите интеграцию, чтобы Wazzup начал присылать события."
                actions={
                  <div className={styles.alertActions}>
                    <Button
                      view="outlined"
                      size="m"
                      onClick={focusConnection}
                      qa="wazzup-webhook-connect"
                    >
                      Сохранить и подключить
                    </Button>
                  </div>
                }
                qa="wazzup-webhook-warning"
              />
            ) : null}
          </div>
        </ContentCard>
      </section>

      <WazzupChannelsSection
        settings={settings}
        channelsQuery={channelsQuery}
        syncMutation={syncMutation}
        syncError={syncError}
        imboxEnabled={imboxEnabled}
        search={channelsSearch}
        onSearchChange={setChannelsSearch}
        sort={channelsSort}
        onSortChange={setChannelsSort}
        onSync={() => void sync()}
        syncButton={syncButton}
      />

      <AppDialog
        open={instructionsOpen}
        onClose={() => setInstructionsOpen(false)}
        title="Как подключить Wazzup"
        size="m"
        qa="wazzup-instructions-dialog"
        footer={
          <Button view="action" size="l" width="max" onClick={() => setInstructionsOpen(false)}>
            Понятно
          </Button>
        }
      >
        <ol className={styles.instructionsList}>
          <li>
            <Text variant="body-1">
              Получите API-ключ в личном кабинете Wazzup24 (раздел интеграций/API).
            </Text>
          </li>
          <li>
            <Text variant="body-1">
              Вставьте ключ в поле «API-ключ Wazzup» и нажмите «Сохранить и подключить».
              Finik сохранит ключ в SecretBox и автоматически зарегистрирует webhook.
            </Text>
          </li>
          <li>
            <Text variant="body-1">
              Убедитесь, что в окружении задан `CREDENTIALS_MASTER_KEY` и `APP_PUBLIC_BASE_URL`
              (публичный HTTPS-адрес Finik).
            </Text>
          </li>
          <li>
            <Text variant="body-1">
              Нажмите «Синхронизировать каналы». Подключённые каналы появятся в таблице ниже;
              для каналов со статусом QR или «Не авторизован» пересканируйте QR-код в Wazzup.
            </Text>
          </li>
          <li>
            <Text variant="body-1">
              Входящие сообщения появятся в разделе Imbox, ответы можно отправлять из композера
              диалога.
            </Text>
          </li>
        </ol>
      </AppDialog>
    </div>
  );
}

function WazzupChannelsSection({
  settings,
  channelsQuery,
  syncMutation,
  syncError,
  imboxEnabled,
  search,
  onSearchChange,
  sort,
  onSortChange,
  onSync,
  syncButton,
}: {
  settings: WazzupSettings;
  channelsQuery: ReturnType<typeof useWazzupChannelsQuery>;
  syncMutation: ReturnType<typeof useSyncWazzupChannelsMutation>;
  syncError: string | null;
  imboxEnabled: boolean;
  search: string;
  onSearchChange: (value: string) => void;
  sort: ChannelSort;
  onSortChange: (value: ChannelSort) => void;
  onSync: () => void;
  syncButton: (qa: string, showIcon?: boolean) => React.ReactNode;
}) {
  const channels = channelsQuery.data?.items ?? EMPTY_CHANNELS;
  const lastSyncAt = channelsQuery.data?.lastSyncAt ?? settings.lastSyncAt;
  const searchId = useId();
  const sortId = useId();

  const copyChannelId = async (channel: WazzupChannel) => {
    try {
      await navigator.clipboard.writeText(channel.channelId);
      notifySuccess('Channel ID скопирован', channel.channelId);
    } catch {
      notifyError('Не удалось скопировать Channel ID');
    }
  };

  const filteredChannels = useMemo(() => {
    const query = search.trim().toLowerCase();
    const filtered = query === ''
      ? channels
      : channels.filter((channel) => {
          const haystack = [
            channel.name ?? '',
            channel.channelId,
            channel.transport,
            transportLabel(channel.transport),
            channel.status,
            channel.statusLabel,
            channel.reason ?? '',
          ]
            .join(' ')
            .toLowerCase();
          return haystack.includes(query);
        });

    return [...filtered].sort((left, right) => {
      const leftName = left.name?.trim() || transportLabel(left.transport) || left.channelId;
      const rightName = right.name?.trim() || transportLabel(right.transport) || right.channelId;
      if (sort === 'priority') {
        if (left.needsAttention !== right.needsAttention) {
          return left.needsAttention ? -1 : 1;
        }
        return leftName.localeCompare(rightName, 'ru');
      }
      if (sort === 'transport') {
        const byTransport = transportLabel(left.transport).localeCompare(
          transportLabel(right.transport),
          'ru',
        );
        return byTransport !== 0 ? byTransport : leftName.localeCompare(rightName, 'ru');
      }
      return leftName.localeCompare(rightName, 'ru');
    });
  }, [channels, search, sort]);

  const channelActions = (channel: WazzupChannel) => (
    <>
      <Button
        view="flat"
        size="s"
        className={styles.actionButton}
        aria-label={`Копировать Channel ID ${channel.channelId}`}
        title="Копировать Channel ID"
        onClick={() => void copyChannelId(channel)}
        qa={`wazzup-copy-channel-${channel.channelId}`}
      >
        <Icon data={Copy} size={14} aria-hidden="true" />
        <span>Копировать</span>
      </Button>
      {imboxEnabled ? (
        <Link
          href="#/imbox"
          className={styles.imboxLink}
          aria-label={`Открыть Imbox для канала ${channel.name ?? channel.channelId}`}
          qa={`wazzup-imbox-link-${channel.channelId}`}
        >
          <Icon data={ArrowUpRightFromSquare} size={14} aria-hidden="true" />
          Открыть в Imbox
        </Link>
      ) : null}
    </>
  );

  const columns: TableColumnConfig<WazzupChannel>[] = [
    {
      id: 'channel',
      name: 'Канал',
      template: (channel) => (
        <div className={styles.channelCell} data-qa={`wazzup-channel-${channel.channelId}`}>
          <Text variant="subheader-2" className={styles.channelName}>
            {channel.name?.trim() || transportLabel(channel.transport) || channel.channelId}
          </Text>
          <div className={styles.channelMeta}>
            <span className={styles.transportPill}>{transportLabel(channel.transport)}</span>
            <span className={styles.channelId} title={channel.channelId}>
              {channel.channelId}
            </span>
          </div>
          {channelAttentionText(channel) ? (
            <div className={styles.channelWarning} data-qa="wazzup-channel-warning" role="note">
              <Icon data={TriangleExclamation} size={14} aria-hidden="true" />
              <Text color="warning" variant="caption-1">
                {channelAttentionText(channel)}
              </Text>
            </div>
          ) : null}
          {channel.reason ? (
            <span className={styles.channelReason}>{channel.reason}</span>
          ) : null}
        </div>
      ),
    },
    {
      id: 'status',
      name: 'Статус',
      width: 190,
      template: (channel) => (
        <div className={styles.statusCell}>
          <Label theme={channelStatusTheme(channel)} size="s">
            {channelStatusLabel(channel)}
          </Label>
          {channel.updatedAt ? (
            <span className={styles.updatedAt}>Обновлён: {formatDateTime(channel.updatedAt)}</span>
          ) : null}
        </div>
      ),
    },
    {
      id: 'actions',
      name: 'Действия',
      width: 270,
      align: 'end',
      template: (channel) => <div className={styles.actionsCell}>{channelActions(channel)}</div>,
    },
  ];

  return (
    <section aria-labelledby="wazzup-channels-title" data-qa="wazzup-card-channels">
      <ContentCard className={styles.card}>
        <div className={styles.cardBody}>
          <div className={styles.cardHead}>
            <div className={styles.cardHeadText}>
              <Text as="h3" id="wazzup-channels-title" variant="subheader-2">
                Каналы
              </Text>
              <Text color="secondary" variant="body-2">
                Подключённые каналы Wazzup и их состояние. Список загружается из Wazzup по кнопке
                «Синхронизировать каналы».
              </Text>
            </div>
            {lastSyncAt ? (
              <Text color="secondary" variant="caption-1">
                Последняя синхронизация: {formatDateTime(lastSyncAt)}
              </Text>
            ) : null}
          </div>

          {syncError ? (
            <Alert
              theme="danger"
              view="outlined"
              title="Не удалось синхронизировать каналы"
              message={
                <div className={styles.errorMessage} data-qa="wazzup-sync-error-message">
                  {syncError}
                </div>
              }
              actions={
                <div className={styles.alertActions}>
                  <Button
                    view="outlined"
                    size="s"
                    loading={syncMutation.isPending}
                    onClick={onSync}
                    qa="wazzup-sync-retry"
                  >
                    Повторить
                  </Button>
                </div>
              }
              qa="wazzup-sync-error"
            />
          ) : null}

          {channelsQuery.isLoading ? (
            <div className={styles.channelsLoading} role="status" aria-label="Загрузка каналов Wazzup">
              {[0, 1, 2].map((item) => (
                <div key={item} className={styles.channelSkeletonRow} aria-hidden="true">
                  <Skeleton width={180} height={20} />
                  <Skeleton width={120} height={18} />
                  <Skeleton width={80} height={24} />
                </div>
              ))}
            </div>
          ) : channelsQuery.isError ? (
            <ErrorState
              message={errorToMessage(channelsQuery.error)}
              onRetry={() => void channelsQuery.refetch()}
            />
          ) : channels.length === 0 ? (
            <div className={styles.emptyWrap} data-qa="wazzup-channels-empty">
              <EmptyState
                title="Каналы не найдены"
                description="Нажмите «Синхронизировать каналы», чтобы получить список из Wazzup"
                icon={<Icon data={TriangleExclamation} size={40} aria-hidden="true" />}
                action={syncButton('wazzup-empty-sync', false)}
              />
            </div>
          ) : (
            <>
              <div className={styles.toolbar}>
                <div className={styles.searchBox}>
                  <TextInput
                    id={searchId}
                    placeholder="Поиск по названию, каналу или статусу"
                    value={search}
                    onUpdate={onSearchChange}
                    hasClear
                    qa="wazzup-channels-search"
                  />
                </div>
                <div className={styles.sortBox}>
                  <Select
                    id={sortId}
                    value={[sort]}
                    onUpdate={(value) => {
                      const next = value[0];
                      if (next === 'priority' || next === 'name' || next === 'transport') {
                        onSortChange(next);
                      }
                    }}
                    options={CHANNEL_SORT_OPTIONS}
                    width="max"
                    qa="wazzup-channels-sort"
                  />
                </div>
              </div>

              {filteredChannels.length === 0 ? (
                <div className={styles.emptyWrap} data-qa="wazzup-channels-filter-empty">
                  <EmptyState
                    title="Ничего не найдено"
                    description="Измените поисковый запрос или сбросьте фильтр"
                    action={
                      <Button view="outlined" onClick={() => onSearchChange('')}>
                        Сбросить поиск
                      </Button>
                    }
                  />
                </div>
              ) : (
                <>
                  <div className={styles.tableWrap} data-qa="wazzup-channels-table">
                    <Table
                      width="max"
                      data={filteredChannels}
                      columns={columns}
                      qa="wazzup-channels"
                    />
                  </div>

                  <div className={styles.mobileCards} data-qa="wazzup-channels">
                    {filteredChannels.map((channel) => (
                      <article
                        key={channel.channelId}
                        className={styles.mobileCard}
                        data-qa={`wazzup-channel-card-${channel.channelId}`}
                      >
                        <div className={styles.mobileCardHead}>
                          <div className={styles.mobileCardInfo}>
                            <Text variant="subheader-2" className={styles.channelName}>
                              {channel.name?.trim() || transportLabel(channel.transport) || channel.channelId}
                            </Text>
                            <div className={styles.channelMeta}>
                              <span className={styles.transportPill}>{transportLabel(channel.transport)}</span>
                              <span className={styles.channelId}>{channel.channelId}</span>
                            </div>
                          </div>
                          <Label theme={channelStatusTheme(channel)} size="s">
                            {channelStatusLabel(channel)}
                          </Label>
                        </div>
                        {channelAttentionText(channel) ? (
                          <div className={styles.channelWarning} data-qa="wazzup-channel-warning" role="note">
                            <Icon data={TriangleExclamation} size={14} aria-hidden="true" />
                            <Text color="warning" variant="caption-1">
                              {channelAttentionText(channel)}
                            </Text>
                          </div>
                        ) : null}
                        {channel.reason ? (
                          <span className={styles.channelReason}>{channel.reason}</span>
                        ) : null}
                        {channel.updatedAt ? (
                          <span className={styles.updatedAt}>
                            Обновлён: {formatDateTime(channel.updatedAt)}
                          </span>
                        ) : null}
                        <div className={styles.mobileActions}>{channelActions(channel)}</div>
                      </article>
                    ))}
                  </div>
                </>
              )}
            </>
          )}
        </div>
      </ContentCard>
    </section>
  );
}
