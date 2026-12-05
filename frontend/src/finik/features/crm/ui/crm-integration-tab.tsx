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
import { Button, Checkbox, Dialog, DropdownMenu, Label, Select, Table, Text, TextInput } from '@gravity-ui/uikit';
import type { DropdownMenuItem, TableColumnConfig } from '@gravity-ui/uikit';
import { ArrowRotateLeft, CloudArrowUpIn, Copy, Key, Power, TrashBin } from '@gravity-ui/icons';
import {
  AMO_CONNECTION_STATUS_LABELS,
  AMO_CONNECTION_STATUS_THEME,
  AMO_IMPORT_ENTITY_LABELS,
  AMO_IMPORT_STATUS_LABELS,
  AMO_IMPORT_STATUS_THEME,
  CRM_EVENT_STATUS_LABELS,
  CRM_EVENT_STATUS_THEME,
  CRM_EVENT_TYPE_LABELS,
  CRM_PROVIDER_LABELS,
} from '../../../entities/crm';
import type {
  AmoConnectionTestResult,
  AmoImportRun,
  CrmEvent,
  CrmEventFilters,
  CrmProvider,
  CrmProviderCode,
  UpdateCrmSettingsPayload,
} from '../../../entities/crm';
import { API_BASE } from '../../../shared/config/env';
import { ContentCard, DataPagination, ErrorState, SectionLoader } from '../../../shared/ui';
import { formatDateTimeRu } from '../../../shared/lib/date';
import { errorToMessage } from '../../../shared/lib/form';
import { formatKopecks } from '../../../shared/lib/money';
import { usePageState } from '../../../shared/lib/use-pagination';
import { notifyError, notifySuccess } from '../../../shared/lib/toasts';
import { useWalletsQuery } from '../../wallets/api/wallet-api';
import { useModuleEnabled } from '../../modules/ui/module-gate';
import {
  useAmoConnectionQuery,
  useAmoImportRunsQuery,
  useConnectAmoMutation,
  useCrmEventsQuery,
  useCrmProvidersQuery,
  useDisconnectAmoMutation,
  useSaveAmoOAuthMutation,
  useTestAmoMutation,
  useUpdateCrmSettingsMutation,
} from '../api/crm-api';
import styles from './crm-settings-tab.module.css';

/** Полный URL webhook'а: путь с бэкенда + плейсхолдер секрета. */
function webhookUrl(path: string, secret: string | null): string | null {
  if (!secret) return null;
  return `${window.location.origin}${API_BASE}${path.replace('{secret}', secret)}`;
}

/**
 * Вкладка «Интеграция»: провайдеры (amoCRM/Битрикс24), секреты webhook'ов,
 * значения по умолчанию и журнал полученных событий.
 */
