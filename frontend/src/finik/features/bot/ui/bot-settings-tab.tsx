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
import { Button, DropdownMenu, Label, Select, Table, Text, TextInput } from '@gravity-ui/uikit';
import { Dialog } from '@/finik/shared/ui/app-dialog';
import type { DropdownMenuItem, TableColumnConfig } from '@gravity-ui/uikit';
import { Key, Power, TrashBin } from '@gravity-ui/icons';
import { BOT_DIRECTION_LABELS } from '../../../entities/bot';
import type { BotProviderSettings, UpdateBotSettingsPayload } from '../../../entities/bot';
import { ContentCard, ErrorState, SectionLoader } from '../../../shared/ui';
import { errorToMessage } from '../../../shared/lib/form';
import { notifyError, notifySuccess } from '../../../shared/lib/toasts';
import { useWalletsQuery } from '../../wallets/api/wallet-api';
import {
  useBotSettingsQuery,
  useUpdateBotSettingsMutation,
} from '../api/bot-api';
import styles from './bot-settings-tab.module.css';

/**
 * Вкладка «Мессенджеры» на странице настроек: включение ботов, токены,
 * кошелёк и направление по умолчанию, whitelist чатов.
 */
export function BotSettingsTab() {
  const settingsQuery = useBotSettingsQuery();
  const updateMutation = useUpdateBotSettingsMutation();

  const [tokenFor, setTokenFor] = useState<BotProviderSettings | null>(null);

  if (settingsQuery.isLoading) return <SectionLoader />;
  if (settingsQuery.isError || !settingsQuery.data) {
    return (
      <ErrorState
        message={settingsQuery.error ? errorToMessage(settingsQuery.error) : 'Настройки ботов недоступны'}
        onRetry={() => void settingsQuery.refetch()}
      />
    );
  }

  const settings = settingsQuery.data;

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

  const columns: TableColumnConfig<BotProviderSettings>[] = [
    {
      id: 'provider',
      name: 'Мессенджер',
      width: '30%',
      template: (provider) => (
        <div className={styles.providerCell}>
          <Text>{provider.displayName}</Text>
          {provider.linkInstructions ? (
            <Text variant="body-1" className={styles.instructions}>
              {provider.linkInstructions}
            </Text>
          ) : null}
        </div>
      ),
    },
    {
      id: 'status',
      name: 'Статус',
      width: '14%',
      template: (provider) =>
        provider.enabled ? (
          <Label theme="success" size="xs" qa={`bot-enabled-${provider.provider}`}>
            включён
          </Label>
        ) : (
          <Label theme="normal" size="xs" qa={`bot-disabled-${provider.provider}`}>
            выключен
          </Label>
        ),
    },
    {
      id: 'token',
      name: 'Токен',
      width: '14%',
      template: (provider) =>
        provider.tokenConfigured ? (
          <Label theme="info" size="xs" qa={`bot-token-${provider.provider}`}>
            настроен
          </Label>
        ) : (
          <Text variant="body-1" className={styles.hint} qa={`bot-token-${provider.provider}`}>
            —
          </Text>
        ),
    },
    {
      id: 'webhook',
      name: 'Webhook',
      width: '14%',
      template: (provider) =>
        provider.webhookConfigured ? (
          <Label theme="info" size="xs" qa={`bot-webhook-${provider.provider}`}>
            настроен
          </Label>
        ) : (
          <Text variant="body-1" className={styles.hint}>
            —
          </Text>
        ),
    },
    {
      id: 'actions',
      name: '',
      width: '20%',
      template: (provider) => {
        const items: DropdownMenuItem[] = [
          {
            text: provider.enabled ? 'Выключить' : 'Включить',
            iconStart: <Power width={16} height={16} />,
            action: () => {
              void patch({ provider: provider.provider, enabled: provider.enabled ? 0 : 1 });
            },
          },
          {
            text: 'Задать токен…',
            iconStart: <Key width={16} height={16} />,
            action: () => setTokenFor(provider),
          },
        ];

        if (provider.tokenConfigured) {
          items.push({
            text: 'Сбросить токен',
            theme: 'danger',
            iconStart: <TrashBin width={16} height={16} />,
            action: () => {
              void patch({ provider: provider.provider, botToken: '' });
            },
          });
        }

        return (
          <DropdownMenu
            aria-label={`Действия бота ${provider.displayName}`}
            switcher={
              <Button view="flat" qa={`bot-actions-${provider.provider}`}>
                …
              </Button>
            }
            items={items}
          />
        );
      },
    },
  ];

  return (
    <div className={styles.page}>
      <ContentCard className={styles.tableCard}>
        <Table
          width="max"
          data={settings.providers}
          columns={columns}
          qa="bot-providers-table"
        />
      </ContentCard>

      <ContentCard className={styles.formCard}>
        <Text variant="subheader-1">Общие настройки</Text>
        <BotDefaultsForm settings={settings} patch={patch} busy={updateMutation.isPending} />
      </ContentCard>

      {tokenFor ? (
        <TokenDialog
          provider={tokenFor}
          onClose={() => setTokenFor(null)}
          onSubmit={(token) => {
            const target = tokenFor;
            setTokenFor(null);
            if (target && token !== '') {
              void patch({ provider: target.provider, botToken: token });
            }
          }}
        />
      ) : null}
    </div>
  );
}

