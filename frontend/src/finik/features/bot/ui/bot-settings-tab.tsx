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
import { Button, Checkbox, Label, Select, Text, TextInput } from '@gravity-ui/uikit';
import { AppDialog, ConfirmDialog } from '@/finik/shared/ui/app-dialog';
import { BOT_DIRECTION_LABELS } from '../../../entities/bot';
import type { BotProviderSettings, UpdateBotSettingsPayload } from '../../../entities/bot';
import { EmptyState, ErrorState, SectionLoader } from '../../../shared/ui';
import { errorToMessage } from '../../../shared/lib/form';
import { notifyError, notifySuccess } from '../../../shared/lib/toasts';
import { useWalletsQuery } from '../../wallets/api/wallet-api';
import {
  useBotSettingsQuery,
  useUpdateBotSettingsMutation,
} from '../api/bot-api';
import styles from './bot-settings-tab.module.css';

/** Команда настройки webhook для провайдера (без выдуманных URL). */
function webhookCommand(provider: BotProviderSettings): string {
  return `php yii bot:webhook:setup ${provider.provider}`;
}

async function copyText(value: string): Promise<void> {
  try {
    await navigator.clipboard.writeText(value);
    notifySuccess('Скопировано');
  } catch {
    notifyError('Не удалось скопировать', 'Выделите текст и скопируйте вручную');
  }
}

function providerStatus(provider: BotProviderSettings): { theme: 'success' | 'normal'; label: string } {
  return provider.enabled
    ? { theme: 'success', label: 'Включён' }
    : { theme: 'normal', label: 'Выключен' };
}

function tabStatus(providers: BotProviderSettings[]): { theme: 'success' | 'warning' | 'danger'; label: string } {
  const enabled = providers.filter((provider) => provider.enabled);
  if (enabled.length === 0) return { theme: 'warning', label: 'Не настроено' };
  if (enabled.some((provider) => !provider.tokenConfigured || !provider.webhookConfigured)) {
    return { theme: 'danger', label: 'Ошибка' };
  }
  return { theme: 'success', label: 'Настроено' };
}

