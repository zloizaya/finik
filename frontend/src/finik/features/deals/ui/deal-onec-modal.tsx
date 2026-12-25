'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useState } from 'react';
import { Checkbox, Select, TextInput } from '@gravity-ui/uikit';
import { Dialog } from '@/finik/shared/ui/app-dialog';
import { today } from '../../../shared/lib/date';
import { triggerBlobDownload } from '../../../shared/lib/download';
import { errorToMessage } from '../../../shared/lib/form';
import { notifyError, notifySuccess } from '../../../shared/lib/toasts';
import type { DealOneCImportResult } from '../../../entities/deal';
import {
  useExportAccountingToOneCMutation,
  useExportDealsToOneCMutation,
  useImportDealsFromOneCMutation,
} from '../api/deals-api';
import styles from './deal-form-modal.module.css';

export interface DealOneCModalProps {
  open: boolean;
  onClose: () => void;
}

/** Обмен с 1С: экспорт сделок/проводок и импорт XML с dryRun. */
export function DealOneCModal({ open, onClose }: DealOneCModalProps) {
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
        const download = await exportDeals.mutateAsync({
          from,
          to,
          status: status === '' ? null : status,
        });
        triggerBlobDownload(download.blob, download.filename);
        notifySuccess('Сделки выгружены в 1С', download.filename);
        return;
      }
      if (mode === 'accounting-export') {
        const download = await exportAccounting.mutateAsync({ from, to });
        triggerBlobDownload(download.blob, download.filename);
        notifySuccess('Проводки выгружены в 1С', download.filename);
        return;
      }
      if (!file) return;
      const imported = await importDeals.mutateAsync({ file, dryRun, createMissingDictionaries: createMissing });
      setResult(imported);
      notifySuccess(
        dryRun ? 'Проверка импорта 1С завершена' : 'Импорт из 1С завершён',
        `Новых: ${imported.imported}, обновлено: ${imported.updated}, пропущено: ${imported.skipped}`,
      );
    } catch (error) {
      notifyError('Ошибка обмена с 1С', errorToMessage(error));
    }
  };

  const busy = exportDeals.isPending || exportAccounting.isPending || importDeals.isPending;

  return (
    <Dialog open={open} onClose={onClose} size="m" qa="deal-onec-dialog">
      <Dialog.Header caption="Обмен с 1С" />
      <Dialog.Body>
        <div className={styles.spacing}>
          <Select
            label="Операция"
            width="max"
            value={[mode]}
            onUpdate={(values) => setMode((values[0] as typeof mode) ?? 'deals-export')}
            qa="deal-onec-mode"
          >
            <Select.Option value="deals-export">Выгрузить сделки (CommerceML)</Select.Option>
            <Select.Option value="accounting-export">Выгрузить проводки (CommerceML)</Select.Option>
            <Select.Option value="deals-import">Импортировать сделки из XML</Select.Option>
          </Select>

          {mode !== 'deals-import' ? (
            <>
              <TextInput label="С даты (YYYY-MM-DD)" value={from} onUpdate={setFrom} qa="deal-onec-from" />
              <TextInput label="По дату (YYYY-MM-DD)" value={to} onUpdate={setTo} qa="deal-onec-to" />
            </>
          ) : null}

          {mode === 'deals-export' ? (
            <Select
              label="Статус"
              width="max"
              value={status === '' ? [] : [status]}
              onUpdate={(values) => setStatus(values[0] ?? '')}
              placeholder="Все"
              qa="deal-onec-status"
            >
              <Select.Option value="open">В работе</Select.Option>
              <Select.Option value="won">Успех</Select.Option>
              <Select.Option value="lost">Провал</Select.Option>
            </Select>
          ) : null}

          {mode === 'deals-import' ? (
            <>
              <input
                type="file"
                accept=".xml,application/xml,text/xml"
                onChange={(event) => setFile(event.target.files?.[0] ?? null)}
                aria-label="XML-файл сделок"
                data-qa="deal-onec-file"
              />
              <Checkbox
                checked={dryRun}
                onUpdate={setDryRun}
                content="Проверка без записи (dryRun)"
                qa="deal-onec-dry-run"
              />
              <Checkbox
                checked={createMissing}
                onUpdate={setCreateMissing}
                content="Создавать отсутствующие справочники"
                qa="deal-onec-create-missing"
              />
              {result ? (
                <div className={styles.resultBox} data-qa="deal-onec-result">
                  <span className={styles.successLine}>
                    Новых: {result.imported}, обновлено: {result.updated}, пропущено: {result.skipped}
                  </span>
                  {result.errors.slice(0, 50).map((error, index) => (
                    <span key={`${index}-${error}`} className={styles.errorLine}>
                      {error}
                    </span>
                  ))}
                </div>
              ) : null}
            </>
          ) : null}
        </div>
      </Dialog.Body>
      <Dialog.Footer
        onClickButtonCancel={onClose}
        textButtonCancel="Закрыть"
        textButtonApply={mode === 'deals-import' ? (dryRun ? 'Проверить' : 'Импортировать') : 'Скачать'}
        onClickButtonApply={() => void run()}
        propsButtonApply={{
          loading: busy,
          disabled: mode === 'deals-import' && file === null,
          qa: 'deal-onec-submit',
        }}
      />
    </Dialog>
  );
}
