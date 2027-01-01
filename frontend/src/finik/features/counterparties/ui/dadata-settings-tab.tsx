import { useEffect, useMemo, useState } from 'react';
import { Button, Checkbox, Label, Text, TextInput } from '@gravity-ui/uikit';
import { CircleInfo, TriangleExclamation } from '@gravity-ui/icons';
import { ConfirmDialog, ErrorState, SectionLoader } from '../../../shared/ui';
import { errorToMessage } from '../../../shared/lib/form';
import { notifyError, notifySuccess } from '../../../shared/lib/toasts';
import {
  useDaDataSettingsQuery,
  useUpdateDaDataSettingsMutation,
} from '../api/counterparties-api';
import styles from './dadata-settings-tab.module.css';

const DEFAULT_SUGGESTIONS_URL = 'https://suggestions.dadata.ru/suggestions/api/4_1/rs';
const DEFAULT_CLEANER_URL = 'https://cleaner.dadata.ru/api/v1/clean';

type SavePayload = Partial<{
  enabled: boolean;
  api_key: string | null;
  secret: string | null;
  suggestions_url: string;
  cleaner_url: string;
}>;

function validateUrl(value: string, label: string): string | undefined {
  const trimmed = value.trim();
  if (trimmed === '') return `${label}: укажите URL`;
  try {
    const parsed = new URL(trimmed);
    if (parsed.protocol !== 'http:' && parsed.protocol !== 'https:') {
      return `${label}: URL должен начинаться с http:// или https://`;
    }
  } catch {
    return `${label}: некорректный URL`;
  }
  return undefined;
}

