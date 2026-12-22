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

import { useMemo, useState } from 'react';
import { Label, Select } from '@gravity-ui/uikit';
import { Dialog } from '@/finik/shared/ui/app-dialog';
import { ApiError } from '../../../shared/api/http-client';
import { notifyError, notifySuccess } from '../../../shared/lib/toasts';
import type {
  ImportMappingField,
  ImportPreview,
  ImportResult,
} from '../../../entities/import';
import {
  IMPORT_FIELD_LABELS,
  IMPORT_OPTIONAL_FIELDS,
  IMPORT_REQUIRED_FIELDS,
  mappingFromApi,
} from '../../../entities/import';
import { useImportCommitMutation, useImportPreviewMutation } from '../api/import-api';
import { useWalletsQuery } from '../../wallets/api/wallet-api';
import { useCategoriesQuery } from '../../categories/api/category-api';
import styles from './import-wizard-modal.module.css';

/** Лимит файла — дубль бэкендового `ImportService::MAX_FILE_SIZE` (DoS-граница до отправки). */
const MAX_FILE_SIZE = 10_485_760;

const ENCODING_LABEL: Record<string, string> = {
  'UTF-8': 'UTF-8',
  'Windows-1251': 'Windows-1251 (CP1251)',
};

const DELIMITER_LABEL: Record<string, string> = {
  ';': 'точка с запятой «;»',
  ',': 'запятая «,»',
  '\t': 'табуляция',
  '|': 'вертикальная черта «|»',
};

function delimiterLabel(value: string | null): string {
  if (value === null) return '—';
  return DELIMITER_LABEL[value] ?? value;
}

function encodingLabel(value: string | null): string {
  if (value === null) return '—';
  return ENCODING_LABEL[value] ?? value;
}

type WizardStep = 'file' | 'mapping' | 'result';

interface ImportWizardModalProps {
  open: boolean;
  onClose: () => void;
}

/**
 * Мастер импорта операций из CSV/XLSX и банковских выписок
 * (1С «Клиент-Банк» .txt, Statement .xlsx).
 *
 * Три шага: загрузка файла → предпросмотр с маппингом колонок → итог импорта.
 * Маппинг предзаполняется эвристикой бэкенда (`suggestedMapping`), обязательные
 * поля — дата/тип/сумма; категория по умолчанию применяется к строкам без своей.
 */
