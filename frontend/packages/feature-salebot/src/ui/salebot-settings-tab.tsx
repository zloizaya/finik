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
import {
  Button,
  Checkbox,
  Label,
  Select,
  Table,
  Text,
  TextArea,
  Tooltip,
} from '@gravity-ui/uikit';
import type { TableColumnConfig } from '@gravity-ui/uikit';
import { ArrowRotateRight, PlugConnection, TrashBin } from '@gravity-ui/icons';
import type { DealPipeline } from '@/finik/entities/deal';
import type { SalebotSettings, SalebotStageMapping } from '@/finik/entities/salebot';
import {
  ConnectionTestResult,
  ConnectionTestState,
  ConfirmDialog,
  CopyableValue,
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
  useReportSettingsDirty,
} from '@/finik/shared/ui';
import { errorToMessage } from '@/finik/shared/lib/form';
import { notifyError, notifySuccess } from '@/finik/shared/lib/toasts';
import { useDealPipelinesQuery } from '@/finik/features/deals/api/deals-api';
import { useAuthStore } from '@/finik/features/auth/model/auth-store';
import { isModuleEnabled, type ModuleMap } from '@/finik/entities/module';
import {
  useDeleteSalebotStageMappingMutation,
  useRotateSalebotWebhookMutation,
  useSalebotSettingsQuery,
  useSalebotStageMappingsQuery,
  useTestSalebotConnectionMutation,
  useUpdateSalebotSettingsMutation,
  useUpdateSalebotStageMappingMutation,
} from '../api/salebot-api';
import styles from './salebot-settings-tab.module.css';

const TEMPLATE_MAX_LENGTH = 255;

interface NotificationDraft {
  notifyDealCreated: boolean;
  notifyDealStage: boolean;
  notifyTaskCreated: boolean;
  dealCreatedTemplate: string;
  dealStageTemplate: string;
  taskCreatedTemplate: string;
}

function draftFromSettings(settings: SalebotSettings): NotificationDraft {
  return {
    notifyDealCreated: settings.notifyDealCreated,
    notifyDealStage: settings.notifyDealStage,
    notifyTaskCreated: settings.notifyTaskCreated,
    dealCreatedTemplate: settings.dealCreatedTemplate,
    dealStageTemplate: settings.dealStageTemplate,
    taskCreatedTemplate: settings.taskCreatedTemplate,
  };
}

function draftsEqual(a: NotificationDraft, b: NotificationDraft): boolean {
  return (
    a.notifyDealCreated === b.notifyDealCreated &&
    a.notifyDealStage === b.notifyDealStage &&
    a.notifyTaskCreated === b.notifyTaskCreated &&
    a.dealCreatedTemplate === b.dealCreatedTemplate &&
    a.dealStageTemplate === b.dealStageTemplate &&
    a.taskCreatedTemplate === b.taskCreatedTemplate
  );
}

const TEMPLATE_VARIABLES = {
  dealCreated: '{title}, {amount}, {currency}',
  dealStage: '{title}, {stage}',
  taskCreated: '{title}, {dueDate}',
} as const;

const DEAL_CREATED_SAMPLE = {
  title: 'Сделка с ООО «Ромашка»',
  amount: '150 000',
  currency: 'RUB',
};

const DEAL_STAGE_SAMPLE = {
  title: 'Сделка с ООО «Ромашка»',
  stage: 'Переговоры',
};

const TASK_CREATED_SAMPLE = {
  title: 'Позвонить клиенту',
  dueDate: '31.01.2026',
};

function renderTemplate(template: string, values: Record<string, string>): string {
  let result = template;
  for (const [key, value] of Object.entries(values)) {
    result = result.replaceAll(`{${key}}`, value);
  }
  return result;
}

function focusField(id: string): void {
  const element = document.getElementById(id);
  element?.scrollIntoView({ block: 'center', behavior: 'smooth' });
  element?.focus();
}

function deriveStatus(
  settings: SalebotSettings,
  testResult: ConnectionTestState | null,
): { status: IntegrationStatus; hint: string } {
  if (testResult?.status === 'error') return { status: 'error', hint: testResult.message };
  if (!settings.apiKeyConfigured) return { status: 'not_configured', hint: 'API-ключ Salebot не задан' };
  if (!settings.enabled) return { status: 'disabled', hint: 'Интеграция выключена' };
  if (testResult?.status === 'success') return { status: 'connected', hint: testResult.message };
  return { status: 'connected', hint: 'Интеграция настроена и включена' };
}

