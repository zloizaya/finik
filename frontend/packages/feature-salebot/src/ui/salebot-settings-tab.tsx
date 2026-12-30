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
import {
  Button,
  Checkbox,
  Icon,
  Label,
  Select,
  Table,
  Text,
  TextInput,
  Tooltip,
} from '@gravity-ui/uikit';
import type { TableColumnConfig } from '@gravity-ui/uikit';
import {
  ArrowRotateRight,
  Check,
  Copy,
  PlugConnection,
  TrashBin,
  TriangleExclamation,
} from '@gravity-ui/icons';
import type { DealPipeline } from '@/finik/entities/deal';
import type { SalebotSettings, SalebotStageMapping } from '@/finik/entities/salebot';
import { ConfirmDialog, EmptyState, ErrorState, SectionLoader } from '@/finik/shared/ui';
import { errorToMessage } from '@/finik/shared/lib/form';
import { notifyError, notifySuccess } from '@/finik/shared/lib/toasts';
import { useDealPipelinesQuery } from '@/finik/features/deals/api/deals-api';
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
import localStyles from './salebot-settings-tab.module.css';
import {
  useDeleteSalebotStageMappingMutation,
  useRotateSalebotWebhookMutation,
  useSalebotSettingsQuery,
  useSalebotStageMappingsQuery,
  useTestSalebotConnectionMutation,
  useUpdateSalebotSettingsMutation,
  useUpdateSalebotStageMappingMutation,
} from '../api/salebot-api';

interface TemplateValues {
  dealCreatedTemplate: string;
  dealStageTemplate: string;
  taskCreatedTemplate: string;
}

function templatesFromSettings(settings: SalebotSettings): TemplateValues {
  return {
    dealCreatedTemplate: settings.dealCreatedTemplate,
    dealStageTemplate: settings.dealStageTemplate,
    taskCreatedTemplate: settings.taskCreatedTemplate,
  };
}

/** Вкладка «Salebot»: ключ, webhook, уведомления и маппинг этапов. */
export function SalebotSettingsTab({
  onDirtyChange,
}: {
  onDirtyChange?: (dirty: boolean) => void;
} = {}) {
  const settingsQuery = useSalebotSettingsQuery();
  if (settingsQuery.isLoading) return <SectionLoader />;
  if (settingsQuery.isError || !settingsQuery.data) {
    return (
      <ErrorState
        message={settingsQuery.error ? errorToMessage(settingsQuery.error) : 'Настройки Salebot недоступны'}
        onRetry={() => void settingsQuery.refetch()}
      />
    );
  }

  return <SalebotSettingsForm settings={settingsQuery.data} onDirtyChange={onDirtyChange} />;
}

