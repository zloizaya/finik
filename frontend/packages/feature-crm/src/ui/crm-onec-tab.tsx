'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useState } from 'react';
import { Button, Checkbox, Select, Text, TextInput } from '@gravity-ui/uikit';
import type { DealOneCImportResult } from '@/finik/entities/deal';
import { today } from '@/finik/shared/lib/date';
import { triggerBlobDownload } from '@/finik/shared/lib/download';
import { errorToMessage } from '@/finik/shared/lib/form';
import { notifyError, notifySuccess } from '@/finik/shared/lib/toasts';
import { ContentCard } from '@/finik/shared/ui';
import {
  useExportAccountingToOneCMutation,
  useExportDealsToOneCMutation,
  useImportDealsFromOneCMutation,
} from '@/finik/features/deals/api/deals-api';
import styles from '@/finik/shared/ui/crm-dictionaries.module.css';

/** Вкладка «1С»: выгрузка сделок/проводок и импорт XML с dryRun. */
export function CrmOneCTab() {
  const [mode, setMode] = useState<'deals-export' | 'accounting-export' | 'deals-import'>('deals-export');
  const [from, setFrom] = useState(today());
  const [to, setTo] = useState(today());
  const [status, setStatus] = useState('');
  const [file, setFile] = useState<File | null>(null);
  const [dryRun, setDryRun] = useState(true);
  const [createMissing, setCreateMissing] = useState(false);
  const [result, setResult] = useState<DealOneCImportResult | null>(null);

  const exportDeals = useExportDealsToOneCMutation();
  const exportAccounting = useExportAccountingToOneCMutation();
  const importDeals = useImportDealsFromOneCMutation();

  const run = async () => {
    try {
      if (mode === 'deals-export') {
        const download = await exportDeals.mutateAsync({ from, to, status: status === '' ? null : status });
        triggerBlobDownload(download.blob, download.filename);
        notifySuccess('Сделки выгружены', download.filename);
        return;
      }
      if (mode === 'accounting-export') {
        const download = await exportAccounting.mutateAsync({ from, to });
        triggerBlobDownload(download.blob, download.filename);
        notifySuccess('Проводки выгружены', download.filename);
        return;
      }
      if (!file) return;
      const imported = await importDeals.mutateAsync({ file, dryRun, createMissingDictionaries: createMissing });
      setResult(imported);
      notifySuccess(
        dryRun ? 'Проверка импорта завершена' : 'Импорт завершён',
        `Новых: ${imported.imported}, обновлено: ${imported.updated}, пропущено: ${imported.skipped}`,
      );
    } catch (error) {
      notifyError('Ошибка обмена с 1С', errorToMessage(error));
    }
  };

  const busy = exportDeals.isPending || exportAccounting.isPending || importDeals.isPending;

  return (
    <div className={styles.page}>
      <ContentCard className={styles.section}>
        <div className={styles.sectionHeader}>
          <div>
            <Text className={styles.sectionTitle}>Обмен с 1С (CommerceML 3.1)</Text>
            <div className={styles.hint}>
              Импорт идемпотентен по external_id, лимит документа — 10 МБ. dryRun ничего не записывает.
            </div>
          </div>
        </div>

        <div className={styles.formGrid}>
          <div className={styles.span2}>
            <Select
              label="Операция"
              width="max"
              value={[mode]}
              onUpdate={(values) => setMode((values[0] as typeof mode) ?? 'deals-export')}
              qa="crm-onec-mode"
            >
              <Select.Option value="deals-export">Выгрузить сделки</Select.Option>
              <Select.Option value="accounting-export">Выгрузить проводки</Select.Option>
              <Select.Option value="deals-import">Импортировать сделки из XML</Select.Option>
            </Select>
          </div>

          {mode !== 'deals-import' ? (
            <>
              <TextInput label="С даты" value={from} onUpdate={setFrom} placeholder="YYYY-MM-DD" qa="crm-onec-from" />
              <TextInput label="По дату" value={to} onUpdate={setTo} placeholder="YYYY-MM-DD" qa="crm-onec-to" />
            </>
          ) : null}

          {mode === 'deals-export' ? (
            <div className={styles.span2}>
              <Select
                label="Статус"
                width="max"
                value={status === '' ? [] : [status]}
                onUpdate={(values) => setStatus(values[0] ?? '')}
                placeholder="Все"
                qa="crm-onec-status"
              >
                <Select.Option value="open">В работе</Select.Option>
                <Select.Option value="won">Успех</Select.Option>
                <Select.Option value="lost">Провал</Select.Option>
              </Select>
            </div>
          ) : null}

          {mode === 'deals-import' ? (
            <>
              <div className={styles.span2}>
                <input
                  type="file"
                  accept=".xml,application/xml,text/xml"
                  onChange={(event) => setFile(event.target.files?.[0] ?? null)}
                  aria-label="XML-файл сделок"
                  data-qa="crm-onec-file"
                />
              </div>
              <Checkbox checked={dryRun} onUpdate={setDryRun} content="dryRun — без записи" qa="crm-onec-dry-run" />
              <Checkbox
                checked={createMissing}
                onUpdate={setCreateMissing}
                content="Создавать справочники"
                qa="crm-onec-create-missing"
              />
            </>
          ) : null}

          <div className={styles.span2}>
            <Button
              view="action"
              onClick={() => void run()}
              loading={busy}
              disabled={mode === 'deals-import' && file === null}
              qa="crm-onec-submit"
            >
              {mode === 'deals-import' ? (dryRun ? 'Проверить' : 'Импортировать') : 'Скачать XML'}
            </Button>
          </div>

          {result ? (
            <div className={styles.span2}>
              <div className={styles.resultBox} data-qa="crm-onec-result">
                <Text>
                  Новых: {result.imported}, обновлено: {result.updated}, пропущено: {result.skipped}
                </Text>
                {result.errors.slice(0, 50).map((error, index) => (
                  <span key={`${index}-${error}`} className={styles.errorLine}>
                    {error}
                  </span>
                ))}
              </div>
            </div>
          ) : null}
        </div>
      </ContentCard>
    </div>
  );
}
