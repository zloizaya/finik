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

import { useId, useMemo, useState } from 'react';
import type { ReactNode } from 'react';
import { Button, Checkbox, Disclosure, DropdownMenu, Label, Link, Select, Skeleton, Table, Text, TextInput, Tooltip } from '@gravity-ui/uikit';
import { Dialog } from '@/finik/shared/ui/app-dialog';
import type { DropdownMenuItem, TableColumnConfig } from '@gravity-ui/uikit';
import {
  ArrowDownToLine,
  ArrowRotateLeft,
  ArrowUpFromLine,
  CloudArrowUpIn,
  Copy,
  EllipsisVertical,
  Eye,
  EyeSlash,
  Key,
  Power,
  TrashBin,
} from '@gravity-ui/icons';
import {
  AMO_CONNECTION_STATUS_LABELS,
  AMO_CONNECTION_STATUS_THEME,
  AMO_IMPORT_ENTITY_LABELS,
  AMO_IMPORT_PHASE_LABELS,
  AMO_IMPORT_STATUS_LABELS,
  AMO_IMPORT_STATUS_THEME,
  CRM_EVENT_STATUS_LABELS,
  CRM_EVENT_STATUS_THEME,
  CRM_EVENT_TYPE_LABELS,
  CRM_MAX_DUE_DAYS,
  CRM_PROVIDER_LABELS,
} from '@/finik/entities/crm';
import type {
  AmoConnection,
  AmoConnectionTestResult,
  AmoImportRun,
  AmoImportSummary,
  CrmEvent,
  CrmEventFilters,
  CrmEventStatus,
  CrmEventType,
  CrmProvider,
  CrmProviderCode,
  CrmSettings,
  UpdateCrmSettingsPayload,
} from '@/finik/entities/crm';
import { API_BASE } from '@/finik/shared/config/env';
import { ContentCard, DataPagination, EmptyState, ErrorState, SectionLoader } from '@/finik/shared/ui';
import {
  DataCard,
  DataCardList,
  DataCardRow,
  ResponsiveFilters,
  SortableHeader,
  TableMeta,
  TableSkeleton,
  TwoLineCell,
} from '@/finik/shared/ui/data-table';
import { ConfirmDialog } from '@/finik/shared/ui/confirm-dialog';
import { formatDateTimeRu } from '@/finik/shared/lib/date';
import { errorToMessage } from '@/finik/shared/lib/form';
import { formatKopecks } from '@/finik/shared/lib/money';
import { usePageState } from '@/finik/shared/lib/use-pagination';
import { notifyError, notifySuccess } from '@/finik/shared/lib/toasts';
import { useWalletsQuery } from '@/finik/features/wallets/api/wallet-api';
import { useModuleEnabled } from '@/finik/features/modules/ui/module-gate';
import { AmoImboxOAuthStatus } from './amo-imbox-oauth-status';
import {
  useAmoConnectionQuery,
  useAmoExtractMutation,
  useAmoImportRunsQuery,
  useAmoLoadMutation,
  useConnectAmoMutation,
  useCrmEventsQuery,
  useCrmProvidersQuery,
  useDisconnectAmoMutation,
  useSaveAmoOAuthMutation,
  useTestAmoMutation,
  useUpdateCrmSettingsMutation,
} from '../api/crm-api';
import styles from './crm-integration-tab.module.css';

const AMO_TOKEN_HELP_URL = 'https://www.amocrm.ru/developers/';
const IMPORT_RUNS_PREVIEW_LIMIT = 10;

const MIGRATION_COMMANDS = [
  {
    command: 'make yii crm:amocrm:extract',
    description: 'Выгрузка справочников и сущностей amoCRM в runtime/amocrm-raw.',
  },
  {
    command: 'make yii crm:amocrm:load',
    description: 'Идемпотентная загрузка сохранённых данных в Finik.',
  },
] as const;

const PROVIDER_FILTER_OPTIONS: Array<[CrmProviderCode, string]> = [
  ['amocrm', CRM_PROVIDER_LABELS.amocrm],
  ['bitrix24', CRM_PROVIDER_LABELS.bitrix24],
];

const EVENT_TYPE_FILTER_OPTIONS: Array<[CrmEventType, string]> = [
  ['deal_won', CRM_EVENT_TYPE_LABELS.deal_won],
  ['deal_lost', CRM_EVENT_TYPE_LABELS.deal_lost],
  ['deal_stage_changed', CRM_EVENT_TYPE_LABELS.deal_stage_changed],
];

const EVENT_STATUS_FILTER_OPTIONS: Array<[CrmEventStatus, string]> = [
  ['received', CRM_EVENT_STATUS_LABELS.received],
  ['processed', CRM_EVENT_STATUS_LABELS.processed],
  ['skipped', CRM_EVENT_STATUS_LABELS.skipped],
  ['failed', CRM_EVENT_STATUS_LABELS.failed],
];

type InlineMessage = { tone: 'success' | 'danger'; text: string };
type EventSortField = 'createdAt' | 'amount';
type EventSort = { field: EventSortField; order: 'asc' | 'desc' };
type PatchFn = (payload: UpdateCrmSettingsPayload) => Promise<boolean>;

/** Полный URL webhook'а: путь с бэкенда + секрет. */
function webhookUrl(path: string, secret: string | null): string | null {
  if (!secret) return null;
  const origin = typeof window === 'undefined' ? '' : window.location.origin;
  return `${origin}${API_BASE}${path.replace('{secret}', secret)}`;
}

/** Копирование в буфер обмена с безопасным возвратом статуса. */
async function copyToClipboard(value: string): Promise<boolean> {
  try {
    await navigator.clipboard.writeText(value);
    return true;
  } catch {
    return false;
  }
}

