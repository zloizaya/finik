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
import { Button, Checkbox, Divider, Select, Text, TextInput } from '@gravity-ui/uikit';
import { ContentCard, ErrorState, SectionLoader } from '../../../shared/ui';
import { notifyError, notifySuccess } from '../../../shared/lib/toasts';
import {
  useSettingQuery,
  useUpdateSettingMutation,
} from '../../settings/api/settings-api';
import { useOnecExportMutation } from '../api/onec-api';
import type { OnecExportFormat } from '../api/onec-api';
import styles from './onec-settings-tab.module.css';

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
export function OnecSettingsTab() {
  const [format, setFormat] = useState<OnecExportFormat[]>(['enterprise-data']);
  const [from, setFrom] = useState('');
  const [to, setTo] = useState('');
  const [selectedTypes, setSelectedTypes] = useState<string[]>(
    ENTERPRISE_TYPES.map((type) => type.id),
  );
  const [history, setHistory] = useState<ExportHistoryEntry[]>([]);

  const exportMutation = useOnecExportMutation();

  const activeFormat = format[0] ?? 'enterprise-data';
  const isEnterprise = activeFormat === 'enterprise-data';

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
    <div className={styles.section}>
      <ContentCard ariaLabel="Выгрузка в 1С" className={styles.card}>
        <div className={styles.section}>
          <div className={styles.fieldsRow}>
            <div className={styles.field}>
              <Text variant="subheader-2">Формат</Text>
              <Select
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
            </div>

            <div className={styles.field}>
              <Text variant="subheader-2">Период с</Text>
              <TextInput
                value={from}
                onUpdate={setFrom}
                placeholder="ГГГГ-ММ-ДД"
                qa="onec-period-from"
              />
            </div>
            <div className={styles.field}>
              <Text variant="subheader-2">Период по</Text>
              <TextInput
                value={to}
                onUpdate={setTo}
                placeholder="ГГГГ-ММ-ДД"
                qa="onec-period-to"
              />
            </div>
          </div>

          {isEnterprise && (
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
          )}

          <div>
            <Button
              view="action"
              loading={exportMutation.isPending}
              onClick={handleExport}
              qa="onec-export-submit"
            >
              Выгрузить
            </Button>
            <Text variant="body-1" className={styles.hint}>
              {' '}
              Файл скачается в браузер. Данные выгружаются за указанный период.
            </Text>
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
        </div>
      </ContentCard>

      <WebhookCard />
    </div>
  );
}

function WebhookCard() {
  const settingQuery = useSettingQuery('1c.webhook_url');
  const updateMutation = useUpdateSettingMutation();
  const [draft, setDraft] = useState<string | null>(null);
  const [saving, setSaving] = useState(false);

  const value = draft ?? String(settingQuery.data?.value ?? '');

  const save = () => {
    const trimmed = value.trim();
    if (trimmed !== '' && !/^https?:\/\//i.test(trimmed)) {
      notifyError('Некорректный URL', 'URL вебхука должен начинаться с http:// или https://');
      return;
    }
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
      <div className={styles.fieldsRow}>
        <TextInput
          label="URL вебхука 1С"
          value={value}
          onUpdate={setDraft}
          placeholder="https://example.com/1c/service"
          qa="onec-webhook-url"
        />
        <Button
          view="action"
          loading={saving}
          onClick={save}
          qa="onec-webhook-submit"
        >
          Сохранить
        </Button>
      </div>
    );
  }

  return (
    <ContentCard ariaLabel="Обмен с 1С по вебхуку" className={styles.card}>
      <div className={styles.section}>
        <Text variant="body-1" className={styles.hint}>
          URL HTTP-сервиса в 1С для команды «Отправить в 1С» (POST /1c/push/&#123;target&#125;).
          Пока не задан — команда возвращает 422.
        </Text>
        {content}
      </div>
    </ContentCard>
  );
}
