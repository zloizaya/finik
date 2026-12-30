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
import { Button, Checkbox, Divider, Select, Text, TextInput } from '@gravity-ui/uikit';
import { ErrorState, SectionLoader } from '../../../shared/ui';
import { notifyError, notifySuccess } from '../../../shared/lib/toasts';
import {
  useSettingQuery,
  useUpdateSettingMutation,
} from '../../settings/api/settings-api';
import {
  IntegrationSettingsHeader,
  SettingsField,
  SettingsFieldGrid,
  SettingsSectionCard,
  type IntegrationStatus,
} from '../../settings/ui/integration-settings';
import styles from './onec-settings-tab.module.css';
import integrationStyles from '../../settings/ui/integration-settings.module.css';
import { useOnecExportMutation } from '../api/onec-api';
import type { OnecExportFormat } from '../api/onec-api';

/** Типы данных EnterpriseData: как передаются в query-параметре `types`. */
const ENTERPRISE_TYPES = [
  { id: 'counterparties', label: 'Контрагенты' },
  { id: 'invoices', label: 'Счета-фактуры (выданные)' },
  { id: 'payments', label: 'Платежи (поступления)' },
] as const;

const FORMAT_OPTIONS: Array<{ value: OnecExportFormat; title: string }> = [
  { value: 'enterprise-data', title: 'EnterpriseData (XML)' },
  { value: 'client-bank', title: 'Клиент-Банк (текст)' },
];

/** Формат даты API — Y-m-d. */
const DATE_RE = /^\d{4}-\d{2}-\d{2}$/;

interface ExportHistoryEntry {
  id: number;
  fileName: string;
  formatTitle: string;
  period: string;
  createdAt: string;
}

function currentFormatTitle(format: OnecExportFormat): string {
  return FORMAT_OPTIONS.find((option) => option.value === format)?.title ?? format;
}

function nowLabel(): string {
  return new Date().toLocaleString('ru-RU');
}

/** Вкладка «1С»: выгрузка EnterpriseData / Клиент-Банк + URL вебхука обмена. */
export function OnecSettingsTab({
  onDirtyChange,
}: {
  onDirtyChange?: (dirty: boolean) => void;
} = {}) {
  const [format, setFormat] = useState<OnecExportFormat[]>(['enterprise-data']);
  const [from, setFrom] = useState('');
  const [to, setTo] = useState('');
  const [selectedTypes, setSelectedTypes] = useState<string[]>(
    ENTERPRISE_TYPES.map((type) => type.id),
  );
  const [history, setHistory] = useState<ExportHistoryEntry[]>([]);
  const [webhookDirty, setWebhookDirty] = useState(false);
  const webhookSettingQuery = useSettingQuery('1c.webhook_url');

  const exportMutation = useOnecExportMutation();

  const activeFormat = format[0] ?? 'enterprise-data';
  const isEnterprise = activeFormat === 'enterprise-data';

  const exportDirty =
    activeFormat !== 'enterprise-data' ||
    from.trim() !== '' ||
    to.trim() !== '' ||
    [...selectedTypes].sort().join(',') !== ENTERPRISE_TYPES.map((type) => type.id).sort().join(',');
  const dirty = exportDirty || webhookDirty;

  useEffect(() => {
    onDirtyChange?.(dirty);
  }, [dirty, onDirtyChange]);

  useEffect(() => () => onDirtyChange?.(false), [onDirtyChange]);

  const status = useMemo<IntegrationStatus>(() => {
    if (webhookSettingQuery.isError) return { label: 'Ошибка', theme: 'danger' };
    const webhookUrl = String(webhookSettingQuery.data?.value ?? '').trim();
    if (webhookUrl !== '') return { label: 'Настроено', theme: 'success' };
    return { label: 'Не настроено', theme: 'warning' };
  }, [webhookSettingQuery.data?.value, webhookSettingQuery.isError]);

  const toggleType = (typeId: string, checked: boolean) => {
    setSelectedTypes((prev) =>
      checked ? [...prev, typeId] : prev.filter((id) => id !== typeId),
    );
  };

  const handleExport = () => {
    if (!DATE_RE.test(from) || !DATE_RE.test(to)) {
      notifyError('Проверьте период', 'Даты «с» и «по» обязательны в формате ГГГГ-ММ-ДД');
      return;
    }
    if (isEnterprise && selectedTypes.length === 0) {
      notifyError('Не выбраны типы данных', 'Отметьте хотя бы один тип для EnterpriseData');
      return;
    }

    exportMutation.mutate(
      {
        format: activeFormat,
        params: {
          from,
          to,
          types: isEnterprise ? selectedTypes.join(',') : undefined,
        },
      },
      {
        onSuccess: ({ filename }) => {
          setHistory((prev) =>
            [
              {
                id: Date.now(),
                fileName: filename,
                formatTitle: currentFormatTitle(activeFormat),
                period: `${from} — ${to}`,
                createdAt: nowLabel(),
              },
              ...prev,
            ].slice(0, 10),
          );
        },
      },
    );
  };

  return (
    <div className={integrationStyles.root} data-qa="onec-settings-tab">
      <IntegrationSettingsHeader
        title="1С"
        subtitle="Выгрузка данных в 1С (EnterpriseData / Клиент-Банк) и обмен по вебхуку."
        status={status}
        dirty={dirty}
        statusQa="onec-status-badge"
        dirtyQa="onec-unsaved-indicator"
      />

      <SettingsSectionCard
        qa="onec-card-export"
        title="Выгрузка в 1С"
        description="Файл скачается в браузер. Данные выгружаются за указанный период."
      >
        <SettingsFieldGrid>
          <SettingsField label="Формат" htmlFor="onec-format-select">
            <Select
              id="onec-format-select"
              value={format}
              onUpdate={(values) =>
                setFormat([(values[0] ?? 'enterprise-data') as OnecExportFormat])
              }
              qa="onec-format-select"
            >
              {FORMAT_OPTIONS.map((option) => (
                <Select.Option key={option.value} value={option.value}>
                  {option.title}
                </Select.Option>
              ))}
            </Select>
          </SettingsField>
          <SettingsField label="Период с" htmlFor="onec-period-from" helper="Формат ГГГГ-ММ-ДД">
            <TextInput
              id="onec-period-from"
              value={from}
              onUpdate={setFrom}
              placeholder="ГГГГ-ММ-ДД"
              qa="onec-period-from"
            />
          </SettingsField>
          <SettingsField label="Период по" htmlFor="onec-period-to" helper="Формат ГГГГ-ММ-ДД">
            <TextInput
              id="onec-period-to"
              value={to}
              onUpdate={setTo}
              placeholder="ГГГГ-ММ-ДД"
              qa="onec-period-to"
            />
          </SettingsField>
        </SettingsFieldGrid>

        {isEnterprise ? (
          <div className={styles.typesRow}>
            <Text variant="subheader-2">Типы данных</Text>
            {ENTERPRISE_TYPES.map((type) => (
              <Checkbox
                key={type.id}
                checked={selectedTypes.includes(type.id)}
                onUpdate={(checked) => toggleType(type.id, checked)}
                qa={`onec-type-${type.id}`}
              >
                {type.label}
              </Checkbox>
            ))}
          </div>
        ) : null}

        <div className={integrationStyles.actions}>
          <Button
            view="action"
            loading={exportMutation.isPending}
            onClick={handleExport}
            qa="onec-export-submit"
          >
            Выгрузить
          </Button>
        </div>

        <Divider className={styles.divider} />

        <Text variant="subheader-2">Последние выгрузки</Text>
        {history.length === 0 ? (
          <Text variant="body-1" className={styles.hint} qa="onec-history-empty">
            Выгрузок в этой сессии ещё не было
          </Text>
        ) : (
          <ul className={styles.historyList} data-qa="onec-history-list">
            {history.map((entry) => (
              <li key={entry.id} className={styles.historyItem}>
                <Text variant="body-1">{entry.fileName}</Text>
                <Text variant="body-1" className={styles.meta}>
                  {entry.formatTitle} · {entry.period} · {entry.createdAt}
                </Text>
              </li>
            ))}
          </ul>
        )}
      </SettingsSectionCard>

      <WebhookCard onDirtyChange={setWebhookDirty} />
    </div>
  );
}