export function ImportWizardModal({ open, onClose }: ImportWizardModalProps) {
  const [step, setStep] = useState<WizardStep>('file');
  const [file, setFile] = useState<File | null>(null);
  const [preview, setPreview] = useState<ImportPreview | null>(null);
  const [result, setResult] = useState<ImportResult | null>(null);
  /** field → строковый индекс колонки ('' = не сопоставлено). */
  const [mapping, setMapping] = useState<Partial<Record<ImportMappingField, string>>>({});
  const [walletId, setWalletId] = useState<string[]>([]);
  const [categoryId, setCategoryId] = useState<string[]>([]);

  const previewMutation = useImportPreviewMutation();
  const commitMutation = useImportCommitMutation();

  // Справочники нужны только на шаге маппинга: закрытая модалка не должна
  // слать запросы (403 у ролей без wallet/* увёл бы со страницы).
  const walletsQuery = useWalletsQuery(undefined, { enabled: open && step === 'mapping' });
  const categoriesQuery = useCategoriesQuery(undefined);

  // Состояние мастера сбрасывается ремаунтом: родитель передаёт другой `key`
  // при каждом открытии (паттерн вместо reset-эффекта вида `if (open)`).

  const columnOptions = useMemo(() => {
    if (!preview) return [];
    return preview.columns.map((title, index) => {
      const sample = preview.sampleRows[0]?.[index] ?? '';
      const name = title.trim() === '' ? `колонка ${index + 1}` : title.trim();
      return {
        value: String(index),
        content: sample.trim() === '' ? `${index + 1}. ${name}` : `${index + 1}. ${name} (пример: ${sample.trim()})`,
      };
    });
  }, [preview]);

  const walletOptions = useMemo(
    () =>
      (walletsQuery.data?.items ?? []).map((wallet) => ({
        value: String(wallet.id),
        content: wallet.name,
      })),
    [walletsQuery.data],
  );

  const categoryOptions = useMemo(
    () =>
      (categoriesQuery.data?.items ?? []).map((category) => ({
        value: String(category.id),
        content: category.name,
      })),
    [categoriesQuery.data],
  );

  /** Опции поля: колонки, ещё не занятые другими полями маппинга. */
  function optionsFor(field: ImportMappingField) {
    const claimed = new Set(
      Object.entries(mapping)
        .filter(([key, value]) => key !== field && value !== '' && value !== undefined)
        .map(([, value]) => value as string),
    );
    return columnOptions.filter((option) => !claimed.has(option.value));
  }

  function handleFileChange(event: React.ChangeEvent<HTMLInputElement>) {
    const next = event.target.files?.[0] ?? null;
    if (next && next.size > MAX_FILE_SIZE) {
      notifyError('Файл слишком большой', 'Максимальный размер — 10 МБ.');
      event.target.value = '';
      return;
    }
    setFile(next);
  }

  async function handleUpload() {
    if (!file) {
      notifyError('Выберите файл', 'Поддерживаются CSV, XLSX и банковские выписки до 10 МБ.');
      return;
    }
    try {
      const previewData = await previewMutation.mutateAsync(file);
      setPreview(previewData);
      // Select работает со строками — приводим индексы предложенного маппинга.
      const suggested: Partial<Record<ImportMappingField, string>> = {};
      for (const [field, index] of Object.entries(mappingFromApi(previewData.suggestedMapping))) {
        if (index !== undefined) {
          suggested[field as ImportMappingField] = String(index);
        }
      }
      setMapping(suggested);
      setStep('mapping');
    } catch (error) {
      notifyError(
        'Не удалось загрузить файл',
        error instanceof ApiError ? error.message : 'Неизвестная ошибка',
      );
    }
  }

  async function handleCommit() {
    if (!preview) return;

    const mappingPayload: Partial<Record<ImportMappingField, number>> = {};
    for (const field of [...IMPORT_REQUIRED_FIELDS, ...IMPORT_OPTIONAL_FIELDS]) {
      const raw = mapping[field];
      if (raw !== undefined && raw !== '') {
        mappingPayload[field] = Number(raw);
      }
    }

    for (const field of IMPORT_REQUIRED_FIELDS) {
      if (mappingPayload[field] === undefined) {
        notifyError('Заполните обязательные поля', `Поле «${IMPORT_FIELD_LABELS[field]}» не сопоставлено с колонкой.`);
        return;
      }
    }

    const selectedWalletId = walletId[0] ? Number(walletId[0]) : null;
    if (!selectedWalletId) {
      notifyError('Выберите кошелёк', 'Операции будут записаны на выбранный кошелёк.');
      return;
    }

    try {
      const commitResult = await commitMutation.mutateAsync({
        sessionId: preview.sessionId,
        mapping: mappingPayload,
        defaults: {
          walletId: selectedWalletId,
          categoryId: categoryId[0] ? Number(categoryId[0]) : null,
        },
      });
      setResult(commitResult);
      setStep('result');
      notifySuccess(
        'Импорт завершён',
        `Импортировано: ${commitResult.imported}, пропущено: ${commitResult.skipped}` +
          (commitResult.skippedDuplicates > 0
            ? `, дублей: ${commitResult.skippedDuplicates}.`
            : '.'),
      );
    } catch (error) {
      notifyError(
        'Не удалось импортировать',
        error instanceof ApiError ? error.message : 'Неизвестная ошибка',
      );
    }
  }

  const uploading = previewMutation.isPending;
  const committing = commitMutation.isPending;

  return (
    <Dialog open={open} onClose={onClose} qa="import-wizard-modal">
      <Dialog.Header
        caption={
          step === 'file'
            ? 'Импорт операций из файла'
            : step === 'mapping'
              ? 'Сопоставление колонок'
              : 'Результат импорта'
        }
      />
      <Dialog.Body>
        {step === 'file' ? (
          <div className={styles.step}>
            <p className={styles.hint}>
              Загрузите CSV (разделитель «;» или «,», кодировки UTF-8/Windows-1251), XLSX
              или выписку банка (1С «Клиент-Банк» .txt, Statement .xlsx) — колонки
              подхватятся автоматически. На следующем шаге вы сопоставите колонки файла
              с полями операций.
            </p>
            <input
              type="file"
              accept=".csv,.txt,.xlsx"
              onChange={handleFileChange}
              data-qa="import-file-input"
            />
            {file ? (
              <div className={styles.fileMeta}>
                <Label>{file.name}</Label>
                <span className={styles.hint}>{Math.ceil(file.size / 1024)} КБ</span>
              </div>
            ) : null}
          </div>
        ) : null}

        {step === 'mapping' && preview ? (
          <div className={styles.step}>
            <div className={styles.fileMeta}>
              <Label>{preview.fileName}</Label>
              <span className={styles.hint}>
                Строк: {preview.rowCount} · Кодировка: {encodingLabel(preview.detectedEncoding)} ·
                Разделитель: {delimiterLabel(preview.detectedDelimiter)}
              </span>
            </div>

            {preview.sampleRows.length > 0 ? (
              <div className={styles.sampleWrap}>
                <table className={styles.sampleTable}>
                  <thead>
                    <tr>
                      {preview.columns.map((column, index) => (
                        <th key={index}>{column.trim() === '' ? `колонка ${index + 1}` : column.trim()}</th>
                      ))}
                    </tr>
                  </thead>
                  <tbody>
                    {preview.sampleRows.slice(0, 3).map((row, rowIndex) => (
                      <tr key={rowIndex}>
                        {row.map((cell, cellIndex) => (
                          <td key={cellIndex}>{cell}</td>
                        ))}
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            ) : null}

            <div className={styles.fields}>
              {IMPORT_REQUIRED_FIELDS.map((field) => (
                <label key={field} className={styles.field}>
                  <span className={styles.fieldLabel}>
                    {IMPORT_FIELD_LABELS[field]} <span className={styles.required}>*</span>
                  </span>
                  <Select
                    value={mapping[field] !== undefined && mapping[field] !== '' ? [mapping[field] as string] : []}
                    onUpdate={([value]) =>
                      setMapping((prev) => ({ ...prev, [field]: value ?? '' }))
                    }
                    options={optionsFor(field)}
                    placeholder="Колонка файла"
                    qa={`import-map-${field}`}
                  />
                </label>
              ))}

              {IMPORT_OPTIONAL_FIELDS.map((field) => (
                <label key={field} className={styles.field}>
                  <span className={styles.fieldLabel}>{IMPORT_FIELD_LABELS[field]}</span>
                  <Select
                    value={mapping[field] !== undefined && mapping[field] !== '' ? [mapping[field] as string] : []}
                    onUpdate={([value]) =>
                      setMapping((prev) => ({ ...prev, [field]: value ?? '' }))
                    }
                    options={optionsFor(field)}
                    placeholder="Не сопоставлять"
                    qa={`import-map-${field}`}
                  />
                </label>
              ))}

              <label className={styles.field}>
                <span className={styles.fieldLabel}>
                  Кошелёк <span className={styles.required}>*</span>
                </span>
                <Select
                  value={walletId}
                  onUpdate={setWalletId}
                  options={walletOptions}
                  placeholder="Кошелёк для импорта"
                  filterable
                  qa="import-wallet-select"
                />
              </label>

              <label className={styles.field}>
                <span className={styles.fieldLabel}>Категория по умолчанию</span>
                <Select
                  value={categoryId}
                  onUpdate={setCategoryId}
                  options={categoryOptions}
                  placeholder="Без категории"
                  filterable
                  qa="import-category-select"
                />
              </label>
            </div>
          </div>
        ) : null}

        {step === 'result' && result ? (
          <div className={styles.step}>
            <div className={styles.stats}>
              <div className={styles.stat}>
                <span className={styles.statValue}>{result.imported}</span>
                <span className={styles.statLabel}>Импортировано</span>
              </div>
              <div className={styles.stat}>
                <span className={styles.statValue}>{result.skipped}</span>
                <span className={styles.statLabel}>Пропущено</span>
              </div>
              <div className={styles.stat}>
                <span className={styles.statValue}>{result.skippedDuplicates}</span>
                <span className={styles.statLabel}>Дубли</span>
              </div>
            </div>
            {result.skippedDuplicates > 0 ? (
              <p className={styles.hint}>
                {result.skippedDuplicates} строк уже импортированы ранее — они пропущены.
              </p>
            ) : null}
            {result.errors.length > 0 ? (
              <div className={styles.errors}>
                <p className={styles.fieldLabel}>Ошибки строк (импорт не прерван):</p>
                <ul className={styles.errorList}>
                  {result.errors.map((error, index) => (
                    <li key={index}>{error}</li>
                  ))}
                </ul>
              </div>
            ) : (
              <p className={styles.hint}>Все строки импортированы без ошибок.</p>
            )}
          </div>
        ) : null}
      </Dialog.Body>
      <Dialog.Footer
        onClickButtonCancel={step === 'result' ? onClose : step === 'file' ? onClose : () => setStep('file')}
        onClickButtonApply={
          step === 'file'
            ? () => void handleUpload()
            : step === 'mapping'
              ? () => void handleCommit()
              : onClose
        }
        textButtonCancel={step === 'mapping' ? 'Назад' : 'Отмена'}
        textButtonApply={step === 'file' ? 'Загрузить' : step === 'mapping' ? 'Импортировать' : 'Готово'}
        loading={uploading || committing}
        propsButtonApply={{ view: 'action', disabled: step === 'file' && !file }}
      />
    </Dialog>
  );
}