/** Принимает `company`, `company.amocrm.ru` или полный URL и оставляет субдомен. */
function normalizeSubdomain(value: string): string {
  return value
    .trim()
    .replace(/^https?:\/\//i, '')
    .replace(/\/.*$/, '')
    .replace(/\.amocrm\.(ru|com)$/i, '')
    .toLowerCase();
}

function formatCrmDateTime(value: string): string {
  return formatDateTimeRu(value.replace('T', ' ').slice(0, 19));
}

/** Для выгрузки показываем extracted, для загрузки — фактически загруженные записи. */
function importRunProcessedCount(run: AmoImportRun): number {
  return run.phase === 'extract' ? run.extractedCount : run.loadedCount;
}

/** Короткий итог запуска миграции для inline-сообщения и toast'а. */
function importSummaryMessage(summary: AmoImportSummary): string {
  const { totals } = summary;
  if (summary.phase === 'extract') {
    return `Выгружено ${totals.extractedCount} записей, ошибок ${totals.failedCount}.`;
  }
  return `Загружено ${totals.loadedCount}, пропущено ${totals.skippedCount}, ошибок ${totals.failedCount}.`;
}

function connectionStatusHint(state: AmoConnection): string {
  if (state.status === 'connected') {
    const checked = state.lastCheckedAt
      ? `Последняя проверка: ${formatCrmDateTime(state.lastCheckedAt)}.`
      : 'Токен сохранён.';
    return `Подключение активно. ${checked}`;
  }
  if (state.status === 'invalid') {
    return state.lastError ?? 'Токен недействителен или истёк. Проверьте его в amoCRM и подключите заново.';
  }
  return 'Сохранённый токен отсутствует. Заполните субдомен и долгоживущий токен, чтобы подключить amoCRM.';
}

function useCrmSettingsPatch(): { patch: PatchFn; busy: boolean } {
  const updateMutation = useUpdateCrmSettingsMutation();

  const patch = async (payload: UpdateCrmSettingsPayload): Promise<boolean> => {
    try {
      await updateMutation.mutateAsync(payload);
      return true;
    } catch (error) {
      notifyError('Не удалось сохранить настройки CRM', errorToMessage(error));
      return false;
    }
  };

  return { patch, busy: updateMutation.isPending };
}

/** Нумерованная карточка раздела с единым ритмом отступов. */
function IntegrationSection({
  number,
  title,
  description,
  aside,
  footer,
  children,
}: {
  number: number;
  title: string;
  description: string;
  aside?: ReactNode;
  footer?: ReactNode;
  children: ReactNode;
}) {
  const headingId = useId();

  return (
    <ContentCard className={styles.sectionCard}>
      <section aria-labelledby={headingId} className={styles.section}>
        <header className={styles.sectionHeader}>
          <span className={styles.stepNumber} aria-hidden="true">
            {number}
          </span>
          <div className={styles.sectionHeading}>
            <h2 id={headingId} className={styles.sectionTitle}>
              <span className={styles.visuallyHidden}>Шаг {number}. </span>
              {title}
            </h2>
            <p className={styles.sectionDescription}>{description}</p>
          </div>
          {aside ? <div className={styles.sectionAside}>{aside}</div> : null}
        </header>
        <div className={styles.sectionContent}>{children}</div>
        {footer ? <footer className={styles.sectionFooter}>{footer}</footer> : null}
      </section>
    </ContentCard>
  );
}

/**
 * Вкладка «Интеграция»: подключение amoCRM, миграция, провайдеры, значения
 * по умолчанию и журнал событий.
 */
export function CrmIntegrationTab() {
  const [secretFor, setSecretFor] = useState<CrmProvider | null>(null);
  const [revealedSecrets, setRevealedSecrets] = useState<Partial<Record<CrmProviderCode, string>>>({});

  const rememberSecret = (provider: CrmProviderCode, secret: string | null) => {
    setRevealedSecrets((previous) => {
      const next = { ...previous };
      if (secret) {
        next[provider] = secret;
      } else {
        delete next[provider];
      }
      return next;
    });
  };

  const forgetSecret = (provider: CrmProviderCode) => {
    setRevealedSecrets((previous) => {
      const next = { ...previous };
      delete next[provider];
      return next;
    });
  };

  return (
    <div className={styles.page}>
      <AmoConnectionCard />
      <AmoImportRunsCard />
      <CrmProvidersCard
        secrets={revealedSecrets}
        onManageSecret={setSecretFor}
        onForgetSecret={forgetSecret}
      />
      <CrmDefaultsCard />
      <CrmEventsJournal />

      {secretFor ? (
        <SecretDialog
          provider={secretFor}
          onClose={() => setSecretFor(null)}
          onGenerated={rememberSecret}
        />
      ) : null}
    </div>
  );
}

/** Компактный статус подключения рядом с заголовком раздела. */
function AmoConnectionStatus({ state }: { state: AmoConnection }) {
  const label = AMO_CONNECTION_STATUS_LABELS[state.status];
  const hint = connectionStatusHint(state);

  return (
    <Tooltip content={hint} openDelay={200}>
      <span
        className={styles.statusTrigger}
        role="note"
        tabIndex={0}
        aria-label={`Статус подключения amoCRM: ${label}. ${hint}`}
      >
        <Label theme={AMO_CONNECTION_STATUS_THEME[state.status]} size="xs" qa="crm-amocrm-status">
          {label}
        </Label>
      </span>
    </Tooltip>
  );
}

function AmoConnectionCard() {
  const connectionQuery = useAmoConnectionQuery();

  let body: ReactNode;
  if (connectionQuery.isLoading) {
    body = <SectionLoader label="Загрузка подключения amoCRM" />;
  } else if (connectionQuery.isError || !connectionQuery.data) {
    body = (
      <ErrorState
        message={
          connectionQuery.error
            ? errorToMessage(connectionQuery.error)
            : 'Подключение amoCRM недоступно'
        }
        onRetry={() => void connectionQuery.refetch()}
      />
    );
  } else {
    body = <AmoConnectionForm state={connectionQuery.data} />;
  }

  return (
    <IntegrationSection
      number={1}
      title="Подключение amoCRM"
      description="Доступ только на чтение: Finik забирает данные из amoCRM и ничего туда не записывает."
      aside={connectionQuery.data ? <AmoConnectionStatus state={connectionQuery.data} /> : undefined}
    >
      {body}
    </IntegrationSection>
  );
}

function AmoConnectionForm({ state }: { state: AmoConnection }) {
  const connectMutation = useConnectAmoMutation();
  const testMutation = useTestAmoMutation();
  const disconnectMutation = useDisconnectAmoMutation();
  const saveOAuthMutation = useSaveAmoOAuthMutation();

  const [subdomainDraft, setSubdomainDraft] = useState<string | null>(null);
  const [oauthClientIdDraft, setOauthClientIdDraft] = useState<string | null>(null);
  const [oauthClientSecret, setOauthClientSecret] = useState('');
  const [token, setToken] = useState('');
  const [showToken, setShowToken] = useState(false);
  const [operation, setOperation] = useState<InlineMessage | null>(null);
  const [oauthMessage, setOauthMessage] = useState<InlineMessage | null>(null);
  const [disconnectOpen, setDisconnectOpen] = useState(false);

  const subdomain = subdomainDraft ?? state.subdomain ?? '';
  const normalizedSubdomain = normalizeSubdomain(subdomain);
  const storedSubdomain = normalizeSubdomain(state.subdomain ?? '');
  const oauthClientId = oauthClientIdDraft ?? state.oauthClientId ?? '';
  const tokenValue = token.trim();

  const busy =
    connectMutation.isPending ||
    testMutation.isPending ||
    disconnectMutation.isPending ||
    saveOAuthMutation.isPending;

  const savedConnectionTestable =
    state.configured && tokenValue === '' && normalizedSubdomain === storedSubdomain;

  let testDisabledReason: string | null = null;
  if (busy) {
    testDisabledReason = 'Дождитесь завершения текущей операции';
  } else if (normalizedSubdomain === '') {
    testDisabledReason = 'Укажите субдомен amoCRM';
  } else if (tokenValue === '' && !savedConnectionTestable) {
    testDisabledReason = 'Введите токен или верните сохранённый субдомен';
  }

  let connectDisabledReason: string | null = null;
  if (busy) {
    connectDisabledReason = 'Дождитесь завершения текущей операции';
  } else if (normalizedSubdomain === '') {
    connectDisabledReason = 'Укажите субдомен amoCRM';
  } else if (tokenValue === '') {
    connectDisabledReason = 'Введите долгоживущий токен';
  }

  const runTest = async () => {
    if (testDisabledReason !== null) return;
    setOperation(null);

    try {
      const result: AmoConnectionTestResult =
        tokenValue === ''
          ? await testMutation.mutateAsync({})
          : await testMutation.mutateAsync({ subdomain: normalizedSubdomain, token: tokenValue });
      setOperation({
        tone: 'success',
        text: `Проверка успешна: ${result.name} · ${result.subdomain} · ID ${result.accountId}`,
      });
      notifySuccess('Токен действителен', `Аккаунт: ${result.name} (${result.subdomain})`);
    } catch (error) {
      const message = errorToMessage(error);
      setOperation({ tone: 'danger', text: `Проверка не удалась: ${message}` });
      notifyError('Проверка не удалась', message);
    }
  };

  const connect = async () => {
    if (connectDisabledReason !== null) return;
    setOperation(null);

    try {
      await connectMutation.mutateAsync({ subdomain: normalizedSubdomain, token: tokenValue });
      setToken('');
      setShowToken(false);
      setOperation({
        tone: 'success',
        text: 'amoCRM подключён. Токен сохранён в зашифрованном виде.',
      });
      notifySuccess('amoCRM подключён', 'Токен сохранён в зашифрованном виде');
    } catch (error) {
      const message = errorToMessage(error);
      setOperation({ tone: 'danger', text: `Не удалось подключить amoCRM: ${message}` });
      notifyError('Не удалось подключить amoCRM', message);
    }
  };

  const saveOAuth = async () => {
    if (oauthClientId.trim() === '' || !state.configured) return;
    setOauthMessage(null);

    try {
      await saveOAuthMutation.mutateAsync({
        clientId: oauthClientId.trim(),
        clientSecret: oauthClientSecret.trim() === '' ? undefined : oauthClientSecret.trim(),
      });
      setOauthClientIdDraft(null);
      setOauthClientSecret('');
      setOauthMessage({
        tone: 'success',
        text: 'OAuth-приложение сохранено. Секрет хранится в зашифрованном виде.',
      });
      notifySuccess('OAuth-приложение amoCRM сохранено', 'Секрет хранится в зашифрованном виде');
    } catch (error) {
      const message = errorToMessage(error);
      setOauthMessage({ tone: 'danger', text: `Не удалось сохранить OAuth-приложение: ${message}` });
      notifyError('Не удалось сохранить OAuth-приложение', message);
    }
  };

  const disconnect = async () => {
    try {
      await disconnectMutation.mutateAsync();
      setDisconnectOpen(false);
      setSubdomainDraft(null);
      setToken('');
      setShowToken(false);
      setOauthClientIdDraft(null);
      setOauthClientSecret('');
      setOauthMessage(null);
      setOperation({ tone: 'success', text: 'amoCRM отключён. Сохранённый токен удалён.' });
      notifySuccess('amoCRM отключён', 'Сохранённый токен удалён');
    } catch (error) {
      notifyError('Не удалось отключить amoCRM', errorToMessage(error));
    }
  };

  const handleSubdomainBlur = () => {
    const normalized = normalizeSubdomain(subdomain);
    if (normalized !== subdomain) setSubdomainDraft(normalized);
  };

  return (
    <>
      {state.configured ? (
        <div className={styles.connectionMeta} data-qa="crm-amocrm-summary">
          <dl className={styles.metaGrid}>
            <div className={styles.metaItem}>
              <dt>Аккаунт</dt>
              <dd>{state.accountId ?? '—'}</dd>
            </div>
            <div className={styles.metaItem}>
              <dt>Токен</dt>
              <dd className={styles.mono}>{state.tokenMask ?? '—'}</dd>
            </div>
            <div className={styles.metaItem}>
              <dt>Проверен</dt>
              <dd>{state.lastCheckedAt ? formatCrmDateTime(state.lastCheckedAt) : '—'}</dd>
            </div>
            <div className={styles.metaItem}>
              <dt>OAuth-приложение</dt>
              <dd>{state.oauthClientSecretConfigured ? 'Настроено' : 'Не настроено'}</dd>
            </div>
          </dl>
          {state.lastError ? (
            <Text variant="body-1" color="danger" role="alert" className={styles.metaError}>
              {state.lastError}
            </Text>
          ) : null}
          <div className={styles.metaFooter}>
            <Button
              view="flat-danger"
              size="s"
              disabled={busy}
              onClick={() => setDisconnectOpen(true)}
              qa="crm-amocrm-disconnect"
            >
              <TrashBin width={16} height={16} aria-hidden />
              Отключить
            </Button>
          </div>
        </div>
      ) : null}

      <div className={styles.connectionGrid}>
        <div className={styles.field}>
          <label className={styles.fieldLabel} htmlFor="crm-amocrm-subdomain-input">
            Субдомен amoCRM
          </label>
          <TextInput
            id="crm-amocrm-subdomain-input"
            value={subdomain}
            onUpdate={setSubdomainDraft}
            onBlur={handleSubdomainBlur}
            placeholder="company"
            autoComplete="off"
            endContent={<span className={styles.inputSuffix}>.amocrm.ru</span>}
            qa="crm-amocrm-subdomain-input"
          />
          <span className={styles.fieldHint}>Для company.amocrm.ru укажите company.</span>
        </div>

        <div className={styles.field}>
          <label className={styles.fieldLabel} htmlFor="crm-amocrm-token-input">
            Долгоживущий токен
          </label>
          <TextInput
            id="crm-amocrm-token-input"
            type={showToken ? 'text' : 'password'}
            value={token}
            onUpdate={setToken}
            placeholder={state.configured ? 'Новый токен (необязательно)' : 'Вставьте токен'}
            autoComplete="new-password"
            note={
              state.configured
                ? `Сохранённый токен: ${state.tokenMask ?? '—'}`
                : 'Токен хранится в зашифрованном виде'
            }
            endContent={
              <Button
                view="flat"
                size="s"
                aria-label={showToken ? 'Скрыть токен' : 'Показать токен'}
                onClick={() => setShowToken((value) => !value)}
                qa="crm-amocrm-token-visibility"
              >
                {showToken ? (
                  <EyeSlash width={16} height={16} aria-hidden />
                ) : (
                  <Eye width={16} height={16} aria-hidden />
                )}
              </Button>
            }
            qa="crm-amocrm-token-input"
          />
        </div>
      </div>

      <Text variant="body-1" color="secondary" className={styles.hintText}>
        Где взять токен: в amoCRM откройте Настройки → Интеграции → Создать интеграцию →
        Долгоживущий токен. Подробнее — в{' '}
        <Link
          href={AMO_TOKEN_HELP_URL}
          target="_blank"
          rel="noreferrer"
          className={styles.inlineLink}
        >
          документации amoCRM
        </Link>
        .
      </Text>

      <div className={styles.actionsRow}>
        <Tooltip content={testDisabledReason ?? ''} disabled={testDisabledReason === null} openDelay={200}>
          <span
            className={styles.tooltipWrap}
            tabIndex={testDisabledReason !== null ? 0 : undefined}
          >
            <Button
              view="outlined"
              loading={testMutation.isPending}
              disabled={testDisabledReason !== null}
              onClick={() => void runTest()}
              qa="crm-amocrm-test"
            >
              <CloudArrowUpIn width={16} height={16} aria-hidden />
              Проверить токен
            </Button>
          </span>
        </Tooltip>

        <Tooltip
          content={connectDisabledReason ?? ''}
          disabled={connectDisabledReason === null}
          openDelay={200}
        >
          <span
            className={styles.tooltipWrap}
            tabIndex={connectDisabledReason !== null ? 0 : undefined}
          >
            <Button
              view="action"
              loading={connectMutation.isPending}
              disabled={connectDisabledReason !== null}
              onClick={() => void connect()}
              qa="crm-amocrm-connect"
            >
              Подключить
            </Button>
          </span>
        </Tooltip>
      </div>

      {testMutation.isPending || connectMutation.isPending ? (
        <Text variant="body-1" color="secondary" role="status" aria-live="polite">
          {testMutation.isPending ? 'Проверяем токен…' : 'Подключаем amoCRM…'}
        </Text>
      ) : null}

      {operation ? (
        <Text
          variant="body-1"
          role="status"
          aria-live="polite"
          className={`${styles.operationMessage} ${
            operation.tone === 'success' ? styles.successMessage : styles.dangerMessage
          }`}
        >
          {operation.text}
        </Text>
      ) : null}

      <AmoImboxOAuthStatus />

      <Disclosure
        size="m"
        className={styles.oauthDisclosure}
        qa="crm-amocrm-oauth"
        summary={
          <span className={styles.oauthSummary}>
            <Text variant="body-2">OAuth-приложение для Imbox</Text>
            <Label theme={state.oauthClientSecretConfigured ? 'success' : 'normal'} size="xs">
              {state.oauthClientSecretConfigured ? 'Настроено' : 'Не настроено'}
            </Label>
          </span>
        }
      >
        <Disclosure.Details>
          <div className={styles.oauthBody}>
            <Text variant="body-1" color="secondary">
              Нужно для доступа Imbox к истории чатов (scope external_chat_history). Client ID и
              Client Secret берутся из настроек интеграции amoCRM. Redirect URI регистрируется в
              amoCRM автоматически по текущему хосту.
            </Text>

            <div className={styles.oauthGrid}>
              <div className={styles.field}>
                <label className={styles.fieldLabel} htmlFor="crm-amocrm-oauth-client-id">
                  OAuth Client ID
                </label>
                <TextInput
                  id="crm-amocrm-oauth-client-id"
                  value={oauthClientId}
                  onUpdate={setOauthClientIdDraft}
                  placeholder="xxxxxxxx-xxxx-xxxx-xxxx-xxxxxxxxxxxx"
                  autoComplete="off"
                  disabled={!state.configured}
                  qa="crm-amocrm-oauth-client-id"
                />
              </div>

              <div className={styles.field}>
                <label className={styles.fieldLabel} htmlFor="crm-amocrm-oauth-client-secret">
                  OAuth Client Secret
                </label>
                <TextInput
                  id="crm-amocrm-oauth-client-secret"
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
              </div>
            </div>

            {!state.configured ? (
              <Text variant="body-1" color="secondary">
                Сначала подключите amoCRM по субдомену и долгоживущему токену.
              </Text>
            ) : null}

            {oauthMessage ? (
              <Text
                variant="body-1"
                role="status"
                aria-live="polite"
                className={
                  oauthMessage.tone === 'success' ? styles.successMessage : styles.dangerMessage
                }
              >
                {oauthMessage.text}
              </Text>
            ) : null}

            <div className={styles.actionsRow}>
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
          </div>
        </Disclosure.Details>
      </Disclosure>

      <Dialog
        open={disconnectOpen}
        onClose={() => setDisconnectOpen(false)}
        qa="crm-amocrm-disconnect-dialog"
      >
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
          propsButtonApply={{
            view: 'action',
            loading: disconnectMutation.isPending,
            qa: 'crm-amocrm-disconnect-confirm',
          }}
        />
      </Dialog>
    </>
  );
}

function AmoImportRunsCard() {
  const runsQuery = useAmoImportRunsQuery();
  const connectionQuery = useAmoConnectionQuery();
  const extractMutation = useAmoExtractMutation();
  const loadMutation = useAmoLoadMutation();
  const [showAllRuns, setShowAllRuns] = useState(false);
  const [migrationMessage, setMigrationMessage] = useState<InlineMessage | null>(null);
  const runs = runsQuery.data?.items ?? [];
  const visibleRuns = showAllRuns ? runs : runs.slice(0, IMPORT_RUNS_PREVIEW_LIMIT);

  const connection = connectionQuery.data;
  const migrationBusy = extractMutation.isPending || loadMutation.isPending;

  let extractDisabledReason: string | null = null;
  if (migrationBusy) {
    extractDisabledReason = 'Дождитесь завершения текущей операции';
  } else if (connectionQuery.isLoading) {
    extractDisabledReason = 'Проверяем подключение amoCRM';
  } else if (connectionQuery.isError) {
    extractDisabledReason = 'Не удалось получить состояние подключения amoCRM';
  } else if (!connection || !connection.configured) {
    extractDisabledReason = 'Сначала подключите amoCRM';
  } else if (connection.status !== 'connected') {
    extractDisabledReason = 'Проверьте подключение: токен amoCRM недействителен';
  }

  let loadDisabledReason: string | null = null;
  if (migrationBusy) {
    loadDisabledReason = 'Дождитесь завершения текущей операции';
  } else if (connectionQuery.isLoading) {
    loadDisabledReason = 'Проверяем подключение amoCRM';
  } else if (connectionQuery.isError) {
    loadDisabledReason = 'Не удалось получить состояние подключения amoCRM';
  } else if (!connection || !connection.configured) {
    loadDisabledReason = 'Сначала подключите amoCRM';
  }

  const runExtract = async () => {
    if (extractDisabledReason !== null) return;
    setMigrationMessage(null);

    try {
      const summary = await extractMutation.mutateAsync();
      const message = importSummaryMessage(summary);
      const hasErrors = summary.totals.failedCount > 0;
      setMigrationMessage({ tone: hasErrors ? 'danger' : 'success', text: message });
      if (hasErrors) {
        notifyError('Выгрузка из amoCRM завершена с ошибками', message);
      } else {
        notifySuccess('Выгрузка из amoCRM завершена', message);
      }
    } catch (error) {
      const message = errorToMessage(error);
      setMigrationMessage({ tone: 'danger', text: `Не удалось выгрузить данные: ${message}` });
      notifyError('Не удалось выгрузить данные из amoCRM', message);
    }
  };

  const runLoad = async () => {
    if (loadDisabledReason !== null) return;
    setMigrationMessage(null);

    try {
      const summary = await loadMutation.mutateAsync();
      const message = importSummaryMessage(summary);
      const hasErrors = summary.totals.failedCount > 0;
      setMigrationMessage({ tone: hasErrors ? 'danger' : 'success', text: message });
      if (hasErrors) {
        notifyError('Загрузка в Finik завершена с ошибками', message);
      } else {
        notifySuccess('Загрузка в Finik завершена', message);
      }
    } catch (error) {
      const message = errorToMessage(error);
      setMigrationMessage({ tone: 'danger', text: `Не удалось загрузить данные: ${message}` });
      notifyError('Не удалось загрузить данные в Finik', message);
    }
  };

  const columns: TableColumnConfig<AmoImportRun>[] = [
    {
      id: 'phase',
      name: 'Фаза',
      template: (run) => AMO_IMPORT_PHASE_LABELS[run.phase] ?? run.phase,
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
      template: (run) => {
        const processed = importRunProcessedCount(run);
        return (
          <span
            className={styles.countsCell}
            aria-label={`Обработано ${processed}, пропущено ${run.skippedCount}, ошибок ${run.failedCount}`}
          >
            {processed} / {run.skippedCount} /{' '}
            <span className={run.failedCount > 0 ? styles.dangerText : undefined}>
              {run.failedCount}
            </span>
          </span>
        );
      },
    },
    {
      id: 'finishedAt',
      name: 'Завершён',
      template: (run) =>
        run.finishedAt ? (
          <span className={styles.nowrap}>{formatCrmDateTime(run.finishedAt)}</span>
        ) : (
          '—'
        ),
    },
    {
      id: 'lastError',
      name: 'Ошибка',
      template: (run) =>
        run.lastError ? (
          <span className={styles.errorCell} title={run.lastError}>
            {run.lastError}
          </span>
        ) : (
          '—'
        ),
    },
  ];

  let content: ReactNode;
  if (runsQuery.isError) {
    content = (
      <ErrorState
        message={runsQuery.error ? errorToMessage(runsQuery.error) : 'История миграции недоступна'}
        onRetry={() => void runsQuery.refetch()}
      />
    );
  } else if (runsQuery.isLoading) {
    content = (
      <div className={styles.tableFrame}>
        <TableSkeleton rows={5} columns={6} label="Загрузка истории миграции" />
      </div>
    );
  } else if (runs.length === 0) {
    content = (
      <EmptyState
        title="Запусков ещё не было"
        description="Запустите выгрузку и загрузку кнопками или командами выше — здесь появится прогресс по фазам, сущностям и ошибкам."
        action={
          <Button view="outlined" onClick={() => void runsQuery.refetch()}>
            <ArrowRotateLeft width={16} height={16} aria-hidden />
            Обновить
          </Button>
        }
      />
    );
  } else {
    content = (
      <>
        <div className={styles.desktopOnly}>
          <div className={styles.tableFrame}>
            <Table
              className={styles.table}
              width="max"
              data={visibleRuns}
              columns={columns}
              getRowId={(run) => String(run.id)}
              qa="crm-amocrm-runs-table"
            />
          </div>
        </div>
        <DataCardList label="История запусков миграции" busy={runsQuery.isFetching}>
          {visibleRuns.map((run) => (
            <DataCard
              key={run.id}
              title={`${AMO_IMPORT_PHASE_LABELS[run.phase] ?? run.phase} · ${
                AMO_IMPORT_ENTITY_LABELS[run.entityType] ?? run.entityType
              }`}
              subtitle={run.startedAt ? `Начат ${formatCrmDateTime(run.startedAt)}` : undefined}
              badge={
                <Label theme={AMO_IMPORT_STATUS_THEME[run.status]} size="xs">
                  {AMO_IMPORT_STATUS_LABELS[run.status]}
                </Label>
              }
            >
              <DataCardRow label="Загружено / пропущено / ошибок">
                <span className={styles.countsCell}>
                  {importRunProcessedCount(run)} / {run.skippedCount} / {run.failedCount}
                </span>
              </DataCardRow>
              <DataCardRow label="Завершён">
                {run.finishedAt ? formatCrmDateTime(run.finishedAt) : '—'}
              </DataCardRow>
              {run.lastError ? (
                <DataCardRow label="Ошибка">
                  <span className={styles.errorText}>{run.lastError}</span>
                </DataCardRow>
              ) : null}
            </DataCard>
          ))}
        </DataCardList>
        {runs.length > IMPORT_RUNS_PREVIEW_LIMIT ? (
          <div className={styles.showMoreRow}>
            <Text variant="body-1" color="secondary">
              {showAllRuns
                ? `Все ${runs.length} запусков`
                : `Последние ${IMPORT_RUNS_PREVIEW_LIMIT} из ${runs.length}`}
            </Text>
            <Button view="flat" onClick={() => setShowAllRuns((value) => !value)}>
              {showAllRuns ? 'Свернуть' : 'Показать все'}
            </Button>
          </div>
        ) : null}
      </>
    );
  }

  return (
    <IntegrationSection
      number={2}
      title="Миграция из amoCRM"
      description="Однократный перенос данных. Кнопки запускают те же команды без аргументов; длительный запуск идёт в одном HTTP-запросе — не закрывайте вкладку до завершения."
      aside={
        <Button
          view="outlined"
          loading={runsQuery.isFetching}
          onClick={() => void runsQuery.refetch()}
          qa="crm-amocrm-runs-refresh"
        >
          <ArrowRotateLeft width={16} height={16} aria-hidden />
          Обновить
        </Button>
      }
    >
      <div className={styles.migrationActions}>
        <Tooltip
          content={extractDisabledReason ?? ''}
          disabled={extractDisabledReason === null}
          openDelay={200}
        >
          <span
            className={styles.tooltipWrap}
            tabIndex={extractDisabledReason !== null ? 0 : undefined}
          >
            <Button
              view="action"
              loading={extractMutation.isPending}
              disabled={extractDisabledReason !== null}
              onClick={() => void runExtract()}
              qa="crm-amocrm-extract"
            >
              <ArrowDownToLine width={16} height={16} aria-hidden />
              Извлечь из amoCRM
            </Button>
          </span>
        </Tooltip>

        <Tooltip
          content={loadDisabledReason ?? ''}
          disabled={loadDisabledReason === null}
          openDelay={200}
        >
          <span
            className={styles.tooltipWrap}
            tabIndex={loadDisabledReason !== null ? 0 : undefined}
          >
            <Button
              view="outlined"
              loading={loadMutation.isPending}
              disabled={loadDisabledReason !== null}
              onClick={() => void runLoad()}
              qa="crm-amocrm-load"
            >
              <ArrowUpFromLine width={16} height={16} aria-hidden />
              Загрузить в Finik
            </Button>
          </span>
        </Tooltip>
      </div>

      {migrationBusy ? (
        <Text variant="body-1" color="secondary" role="status" aria-live="polite">
          {extractMutation.isPending
            ? 'Выгружаем данные из amoCRM…'
            : 'Загружаем данные в Finik…'}
        </Text>
      ) : null}

      {migrationMessage ? (
        <Text
          variant="body-1"
          role="status"
          aria-live="polite"
          qa="crm-amocrm-migration-status"
          className={`${styles.operationMessage} ${
            migrationMessage.tone === 'success' ? styles.successMessage : styles.dangerMessage
          }`}
        >
          {migrationMessage.text}
        </Text>
      ) : null}

      <div className={styles.commandsBox}>
        {MIGRATION_COMMANDS.map(({ command, description }) => (
          <div className={styles.commandRow} key={command}>
            <div className={styles.commandText}>
              <code className={styles.commandCode}>{command}</code>
              <span className={styles.fieldHint}>{description}</span>
            </div>
            <Tooltip content="Скопировать команду" openDelay={200}>
              <Button
                view="flat"
                size="s"
                aria-label={`Скопировать команду ${command}`}
                onClick={() => {
                  void copyToClipboard(command).then((copied) => {
                    if (copied) {
                      notifySuccess('Команда скопирована', command);
                    } else {
                      notifyError('Не удалось скопировать команду', 'Буфер обмена недоступен');
                    }
                  });
                }}
              >
                <Copy width={16} height={16} aria-hidden />
              </Button>
            </Tooltip>
          </div>
        ))}
      </div>
      {content}
    </IntegrationSection>
  );
}

function CrmProvidersCard({
  secrets,
  onManageSecret,
  onForgetSecret,
}: {
  secrets: Partial<Record<CrmProviderCode, string>>;
  onManageSecret: (provider: CrmProvider) => void;
  onForgetSecret: (provider: CrmProviderCode) => void;
}) {
  const settingsQuery = useCrmProvidersQuery();
  const { patch, busy } = useCrmSettingsPatch();
  const [resetFor, setResetFor] = useState<CrmProvider | null>(null);

  const providers = settingsQuery.data?.providers ?? [];

  const toggleProvider = async (provider: CrmProvider) => {
    const saved = await patch({ provider: provider.code, enabled: !provider.enabled });
    if (saved) {
      notifySuccess(
        provider.enabled ? 'Провайдер выключен' : 'Провайдер включён',
        provider.displayName,
      );
    }
  };

  const copyWebhook = async (provider: CrmProvider) => {
    const secret = secrets[provider.code];
    const url = webhookUrl(provider.path, secret ?? (provider.webhookConfigured ? '{secret}' : null));
    if (!url) {
      notifyError('URL webhook недоступен', 'Сначала сгенерируйте секрет webhook');
      return;
    }

    const copied = await copyToClipboard(url);
    if (!copied) {
      notifyError('Не удалось скопировать URL', 'Буфер обмена недоступен');
      return;
    }

    notifySuccess(
      'URL webhook скопирован',
      secret
        ? provider.displayName
        : 'Секрет скрыт: подставьте его вместо {secret} или сгенерируйте новый.',
    );
  };

  const resetSecret = async () => {
    if (!resetFor) return;
    const saved = await patch({ provider: resetFor.code, webhookSecret: '' });
    if (saved) {
      onForgetSecret(resetFor.code);
      notifySuccess('Секрет webhook удалён', resetFor.displayName);
      setResetFor(null);
    }
  };

  const renderActions = (provider: CrmProvider, surface: 'table' | 'card') => {
    const items: DropdownMenuItem[] = [
      {
        text: provider.enabled ? 'Выключить' : 'Включить',
        iconStart: <Power width={16} height={16} aria-hidden />,
        action: () => void toggleProvider(provider),
        qa: `crm-toggle-${provider.code}`,
      },
      {
        text: 'Сгенерировать секрет…',
        iconStart: <Key width={16} height={16} aria-hidden />,
        action: () => onManageSecret(provider),
        qa: `crm-generate-secret-${provider.code}`,
      },
      {
        text: 'Задать секрет вручную…',
        iconStart: <Key width={16} height={16} aria-hidden />,
        action: () => onManageSecret(provider),
        qa: `crm-set-secret-${provider.code}`,
      },
      {
        text: 'Копировать URL webhook',
        iconStart: <Copy width={16} height={16} aria-hidden />,
        disabled: !provider.webhookConfigured,
        title: provider.webhookConfigured ? undefined : 'Сначала сгенерируйте секрет webhook',
        action: () => void copyWebhook(provider),
        qa: `crm-copy-webhook-${provider.code}`,
      },
    ];

    if (provider.webhookConfigured) {
      items.push({
        text: 'Сбросить секрет',
        theme: 'danger',
        iconStart: <TrashBin width={16} height={16} aria-hidden />,
        action: () => setResetFor(provider),
        qa: `crm-reset-secret-${provider.code}`,
      });
    }

    return (
      <DropdownMenu
        aria-label={`Действия провайдера ${provider.displayName}`}
        items={items}
        switcher={
          <Button
            view="flat"
            size="s"
            aria-label={`Действия провайдера ${provider.displayName}`}
            qa={surface === 'table' ? `crm-actions-${provider.code}` : undefined}
          >
            <EllipsisVertical width={16} height={16} aria-hidden />
          </Button>
        }
      />
    );
  };

  const columns: TableColumnConfig<CrmProvider>[] = [
    {
      id: 'provider',
      name: 'Провайдер',
      width: '42%',
      template: (provider) => (
        <TwoLineCell
          primary={provider.displayName}
          secondary={provider.instructions ?? 'Инструкция не задана'}
          secondaryTitle={provider.instructions ?? undefined}
        />
      ),
    },
    {
      id: 'status',
      name: 'Статус',
      width: '14%',
      template: (provider) =>
        provider.enabled ? (
          <Label theme="success" size="xs" qa={`crm-enabled-${provider.code}`}>
            Включён
          </Label>
        ) : (
          <Label theme="normal" size="xs" qa={`crm-disabled-${provider.code}`}>
            Выключен
          </Label>
        ),
    },
    {
      id: 'secret',
      name: 'Секрет webhook',
      width: '18%',
      template: (provider) =>
        provider.webhookConfigured ? (
          <Label theme="info" size="xs" qa={`crm-secret-${provider.code}`}>
            Задан
          </Label>
        ) : (
          <Text
            variant="body-1"
            color="secondary"
            qa={`crm-secret-${provider.code}`}
          >
            Не задан
          </Text>
        ),
    },
    {
      id: 'actions',
      name: 'Действия',
      width: '80px',
      align: 'end',
      template: (provider) => renderActions(provider, 'table'),
    },
  ];

  let content: ReactNode;
  if (settingsQuery.isError) {
    content = (
      <ErrorState
        message={
          settingsQuery.error ? errorToMessage(settingsQuery.error) : 'Настройки CRM недоступны'
        }
        onRetry={() => void settingsQuery.refetch()}
      />
    );
  } else if (settingsQuery.isLoading) {
    content = (
      <div className={styles.tableFrame}>
        <TableSkeleton rows={2} columns={4} label="Загрузка провайдеров" />
      </div>
    );
  } else if (providers.length === 0) {
    content = (
      <EmptyState
        title="Провайдеры не найдены"
        description="Бэкенд не вернул ни одного CRM-провайдера. Проверьте GET /crm/providers и повторите попытку."
        action={
          <Button view="outlined" onClick={() => void settingsQuery.refetch()}>
            Обновить
          </Button>
        }
      />
    );
  } else {
    content = (
      <>
        <div className={styles.desktopOnly}>
          <div className={styles.tableFrame}>
            <Table
              className={styles.table}
              width="max"
              data={providers}
              columns={columns}
              getRowId={(provider) => provider.code}
              qa="crm-providers-table"
            />
          </div>
        </div>
        <DataCardList label="CRM-провайдеры">
          {providers.map((provider) => (
            <DataCard
              key={provider.code}
              title={provider.displayName}
              subtitle={provider.instructions ?? 'Инструкция не задана'}
              subtitleTitle={provider.instructions ?? undefined}
              badge={
                provider.enabled ? (
                  <Label theme="success" size="xs">
                    Включён
                  </Label>
                ) : (
                  <Label theme="normal" size="xs">
                    Выключен
                  </Label>
                )
              }
              actions={renderActions(provider, 'card')}
            >
              <DataCardRow label="Секрет webhook">
                {provider.webhookConfigured ? 'Задан' : 'Не задан'}
              </DataCardRow>
            </DataCard>
          ))}
        </DataCardList>
      </>
    );
  }

  const enabledCount = providers.filter((provider) => provider.enabled).length;

  return (
    <>
      <IntegrationSection
        number={3}
        title="Провайдеры и webhook"
        description="Включите нужных провайдеров и настройте секрет. URL webhook'а копируется из меню действий."
        aside={
          settingsQuery.data ? (
            <Text variant="body-1" color="secondary">
              Включено {enabledCount} из {providers.length}
            </Text>
          ) : undefined
        }
      >
        {content}
      </IntegrationSection>

      <ConfirmDialog
        open={resetFor !== null}
        title="Сбросить секрет webhook?"
        message={
          <>
            Запросы с текущим секретом для «{resetFor?.displayName ?? ''}» перестанут приниматься.
            Новый секрет можно будет сгенерировать в меню действий.
          </>
        }
        confirmLabel="Сбросить секрет"
        danger
        loading={busy}
        onConfirm={() => void resetSecret()}
        onClose={() => setResetFor(null)}
      />
    </>
  );
}

function CrmDefaultsCard() {
  const settingsQuery = useCrmProvidersQuery();

  if (settingsQuery.isLoading) {
    return (
      <IntegrationSection
        number={4}
        title="Значения по умолчанию"
        description="Как Finik обрабатывает новые сделки и платежи, пришедшие из CRM."
      >
        <div className={styles.formSkeleton} role="status" aria-label="Загрузка значений по умолчанию">
          {Array.from({ length: 3 }, (_, index) => (
            <div className={styles.skeletonField} key={index}>
              <Skeleton width={160} height={10} />
              <Skeleton height={28} />
            </div>
          ))}
        </div>
      </IntegrationSection>
    );
  }

  if (settingsQuery.isError || !settingsQuery.data) {
    return (
      <IntegrationSection
        number={4}
        title="Значения по умолчанию"
        description="Как Finik обрабатывает новые сделки и платежи, пришедшие из CRM."
      >
        <ErrorState
          message={
            settingsQuery.error ? errorToMessage(settingsQuery.error) : 'Настройки CRM недоступны'
          }
          onRetry={() => void settingsQuery.refetch()}
        />
      </IntegrationSection>
    );
  }

  return <CrmDefaultsForm settings={settingsQuery.data} />;
}

function CrmDefaultsForm({ settings }: { settings: CrmSettings }) {
  const { patch, busy } = useCrmSettingsPatch();
  const walletsQuery = useWalletsQuery(undefined, { enabled: true });
  const wallets = walletsQuery.data?.items ?? [];

  const [dueDays, setDueDays] = useState<string>(String(settings.defaultDueDays));
  const [walletId, setWalletId] = useState<string>(
    settings.defaultWalletId === null ? '' : String(settings.defaultWalletId),
  );
  const [handleStage, setHandleStage] = useState<boolean>(settings.handleStageChanged);

  const parsedDueDays = Number.parseInt(dueDays.trim(), 10);
  const dueDaysValid =
    /^\d+$/.test(dueDays.trim()) &&
    Number.isInteger(parsedDueDays) &&
    parsedDueDays >= 0 &&
    parsedDueDays <= CRM_MAX_DUE_DAYS;

  const saveDisabledReason = !dueDaysValid
    ? `Укажите целое число дней от 0 до ${CRM_MAX_DUE_DAYS}`
    : busy
      ? 'Дождитесь завершения сохранения'
      : null;

  const save = async () => {
    if (!dueDaysValid) return;
    const saved = await patch({
      defaultDueDays: parsedDueDays,
      defaultWalletId: walletId === '' ? null : Number(walletId),
      handleStageChanged: handleStage,
    });
    if (saved) notifySuccess('Значения по умолчанию сохранены');
  };

  return (
    <IntegrationSection
      number={4}
      title="Значения по умолчанию"
      description="Как Finik обрабатывает новые сделки и платежи, пришедшие из CRM."
      footer={
        <>
          <Text variant="body-1" color="secondary" className={styles.footerNote}>
            Применяется к новым сделкам и событиям; уже созданные платежи не меняются.
          </Text>
          <Tooltip content={saveDisabledReason ?? ''} disabled={saveDisabledReason === null} openDelay={200}>
            <span
              className={styles.tooltipWrap}
              tabIndex={saveDisabledReason !== null ? 0 : undefined}
            >
              <Button
                view="action"
                loading={busy}
                disabled={saveDisabledReason !== null}
                onClick={() => void save()}
                qa="crm-defaults-submit"
              >
                Сохранить
              </Button>
            </span>
          </Tooltip>
        </>
      }
    >
      <div className={styles.defaultsGrid}>
        <div className={styles.field}>
          <label className={styles.fieldLabel} htmlFor="crm-default-due-days-input">
            Срок оплаты по умолчанию, дней
          </label>
          <div className={styles.fieldControl}>
            <TextInput
              id="crm-default-due-days-input"
              type="number"
              value={dueDays}
              onUpdate={setDueDays}
              placeholder="0"
              controlProps={{
                min: 0,
                max: CRM_MAX_DUE_DAYS,
                step: 1,
                className: styles.numericInput,
              }}
              validationState={dueDaysValid ? undefined : 'invalid'}
              errorMessage={
                dueDaysValid ? undefined : `Введите целое число от 0 до ${CRM_MAX_DUE_DAYS}`
              }
              qa="crm-default-due-days-input"
            />
          </div>
        </div>

        <div className={styles.field}>
          <label className={styles.fieldLabel} htmlFor="crm-default-wallet-select">
            Кошелёк по умолчанию
          </label>
          <div className={styles.fieldControl}>
            <Select
              id="crm-default-wallet-select"
              width="max"
              placeholder="Не задан"
              value={walletId === '' ? [] : [walletId]}
              onUpdate={(values) => setWalletId(values[0] ?? '')}
              filterable
              filterPlaceholder="Найти кошелёк"
              loading={walletsQuery.isLoading}
              disabled={wallets.length === 0}
              qa="crm-default-wallet-select"
            >
              {wallets.map((wallet) => (
                <Select.Option key={wallet.id} value={String(wallet.id)}>
                  {wallet.name}
                </Select.Option>
              ))}
            </Select>
          </div>
          {!walletsQuery.isLoading && wallets.length === 0 ? (
            <span className={styles.fieldHint}>Нет доступных кошельков.</span>
          ) : null}
        </div>

        <div className={`${styles.field} ${styles.checkboxField}`}>
          <span className={styles.fieldLabel}>Обработка событий</span>
          <div className={styles.fieldControl}>
            <Checkbox
              checked={handleStage}
              onUpdate={setHandleStage}
              content="Обрабатывать событие смены стадии"
              qa="crm-handle-stage-checkbox"
            />
          </div>
        </div>
      </div>
    </IntegrationSection>
  );
}

function SecretDialog({
  provider,
  onClose,
  onGenerated,
}: {
  provider: CrmProvider;
  onClose: () => void;
  onGenerated: (provider: CrmProviderCode, secret: string | null) => void;
}) {
  const updateMutation = useUpdateCrmSettingsMutation();
  const [secret, setSecret] = useState('');
  const [generated, setGenerated] = useState<string | null>(null);

  const apply = async (payload: UpdateCrmSettingsPayload, generatedByServer: boolean): Promise<void> => {
    try {
      const result = await updateMutation.mutateAsync(payload);
      const nextSecret =
        result.webhookSecret ??
        (payload.webhookSecret && payload.webhookSecret.trim() !== ''
          ? payload.webhookSecret.trim()
          : null);

      setGenerated(nextSecret);
      setSecret(nextSecret ?? '');
      onGenerated(provider.code, nextSecret);

      if (generatedByServer && nextSecret) {
        notifySuccess('Секрет сгенерирован', 'Скопируйте URL webhook и вставьте его в CRM');
      } else if (nextSecret) {
        notifySuccess('Секрет webhook сохранён', provider.displayName);
      }
    } catch (error) {
      notifyError('Не удалось сохранить секрет', errorToMessage(error));
    }
  };

  const url = webhookUrl(provider.path, generated ?? (secret.trim() === '' ? null : secret.trim()));

  return (
    <Dialog open onClose={onClose} qa="crm-secret-dialog">
      <Dialog.Header caption={`Секрет webhook — ${provider.displayName}`} />
      <Dialog.Body>
        <div className={styles.dialogBody}>
          <Text variant="body-1" color="secondary">
            Секрет хранится в зашифрованном виде и больше не отображается. Вставьте URL webhook&apos;а
            на стороне CRM.
          </Text>
          {provider.webhookConfigured ? (
            <Text variant="body-1" className={styles.warningMessage}>
              Генерация заменит текущий секрет: старые запросы перестанут приниматься, пока вы не
              обновите URL webhook в CRM.
            </Text>
          ) : null}
          <TextInput
            value={secret}
            onUpdate={setSecret}
            placeholder="Минимум 8 символов"
            autoComplete="new-password"
            qa="crm-secret-input"
          />
          {url ? (
            <div className={styles.secretBox} data-qa="crm-webhook-url">
              <code className={styles.secretValue}>{url}</code>
              <Tooltip content="Скопировать URL webhook" openDelay={200}>
                <Button
                  view="flat"
                  size="s"
                  aria-label="Скопировать URL webhook"
                  qa="crm-webhook-url-copy"
                  onClick={() => {
                    void copyToClipboard(url).then((copied) => {
                      if (copied) {
                        notifySuccess('URL webhook скопирован');
                      } else {
                        notifyError('Не удалось скопировать URL', 'Буфер обмена недоступен');
                      }
                    });
                  }}
                >
                  <Copy width={16} height={16} aria-hidden />
                </Button>
              </Tooltip>
            </div>
          ) : (
            <Text variant="body-1" color="secondary">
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
          if (secret.trim() !== '') {
            void apply({ provider: provider.code, webhookSecret: secret.trim() }, false);
          }
        }}
        propsButtonApply={{
          qa: 'crm-secret-submit',
          disabled: secret.trim() === '' || updateMutation.isPending,
        }}
      >
        <Button
          view="outlined"
          loading={updateMutation.isPending}
          onClick={() => void apply({ provider: provider.code, generateSecret: true }, true)}
          qa="crm-secret-generate"
        >
          <Key width={16} height={16} aria-hidden />
          Сгенерировать
        </Button>
      </Dialog.Footer>
    </Dialog>
  );
}

function EventStatusLabel({ event }: { event: CrmEvent }) {
  const label = CRM_EVENT_STATUS_LABELS[event.status] ?? event.status;
  const labelNode = (
    <Label theme={CRM_EVENT_STATUS_THEME[event.status] ?? 'normal'} size="xs">
      {label}
    </Label>
  );

  if (!event.message) return labelNode;

  return (
    <Tooltip content={event.message} openDelay={200}>
      <span
        className={styles.statusTrigger}
        role="note"
        tabIndex={0}
        aria-label={`Статус ${label}. ${event.message}`}
      >
        {labelNode}
      </span>
    </Tooltip>
  );
}

function EventAmount({ event }: { event: CrmEvent }) {
  if (event.amount === null) return <span className={styles.mutedValue}>—</span>;
  return (
    <span className={styles.amountCell}>
      {formatKopecks(event.amount, event.currency ?? 'RUB')}
    </span>
  );
}

function EventDeal({ event, counterpartyEnabled }: { event: CrmEvent; counterpartyEnabled: boolean }) {
  const primary = event.dealName ?? (counterpartyEnabled ? event.counterpartyName : null) ?? '—';
  const secondary =
    event.dealName && counterpartyEnabled && event.counterpartyName
      ? event.counterpartyName
      : null;

  return (
    <div className={styles.dealCell}>
      <span className={styles.dealTitle}>{primary}</span>
      {secondary ? <span className={styles.dealSubtitle}>{secondary}</span> : null}
    </div>
  );
}

function CrmEventsJournal() {
  const counterpartyEnabled = useModuleEnabled('counterparty');
  const page = usePageState();
  const [filters, setFilters] = useState<CrmEventFilters>({
    provider: null,
    eventType: null,
    status: null,
  });
  const [sort, setSort] = useState<EventSort | null>(null);
  const eventsQuery = useCrmEventsQuery(filters, page.params);

  const activeFilterCount = [filters.provider, filters.eventType, filters.status].filter(
    (value) => value !== null,
  ).length;
  const eventItems = eventsQuery.data?.items;

  const sortedEvents = useMemo(() => {
    const items = [...(eventItems ?? [])];
    if (!sort) return items;

    items.sort((left, right) => {
      if (sort.field === 'amount') {
        const leftAmount = left.amount ?? Number.NEGATIVE_INFINITY;
        const rightAmount = right.amount ?? Number.NEGATIVE_INFINITY;
        return sort.order === 'asc' ? leftAmount - rightAmount : rightAmount - leftAmount;
      }

      const comparison = left.createdAt.localeCompare(right.createdAt);
      return sort.order === 'asc' ? comparison : -comparison;
    });

    return items;
  }, [eventItems, sort]);

  const toggleSort = (field: EventSortField) => {
    setSort((previous) => {
      if (previous?.field === field) {
        return { field, order: previous.order === 'asc' ? 'desc' : 'asc' };
      }
      return { field, order: 'desc' };
    });
  };

  const resetFilters = () => {
    setFilters({ provider: null, eventType: null, status: null });
    page.reset();
  };

  const columns: TableColumnConfig<CrmEvent>[] = [
    {
      id: 'createdAt',
      name: () => (
        <SortableHeader
          label="Получено"
          field="createdAt"
          sort={sort?.field ?? ''}
          order={sort?.order ?? 'desc'}
          onSort={(field) => toggleSort(field as EventSortField)}
        />
      ),
      width: '16%',
      template: (event) => (
        <span className={styles.nowrap}>{formatCrmDateTime(event.createdAt)}</span>
      ),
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
      template: (event) => <EventStatusLabel event={event} />,
    },
    {
      id: 'amount',
      name: () => (
        <SortableHeader
          label="Сумма"
          field="amount"
          sort={sort?.field ?? ''}
          order={sort?.order ?? 'desc'}
          onSort={(field) => toggleSort(field as EventSortField)}
          align="end"
        />
      ),
      width: '14%',
      align: 'end',
      template: (event) => <EventAmount event={event} />,
    },
    {
      id: 'deal',
      name: 'Сделка',
      width: '26%',
      template: (event) => (
        <EventDeal event={event} counterpartyEnabled={counterpartyEnabled} />
      ),
    },
  ];

  let content: ReactNode;
  if (eventsQuery.isError) {
    content = (
      <ErrorState
        message={eventsQuery.error ? errorToMessage(eventsQuery.error) : 'Журнал недоступен'}
        onRetry={() => void eventsQuery.refetch()}
      />
    );
  } else if (eventsQuery.isLoading) {
    content = (
      <div className={styles.tableFrame}>
        <TableSkeleton rows={6} columns={6} label="Загрузка журнала событий" />
      </div>
    );
  } else if (sortedEvents.length === 0) {
    content = (
      <EmptyState
        title={activeFilterCount > 0 ? 'Ничего не найдено' : 'Событий пока нет'}
        description={
          activeFilterCount > 0
            ? 'По выбранным фильтрам событий нет. Сбросьте фильтры или измените условия.'
            : 'События появятся, когда CRM отправит первый webhook. Проверьте, что провайдер включён и URL webhook настроен в разделе 3.'
        }
        action={
          activeFilterCount > 0 ? (
            <Button view="outlined" onClick={resetFilters}>
              Сбросить фильтры
            </Button>
          ) : (
            <Button view="outlined" onClick={() => void eventsQuery.refetch()}>
              <ArrowRotateLeft width={16} height={16} aria-hidden />
              Обновить
            </Button>
          )
        }
      />
    );
  } else {
    content = (
      <>
        <div className={styles.desktopOnly}>
          <div className={styles.tableFrame}>
            <Table
              className={styles.table}
              width="max"
              data={sortedEvents}
              columns={columns}
              getRowId={(event) => String(event.id)}
              qa="crm-events-table"
            />
          </div>
        </div>
        <DataCardList label="Журнал CRM-событий" busy={eventsQuery.isFetching}>
          {sortedEvents.map((event) => (
            <DataCard
              key={event.id}
              title={CRM_EVENT_TYPE_LABELS[event.eventType] ?? event.eventType}
              subtitle={formatCrmDateTime(event.createdAt)}
              badge={<EventStatusLabel event={event} />}
            >
              <DataCardRow label="Провайдер">
                {CRM_PROVIDER_LABELS[event.provider] ?? event.provider}
              </DataCardRow>
              <DataCardRow label="Сумма">
                <EventAmount event={event} />
              </DataCardRow>
              <DataCardRow label="Сделка">
                <EventDeal event={event} counterpartyEnabled={counterpartyEnabled} />
              </DataCardRow>
            </DataCard>
          ))}
        </DataCardList>
      </>
    );
  }

  return (
    <IntegrationSection
      number={5}
      title="Журнал событий"
      description="Все полученные webhook'и: статус обработки, суммы и связанные сделки."
    >
      <ResponsiveFilters activeCount={activeFilterCount} onReset={resetFilters}>
        <div className={styles.filterField}>
          <span className={styles.filterLabel}>Провайдер</span>
          <Select
            width="max"
            aria-label="Фильтр по провайдеру"
            value={filters.provider ? [filters.provider] : []}
            onUpdate={(values) => {
              setFilters((previous) => ({
                ...previous,
                provider: (values[0] as CrmProviderCode) ?? null,
              }));
              page.reset();
            }}
            placeholder="Все"
            qa="crm-events-provider-filter"
          >
            {PROVIDER_FILTER_OPTIONS.map(([value, label]) => (
              <Select.Option key={value} value={value}>
                {label}
              </Select.Option>
            ))}
          </Select>
        </div>

        <div className={styles.filterField}>
          <span className={styles.filterLabel}>Тип события</span>
          <Select
            width="max"
            aria-label="Фильтр по типу события"
            value={filters.eventType ? [filters.eventType] : []}
            onUpdate={(values) => {
              setFilters((previous) => ({
                ...previous,
                eventType: (values[0] as CrmEventType) ?? null,
              }));
              page.reset();
            }}
            placeholder="Все"
            qa="crm-events-type-filter"
          >
            {EVENT_TYPE_FILTER_OPTIONS.map(([value, label]) => (
              <Select.Option key={value} value={value}>
                {label}
              </Select.Option>
            ))}
          </Select>
        </div>

        <div className={styles.filterField}>
          <span className={styles.filterLabel}>Статус</span>
          <Select
            width="max"
            aria-label="Фильтр по статусу события"
            value={filters.status ? [filters.status] : []}
            onUpdate={(values) => {
              setFilters((previous) => ({
                ...previous,
                status: (values[0] as CrmEventStatus) ?? null,
              }));
              page.reset();
            }}
            placeholder="Все"
            qa="crm-events-status-filter"
          >
            {EVENT_STATUS_FILTER_OPTIONS.map(([value, label]) => (
              <Select.Option key={value} value={value}>
                {label}
              </Select.Option>
            ))}
          </Select>
        </div>
      </ResponsiveFilters>

      {!eventsQuery.isError && !eventsQuery.isLoading ? (
        <TableMeta total={eventsQuery.data?.total ?? 0}>
          {sort ? (
            <span title="API не поддерживает сортировку: сортируется текущая страница">
              Сортировка: текущая страница
            </span>
          ) : null}
        </TableMeta>
      ) : null}

      {content}

      {!eventsQuery.isError ? (
        <DataPagination
          page={eventsQuery.data}
          onPageChange={page.onPageChange}
          showTotal={false}
        />
      ) : null}
    </IntegrationSection>
  );
}