export function CrmIntegrationTab() {
  const settingsQuery = useCrmProvidersQuery();
  const updateMutation = useUpdateCrmSettingsMutation();
  const [secretFor, setSecretFor] = useState<CrmProvider | null>(null);

  if (settingsQuery.isLoading) return <SectionLoader />;
  if (settingsQuery.isError || !settingsQuery.data) {
    return (
      <ErrorState
        message={settingsQuery.error ? errorToMessage(settingsQuery.error) : 'Настройки CRM недоступны'}
        onRetry={() => void settingsQuery.refetch()}
      />
    );
  }

  const settings = settingsQuery.data;

  const patch = async (payload: UpdateCrmSettingsPayload): Promise<boolean> => {
    try {
      await updateMutation.mutateAsync(payload);
      return true;
    } catch (error) {
      notifyError('Не удалось сохранить настройки', errorToMessage(error));
      return false;
    }
  };

  const columns: TableColumnConfig<CrmProvider>[] = [
    {
      id: 'provider',
      name: 'Провайдер',
      width: '40%',
      template: (provider) => (
        <div className={styles.providerCell}>
          <Text>{provider.displayName}</Text>
          {provider.instructions ? (
            <Text variant="body-1" className={styles.instructions}>
              {provider.instructions}
            </Text>
          ) : null}
        </div>
      ),
    },
    {
      id: 'status',
      name: 'Статус',
      width: '16%',
      template: (provider) =>
        provider.enabled ? (
          <Label theme="success" size="xs" qa={`crm-enabled-${provider.code}`}>
            включён
          </Label>
        ) : (
          <Label theme="normal" size="xs" qa={`crm-disabled-${provider.code}`}>
            выключен
          </Label>
        ),
    },
    {
      id: 'secret',
      name: 'Секрет webhook',
      width: '20%',
      template: (provider) =>
        provider.webhookConfigured ? (
          <Label theme="info" size="xs" qa={`crm-secret-${provider.code}`}>
            ***
          </Label>
        ) : (
          <Text variant="body-1" className={styles.hint} qa={`crm-secret-${provider.code}`}>
            не задан
          </Text>
        ),
    },
    {
      id: 'actions',
      name: '',
      width: '24%',
      template: (provider) => {
        const items: DropdownMenuItem[] = [
          {
            text: provider.enabled ? 'Выключить' : 'Включить',
            iconStart: <Power width={16} height={16} />,
            action: () => {
              void patch({ provider: provider.code, enabled: !provider.enabled });
            },
          },
          {
            text: 'Задать секрет…',
            iconStart: <Key width={16} height={16} />,
            action: () => setSecretFor(provider),
          },
        ];

        if (provider.webhookConfigured) {
          items.push({
            text: 'Сбросить секрет',
            theme: 'danger',
            iconStart: <TrashBin width={16} height={16} />,
            action: () => {
              void patch({ provider: provider.code, webhookSecret: '' });
            },
          });
        }

        return (
          <DropdownMenu
            aria-label={`Действия провайдера ${provider.displayName}`}
            switcher={
              <Button view="flat" qa={`crm-actions-${provider.code}`}>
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
      <AmoConnectionCard />
      <AmoImportRunsCard />

      <ContentCard className={styles.tableCard}>
        <Table width="max" data={settings.providers} columns={columns} qa="crm-providers-table" />
      </ContentCard>

      <ContentCard className={styles.formCard}>
        <Text variant="subheader-1">Значения по умолчанию</Text>
        <CrmDefaultsForm settings={settings} patch={patch} busy={updateMutation.isPending} />
      </ContentCard>

      <CrmEventsJournal />

      {secretFor ? (
        <SecretDialog
          provider={secretFor}
          onClose={() => setSecretFor(null)}
          onGenerated={(secret) => {
            if (secret) notifySuccess('Секрет сгенерирован', 'Скопируйте URL webhook\'а и вставьте его в CRM');
          }}
        />
      ) : null}
    </div>
  );
}

type PatchFn = (payload: UpdateCrmSettingsPayload) => Promise<boolean>;

/**
 * Подключение к amoCRM по долгоживущему токену.
 *
 * Токен вводится только вручную, в API уходит по HTTPS и хранится на бэкенде
 * зашифрованным. Здесь показывается только маска.
 */
function AmoConnectionCard() {
  const connectionQuery = useAmoConnectionQuery();
  const connectMutation = useConnectAmoMutation();
  const testMutation = useTestAmoMutation();
  const disconnectMutation = useDisconnectAmoMutation();
  const saveOAuthMutation = useSaveAmoOAuthMutation();
  const [subdomainDraft, setSubdomainDraft] = useState<string | null>(null);
  const [oauthClientIdDraft, setOauthClientIdDraft] = useState<string | null>(null);
  const [oauthClientSecret, setOauthClientSecret] = useState('');
  const [token, setToken] = useState('');
  const [testResult, setTestResult] = useState<AmoConnectionTestResult | null>(null);
  const [disconnectOpen, setDisconnectOpen] = useState(false);

  if (connectionQuery.isLoading) return <SectionLoader />;
  if (connectionQuery.isError || !connectionQuery.data) {
    return (
      <ContentCard className={styles.formCard}>
        <ErrorState
          message={connectionQuery.error ? errorToMessage(connectionQuery.error) : 'Подключение amoCRM недоступно'}
          onRetry={() => void connectionQuery.refetch()}
        />
      </ContentCard>
    );
  }

  const state = connectionQuery.data;
  const subdomain = subdomainDraft ?? state.subdomain ?? '';
  const oauthClientId = oauthClientIdDraft ?? state.oauthClientId ?? '';
  const busy =
    connectMutation.isPending ||
    testMutation.isPending ||
    disconnectMutation.isPending ||
    saveOAuthMutation.isPending;

  const runTest = async () => {
    try {
      const result =
        token.trim() === ''
          ? await testMutation.mutateAsync({})
          : await testMutation.mutateAsync({ subdomain: subdomain.trim(), token: token.trim() });
      setTestResult(result);
      notifySuccess('Токен действителен', `Аккаунт: ${result.name} (${result.subdomain})`);
    } catch (error) {
      notifyError('Проверка не удалась', errorToMessage(error));
    }
  };

  const connect = async () => {
    if (subdomain.trim() === '' || token.trim() === '') {
      notifyError('Заполните субдомен и токен');
      return;
    }

    try {
      await connectMutation.mutateAsync({ subdomain: subdomain.trim(), token: token.trim() });
      setToken('');
      setTestResult(null);
      notifySuccess('amoCRM подключён', 'Токен сохранён в зашифрованном виде');
    } catch (error) {
      notifyError('Не удалось подключить amoCRM', errorToMessage(error));
    }
  };

  const saveOAuth = async () => {
    if (oauthClientId.trim() === '') {
      notifyError('Укажите OAuth client ID');
      return;
    }

    try {
      await saveOAuthMutation.mutateAsync({
        clientId: oauthClientId.trim(),
        clientSecret: oauthClientSecret.trim() === '' ? undefined : oauthClientSecret.trim(),
      });
      setOauthClientIdDraft(null);
      setOauthClientSecret('');
      notifySuccess('OAuth-приложение amoCRM сохранено', 'Секрет хранится в зашифрованном виде');
    } catch (error) {
      notifyError('Не удалось сохранить OAuth-приложение', errorToMessage(error));
    }
  };

  const disconnect = async () => {
    try {
      await disconnectMutation.mutateAsync();
      setDisconnectOpen(false);
      setTestResult(null);
      setOauthClientIdDraft(null);
      setOauthClientSecret('');
      notifySuccess('amoCRM отключён', 'Сохранённый токен удалён');
    } catch (error) {
      notifyError('Не удалось отключить amoCRM', errorToMessage(error));
    }
  };

  return (
    <ContentCard className={styles.formCard}>
      <div className={styles.sectionHeader}>
        <Text variant="subheader-1">Подключение amoCRM</Text>
        <Label theme={AMO_CONNECTION_STATUS_THEME[state.status]} size="xs" qa="crm-amocrm-status">
          {AMO_CONNECTION_STATUS_LABELS[state.status]}
        </Label>
      </div>

      <Text variant="body-1" className={styles.hint}>
        Доступ только на чтение: Finik забирает данные из amoCRM и ничего туда не записывает.
        Долгоживущий токен нужен для миграции, OAuth Client ID/Secret — для истории чатов в
        Imbox.
      </Text>

      {state.configured ? (
        <div className={styles.connectionSummary} data-qa="crm-amocrm-summary">
          <div className={styles.connectionRow}>
            <Text variant="body-1" className={styles.hint}>Субдомен</Text>
            <Text>{state.subdomain}</Text>
          </div>
          <div className={styles.connectionRow}>
            <Text variant="body-1" className={styles.hint}>Аккаунт</Text>
            <Text>{state.accountId ?? '—'}</Text>
          </div>
          <div className={styles.connectionRow}>
            <Text variant="body-1" className={styles.hint}>Токен</Text>
            <Text className={styles.mono}>{state.tokenMask}</Text>
          </div>
          <div className={styles.connectionRow}>
            <Text variant="body-1" className={styles.hint}>OAuth-приложение</Text>
            <Text>{state.oauthClientSecretConfigured ? 'настроено' : 'не настроено'}</Text>
          </div>
          <div className={styles.connectionRow}>
            <Text variant="body-1" className={styles.hint}>Проверен</Text>
            <Text>{state.lastCheckedAt ? formatDateTimeRu(state.lastCheckedAt) : '—'}</Text>
          </div>
          {state.lastError ? (
            <Text variant="body-1" className={styles.connectionError}>
              {state.lastError}
            </Text>
          ) : null}
        </div>
      ) : null}

      {testResult ? (
        <Text variant="body-1" className={styles.connectionSuccess}>
          Проверка успешна: {testResult.name} · {testResult.subdomain} · ID {testResult.accountId}
        </Text>
      ) : null}

      {state.configured ? (
        <div className={styles.actions}>
          <Button view="outlined" loading={testMutation.isPending} disabled={busy} onClick={() => void runTest()} qa="crm-amocrm-check-saved">
            <ArrowRotateLeft width={16} height={16} />
            Проверить подключение
          </Button>
          <Button view="outlined" disabled={busy} onClick={() => setDisconnectOpen(true)} qa="crm-amocrm-disconnect">
            <TrashBin width={16} height={16} />
            Отключить
          </Button>
        </div>
      ) : null}

      <div className={styles.connectionForm}>
        <label className={styles.field}>
          <Text variant="body-1">Субдомен amoCRM</Text>
          <TextInput
            value={subdomain}
            onUpdate={setSubdomainDraft}
            placeholder="mycompany"
            autoComplete="off"
            qa="crm-amocrm-subdomain-input"
          />
        </label>
        <label className={styles.field}>
          <Text variant="body-1">Долгоживущий токен</Text>
          <TextInput
            type="password"
            value={token}
            onUpdate={setToken}
            placeholder={state.configured ? 'Новый токен (необязательно)' : 'Вставьте токен'}
            autoComplete="new-password"
            qa="crm-amocrm-token-input"
          />
        </label>
      </div>

      <div className={styles.actions}>
        <Button view="outlined" loading={testMutation.isPending} disabled={busy || (token.trim() === '' && !state.configured)} onClick={() => void runTest()} qa="crm-amocrm-test">
          <CloudArrowUpIn width={16} height={16} />
          Проверить токен
        </Button>
        <Button view="action" loading={connectMutation.isPending} disabled={busy || token.trim() === '' || subdomain.trim() === ''} onClick={() => void connect()} qa="crm-amocrm-connect">
          Подключить
        </Button>
      </div>

      <div className={styles.connectionForm}>
        <div className={styles.connectionFormHeader}>
          <Text variant="subheader-1">OAuth-приложение amoCRM</Text>
          <Text variant="body-1" className={styles.hint}>
            Нужно для доступа Imbox к истории чатов (scope external_chat_history). Client ID и
            Client Secret берутся из настроек интеграции amoCRM. Redirect URI регистрируется в
            amoCRM автоматически по текущему хосту.
          </Text>
        </div>
        <label className={styles.field}>
          <Text variant="body-1">OAuth Client ID</Text>
          <TextInput
            value={oauthClientId}
            onUpdate={setOauthClientIdDraft}
            placeholder="xxxxxxxx-xxxx-xxxx-xxxx-xxxxxxxxxxxx"
            autoComplete="off"
            disabled={!state.configured}
            qa="crm-amocrm-oauth-client-id"
          />
        </label>
        <label className={styles.field}>
          <Text variant="body-1">OAuth Client Secret</Text>
          <TextInput
            type="password"
            value={oauthClientSecret}
            onUpdate={setOauthClientSecret}
            placeholder={
              state.oauthClientSecretConfigured
                ? 'Секрет сохранён (оставьте пустым, чтобы не менять)'
                : 'Вставьте client secret'
            }
            autoComplete="new-password"
            disabled={!state.configured}
            qa="crm-amocrm-oauth-client-secret"
          />
        </label>
        {!state.configured ? (
          <Text variant="body-1" className={styles.hint}>
            Сначала подключите amoCRM по субдомену и долгоживущему токену.
          </Text>
        ) : null}
      </div>

      <div className={styles.actions}>
        <Button
          view="outlined"
          loading={saveOAuthMutation.isPending}
          disabled={busy || oauthClientId.trim() === '' || !state.configured}
          onClick={() => void saveOAuth()}
          qa="crm-amocrm-oauth-save"
        >
          Сохранить OAuth-приложение
        </Button>
      </div>

      <Dialog open={disconnectOpen} onClose={() => setDisconnectOpen(false)} qa="crm-amocrm-disconnect-dialog">
        <Dialog.Header caption="Отключить amoCRM?" />
        <Dialog.Body>
          <Text variant="body-1">
            Сохранённый токен будет удалён. Уже импортированные данные останутся в Finik.
          </Text>
        </Dialog.Body>
        <Dialog.Footer
          onClickButtonCancel={() => setDisconnectOpen(false)}
          textButtonCancel="Отмена"
          textButtonApply="Отключить"
          onClickButtonApply={() => void disconnect()}
          propsButtonApply={{ view: 'action', qa: 'crm-amocrm-disconnect-confirm' }}
        />
      </Dialog>
    </ContentCard>
  );
}

/**
 * История запусков миграции. Сами запуски выполняются CLI-командами
 * `crm:amocrm:extract` и `crm:amocrm:load`, чтобы не держать HTTP-запрос
 * открытым на время выгрузки тысяч сущностей.
 */
function AmoImportRunsCard() {
  const runsQuery = useAmoImportRunsQuery();
  const runs = runsQuery.data?.items ?? [];

  const columns: TableColumnConfig<AmoImportRun>[] = [
    {
      id: 'phase',
      name: 'Фаза',
      template: (run) => (run.phase === 'extract' ? 'Выгрузка' : run.phase === 'load' ? 'Загрузка' : 'Проверка'),
    },
    {
      id: 'entityType',
      name: 'Сущность',
      template: (run) => AMO_IMPORT_ENTITY_LABELS[run.entityType] ?? run.entityType,
    },
    {
      id: 'status',
      name: 'Статус',
      template: (run) => (
        <Label theme={AMO_IMPORT_STATUS_THEME[run.status]} size="xs">
          {AMO_IMPORT_STATUS_LABELS[run.status]}
        </Label>
      ),
    },
    {
      id: 'counts',
      name: 'Загружено / пропущено / ошибок',
      template: (run) => `${run.extractedCount} / ${run.skippedCount} / ${run.failedCount}`,
    },
    {
      id: 'finishedAt',
      name: 'Завершён',
      template: (run) => (run.finishedAt ? formatDateTimeRu(run.finishedAt) : '—'),
    },
    {
      id: 'lastError',
      name: 'Ошибка',
      template: (run) => run.lastError ?? '—',
    },
  ];

  return (
    <ContentCard className={styles.tableCard}>
      <div className={styles.sectionHeader}>
        <Text variant="subheader-1">Миграция из amoCRM</Text>
        <Button
          view="outlined"
          loading={runsQuery.isFetching}
          onClick={() => void runsQuery.refetch()}
          qa="crm-amocrm-runs-refresh"
        >
          <ArrowRotateLeft width={16} height={16} />
          Обновить
        </Button>
      </div>
      <Text variant="body-1" className={styles.hint}>
        Выгрузка и загрузка запускаются командами в контейнере: `make yii crm:amocrm:extract` и
        `make yii crm:amocrm:load`. Здесь виден прогресс и ошибки последних запусков.
      </Text>
      {runsQuery.isError ? (
        <ErrorState
          message={runsQuery.error ? errorToMessage(runsQuery.error) : 'История миграции недоступна'}
          onRetry={() => void runsQuery.refetch()}
        />
      ) : (
        <Table width="max" data={runs} columns={columns} qa="crm-amocrm-runs-table" />
      )}
    </ContentCard>
  );
}

function CrmDefaultsForm({
  settings,
  patch,
  busy,
}: {
  settings: { defaultDueDays: number; defaultWalletId: number | null; handleStageChanged: boolean };
  patch: PatchFn;
  busy: boolean;
}) {
  const walletsQuery = useWalletsQuery(undefined, { enabled: true });
  const wallets = walletsQuery.data?.items ?? [];

  const [dueDays, setDueDays] = useState<string>(String(settings.defaultDueDays));
  const [walletId, setWalletId] = useState<string>(
    settings.defaultWalletId === null ? '' : String(settings.defaultWalletId),
  );
  const [handleStage, setHandleStage] = useState<boolean>(settings.handleStageChanged);

  const save = async () => {
    const parsedDays = Number.parseInt(dueDays, 10);
    const saved = await patch({
      defaultDueDays: Number.isNaN(parsedDays) || parsedDays < 0 ? 0 : parsedDays,
      defaultWalletId: walletId === '' ? null : Number(walletId),
      handleStageChanged: handleStage,
    });
    if (saved) notifySuccess('Настройки CRM сохранены');
  };

  return (
    <>
      <div className={styles.form}>
        <label className={styles.field}>
          <Text variant="body-1">Срок оплаты по умолчанию, дней</Text>
          <TextInput
            type="number"
            value={dueDays}
            onUpdate={setDueDays}
            placeholder="0"
            qa="crm-default-due-days-input"
          />
        </label>

        <label className={styles.field}>
          <Text variant="body-1">Кошелёк по умолчанию</Text>
          <Select
            width="max"
            placeholder="Не задан"
            value={walletId === '' ? [] : [walletId]}
            onUpdate={(values) => setWalletId(values[0] ?? '')}
            disabled={wallets.length === 0}
            qa="crm-default-wallet-select"
          >
            {wallets.map((wallet) => (
              <Select.Option key={wallet.id} value={String(wallet.id)}>
                {wallet.name}
              </Select.Option>
            ))}
          </Select>
        </label>

        <label className={styles.field}>
          <Text variant="body-1">Смена стадии сделки</Text>
          <Checkbox
            checked={handleStage}
            onUpdate={setHandleStage}
            content="Обрабатывать событие смены стадии"
            qa="crm-handle-stage-checkbox"
          />
        </label>
      </div>

      <div className={styles.actions}>
        <Button view="action" loading={busy} onClick={() => void save()} qa="crm-defaults-submit">
          Сохранить
        </Button>
      </div>
    </>
  );
}

function SecretDialog({
  provider,
  onClose,
  onGenerated,
}: {
  provider: CrmProvider;
  onClose: () => void;
  onGenerated: (secret: string | null) => void;
}) {
  const updateMutation = useUpdateCrmSettingsMutation();
  const [secret, setSecret] = useState('');
  const [generated, setGenerated] = useState<string | null>(null);

  const apply = async (payload: UpdateCrmSettingsPayload): Promise<void> => {
    try {
      const result = await updateMutation.mutateAsync(payload);
      const nextSecret = result.webhookSecret ?? null;
      if (nextSecret) {
        setGenerated(nextSecret);
        setSecret(nextSecret);
      } else {
        setGenerated(null);
        setSecret('');
      }
      onGenerated(nextSecret);
    } catch (error) {
      notifyError('Не удалось сохранить секрет', errorToMessage(error));
    }
  };

  const url = webhookUrl(provider.path, generated ?? secret ?? null);

  return (
    <Dialog open onClose={onClose} qa="crm-secret-dialog">
      <Dialog.Header caption={`Секрет webhook — ${provider.displayName}`} />
      <Dialog.Body>
        <div className={styles.dialogBody}>
          <Text variant="body-1" className={styles.hint}>
            Секрет хранится в зашифрованном виде и больше не отображается. Вставьте его в URL
            webhook&apos;а на стороне CRM.
          </Text>
          <TextInput
            value={secret}
            onUpdate={setSecret}
            placeholder="Минимум 8 символов"
            qa="crm-secret-input"
          />
          {url ? (
            <div className={styles.secretBox} data-qa="crm-webhook-url">
              <code className={styles.secretValue}>{url}</code>
              <Button
                view="flat"
                size="s"
                qa="crm-webhook-url-copy"
                onClick={() => {
                  void navigator.clipboard.writeText(url).then(() => {
                    notifySuccess('URL webhook\'а скопирован');
                  });
                }}
              >
                <Copy width={16} height={16} />
              </Button>
            </div>
          ) : (
            <Text variant="body-1" className={styles.hint}>
              Секрет не задан — задайте его вручную или сгенерируйте.
            </Text>
          )}
        </div>
      </Dialog.Body>
      <Dialog.Footer
        onClickButtonCancel={onClose}
        textButtonCancel="Закрыть"
        textButtonApply="Сохранить"
        onClickButtonApply={() => {
          if (secret !== '') void apply({ provider: provider.code, webhookSecret: secret });
        }}
        propsButtonApply={{ qa: 'crm-secret-submit' }}
      >
        <Button
          view="outlined"
          loading={updateMutation.isPending}
          onClick={() => void apply({ provider: provider.code, generateSecret: true })}
          qa="crm-secret-generate"
        >
          <ArrowRotateLeft width={16} height={16} />
          Сгенерировать
        </Button>
      </Dialog.Footer>
    </Dialog>
  );
}

function CrmEventsJournal() {
  const counterpartyEnabled = useModuleEnabled('counterparty');
  const page = usePageState();
  const [filters, setFilters] = useState<CrmEventFilters>({ provider: null, eventType: null, status: null });
  const eventsQuery = useCrmEventsQuery(filters, page.params);

  const columns: TableColumnConfig<CrmEvent>[] = [
    {
      id: 'createdAt',
      name: 'Получено',
      width: '16%',
      template: (event) => formatDateTimeRu(event.createdAt),
    },
    {
      id: 'provider',
      name: 'Провайдер',
      width: '12%',
      template: (event) => CRM_PROVIDER_LABELS[event.provider] ?? event.provider,
    },
    {
      id: 'eventType',
      name: 'Событие',
      width: '18%',
      template: (event) => CRM_EVENT_TYPE_LABELS[event.eventType] ?? event.eventType,
    },
    {
      id: 'status',
      name: 'Статус',
      width: '14%',
      template: (event) => (
        <Label theme={CRM_EVENT_STATUS_THEME[event.status] ?? 'normal'} size="xs">
          {CRM_EVENT_STATUS_LABELS[event.status] ?? event.status}
        </Label>
      ),
    },
    {
      id: 'amount',
      name: 'Сумма',
      width: '14%',
      template: (event) => (event.amount === null ? '—' : formatKopecks(event.amount, event.currency ?? 'RUB')),
    },
    {
      id: 'counterparty',
      name: counterpartyEnabled ? 'Контрагент / сделка' : 'Сделка',
      width: '26%',
      template: (event) =>
        (counterpartyEnabled ? event.counterpartyName : null) ?? event.dealName ?? '—',
    },
  ];

  return (
    <ContentCard className={styles.formCard}>
      <div className={styles.sectionHeader}>
        <Text variant="subheader-1">Журнал событий</Text>
      </div>
      <div className={styles.filters}>
        <label className={styles.filterField}>
          <Text variant="body-1">Провайдер</Text>
          <Select
            width="max"
            value={filters.provider ? [filters.provider] : []}
            onUpdate={(values) => {
              setFilters((prev) => ({ ...prev, provider: (values[0] as CrmProviderCode) ?? null }));
              page.reset();
            }}
            placeholder="Все"
            qa="crm-events-provider-filter"
          >
            <Select.Option value="amocrm">amoCRM</Select.Option>
            <Select.Option value="bitrix24">Битрикс24</Select.Option>
          </Select>
        </label>

        <label className={styles.filterField}>
          <Text variant="body-1">Тип события</Text>
          <Select
            width="max"
            value={filters.eventType ? [filters.eventType] : []}
            onUpdate={(values) => {
              setFilters((prev) => ({ ...prev, eventType: (values[0] as CrmEvent['eventType']) ?? null }));
              page.reset();
            }}
            placeholder="Все"
            qa="crm-events-type-filter"
          >
            <Select.Option value="deal_won">Сделка выиграна</Select.Option>
            <Select.Option value="deal_lost">Сделка проиграна</Select.Option>
            <Select.Option value="deal_stage_changed">Смена стадии</Select.Option>
          </Select>
        </label>

        <label className={styles.filterField}>
          <Text variant="body-1">Статус</Text>
          <Select
            width="max"
            value={filters.status ? [filters.status] : []}
            onUpdate={(values) => {
              setFilters((prev) => ({ ...prev, status: (values[0] as CrmEvent['status']) ?? null }));
              page.reset();
            }}
            placeholder="Все"
            qa="crm-events-status-filter"
          >
            <Select.Option value="received">Получено</Select.Option>
            <Select.Option value="processed">Обработано</Select.Option>
            <Select.Option value="skipped">Пропущено</Select.Option>
            <Select.Option value="failed">Ошибка</Select.Option>
          </Select>
        </label>
      </div>

      {eventsQuery.isError ? (
        <ErrorState
          message={errorToMessage(eventsQuery.error)}
          onRetry={() => void eventsQuery.refetch()}
        />
      ) : (
        <Table
          width="max"
          data={eventsQuery.data?.items ?? []}
          columns={columns}
          getRowId={(event) => String(event.id)}
          qa="crm-events-table"
        />
      )}
      <DataPagination page={eventsQuery.data} onPageChange={page.onPageChange} />
    </ContentCard>
  );
}