/** Вкладка «Мессенджеры»: провайдеры, инструкции, общие настройки. */
export function BotSettingsTab({
  onDirtyChange,
}: {
  onDirtyChange?: (dirty: boolean) => void;
} = {}) {
  const settingsQuery = useBotSettingsQuery();
  const updateMutation = useUpdateBotSettingsMutation();

  const [tokenFor, setTokenFor] = useState<BotProviderSettings | null>(null);
  const [instructionsFor, setInstructionsFor] = useState<BotProviderSettings | null>(null);
  const [resetTokenFor, setResetTokenFor] = useState<BotProviderSettings | null>(null);
  const [pendingProvider, setPendingProvider] = useState<string | null>(null);

  if (settingsQuery.isLoading) return <SectionLoader label="Загрузка настроек мессенджеров" />;
  if (settingsQuery.isError || !settingsQuery.data) {
    return (
      <ErrorState
        message={settingsQuery.error ? errorToMessage(settingsQuery.error) : 'Настройки ботов недоступны'}
        onRetry={() => void settingsQuery.refetch()}
      />
    );
  }

  const settings = settingsQuery.data;
  const status = tabStatus(settings.providers);

  /** false — ошибка уже показана через toasts. */
  const patch = async (payload: UpdateBotSettingsPayload): Promise<boolean> => {
    try {
      await updateMutation.mutateAsync(payload);
      return true;
    } catch (error) {
      notifyError('Не удалось сохранить настройки', errorToMessage(error));
      return false;
    }
  };

  const toggleProvider = async (provider: BotProviderSettings, checked: boolean) => {
    setPendingProvider(provider.provider);
    try {
      const saved = await patch({ provider: provider.provider, enabled: checked ? 1 : 0 });
      if (saved) notifySuccess(checked ? 'Мессенджер включён' : 'Мессенджер выключен', provider.displayName);
    } finally {
      setPendingProvider(null);
    }
  };

  const checkProvider = async (provider: BotProviderSettings) => {
    await settingsQuery.refetch();
    if (provider.tokenConfigured && provider.webhookConfigured) {
      notifySuccess('Проверка настроек', `${provider.displayName}: токен и webhook настроены`);
    } else {
      notifyError(
        'Проверка настроек',
        `${provider.displayName}: ${!provider.tokenConfigured ? 'токен не настроен' : 'webhook не настроен'}`,
      );
    }
  };

  return (
    <div className={styles.page} data-qa="bot-settings-tab">
      <div className={styles.tabHeader}>
        <div className={styles.headerText}>
          <Text variant="header-2" as="h2">Мессенджеры</Text>
          <Text color="secondary">
            Подключение MAX и Telegram, токены ботов, webhook и параметры операций по умолчанию.
          </Text>
        </div>
        <Label size="m" theme={status.theme} qa="bot-settings-status-badge">{status.label}</Label>
      </div>

      <section className={styles.card} aria-labelledby="bot-providers-title">
        <div className={styles.cardHeader}>
          <div>
            <h3 id="bot-providers-title" className={styles.cardTitle}>Провайдеры</h3>
            <Text color="secondary">
              Статус подключения, токен и webhook для каждого мессенджера.
            </Text>
          </div>
        </div>

        {settings.providers.length === 0 ? (
          <EmptyState
            title="Провайдеры не настроены"
            description="Список доступных мессенджеров пуст. Проверьте настройки модуля и повторите попытку."
          />
        ) : (
          <div className={styles.providersGrid} data-qa="bot-providers-list">
            {settings.providers.map((provider) => {
              const state = providerStatus(provider);
              const busy = pendingProvider === provider.provider || updateMutation.isPending;
              return (
                <article key={provider.provider} className={styles.providerCard} data-qa={`bot-provider-card-${provider.provider}`}>
                  <div className={styles.providerHeader}>
                    <div className={styles.providerTitleRow}>
                      <Text variant="subheader-2" as="h4">{provider.displayName}</Text>
                      <Label size="xs" theme={state.theme} qa={`bot-enabled-${provider.provider}`}>
                        {provider.enabled ? 'включён' : 'выключен'}
                      </Label>
                    </div>
                    <Checkbox
                      checked={provider.enabled}
                      disabled={busy}
                      onUpdate={(checked) => void toggleProvider(provider, checked)}
                      content={provider.enabled ? 'Включён' : 'Выключен'}
                      qa={`bot-toggle-${provider.provider}`}
                    />
                  </div>

                  <div className={styles.statusRows}>
                    <div className={styles.statusRow}>
                      <Text className={styles.statusLabel}>Токен</Text>
                      {provider.tokenConfigured ? (
                        <Label size="xs" theme="success" qa={`bot-token-${provider.provider}`}>Настроен</Label>
                      ) : (
                        <Label size="xs" theme="warning" qa={`bot-token-${provider.provider}`}>Не настроен</Label>
                      )}
                    </div>
                    <div className={styles.statusRow}>
                      <Text className={styles.statusLabel}>Webhook</Text>
                      {provider.webhookConfigured ? (
                        <Label size="xs" theme="success" qa={`bot-webhook-${provider.provider}`}>Настроен</Label>
                      ) : (
                        <span title="Webhook ещё не настроен. Откройте инструкцию «Как настроить».">
                          <Label size="xs" theme="warning" qa={`bot-webhook-${provider.provider}`}>Не настроен</Label>
                        </span>
                      )}
                    </div>
                  </div>

                  <div className={styles.providerActions}>
                    <Button view="action" size="s" onClick={() => setInstructionsFor(provider)} qa={`bot-instructions-${provider.provider}`}>
                      Как настроить
                    </Button>
                    <Button view="outlined" size="s" onClick={() => setTokenFor(provider)} qa={`bot-set-token-${provider.provider}`}>
                      {provider.tokenConfigured ? 'Изменить токен' : 'Задать токен'}
                    </Button>
                    <Button view="outlined" size="s" onClick={() => void checkProvider(provider)} loading={settingsQuery.isFetching} qa={`bot-check-${provider.provider}`}>
                      Проверить
                    </Button>
                    {provider.tokenConfigured ? (
                      <Button view="flat-danger" size="s" onClick={() => setResetTokenFor(provider)} qa={`bot-reset-token-${provider.provider}`}>
                        Сбросить токен
                      </Button>
                    ) : null}
                  </div>
                </article>
              );
            })}
          </div>
        )}
      </section>

      <section className={styles.card} aria-labelledby="bot-defaults-title">
        <div className={styles.cardHeader}>
          <div>
            <h3 id="bot-defaults-title" className={styles.cardTitle}>Общие настройки</h3>
            <Text color="secondary">
              Кошелёк, направление операции без знака и список разрешённых чатов.
            </Text>
          </div>
        </div>
        <BotDefaultsForm settings={settings} patch={patch} busy={updateMutation.isPending} onDirtyChange={onDirtyChange} />
      </section>

      {instructionsFor ? (
        <InstructionsDrawer provider={instructionsFor} onClose={() => setInstructionsFor(null)} />
      ) : null}

      {tokenFor ? (
        <TokenDialog
          provider={tokenFor}
          onClose={() => setTokenFor(null)}
          onSubmit={(token) => {
            const target = tokenFor;
            setTokenFor(null);
            if (target && token !== '') {
              void patch({ provider: target.provider, botToken: token }).then((saved) => {
                if (saved) notifySuccess('Токен сохранён', target.displayName);
              });
            }
          }}
        />
      ) : null}

      <ConfirmDialog
        open={resetTokenFor !== null}
        title="Сбросить токен?"
        message={`Токен ${resetTokenFor?.displayName ?? 'бота'} будет удалён. Без нового токена мессенджер не сможет работать.`}
        confirmLabel="Сбросить токен"
        danger
        loading={updateMutation.isPending}
        onConfirm={() => {
          const target = resetTokenFor;
          setResetTokenFor(null);
          if (target) {
            void patch({ provider: target.provider, botToken: '' }).then((saved) => {
              if (saved) notifySuccess('Токен сброшен', target.displayName);
            });
          }
        }}
        onClose={() => setResetTokenFor(null)}
        qa="bot-reset-token-confirm"
      />
    </div>
  );
}