export function SalebotSettingsTab({ moduleEnabled = true }: { moduleEnabled?: boolean }) {
  const settingsQuery = useSalebotSettingsQuery();
  if (settingsQuery.isLoading) return <IntegrationSettingsSkeleton cards={4} />;
  if (settingsQuery.isError || !settingsQuery.data) {
    return (
      <ErrorState
        message={settingsQuery.error ? errorToMessage(settingsQuery.error) : 'Настройки Salebot недоступны'}
        onRetry={() => void settingsQuery.refetch()}
      />
    );
  }
  return <SalebotSettingsForm settings={settingsQuery.data} moduleEnabled={moduleEnabled} />;
}

function SalebotSettingsForm({
  settings,
  moduleEnabled,
}: {
  settings: SalebotSettings;
  moduleEnabled: boolean;
}) {
  const updateMutation = useUpdateSalebotSettingsMutation();
  const testMutation = useTestSalebotConnectionMutation();
  const rotateMutation = useRotateSalebotWebhookMutation();
  const authModules = useAuthStore((state) => state.modules);
  const effectiveModuleEnabled = moduleEnabled && isModuleEnabled(authModules as ModuleMap | undefined, 'salebot');

  const [enabled, setEnabled] = useState(settings.enabled);
  const [apiKey, setApiKey] = useState('');
  const [keyError, setKeyError] = useState<string | null>(null);
  const [testResult, setTestResult] = useState<ConnectionTestState | null>(null);
  const [rotateOpen, setRotateOpen] = useState(false);
  const [notifications, setNotifications] = useState<NotificationDraft>(() => draftFromSettings(settings));
  const [savedNotifications, setSavedNotifications] = useState<NotificationDraft>(() => draftFromSettings(settings));
  const [templateErrors, setTemplateErrors] = useState<Record<string, string>>({});

  const keyDirty = apiKey.trim() !== '';
  const notificationsDirty = !draftsEqual(notifications, savedNotifications);
  useReportSettingsDirty(keyDirty || notificationsDirty);

  const { status, hint } = deriveStatus(settings, testResult);
  const webhookValue = settings.webhookUrl
    ?? (typeof window !== 'undefined' ? `${window.location.origin}${settings.webhookPath}` : settings.webhookPath);

  const toggleEnabled = async (checked: boolean): Promise<void> => {
    setEnabled(checked);
    setTestResult(null);
    try {
      await updateMutation.mutateAsync({ enabled: checked });
      notifySuccess(checked ? 'Интеграция Salebot включена' : 'Интеграция Salebot выключена');
    } catch (error) {
      setEnabled(!checked);
      notifyError('Не удалось изменить состояние интеграции', errorToMessage(error));
    }
  };

  const saveKey = async (): Promise<void> => {
    const value = apiKey.trim();
    if (value === '') {
      setKeyError('Введите API-ключ');
      return;
    }
    setKeyError(null);
    try {
      await updateMutation.mutateAsync({ apiKey: value });
      setApiKey('');
      setTestResult(null);
      notifySuccess('API-ключ Salebot сохранён');
    } catch (error) {
      notifyError('Не удалось сохранить API-ключ Salebot', errorToMessage(error));
    }
  };

  const testConnection = async (): Promise<void> => {
    setTestResult(null);
    try {
      await testMutation.mutateAsync();
      setTestResult({ status: 'success', message: 'Соединение с Salebot работает' });
    } catch (error) {
      setTestResult({ status: 'error', message: errorToMessage(error) });
    }
  };

  const rotateWebhook = async (): Promise<void> => {
    try {
      await rotateMutation.mutateAsync();
      setRotateOpen(false);
      notifySuccess('Webhook URL перегенерирован', 'Обновите его в настройках Salebot');
    } catch (error) {
      notifyError('Не удалось перегенерировать URL', errorToMessage(error));
    }
  };

  const copyWebhook = async (): Promise<void> => {
    try {
      await navigator.clipboard.writeText(webhookValue);
      notifySuccess('Webhook URL скопирован');
    } catch {
      notifyError('Не удалось скопировать URL');
    }
  };

  const saveNotifications = async (): Promise<void> => {
    const errors: Record<string, string> = {};
    for (const [field, value] of [
      ['dealCreatedTemplate', notifications.dealCreatedTemplate],
      ['dealStageTemplate', notifications.dealStageTemplate],
      ['taskCreatedTemplate', notifications.taskCreatedTemplate],
    ] as const) {
      if (value.length > TEMPLATE_MAX_LENGTH) {
        errors[field] = `Максимум ${TEMPLATE_MAX_LENGTH} символов`;
      }
    }
    if (Object.keys(errors).length > 0) {
      setTemplateErrors(errors);
      return;
    }
    setTemplateErrors({});
    try {
      await updateMutation.mutateAsync({ ...notifications });
      setSavedNotifications({ ...notifications });
      notifySuccess('Настройки уведомлений сохранены');
    } catch (error) {
      notifyError('Не удалось сохранить настройки Salebot', errorToMessage(error));
    }
  };

  const updateNotification = <K extends keyof NotificationDraft>(key: K, value: NotificationDraft[K]): void => {
    setNotifications((current) => ({ ...current, [key]: value }));
    if (key in templateErrors) {
      setTemplateErrors((current) => {
        const next = { ...current };
        delete next[key as string];
        return next;
      });
    }
  };

  return (
    <IntegrationSettingsLayout>
      <IntegrationTabHeader
        title="Salebot"
        description="API-ключ, webhook, исходящие уведомления и сопоставление этапов Salebot с воронкой Finik."
        status={status}
        statusHint={hint}
        qa="salebot-settings-header"
      />

      <SettingsCard
        title="Подключение"
        description="API-ключ Salebot и проверка соединения."
        qa="salebot-connection-card"
        actions={
          <>
            <DirtyIndicator dirty={keyDirty} />
            <EnabledSwitch
              checked={enabled}
              onUpdate={(checked) => void toggleEnabled(checked)}
              disabled={!effectiveModuleEnabled || updateMutation.isPending}
              disabledReason={!effectiveModuleEnabled ? 'Модуль Salebot выключен в разделе «Модули»' : undefined}
              loading={updateMutation.isPending}
              qa="salebot-enabled"
            />
          </>
        }
      >
        <Text variant="body-1" color="secondary">
          API-ключ хранится в зашифрованном виде и не возвращается через API. Для отправки сообщений ключу нужны
          права чтения и изменения клиентов.
        </Text>
        {!settings.apiKeyConfigured && apiKey.trim() === '' ? (
          <SettingsCallout
            tone="warning"
            title="Ключ не задан"
            actionLabel="Указать ключ"
            onAction={() => focusField('salebot-api-key')}
            qa="salebot-key-callout"
          >
            Без API-ключа не работают проверка соединения, уведомления и синхронизация клиентов.
          </SettingsCallout>
        ) : null}
        <SecretField
          id="salebot-api-key"
          label="API-ключ Salebot"
          value={apiKey}
          onUpdate={(value) => {
            setApiKey(value);
            setKeyError(null);
            setTestResult(null);
          }}
          configured={settings.apiKeyConfigured}
          configuredLabel="Ключ сохранён"
          notConfiguredLabel="Ключ не задан"
          error={keyError}
          helper="Оставьте поле пустым, чтобы не менять сохранённый ключ. Ключ хранится в зашифрованном виде."
          qa="salebot-api-key"
        />
        <IntegrationActions>
          <Button
            view="action"
            loading={updateMutation.isPending}
            disabled={!effectiveModuleEnabled || apiKey.trim() === ''}
            onClick={() => void saveKey()}
            qa="salebot-save-key"
          >
            Сохранить ключ
          </Button>
          {settings.apiKeyConfigured ? (
            <Button
              view="outlined"
              loading={testMutation.isPending}
              onClick={() => void testConnection()}
              qa="salebot-test-connection"
            >
              <PlugConnection width={16} height={16} aria-hidden />
              Проверить соединение
            </Button>
          ) : (
            <Tooltip content="Сначала сохраните API-ключ">
              <span>
                <Button view="outlined" disabled qa="salebot-test-connection">
                  <PlugConnection width={16} height={16} aria-hidden />
                  Проверить соединение
                </Button>
              </span>
            </Tooltip>
          )}
        </IntegrationActions>
        <ConnectionTestResult result={testResult} qa="salebot-test-result" />
      </SettingsCard>

      <SettingsCard
        title="Webhook URL"
        description="Публичный адрес, на который Salebot отправляет события воронки."
        qa="salebot-webhook-card"
      >
        <CopyableValue value={webhookValue} qa="salebot-webhook-url" />
        <IntegrationActions>
          <Button
            view="outlined-warning"
            loading={rotateMutation.isPending}
            onClick={() => setRotateOpen(true)}
            qa="salebot-rotate-webhook"
          >
            <ArrowRotateRight width={16} height={16} aria-hidden />
            Перегенерировать
          </Button>
        </IntegrationActions>
        <Text variant="body-1" color="secondary" className={styles.webhookHint}>
          Вставьте этот URL в Salebot: Настройки проекта → Webhook URL.
        </Text>
      </SettingsCard>

      <SettingsCard
        title="Исходящие уведомления Finik → Salebot"
        description="Сообщения отправляются только клиентам, привязанным к контрагенту или контакту Finik."
        qa="salebot-notifications-card"
        actions={<DirtyIndicator dirty={notificationsDirty} />}
      >
        <div className={styles.mappingList}>
          <Checkbox
            checked={notifications.notifyDealCreated}
            onUpdate={(checked) => updateNotification('notifyDealCreated', checked)}
            qa="salebot-notify-deal-created"
          >
            Уведомлять о создании сделки
          </Checkbox>
          <Checkbox
            checked={notifications.notifyDealStage}
            onUpdate={(checked) => updateNotification('notifyDealStage', checked)}
            qa="salebot-notify-deal-stage"
          >
            Уведомлять о смене этапа сделки
          </Checkbox>
          <Checkbox
            checked={notifications.notifyTaskCreated}
            onUpdate={(checked) => updateNotification('notifyTaskCreated', checked)}
            qa="salebot-notify-task-created"
          >
            Уведомлять о создании задачи
          </Checkbox>
        </div>
        <TemplateField
          id="salebot-template-deal-created"
          label="Шаблон: создание сделки"
          value={notifications.dealCreatedTemplate}
          variables={TEMPLATE_VARIABLES.dealCreated}
          preview={renderTemplate(notifications.dealCreatedTemplate, DEAL_CREATED_SAMPLE)}
          error={templateErrors.dealCreatedTemplate}
          onChange={(value) => updateNotification('dealCreatedTemplate', value)}
        />
        <TemplateField
          id="salebot-template-deal-stage"
          label="Шаблон: смена этапа"
          value={notifications.dealStageTemplate}
          variables={TEMPLATE_VARIABLES.dealStage}
          preview={renderTemplate(notifications.dealStageTemplate, DEAL_STAGE_SAMPLE)}
          error={templateErrors.dealStageTemplate}
          onChange={(value) => updateNotification('dealStageTemplate', value)}
        />
        <TemplateField
          id="salebot-template-task-created"
          label="Шаблон: задача"
          value={notifications.taskCreatedTemplate}
          variables={TEMPLATE_VARIABLES.taskCreated}
          preview={renderTemplate(notifications.taskCreatedTemplate, TASK_CREATED_SAMPLE)}
          error={templateErrors.taskCreatedTemplate}
          onChange={(value) => updateNotification('taskCreatedTemplate', value)}
        />
        <IntegrationActions>
          <Button
            view="action"
            loading={updateMutation.isPending}
            disabled={!effectiveModuleEnabled || !notificationsDirty}
            onClick={() => void saveNotifications()}
            qa="salebot-save-notifications"
          >
            Сохранить уведомления
          </Button>
        </IntegrationActions>
      </SettingsCard>

      <SettingsCard
        title="Маппинг этапов Salebot → Finik"
        description="Назначьте этапу Salebot воронку и этап Finik, чтобы сделки двигались по правильной воронке."
        qa="salebot-mapping-card"
      >
        <MappingSection
          webhookValue={webhookValue}
          onCopyWebhook={() => void copyWebhook()}
          moduleEnabled={effectiveModuleEnabled}
        />
      </SettingsCard>

      <ConfirmDialog
        open={rotateOpen}
        title="Перегенерировать Webhook URL?"
        message="Старый Webhook URL перестанет работать. После перегенерации нужно обновить URL в настройках Salebot."
        confirmLabel="Перегенерировать"
        cancelLabel="Отмена"
        loading={rotateMutation.isPending}
        onConfirm={() => void rotateWebhook()}
        onClose={() => setRotateOpen(false)}
        qa="salebot-rotate-confirm"
      />
    </IntegrationSettingsLayout>
  );
}

