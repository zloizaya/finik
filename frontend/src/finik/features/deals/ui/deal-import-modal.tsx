'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useState } from 'react';
import { Checkbox, Text } from '@gravity-ui/uikit';
import { Dialog } from '@/finik/shared/ui/app-dialog';
import type { DealImportResult } from '../../../entities/deal';
import { errorToMessage } from '../../../shared/lib/form';
import { notifyError, notifySuccess } from '../../../shared/lib/toasts';
import { useImportDealsMutation } from '../api/deals-api';
import styles from './deal-form-modal.module.css';

/** Импорт сделок из CSV (multipart, dryRun, ошибки по строкам). */
export function DealImportModal({ open, onClose }: { open: boolean; onClose: () => void }) {
  const importMutation = useImportDealsMutation();
  const [file, setFile] = useState<File | null>(null);
  const [dryRun, setDryRun] = useState(true);
  const [result, setResult] = useState<DealImportResult | null>(null);

  const run = async () => {
    if (!file) return;
    try {
      const next = await importMutation.mutateAsync({ file, dryRun });
      setResult(next);
      if (dryRun) {
        notifySuccess('Проверка завершена', `Будет импортировано: ${next.imported}`);
      } else {
        notifySuccess('Импорт завершён', `Импортировано: ${next.imported}, пропущено: ${next.skipped}`);
      }
    } catch (error) {
      notifyError('Не удалось импортировать сделки', errorToMessage(error));
    }
  };

  return (
    <Dialog open={open} onClose={onClose} size="m" qa="deal-import-dialog">
      <Dialog.Header caption="Импорт сделок из CSV" />
      <Dialog.Body>
        <div className={styles.spacing}>
          <Text className={styles.hint}>
            Обязательные колонки: title, pipeline, stage. Дополнительно: amountKopecks, currency, type,
            responsibleEmail, counterpartyName, tags, dueDate. До 1000 строк.
          </Text>
          <input
            type="file"
            accept=".csv,text/csv"
            onChange={(event) => setFile(event.target.files?.[0] ?? null)}
            data-qa="deal-import-file"
            aria-label="CSV-файл сделок"
          />
          <Checkbox
            checked={dryRun}
            onUpdate={setDryRun}
            content="Только проверка (dryRun) — ничего не записывать"
            qa="deal-import-dry-run"
          />
          {result ? (
            <div className={styles.resultBox} data-qa="deal-import-result">
              <span className={styles.successLine}>
                Импортировано: {result.imported}; пропущено: {result.skipped}
              </span>
              {result.errors.length > 0 ? (
                <>
                  <span>Ошибки ({result.errors.length}):</span>
                  {result.errors.slice(0, 50).map((error, index) => (
                    <span key={`${index}-${error}`} className={styles.errorLine}>
                      {error}
                    </span>
                  ))}
                </>
              ) : null}
            </div>
          ) : null}
        </div>
      </Dialog.Body>
      <Dialog.Footer
        onClickButtonCancel={onClose}
        textButtonCancel="Закрыть"
        textButtonApply={dryRun ? 'Проверить' : 'Импортировать'}
        onClickButtonApply={() => void run()}
        propsButtonApply={{
          loading: importMutation.isPending,
          disabled: file === null,
          qa: 'deal-import-submit',
        }}
      />
    </Dialog>
  );
}