type PatchFn = (payload: UpdateBotSettingsPayload) => Promise<boolean>;

function BotDefaultsForm({
  settings,
  patch,
  busy,
  onDirtyChange,
}: {
  settings: { defaultWalletId: number | null; defaultDirection: string; allowedChatIds: string[] };
  patch: PatchFn;
  busy: boolean;
  onDirtyChange?: (dirty: boolean) => void;
}) {
  const walletsQuery = useWalletsQuery(undefined, { enabled: true });
  const wallets = walletsQuery.data?.items ?? [];

  const [walletId, setWalletId] = useState<string>(
    settings.defaultWalletId === null ? '' : String(settings.defaultWalletId),
  );
  const [direction, setDirection] = useState<string>(settings.defaultDirection);
  const [chats, setChats] = useState<string>(settings.allowedChatIds.join(', '));
  const [chatsError, setChatsError] = useState<string | null>(null);

  const parsedChats = useMemo(
    () => chats.split(/[,\s]+/).map((part) => part.trim()).filter((part) => part.length > 0),
    [chats],
  );
  const dirty =
    walletId !== (settings.defaultWalletId === null ? '' : String(settings.defaultWalletId)) ||
    direction !== settings.defaultDirection ||
    parsedChats.join(',') !== settings.allowedChatIds.join(',');

  useEffect(() => {
    onDirtyChange?.(dirty);
  }, [dirty, onDirtyChange]);

  useEffect(() => () => onDirtyChange?.(false), [onDirtyChange]);

  useEffect(() => {
    if (!dirty) return;
    const handler = (event: BeforeUnloadEvent) => {
      event.preventDefault();
      event.returnValue = '';
    };
    window.addEventListener('beforeunload', handler);
    return () => window.removeEventListener('beforeunload', handler);
  }, [dirty]);

  const validateChats = (): boolean => {
    const invalid = parsedChats.some((part) => !/^-?\d+$/.test(part));
    setChatsError(invalid ? 'ID чатов должны быть числами через запятую' : null);
    return !invalid;
  };

  const saveDefaults = async () => {
    if (!validateChats()) return;
    const saved = await patch({
      defaultWalletId: walletId === '' ? null : Number(walletId),
      defaultDirection: direction,
      allowedChatIds: parsedChats,
    });
    if (saved) notifySuccess('Настройки ботов сохранены');
  };

  return (
    <>
      {walletsQuery.isError ? (
        <div className={styles.inlineError} role="alert">
          <Text color="danger">Не удалось загрузить кошельки: {errorToMessage(walletsQuery.error)}</Text>
          <Button view="outlined" size="s" onClick={() => void walletsQuery.refetch()}>Повторить</Button>
        </div>
      ) : null}
      <div className={styles.formGrid}>
        <div className={styles.field}>
          <label className={styles.fieldLabel} htmlFor="bot-default-wallet">Кошелёк по умолчанию</label>
          <Select
            id="bot-default-wallet"
            width="max"
            filterable
            loading={walletsQuery.isLoading}
            placeholder="Не задан"
            value={walletId === '' ? [] : [walletId]}
            onUpdate={(values) => setWalletId(values[0] ?? '')}
            disabled={wallets.length === 0 && !walletsQuery.isLoading}
            qa="bot-default-wallet-select"
          >
            {wallets.map((wallet) => (
              <Select.Option key={wallet.id} value={String(wallet.id)}>
                {wallet.name}
              </Select.Option>
            ))}
          </Select>
          <Text className={styles.hint}>
            {wallets.length === 0 && !walletsQuery.isLoading
              ? 'Нет доступных кошельков — создайте кошелёк в разделе «Кошельки».'
              : 'Используется для операций из мессенджеров, если кошелёк не указан явно.'}
          </Text>
        </div>

        <div className={styles.field}>
          <label className={styles.fieldLabel} htmlFor="bot-default-direction">Направление без знака</label>
          <Select
            id="bot-default-direction"
            width="max"
            value={[direction]}
            onUpdate={(values) => setDirection(values[0] ?? 'expense')}
            qa="bot-default-direction-select"
          >
            {Object.entries(BOT_DIRECTION_LABELS).map(([value, label]) => (
              <Select.Option key={value} value={value}>
                {label}
              </Select.Option>
            ))}
          </Select>
          <Text className={styles.hint}>Тип операции, если сумма пришла без знака.</Text>
        </div>

        <div className={styles.field}>
          <label className={styles.fieldLabel} htmlFor="bot-allowed-chats">Разрешённые чаты</label>
          <TextInput
            id="bot-allowed-chats"
            value={chats}
            onUpdate={(value) => {
              setChats(value);
              setChatsError(null);
            }}
            onBlur={validateChats}
            placeholder="Например, 123456789, -100987654321"
            errorMessage={chatsError ?? undefined}
            validationState={chatsError ? 'invalid' : undefined}
            qa="bot-allowed-chats-input"
          />
          <Text className={styles.hint}>
            ID через запятую; пусто — любые чаты. Отрицательные ID используются для групп.
          </Text>
        </div>
      </div>

      <div className={styles.actions}>
        {dirty ? <Label size="xs" theme="warning" qa="bot-defaults-unsaved">Есть несохранённые изменения</Label> : null}
        <Button view="action" loading={busy} disabled={!dirty || chatsError !== null} onClick={() => void saveDefaults()} qa="bot-defaults-submit">
          Сохранить
        </Button>
      </div>
    </>
  );
}