type PatchFn = (payload: UpdateBotSettingsPayload) => Promise<boolean>;

function BotDefaultsForm({
  settings,
  patch,
  busy,
}: {
  settings: { defaultWalletId: number | null; defaultDirection: string; allowedChatIds: string[] };
  patch: PatchFn;
  busy: boolean;
}) {
  const walletsQuery = useWalletsQuery(undefined, { enabled: true });
  const wallets = walletsQuery.data?.items ?? [];

  const [walletId, setWalletId] = useState<string>(
    settings.defaultWalletId === null ? '' : String(settings.defaultWalletId),
  );
  const [direction, setDirection] = useState<string>(settings.defaultDirection);
  const [chats, setChats] = useState<string>(settings.allowedChatIds.join(', '));

  const saveDefaults = async () => {
    const parsedChats = chats
      .split(/[,\s]+/)
      .map((part) => part.trim())
      .filter((part) => part.length > 0);

    const saved = await patch({
      defaultWalletId: walletId === '' ? null : Number(walletId),
      defaultDirection: direction,
      allowedChatIds: parsedChats,
    });
    if (saved) notifySuccess('Настройки ботов сохранены');
  };

  return (
    <>
      <div className={styles.form}>
        <label className={styles.field}>
          <Text variant="body-1">Кошелёк по умолчанию</Text>
          <Select
            width="max"
            placeholder="Не задан"
            value={walletId === '' ? [] : [walletId]}
            onUpdate={(values) => setWalletId(values[0] ?? '')}
            disabled={wallets.length === 0}
            qa="bot-default-wallet-select"
          >
            {wallets.map((wallet) => (
              <Select.Option key={wallet.id} value={String(wallet.id)}>
                {wallet.name}
              </Select.Option>
            ))}
          </Select>
        </label>

        <label className={styles.field}>
          <Text variant="body-1">Направление без знака</Text>
          <Select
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
        </label>

        <label className={styles.field}>
          <Text variant="body-1">Разрешённые чаты (ID через запятую)</Text>
          <TextInput
            value={chats}
            onUpdate={setChats}
            placeholder="Пусто — любые чаты"
            qa="bot-allowed-chats-input"
          />
        </label>
      </div>

      <div className={styles.actions}>
        <Button view="action" loading={busy} onClick={() => void saveDefaults()} qa="bot-defaults-submit">
          Сохранить
        </Button>
      </div>
    </>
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

  return (
    <Dialog open onClose={onClose} qa="bot-token-dialog">
      <Dialog.Header caption={`Токен — ${provider.displayName}`} />
      <Dialog.Body>
        <div className={styles.dialogBody}>
          <Text variant="body-1" className={styles.hint}>
            Токен хранится в зашифрованном виде и не отображается после сохранения.
          </Text>
          <TextInput
            value={token}
            onUpdate={setToken}
            placeholder="123456:ABC-DEF…"
            qa="bot-token-input"
          />
        </div>
      </Dialog.Body>
      <Dialog.Footer
        onClickButtonCancel={onClose}
        onClickButtonApply={() => onSubmit(token)}
        textButtonCancel="Отмена"
        textButtonApply="Сохранить"
        propsButtonApply={{ qa: 'bot-token-submit' }}
      />
    </Dialog>
  );
}