function SalebotSettingsForm({
  settings,
  onDirtyChange,
}: {
  settings: SalebotSettings;
  onDirtyChange?: (dirty: boolean) => void;
}) {
  const updateMutation = useUpdateSalebotSettingsMutation();
  const testMutation = useTestSalebotConnectionMutation();
  const rotateMutation = useRotateSalebotWebhookMutation();
  const mappingsQuery = useSalebotStageMappingsQuery();
  const pipelinesQuery = useDealPipelinesQuery();

  const [apiKey, setApiKey] = useState('');
  const [enabledBusy, setEnabledBusy] = useState(false);
  const [templates, setTemplates] = useState<TemplateValues>(() => templatesFromSettings(settings));
  const [savedTemplates, setSavedTemplates] = useState<TemplateValues>(() => templatesFromSettings(settings));
  const [saveError, setSaveError] = useState<string | null>(null);
  const [testResult, setTestResult] = useState<{ ok: boolean; message: string } | null>(null);
  const [rotateOpen, setRotateOpen] = useState(false);
  const [addMappingOpen, setAddMappingOpen] = useState(false);

  const templatesDirty =
    templates.dealCreatedTemplate !== savedTemplates.dealCreatedTemplate ||
    templates.dealStageTemplate !== savedTemplates.dealStageTemplate ||
    templates.taskCreatedTemplate !== savedTemplates.taskCreatedTemplate;
  const dirty = apiKey.trim() !== '' || templatesDirty;

  useEffect(() => {
    if (templatesDirty) return;
    const next = templatesFromSettings(settings);
    // eslint-disable-next-line react-hooks/set-state-in-effect -- синхронизация формы с загруженными настройками
    setTemplates(next);
    setSavedTemplates(next);
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [settings.dealCreatedTemplate, settings.dealStageTemplate, settings.taskCreatedTemplate]);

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
    if (settings.enabled && settings.apiKeyConfigured) return { label: 'Настроено', theme: 'success' };
    return { label: 'Не настроено', theme: 'warning' };
  }, [saveError, settings.apiKeyConfigured, settings.enabled]);

  const pipelines = pipelinesQuery.data ?? [];
  const mappings = mappingsQuery.data ?? [];

  const save = async (payload: Parameters<typeof updateMutation.mutateAsync>[0], successMessage = 'Настройки Salebot сохранены') => {
    setSaveError(null);
    try {
      await updateMutation.mutateAsync(payload);
      notifySuccess(successMessage);
      return true;
    } catch (error) {
      const message = errorToMessage(error);
      setSaveError(message);
      notifyError('Не удалось сохранить настройки Salebot', message);
      return false;
    }
  };

  const saveApiKey = async () => {
    if (apiKey.trim() === '') {
      notifyError('Введите API-ключ');
      return;
    }
    const ok = await save({ apiKey: apiKey.trim() }, 'API-ключ сохранён');
    if (ok) setApiKey('');
  };

  const saveTemplates = async () => {
    const payload: TemplateValues = {
      dealCreatedTemplate: templates.dealCreatedTemplate,
      dealStageTemplate: templates.dealStageTemplate,
      taskCreatedTemplate: templates.taskCreatedTemplate,
    };
    const ok = await save(payload, 'Шаблоны уведомлений сохранены');
    if (ok) setSavedTemplates(payload);
  };

  const testConnection = () => {
    setTestResult(null);
    testMutation.mutate(undefined, {
      onSuccess: () => {
        const message = 'Соединение с Salebot работает';
        setTestResult({ ok: true, message });
        notifySuccess(message);
      },
      onError: (error) => {
        const message = errorToMessage(error);
        setTestResult({ ok: false, message });
        notifyError('Не удалось подключиться', message);
      },
    });
  };

  const copyWebhook = async () => {
    const value = settings.webhookUrl ?? `${window.location.origin}${settings.webhookPath}`;
    try {
      await navigator.clipboard.writeText(value);
      notifySuccess('Webhook URL скопирован');
    } catch {
      notifyError('Не удалось скопировать URL');
    }
  };

  const rotateWebhook = () => {
    setRotateOpen(false);
    rotateMutation.mutate(undefined, {
      onSuccess: () => notifySuccess('Webhook URL перегенерирован', 'Обновите его в настройках Salebot'),
      onError: (error) => notifyError('Не удалось перегенерировать URL', errorToMessage(error)),
    });
  };

  const handleAddMapping = () => {
    if (mappings.length === 0) {
      setAddMappingOpen(true);
      return;
    }
    document.querySelector('[data-qa="salebot-stage-mappings"]')?.scrollIntoView?.({
      block: 'center',
      behavior: 'smooth',
    });
    document
      .querySelector<HTMLElement>('[data-qa^="salebot-mapping-pipeline-"]')
      ?.focus();
  };

  const mappingColumns: TableColumnConfig<SalebotStageMapping>[] = [
    {
      id: 'salebot',
      name: 'Этап Salebot',
      template: (mapping) => (
        <div className={localStyles.mappingCell}>
          <Text>{mapping.salebotStageName ?? mapping.salebotStageId}</Text>
          <Text color="secondary" variant="body-1">
            funnel: {mapping.salebotFunnelId || '—'} · stage: {mapping.salebotStageId}
          </Text>
        </div>
      ),
    },
    {
      id: 'finik',
      name: 'Этап Finik',
      template: (mapping) => <StageMappingEditor mapping={mapping} pipelines={pipelines} />,
    },
    {
      id: 'status',
      name: 'Статус',
      width: '120px',
      template: (mapping) =>
        mapping.matched ? (
          <Label theme="success" size="xs">сматчен</Label>
        ) : (
          <Label theme="warning" size="xs">не сматчен</Label>
        ),
    },
    {
      id: 'actions',
      name: '',
      width: '50px',
      template: (mapping) => <DeleteMappingButton mappingId={mapping.id} />,
    },
  ];

  const addMappingButton = (
    <Button view="outlined" onClick={handleAddMapping} qa="salebot-mapping-add">
      Добавить сопоставление
    </Button>
  );

  return (
    <div className={styles.root} data-qa="salebot-settings-tab">
      <IntegrationSettingsHeader
        title="Salebot"
        subtitle="Двусторонняя интеграция с чат-ботом Salebot: уведомления о сделках и задачах, webhook и маппинг этапов."
        status={status}
        dirty={dirty}
        statusQa="salebot-status-badge"
        dirtyQa="salebot-unsaved-indicator"
      />

      {saveError ? (
        <SettingsCallout theme="danger" title="Не удалось сохранить" qa="salebot-save-error">
          {saveError}
        </SettingsCallout>
      ) : null}

      {!settings.apiKeyConfigured && apiKey.trim() === '' ? (
        <SettingsCallout
          theme="warning"
          title="API-ключ не задан"
          actionLabel="Указать ключ"
          onAction={() => document.getElementById('salebot-api-key')?.focus()}
          actionQa="salebot-focus-api-key"
          qa="salebot-missing-key-warning"
        >
          Без API-ключа интеграция не сможет отправлять сообщения клиентам Salebot.
        </SettingsCallout>
      ) : null}

      <SettingsSectionCard
        qa="salebot-card-connection"
        title="Подключение"
        description="API-ключ хранится в зашифрованном виде и не возвращается через API. Для отправки сообщений ключу нужны права чтения и изменения клиентов."
      >
        <div className={styles.actions}>
          <Checkbox
            checked={settings.enabled}
            disabled={enabledBusy}
            onUpdate={async (checked) => {
              setEnabledBusy(true);
              await save({ enabled: checked }, checked ? 'Интеграция включена' : 'Интеграция выключена');
              setEnabledBusy(false);
            }}
            qa="salebot-enabled"
          >
            Интеграция включена
          </Checkbox>
          <Label theme={settings.apiKeyConfigured ? 'success' : 'warning'} size="s">
            {settings.apiKeyConfigured ? 'ключ задан' : 'ключ не задан'}
          </Label>
          {settings.lastSyncAt ? (
            <Text color="secondary" variant="body-1">
              Последняя синхронизация: {new Date(settings.lastSyncAt).toLocaleString('ru-RU')}
            </Text>
          ) : null}
        </div>

        <SettingsFieldGrid>
          <SecretField
            id="salebot-api-key"
            label="API-ключ Salebot"
            value={apiKey}
            onUpdate={setApiKey}
            configured={settings.apiKeyConfigured}
            qa="salebot-api-key"
            toggleQa="salebot-toggle-api-key"
            savedQa="salebot-key-saved"
            savedLabel="Ключ сохранён"
            placeholder={settings.apiKeyConfigured ? 'Ключ сохранён — оставьте пустым, чтобы не менять' : 'Введите API-ключ'}
            required
          />
          <div className={styles.field}>
            <Text color="secondary" variant="body-2">
              Проверьте подключение после сохранения ключа. Ключ не возвращается через API.
            </Text>
          </div>
        </SettingsFieldGrid>

        <div className={styles.actions}>
          <Button
            view="action"
            loading={updateMutation.isPending}
            onClick={() => void saveApiKey()}
            qa="salebot-save-key"
          >
            Сохранить ключ
          </Button>
          <Button
            view="outlined"
            loading={testMutation.isPending}
            onClick={testConnection}
            qa="salebot-test-connection"
          >
            <Icon data={PlugConnection} size={16} aria-hidden />
            Проверить соединение
          </Button>
          {testResult ? (
            <Text
              className={styles.feedback}
              color={testResult.ok ? 'positive' : 'danger'}
              role="status"
              qa="salebot-test-result"
            >
              <Icon data={testResult.ok ? Check : TriangleExclamation} size={14} aria-hidden />{' '}
              {testResult.message}
            </Text>
          ) : null}
        </div>
      </SettingsSectionCard>

      <SettingsSectionCard
        qa="salebot-card-webhook"
        title="Webhook"
        description="Вставьте этот URL в Salebot: Настройки проекта → Webhook URL."
        actions={(
          <>
            <Button
              view="outlined"
              onClick={() => void copyWebhook()}
              qa="salebot-copy-webhook"
            >
              <Icon data={Copy} size={16} aria-hidden />
              Копировать
            </Button>
            <Button
              view="outlined-warning"
              loading={rotateMutation.isPending}
              onClick={() => setRotateOpen(true)}
              qa="salebot-rotate-webhook"
            >
              <Icon data={ArrowRotateRight} size={16} aria-hidden />
              Перегенерировать
            </Button>
          </>
        )}
      >
        <div className={styles.urlRow}>
          <Text
            variant="code-1"
            className={styles.monoValue}
            qa="salebot-webhook-url"
          >
            {settings.webhookUrl ?? settings.webhookPath}
          </Text>
        </div>
        <SettingsCallout theme="info" qa="salebot-webhook-info">
          Если перегенерировать URL, старый webhook перестанет работать — обновите его в настройках Salebot.
        </SettingsCallout>
      </SettingsSectionCard>

      <SettingsSectionCard
        qa="salebot-card-notifications"
        title="Исходящие уведомления"
        description="Сообщения отправляются только клиентам, привязанным к контрагенту или контакту Finik."
        actions={(
          <Tooltip content="Изменений нет" disabled={templatesDirty}>
            <span>
              <Button
                view="action"
                loading={updateMutation.isPending}
                disabled={!templatesDirty}
                onClick={() => void saveTemplates()}
                qa="salebot-save-templates"
              >
                Сохранить шаблоны
              </Button>
            </span>
          </Tooltip>
        )}
      >
        <div className={styles.actions}>
          <Checkbox
            checked={settings.notifyDealCreated}
            onUpdate={(checked) => void save({ notifyDealCreated: checked })}
            qa="salebot-notify-deal-created"
          >
            Уведомлять о создании сделки
          </Checkbox>
          <Checkbox
            checked={settings.notifyDealStage}
            onUpdate={(checked) => void save({ notifyDealStage: checked })}
            qa="salebot-notify-deal-stage"
          >
            Уведомлять о смене этапа сделки
          </Checkbox>
          <Checkbox
            checked={settings.notifyTaskCreated}
            onUpdate={(checked) => void save({ notifyTaskCreated: checked })}
            qa="salebot-notify-task-created"
          >
            Уведомлять о создании задачи
          </Checkbox>
        </div>

        <SettingsCallout theme="info" qa="salebot-templates-hint">
          Доступные переменные: {'{title}'}, {'{amount}'}, {'{currency}'}, {'{stage}'} — для сделок; {'{title}'}, {'{dueDate}'} — для задач.
        </SettingsCallout>

        <SettingsFieldGrid>
          <SettingsField
            label="Шаблон: создание сделки"
            htmlFor="salebot-template-deal-created"
            helper="Используйте переменные {title}, {amount}, {currency}."
          >
            <TextInput
              id="salebot-template-deal-created"
              value={templates.dealCreatedTemplate}
              onUpdate={(value) => setTemplates((current) => ({ ...current, dealCreatedTemplate: value }))}
              qa="salebot-template-deal-created"
            />
          </SettingsField>
          <SettingsField
            label="Шаблон: смена этапа"
            htmlFor="salebot-template-deal-stage"
            helper="Используйте переменные {title}, {stage}."
          >
            <TextInput
              id="salebot-template-deal-stage"
              value={templates.dealStageTemplate}
              onUpdate={(value) => setTemplates((current) => ({ ...current, dealStageTemplate: value }))}
              qa="salebot-template-deal-stage"
            />
          </SettingsField>
          <SettingsField
            label="Шаблон: задача"
            htmlFor="salebot-template-task-created"
            helper="Используйте переменные {title}, {dueDate}."
          >
            <TextInput
              id="salebot-template-task-created"
              value={templates.taskCreatedTemplate}
              onUpdate={(value) => setTemplates((current) => ({ ...current, taskCreatedTemplate: value }))}
              qa="salebot-template-task-created"
            />
          </SettingsField>
        </SettingsFieldGrid>
        {templatesDirty ? (
          <Text color="warning" variant="body-1" qa="salebot-templates-unsaved">
            Есть несохранённые изменения шаблонов
          </Text>
        ) : null}
      </SettingsSectionCard>

      <SettingsSectionCard
        qa="salebot-card-mappings"
        title="Маппинг этапов Salebot → Finik"
        description="Несматченные этапы появляются здесь после события из воронки Salebot. Назначьте воронку и этап Finik."
        actions={addMappingButton}
      >
        {mappingsQuery.isLoading ? (
          <SectionLoader />
        ) : mappingsQuery.isError ? (
          <ErrorState
            message={errorToMessage(mappingsQuery.error)}
            onRetry={() => void mappingsQuery.refetch()}
          />
        ) : mappings.length === 0 ? (
          <div data-qa="salebot-mappings-empty">
            <EmptyState
              title="Пока нет событий с этапами Salebot"
              description="После первого события смены этапа из Salebot сопоставление появится здесь, и вы сможете назначить ему этап Finik."
              action={addMappingButton}
            />
          </div>
        ) : (
          <div className={styles.tableWrap}>
            <Table
              columns={mappingColumns}
              data={mappings}
              getRowId={(mapping) => String(mapping.id)}
              width="max"
              qa="salebot-stage-mappings"
            />
          </div>
        )}
        <SettingsCallout theme="info" qa="salebot-mapping-info">
          Новые сопоставления создаются автоматически при получении события с этапом из Salebot.
        </SettingsCallout>
      </SettingsSectionCard>

      <ConfirmDialog
        open={rotateOpen}
        title="Перегенерировать Webhook URL?"
        message="Старый URL перестанет работать. После перегенерации обновите Webhook URL в настройках Salebot."
        confirmLabel="Перегенерировать"
        danger
        loading={rotateMutation.isPending}
        onConfirm={rotateWebhook}
        onClose={() => setRotateOpen(false)}
        qa="salebot-rotate-confirm"
      />

      <ConfirmDialog
        open={addMappingOpen}
        title="Как добавить сопоставление?"
        message="Сопоставление создаётся автоматически, когда Salebot присылает событие со сменой этапа. Запустите событие в Salebot или обновите список ниже."
        confirmLabel="Обновить список"
        cancelLabel="Понятно"
        loading={mappingsQuery.isFetching}
        onConfirm={() => {
          setAddMappingOpen(false);
          void mappingsQuery.refetch();
        }}
        onClose={() => setAddMappingOpen(false)}
        qa="salebot-mapping-add-dialog"
      />
    </div>
  );
}