function TemplateField({
  id,
  label,
  value,
  variables,
  preview,
  error,
  onChange,
}: {
  id: string;
  label: string;
  value: string;
  variables: string;
  preview: string;
  error?: string;
  onChange: (value: string) => void;
}) {
  return (
    <SettingsField
      label={label}
      htmlFor={id}
      error={error}
      helper={
        <span>
          Доступные переменные: <span className={styles.variableCode}>{variables}</span>
        </span>
      }
      fullWidth
    >
      <TextArea
        id={id}
        value={value}
        onUpdate={onChange}
        minRows={2}
        maxRows={5}
        validationState={error ? 'invalid' : undefined}
        qa={id}
      />
      <div className={styles.variables}>
        <Label theme="clear" size="xs">Предпросмотр</Label>
        <Text variant="caption-2" color="secondary" className={styles.counter}>
          {value.length} / {TEMPLATE_MAX_LENGTH}
        </Text>
      </div>
      <div className={styles.templatePreview}>
        <Text variant="body-1">{preview || '—'}</Text>
      </div>
    </SettingsField>
  );
}

function MappingSection({
  webhookValue,
  onCopyWebhook,
  moduleEnabled,
}: {
  webhookValue: string;
  onCopyWebhook: () => void;
  moduleEnabled: boolean;
}) {
  const mappingsQuery = useSalebotStageMappingsQuery();
  const pipelinesQuery = useDealPipelinesQuery();
  const pipelines = pipelinesQuery.data ?? [];
  const mappings = mappingsQuery.data ?? [];

  if (mappingsQuery.isLoading) {
    return <Text variant="body-1" color="secondary">Загрузка маппингов…</Text>;
  }
  if (mappingsQuery.isError) {
    return (
      <SettingsCallout
        tone="danger"
        title="Не удалось загрузить маппинги"
        actionLabel="Повторить"
        onAction={() => void mappingsQuery.refetch()}
      >
        {errorToMessage(mappingsQuery.error)}
      </SettingsCallout>
    );
  }
  if (mappings.length === 0) {
    return (
      <>
        <SettingsCallout tone="info" title="Сопоставлений пока нет" qa="salebot-mapping-empty">
          Несматченные этапы появляются здесь после события из воронки Salebot. Настройте Webhook URL в Salebot,
          затем обновите список.
        </SettingsCallout>
        <IntegrationActions>
          <Button view="outlined" onClick={onCopyWebhook} disabled={!webhookValue} qa="salebot-mapping-copy-webhook">
            Скопировать Webhook URL
          </Button>
          <Button
            view="outlined"
            onClick={() => {
              void mappingsQuery.refetch();
              void pipelinesQuery.refetch();
            }}
            qa="salebot-mapping-refresh"
          >
            Обновить список
          </Button>
        </IntegrationActions>
      </>
    );
  }

  const mappingColumns: TableColumnConfig<SalebotStageMapping>[] = [
    {
      id: 'salebot',
      name: 'Этап Salebot',
      width: '32%',
      template: (mapping) => (
        <div className={styles.mappingCell}>
          <Text>{mapping.salebotStageName ?? mapping.salebotStageId}</Text>
          <Text color="secondary" variant="caption-2">
            funnel: {mapping.salebotFunnelId || '—'} · stage: {mapping.salebotStageId}
          </Text>
        </div>
      ),
    },
    {
      id: 'finik',
      name: 'Этап Finik',
      width: '42%',
      template: (mapping) => <StageMappingEditor mapping={mapping} pipelines={pipelines} />,
    },
    {
      id: 'status',
      name: 'Статус',
      width: '14%',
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
      width: '12%',
      template: (mapping) => <DeleteMappingButton mappingId={mapping.id} />,
    },
  ];

  return (
    <>
      {pipelinesQuery.isError ? (
        <SettingsCallout
          tone="warning"
          title="Не удалось загрузить воронки Finik"
          actionLabel="Повторить"
          onAction={() => void pipelinesQuery.refetch()}
        >
          {errorToMessage(pipelinesQuery.error)}
        </SettingsCallout>
      ) : null}
      <div className={`${styles.mappingTableWrap} ${styles.desktopOnly}`}>
        <Table
          columns={mappingColumns}
          data={mappings}
          getRowId={(mapping) => String(mapping.id)}
          width="max"
          wordWrap
          qa="salebot-stage-mappings"
        />
      </div>
      <div className={`${styles.mappingList} ${styles.mobileOnly}`}>
        {mappings.map((mapping) => (
          <div key={mapping.id} className={styles.mappingCard}>
            <div className={styles.mappingCardHeader}>
              <div className={styles.mappingCell}>
                <Text>{mapping.salebotStageName ?? mapping.salebotStageId}</Text>
                <Text color="secondary" variant="caption-2">
                  funnel: {mapping.salebotFunnelId || '—'} · stage: {mapping.salebotStageId}
                </Text>
              </div>
              {mapping.matched ? (
                <Label theme="success" size="xs">сматчен</Label>
              ) : (
                <Label theme="warning" size="xs">не сматчен</Label>
              )}
            </div>
            <StageMappingEditor mapping={mapping} pipelines={pipelines} fullWidth />
            <DeleteMappingButton mappingId={mapping.id} />
          </div>
        ))}
      </div>
      {!moduleEnabled ? (
        <Text variant="caption-2" color="secondary">
          Модуль Salebot выключен: изменения маппинга могут быть недоступны.
        </Text>
      ) : null}
    </>
  );
}