export function DaDataSettingsTab({
  onDirtyChange,
}: {
  onDirtyChange?: (dirty: boolean) => void;
} = {}) {
  const settingsQuery = useDaDataSettingsQuery();
  const updateMutation = useUpdateDaDataSettingsMutation();
  const [apiKey, setApiKey] = useState('');
  const [secret, setSecret] = useState('');
  const [showApiKey, setShowApiKey] = useState(false);
  const [showSecret, setShowSecret] = useState(false);
  const [enabled, setEnabled] = useState(false);
  const [suggestionsUrl, setSuggestionsUrl] = useState(DEFAULT_SUGGESTIONS_URL);
  const [cleanerUrl, setCleanerUrl] = useState(DEFAULT_CLEANER_URL);
  const [urlErrors, setUrlErrors] = useState<{ suggestions?: string; cleaner?: string }>({});
  const [saveError, setSaveError] = useState<string | null>(null);
  const [resetOpen, setResetOpen] = useState(false);

  const settings = settingsQuery.data;
  const settingsEnabled = settings?.enabled ?? false;
  const settingsSuggestions = settings?.suggestionsUrl ?? DEFAULT_SUGGESTIONS_URL;
  const settingsCleaner = settings?.cleanerUrl ?? DEFAULT_CLEANER_URL;

  useEffect(() => {
    if (!settings) return;
    // eslint-disable-next-line react-hooks/set-state-in-effect -- синхронизация формы с загруженными настройками
    setEnabled(settings.enabled);
    setSuggestionsUrl(settings.suggestionsUrl || DEFAULT_SUGGESTIONS_URL);
    setCleanerUrl(settings.cleanerUrl || DEFAULT_CLEANER_URL);
  }, [settings?.enabled, settings?.suggestionsUrl, settings?.cleanerUrl, settings]);

  const connectionDirty =
    enabled !== settingsEnabled || apiKey.trim() !== '' || secret.trim() !== '';
  const urlsDirty =
    suggestionsUrl.trim() !== settingsSuggestions.trim() ||
    cleanerUrl.trim() !== settingsCleaner.trim();
  const anyDirty = connectionDirty || urlsDirty;

  useEffect(() => {
    onDirtyChange?.(anyDirty);
  }, [anyDirty, onDirtyChange]);

  useEffect(() => () => onDirtyChange?.(false), [onDirtyChange]);

  useEffect(() => {
    if (!anyDirty) return;
    const handler = (event: BeforeUnloadEvent) => {
      event.preventDefault();
      event.returnValue = '';
    };
    window.addEventListener('beforeunload', handler);
    return () => window.removeEventListener('beforeunload', handler);
  }, [anyDirty]);

  const configured = settings?.configured === true;
  const status = useMemo(() => {
    if (saveError) return { theme: 'danger' as const, label: 'Ошибка' };
    if (configured) return { theme: 'success' as const, label: 'Настроено' };
    return { theme: 'warning' as const, label: 'Не настроено' };
  }, [configured, saveError]);

  if (settingsQuery.isLoading) return <SectionLoader label="Загрузка настроек DaData" />;
  if (settingsQuery.isError || !settings) {
    return (
      <ErrorState
        message={settingsQuery.isError ? errorToMessage(settingsQuery.error) : 'Настройки DaData недоступны'}
        onRetry={() => void settingsQuery.refetch()}
      />
    );
  }

  const save = async (payload: SavePayload, successTitle: string): Promise<boolean> => {
    setSaveError(null);
    try {
      await updateMutation.mutateAsync(payload);
      notifySuccess(successTitle, 'Секреты не возвращаются через API');
      return true;
    } catch (error) {
      const message = errorToMessage(error);
      setSaveError(message);
      notifyError('Не удалось сохранить настройки DaData', message);
      return false;
    }
  };

  const saveConnection = async () => {
    const payload: SavePayload = { enabled };
    const trimmedApiKey = apiKey.trim();
    if (trimmedApiKey !== '') payload.api_key = trimmedApiKey;
    const trimmedSecret = secret.trim();
    if (trimmedSecret !== '') payload.secret = trimmedSecret;

    const ok = await save(payload, 'Настройки подключения сохранены');
    if (ok) {
      setApiKey('');
      setSecret('');
      setShowApiKey(false);
      setShowSecret(false);
    }
  };

  const saveUrls = async () => {
    const suggestionsError = validateUrl(suggestionsUrl, 'Suggestions URL');
    const cleanerError = validateUrl(cleanerUrl, 'Cleaner URL');
    setUrlErrors({ suggestions: suggestionsError, cleaner: cleanerError });
    if (suggestionsError || cleanerError) return;
    const ok = await save(
      { suggestions_url: suggestionsUrl.trim(), cleaner_url: cleanerUrl.trim() },
      'URL-адреса сохранены',
    );
    if (ok) setUrlErrors({});
  };

  const resetUrls = () => {
    setSuggestionsUrl(DEFAULT_SUGGESTIONS_URL);
    setCleanerUrl(DEFAULT_CLEANER_URL);
    setUrlErrors({});
  };

  return (
    <div className={styles.tab} data-qa="dadata-settings-tab">
      <div className={styles.tabHeader}>
        <div className={styles.headerText}>
          <div className={styles.titleRow}>
            <Text variant="header-2" as="h2">DaData</Text>
            {anyDirty ? <Label size="xs" theme="warning" qa="dadata-unsaved">Есть несохранённые изменения</Label> : null}
          </div>
          <Text color="secondary">
            Подсказки адресов и организаций, а также очистка контактных данных контрагентов.
          </Text>
        </div>
        <Label size="m" theme={status.theme} qa="dadata-status-badge">{status.label}</Label>
      </div>

      {saveError ? (
        <div className={styles.alert} role="alert">
          <TriangleExclamation width={18} height={18} aria-hidden />
          <div>
            <Text variant="subheader-2" as="div">Не удалось сохранить</Text>
            <Text color="danger">{saveError}</Text>
          </div>
        </div>
      ) : null}

      {enabled && !settings.apiKeyConfigured && apiKey.trim() === '' ? (
        <div className={styles.alertWarning} role="alert" data-qa="dadata-missing-key-warning">
          <TriangleExclamation width={18} height={18} aria-hidden />
          <div className={styles.alertContent}>
            <div>
              <Text variant="subheader-2" as="div">Не указан API-ключ</Text>
              <Text color="secondary">Без ключа интеграция не сможет получать подсказки DaData.</Text>
            </div>
            <Button
              view="outlined"
              size="s"
              onClick={() => document.getElementById('dadata-api-key')?.focus()}
              qa="dadata-focus-api-key"
            >
              Указать ключ
            </Button>
          </div>
        </div>
      ) : null}

      <section className={styles.card} data-qa="dadata-card-connection" aria-labelledby="dadata-connection-title">
        <div className={styles.cardHeader}>
          <div>
            <h3 id="dadata-connection-title" className={styles.cardTitle}>Подключение</h3>
            <Text color="secondary">
              Включите интеграцию и укажите ключи доступа. API-ключ нужен для подсказок и обогащения контрагентов,
              Secret — только для очистки контактных данных (cleaner). Ключи хранятся в зашифрованном виде и не возвращаются через API.
            </Text>
          </div>
        </div>

        <div className={styles.switchRow}>
          <Checkbox
            checked={enabled}
            onUpdate={setEnabled}
            content="Интеграция включена"
            qa="dadata-enabled"
          />
          <Text color="secondary">
            При включении подсказки и очистка будут доступны в формах контрагентов и реквизитов.
          </Text>
        </div>

        {!settings.enabled && enabled ? (
          <div className={styles.inlineNotice}>
            <CircleInfo width={16} height={16} aria-hidden />
            <Text>Переключатель применяется после нажатия «Сохранить подключение».</Text>
          </div>
        ) : null}

        <div className={styles.callout} role="note">
          <CircleInfo width={16} height={16} aria-hidden />
          <Text>
            API-ключ и Secret шифруются на сервере. Для подсказок и обогащения достаточно API-ключа; Secret требуется
            только для очистки адресов, имён, телефонов и email. После сохранения API возвращает только признаки наличия
            ключей — пустые поля при следующем сохранении не стирают уже сохранённые значения.
          </Text>
        </div>

        <div className={styles.fieldGrid}>
          <div className={styles.field}>
            <label className={styles.fieldLabel} htmlFor="dadata-api-key">API-ключ DaData</label>
            <TextInput
              id="dadata-api-key"
              type={showApiKey ? 'text' : 'password'}
              autoComplete="off"
              value={apiKey}
              onUpdate={setApiKey}
              placeholder={settings.apiKeyConfigured ? 'Ключ сохранён — оставьте пустым, чтобы не менять' : 'Введите API-ключ'}
              endContent={
                <Button view="flat" size="s" onClick={() => setShowApiKey((value) => !value)} qa="dadata-toggle-api-key">
                  {showApiKey ? 'Скрыть' : 'Показать'}
                </Button>
              }
              qa="dadata-api-key"
            />
            <div className={styles.fieldMeta}>
              {settings.apiKeyConfigured ? (
                <Label size="xs" theme="success" qa="dadata-api-key-saved">Ключ сохранён</Label>
              ) : (
                <Label size="xs" theme="warning">Ключ не задан</Label>
              )}
              <Text className={styles.fieldHelper}>Оставьте пустым, чтобы не менять сохранённое значение.</Text>
            </div>
          </div>

          <div className={styles.field}>
            <label className={styles.fieldLabel} htmlFor="dadata-secret">Secret DaData (для cleaner)</label>
            <TextInput
              id="dadata-secret"
              type={showSecret ? 'text' : 'password'}
              autoComplete="off"
              value={secret}
              onUpdate={setSecret}
              placeholder={settings.secretConfigured ? 'Секрет сохранён — оставьте пустым, чтобы не менять' : 'Введите Secret'}
              endContent={
                <Button view="flat" size="s" onClick={() => setShowSecret((value) => !value)} qa="dadata-toggle-secret">
                  {showSecret ? 'Скрыть' : 'Показать'}
                </Button>
              }
              qa="dadata-secret"
            />
            <div className={styles.fieldMeta}>
              {settings.secretConfigured ? (
                <Label size="xs" theme="success" qa="dadata-secret-saved">Secret сохранён</Label>
              ) : (
                <Label size="xs" theme="normal">Secret не задан — нужен только для cleaner</Label>
              )}
              <Text className={styles.fieldHelper}>Оставьте пустым, чтобы не менять сохранённое значение.</Text>
            </div>
          </div>
        </div>

        <div className={styles.cardActions}>
          <Button
            view="action"
            onClick={() => void saveConnection()}
            loading={updateMutation.isPending}
            disabled={!connectionDirty && settings.configured}
            qa="dadata-save-secrets"
          >
            Сохранить подключение
          </Button>
          {connectionDirty ? <Text className={styles.fieldHelper}>Есть несохранённые изменения</Text> : null}
        </div>
      </section>

      <section className={styles.card} data-qa="dadata-card-urls" aria-labelledby="dadata-urls-title">
        <div className={styles.cardHeader}>
          <div>
            <h3 id="dadata-urls-title" className={styles.cardTitle}>URL-адреса</h3>
            <Text color="secondary">
              Адреса сервисов DaData. Изменяйте только при использовании прокси или собственного шлюза.
            </Text>
          </div>
        </div>
        <div className={styles.fieldGrid}>
          <div className={styles.field}>
            <label className={styles.fieldLabel} htmlFor="dadata-suggestions-url">Suggestions URL</label>
            <TextInput
              id="dadata-suggestions-url"
              value={suggestionsUrl}
              onUpdate={(value) => {
                setSuggestionsUrl(value);
                setUrlErrors((previous) => ({ ...previous, suggestions: undefined }));
              }}
              placeholder={DEFAULT_SUGGESTIONS_URL}
              errorMessage={urlErrors.suggestions}
              validationState={urlErrors.suggestions ? 'invalid' : undefined}
              qa="dadata-suggestions-url"
            />
            <Text className={styles.fieldHelper}>
              По умолчанию: {DEFAULT_SUGGESTIONS_URL}
              {suggestionsUrl.trim() !== DEFAULT_SUGGESTIONS_URL ? ' · значение изменено' : ''}
            </Text>
          </div>
          <div className={styles.field}>
            <label className={styles.fieldLabel} htmlFor="dadata-cleaner-url">Cleaner URL</label>
            <TextInput
              id="dadata-cleaner-url"
              value={cleanerUrl}
              onUpdate={(value) => {
                setCleanerUrl(value);
                setUrlErrors((previous) => ({ ...previous, cleaner: undefined }));
              }}
              placeholder={DEFAULT_CLEANER_URL}
              errorMessage={urlErrors.cleaner}
              validationState={urlErrors.cleaner ? 'invalid' : undefined}
              qa="dadata-cleaner-url"
            />
            <Text className={styles.fieldHelper}>
              По умолчанию: {DEFAULT_CLEANER_URL}
              {cleanerUrl.trim() !== DEFAULT_CLEANER_URL ? ' · значение изменено' : ''}
            </Text>
          </div>
        </div>
        <div className={styles.cardActions}>
          <Button
            view="action"
            onClick={() => void saveUrls()}
            loading={updateMutation.isPending}
            disabled={!urlsDirty}
            qa="dadata-save-urls"
          >
            Сохранить URL-адреса
          </Button>
          <Button view="outlined" onClick={() => setResetOpen(true)} disabled={!urlsDirty} qa="dadata-reset-urls">
            Сбросить по умолчанию
          </Button>
          {urlsDirty ? <Text className={styles.fieldHelper}>Есть несохранённые изменения</Text> : null}
        </div>
      </section>

      <ConfirmDialog
        open={resetOpen}
        title="Сбросить URL-адреса DaData?"
        message="Suggestions URL и Cleaner URL вернутся к значениям по умолчанию. Несохранённые изменения адресов будут потеряны."
        confirmLabel="Сбросить"
        danger
        onConfirm={() => {
          resetUrls();
          setResetOpen(false);
        }}
        onClose={() => setResetOpen(false)}
        qa="dadata-reset-confirm"
      />
    </div>
  );
}