function StageMappingEditor({
  mapping,
  pipelines,
}: {
  mapping: SalebotStageMapping;
  pipelines: DealPipeline[];
}) {
  const updateMutation = useUpdateSalebotStageMappingMutation();
  const currentPipeline = pipelines.find((pipeline) => pipeline.id === mapping.finikPipelineId) ?? pipelines[0];
  const [pipelineId, setPipelineId] = useState(currentPipeline ? String(currentPipeline.id) : '');
  const [stageId, setStageId] = useState(
    mapping.finikStageId !== null ? String(mapping.finikStageId) : '',
  );
  const pipeline = pipelines.find((candidate) => String(candidate.id) === pipelineId);

  return (
    <div className={localStyles.mappingEditor}>
      <Select
        value={pipelineId === '' ? [] : [pipelineId]}
        onUpdate={(values) => {
          const value = values[0] ?? '';
          setPipelineId(value);
          setStageId('');
        }}
        options={pipelines.map((candidate) => ({ value: String(candidate.id), content: candidate.name }))}
        placeholder="Воронка"
        width={220}
        qa={`salebot-mapping-pipeline-${mapping.id}`}
      />
      <Select
        value={stageId === '' ? [] : [stageId]}
        onUpdate={(values) => {
          const value = values[0] ?? '';
          setStageId(value);
          if (pipelineId !== '' && value !== '') {
            updateMutation.mutate(
              { id: mapping.id, pipelineId: Number(pipelineId), stageId: Number(value) },
              {
                onSuccess: () => notifySuccess('Маппинг этапа сохранён'),
                onError: (error) => notifyError('Не удалось сохранить маппинг', errorToMessage(error)),
              },
            );
          }
        }}
        options={(pipeline?.stages ?? []).map((stage) => ({ value: String(stage.id), content: stage.name }))}
        placeholder="Этап"
        width={220}
        qa={`salebot-mapping-stage-${mapping.id}`}
      />
    </div>
  );
}

function DeleteMappingButton({ mappingId }: { mappingId: number }) {
  const deleteMutation = useDeleteSalebotStageMappingMutation();
  const [confirmOpen, setConfirmOpen] = useState(false);
  return (
    <>
      <Button
        view="flat-danger"
        loading={deleteMutation.isPending}
        onClick={() => setConfirmOpen(true)}
        aria-label="Удалить маппинг"
        qa={`salebot-mapping-delete-${mappingId}`}
      >
        <Icon data={TrashBin} size={16} aria-hidden />
      </Button>
      <ConfirmDialog
        open={confirmOpen}
        title="Удалить маппинг этапа?"
        message="Этап Salebot перестанет сопоставляться с этапом Finik. При следующем событии он появится снова."
        confirmLabel="Удалить"
        danger
        loading={deleteMutation.isPending}
        onConfirm={() => {
          setConfirmOpen(false);
          deleteMutation.mutate(mappingId, {
            onSuccess: () => notifySuccess('Маппинг удалён'),
            onError: (error) => notifyError('Не удалось удалить маппинг', errorToMessage(error)),
          });
        }}
        onClose={() => setConfirmOpen(false)}
        qa={`salebot-mapping-delete-confirm-${mappingId}`}
      />
    </>
  );
}