function WebhookCard({ onDirtyChange }: { onDirtyChange: (dirty: boolean) => void }) {
  const settingQuery = useSettingQuery('1c.webhook_url');
  const updateMutation = useUpdateSettingMutation();
  const [draft, setDraft] = useState<string | null>(null);
  const [saving, setSaving] = useState(false);
  const [urlError, setUrlError] = useState<string | null>(null);

  const savedValue = String(settingQuery.data?.value ?? '');
  const value = draft ?? savedValue;
  const dirty = draft !== null && draft.trim() !== savedValue.trim();

  useEffect(() => {
    onDirtyChange(dirty);
  }, [dirty, onDirtyChange]);

  useEffect(() => () => onDirtyChange(false), [onDirtyChange]);

  const save = () => {
    const trimmed = value.trim();
    if (trimmed !== '' && !/^https?:\/\//i.test(trimmed)) {
      setUrlError('URL вебхука должен начинаться с http:// или https://');
      notifyError('Некорректный URL', 'URL вебхука должен начинаться с http:// или https://');
      return;
    }
    setUrlError(null);
    setSaving(true);
    updateMutation.mutate(
      { key: '1c.webhook_url', value: trimmed },
      {
        onSuccess: () => {
          notifySuccess('Настройка сохранена', 'URL вебхука 1С');
          setDraft(null);
          setSaving(false);
        },
        onError: (error) => {
          notifyError('Не удалось сохранить настройку', error.message);
          setSaving(false);
        },
      },
    );
  };

  let content: React.ReactNode;
  if (settingQuery.isLoading) {
    content = <SectionLoader />;
  } else if (settingQuery.isError) {
    content = (
      <ErrorState
        message={settingQuery.error.message}
        onRetry={() => void settingQuery.refetch()}
      />
    );
  } else {
    content = (
      <>
        <SettingsField
          label="URL вебхука 1С"
          htmlFor="onec-webhook-url"
          helper="URL HTTP-сервиса в 1С для команды «Отправить в 1С» (POST /1c/push/{target}). Пока не задан — команда возвращает 422."
          error={urlError}
        >
          <TextInput
            id="onec-webhook-url"
            value={value}
            onUpdate={(next) => {
              setDraft(next);
              setUrlError(null);
            }}
            placeholder="https://example.com/1c/service"
            validationState={urlError ? 'invalid' : undefined}
            qa="onec-webhook-url"
          />
        </SettingsField>
        <div className={integrationStyles.actions}>
          <Button
            view="action"
            loading={saving}
            disabled={!dirty}
            onClick={save}
            qa="onec-webhook-submit"
          >
            Сохранить
          </Button>
        </div>
      </>
    );
  }

  return (
    <SettingsSectionCard
      qa="onec-card-webhook"
      title="Обмен с 1С по вебхуку"
      description="Укажите URL HTTP-сервиса в 1С для отправки данных."
    >
      {content}
    </SettingsSectionCard>
  );
}