function InstructionsDrawer({
  provider,
  onClose,
}: {
  provider: BotProviderSettings;
  onClose: () => void;
}) {
  const command = webhookCommand(provider);
  return (
    <AppDialog
      open
      onClose={onClose}
      title={`Как настроить ${provider.displayName}`}
      subtitle="Пошаговая инструкция и команды для настройки webhook"
      variant="offcanvas"
      placement="right"
      width={520}
      qa={`bot-instructions-drawer-${provider.provider}`}
      footer={
        <div className={styles.actions}>
          <Button view="action" onClick={onClose}>Понятно</Button>
        </div>
      }
    >
      <div className={styles.instructionsBody}>
        {provider.linkInstructions ? (
          <div className={styles.instructionsBlock}>
            <div className={styles.instructionsHead}>
              <Text variant="subheader-2">Инструкция провайдера</Text>
              <Button view="outlined" size="s" onClick={() => void copyText(provider.linkInstructions ?? '')}>
                Скопировать инструкцию
              </Button>
            </div>
            <Text className={styles.instructions}>{provider.linkInstructions}</Text>
          </div>
        ) : null}
        <div className={styles.instructionsBlock}>
          <div className={styles.instructionsHead}>
            <Text variant="subheader-2">Команда настройки webhook</Text>
            <Button view="outlined" size="s" onClick={() => void copyText(command)} qa={`bot-copy-command-${provider.provider}`}>
              Скопировать команду
            </Button>
          </div>
          <code className={styles.command}>{command}</code>
          <Text className={styles.hint}>
            Выполните команду на сервере приложения после указания токена. Webhook URL формируется командой автоматически.
          </Text>
        </div>
      </div>
    </AppDialog>
  );
}

function TokenDialog({
  provider,
  onClose,
  onSubmit,
}: {
  provider: BotProviderSettings;
  onClose: () => void;
  onSubmit: (token: string) => void;
}) {
  const [token, setToken] = useState('');
  const [show, setShow] = useState(false);

  return (
    <AppDialog
      open
      onClose={onClose}
      title={`Токен — ${provider.displayName}`}
      subtitle="Токен хранится в зашифрованном виде и не отображается после сохранения."
      qa="bot-token-dialog"
      footer={
        <div className={styles.actions}>
          <Button view="outlined" onClick={onClose}>Отмена</Button>
          <Button
            view="action"
            disabled={token.trim() === ''}
            onClick={() => onSubmit(token.trim())}
            qa="bot-token-submit"
          >
            Сохранить
          </Button>
        </div>
      }
    >
      <div className={styles.dialogBody}>
        <div className={styles.field}>
          <label className={styles.fieldLabel} htmlFor="bot-token-value">Токен бота</label>
          <TextInput
            id="bot-token-value"
            type={show ? 'text' : 'password'}
            autoComplete="off"
            value={token}
            onUpdate={setToken}
            placeholder="123456:ABC-DEF…"
            endContent={
              <Button view="flat" size="s" onClick={() => setShow((value) => !value)}>
                {show ? 'Скрыть' : 'Показать'}
              </Button>
            }
            qa="bot-token-input"
          />
        </div>
      </div>
    </AppDialog>
  );
}