function StageMappingEditor({
  mapping,
  pipelines,
  fullWidth = false,
}: {
  mapping: SalebotStageMapping;
  pipelines: DealPipeline[];
  fullWidth?: boolean;
}) {
  const updateMutation = useUpdateSalebotStageMappingMutation();
  const currentPipeline = pipelines.find((pipeline) => pipeline.id === mapping.finikPipelineId) ?? pipelines[0];
  const [pipelineId, setPipelineId] = useState(currentPipeline ? String(currentPipeline.id) : '');
  const [stageId, setStageId] = useState(
    mapping.finikStageId !== null ? String(mapping.finikStageId) : '',
  );
  const pipeline = pipelines.find((candidate) => String(candidate.id) === pipelineId);

  return (
    <div className={styles.mappingEditor}>
      <Select
        value={pipelineId === '' ? [] : [pipelineId]}
        onUpdate={(values) => {
          const value = values[0] ?? '';
          setPipelineId(value);
          setStageId('');
        }}
        options={pipelines.map((candidate) => ({ value: String(candidate.id), content: candidate.name }))}
        placeholder="Воронка"
        width={fullWidth ? 'max' : 180}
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
        width={fullWidth ? 'max' : 180}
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
        qa={`salebot-mapping-delete-${mappingId}`}
        aria-label="Удалить маппинг"
      >
        <TrashBin width={16} height={16} aria-hidden />
      </Button>
      <ConfirmDialog
        open={confirmOpen}
        title="Удалить маппинг этапа?"
        message="Этап Salebot больше не будет привязан к выбранному этапу Finik."
        confirmLabel="Удалить"
        danger
        loading={deleteMutation.isPending}
        onClose={() => setConfirmOpen(false)}
        onConfirm={() => {
          deleteMutation.mutate(mappingId, {
            onSuccess: () => {
              setConfirmOpen(false);
              notifySuccess('Маппинг удалён');
            },
            onError: (error) => notifyError('Не удалось удалить маппинг', errorToMessage(error)),
          });
        }}
        qa={`salebot-mapping-delete-confirm-${mappingId}`}
      />
    </>
  );
}
