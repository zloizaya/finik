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
import { Button, Checkbox, Label, Select, Table, Text, TextInput } from '@gravity-ui/uikit';
import type { TableColumnConfig } from '@gravity-ui/uikit';
import { ArrowRotateRight, Copy, PlugConnection, TrashBin } from '@gravity-ui/icons';
import type { DealPipeline } from '@/finik/entities/deal';
import type { SalebotStageMapping } from '@/finik/entities/salebot';
import { ContentCard, ErrorState, SectionLoader } from '@/finik/shared/ui';
import { errorToMessage } from '@/finik/shared/lib/form';
import { notifyError, notifySuccess } from '@/finik/shared/lib/toasts';
import { useDealPipelinesQuery } from '@/finik/features/deals/api/deals-api';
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

/** Вкладка «Salebot»: ключ, webhook, уведомления и маппинг этапов. */
export function SalebotSettingsTab() {
  const settingsQuery = useSalebotSettingsQuery();
  const updateMutation = useUpdateSalebotSettingsMutation();
  const testMutation = useTestSalebotConnectionMutation();
  const rotateMutation = useRotateSalebotWebhookMutation();
  const mappingsQuery = useSalebotStageMappingsQuery();
  const pipelinesQuery = useDealPipelinesQuery();

  const [apiKey, setApiKey] = useState('');
  const [dealCreatedTemplate, setDealCreatedTemplate] = useState<string | null>(null);
  const [dealStageTemplate, setDealStageTemplate] = useState<string | null>(null);
  const [taskCreatedTemplate, setTaskCreatedTemplate] = useState<string | null>(null);

  if (settingsQuery.isLoading) return <SectionLoader />;
  if (settingsQuery.isError || !settingsQuery.data) {
    return (
      <ErrorState
        message={settingsQuery.error ? errorToMessage(settingsQuery.error) : 'Настройки Salebot недоступны'}
        onRetry={() => void settingsQuery.refetch()}
      />
    );
  }

  const settings = settingsQuery.data;
  const pipelines = pipelinesQuery.data ?? [];
  const mappings = mappingsQuery.data ?? [];

  const save = async (payload: Record<string, unknown>, successMessage = 'Настройки Salebot сохранены') => {
    try {
      await updateMutation.mutateAsync(payload);
      notifySuccess(successMessage);
    } catch (error) {
      notifyError('Не удалось сохранить настройки Salebot', errorToMessage(error));
    }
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

  const mappingColumns: TableColumnConfig<SalebotStageMapping>[] = [
    {
      id: 'salebot',
      name: 'Этап Salebot',
      template: (mapping) => (
        <div className={styles.mappingCell}>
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

  return (
    <ContentCard ariaLabel="Настройки Salebot">
      <div className={styles.root}>
        <div className={styles.row}>
          <Checkbox
            checked={settings.enabled}
            onUpdate={(checked) => void save({ enabled: checked })}
            qa="salebot-enabled"
          >
            Интеграция включена
          </Checkbox>
          <Label theme={settings.apiKeyConfigured ? 'success' : 'warning'} size="xs">
            {settings.apiKeyConfigured ? 'ключ задан' : 'ключ не задан'}
          </Label>
          {settings.lastSyncAt ? (
            <Text color="secondary" variant="body-1">
              Последняя синхронизация: {new Date(settings.lastSyncAt).toLocaleString('ru-RU')}
            </Text>
          ) : null}
        </div>

        <Text color="secondary">
          API-ключ хранится в зашифрованном виде и не возвращается через API. Для отправки
          сообщений ключу нужны права чтения и изменения клиентов.
        </Text>

        <div className={styles.row}>
          <TextInput
            label="API-ключ Salebot"
            value={apiKey}
            onUpdate={setApiKey}
            placeholder={settings.apiKeyConfigured ? 'задан — введите новый, чтобы заменить' : 'введите API-ключ'}
            qa="salebot-api-key"
            className={styles.grow}
          />
          <Button
            view="action"
            loading={updateMutation.isPending}
            onClick={() => {
              if (apiKey.trim() === '') {
                notifyError('Введите API-ключ');
                return;
              }
              void save({ apiKey: apiKey.trim() }, 'API-ключ сохранён').then(() => setApiKey(''));
            }}
            qa="salebot-save-key"
          >
            Сохранить ключ
          </Button>
          <Button
            view="outlined"
            loading={testMutation.isPending}
            onClick={() => {
              testMutation.mutate(undefined, {
                onSuccess: () => notifySuccess('Соединение с Salebot работает'),
                onError: (error) => notifyError('Не удалось подключиться', errorToMessage(error)),
              });
            }}
            qa="salebot-test-connection"
          >
            <PlugConnection width={16} height={16} />
            Проверить соединение
          </Button>
        </div>

        <div className={styles.webhookBox}>
          <Text variant="subheader-2">Webhook URL</Text>
          <Text variant="code-1" className={styles.webhookUrl} qa="salebot-webhook-url">
            {settings.webhookUrl ?? settings.webhookPath}
          </Text>
          <div className={styles.row}>
            <Button view="outlined" onClick={() => void copyWebhook()} qa="salebot-copy-webhook">
              <Copy width={16} height={16} />
              Копировать
            </Button>
            <Button
              view="outlined-warning"
              loading={rotateMutation.isPending}
              onClick={() => {
                rotateMutation.mutate(undefined, {
                  onSuccess: () => notifySuccess('Webhook URL перегенерирован', 'Обновите его в настройках Salebot'),
                  onError: (error) => notifyError('Не удалось перегенерировать URL', errorToMessage(error)),
                });
              }}
              qa="salebot-rotate-webhook"
            >
              <ArrowRotateRight width={16} height={16} />
              Перегенерировать
            </Button>
          </div>
          <Text color="secondary" variant="body-1">
            Вставьте этот URL в Salebot: Настройки проекта → Webhook URL.
          </Text>
        </div>

        <div className={styles.section}>
          <Text variant="subheader-2">Исходящие уведомления Finik → Salebot</Text>
          <Text color="secondary" variant="body-1">
            Сообщения отправляются только клиентам, привязанным к контрагенту или контакту Finik.
          </Text>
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

          <TemplateField
            label="Шаблон: создание сделки"
            value={dealCreatedTemplate ?? settings.dealCreatedTemplate}
            onChange={setDealCreatedTemplate}
            onSave={() => void save({ dealCreatedTemplate: dealCreatedTemplate ?? settings.dealCreatedTemplate })}
          />
          <TemplateField
            label="Шаблон: смена этапа"
            value={dealStageTemplate ?? settings.dealStageTemplate}
            onChange={setDealStageTemplate}
            onSave={() => void save({ dealStageTemplate: dealStageTemplate ?? settings.dealStageTemplate })}
          />
          <TemplateField
            label="Шаблон: задача"
            value={taskCreatedTemplate ?? settings.taskCreatedTemplate}
            onChange={setTaskCreatedTemplate}
            onSave={() => void save({ taskCreatedTemplate: taskCreatedTemplate ?? settings.taskCreatedTemplate })}
          />
        </div>

        <div className={styles.section}>
          <Text variant="subheader-2">Маппинг этапов Salebot → Finik</Text>
          <Text color="secondary" variant="body-1">
            Несматченные этапы появляются здесь после события из воронки Salebot.
          </Text>
          {mappings.length === 0 ? (
            <Text color="secondary">Пока нет событий с этапами Salebot.</Text>
          ) : (
            <Table
              columns={mappingColumns}
              data={mappings}
              getRowId={(mapping) => String(mapping.id)}
              width="max"
              qa="salebot-stage-mappings"
            />
          )}
        </div>
      </div>
    </ContentCard>
  );
}

function TemplateField({
  label,
  value,
  onChange,
  onSave,
}: {
  label: string;
  value: string;
  onChange: (value: string) => void;
  onSave: () => void;
}) {
  return (
    <div className={styles.row}>
      <TextInput label={label} value={value} onUpdate={onChange} className={styles.grow} />
      <Button view="outlined" onClick={onSave}>
        Сохранить
      </Button>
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
  return (
    <Button
      view="flat-danger"
      loading={deleteMutation.isPending}
      onClick={() =>
        deleteMutation.mutate(mappingId, {
          onSuccess: () => notifySuccess('Маппинг удалён'),
          onError: (error) => notifyError('Не удалось удалить маппинг', errorToMessage(error)),
        })
      }
      qa={`salebot-mapping-delete-${mappingId}`}
    >
      <TrashBin width={16} height={16} />
    </Button>
  );
}
