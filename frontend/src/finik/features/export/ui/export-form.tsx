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

import { useEffect } from 'react';
import { useForm } from 'react-hook-form';
import { standardSchemaResolver } from '@hookform/resolvers/standard-schema';
import { useMutation } from '@tanstack/react-query';
import { z } from 'zod';
import { Button, Card, Select, Text } from '@gravity-ui/uikit';
import { RangeDatePicker } from '@gravity-ui/date-components';
import { isDateTime, isValid, type DateTime } from '@gravity-ui/date-utils';
import { ApiError } from '../../../shared/api/http-client';
import { UI_DATE_FORMAT, isRangeValid, toApiDate } from '../../../shared/lib/date';
import { applyServerErrors } from '../../../shared/lib/form';
import { notifyError, notifySuccess } from '../../../shared/lib/toasts';
import { SETTING_KEYS } from '../../../entities/setting';
import { downloadExport } from '../api/export-api';
import type { ExportParams } from '../api/export-api';
import { useSettingsQuery } from '../../settings/api/settings-api';
import styles from './export-form.module.css';

const dateValueSchema = (message: string) =>
  z.custom<DateTime | null>((value) => isDateTime(value) && isValid(value), { message });

const exportFormSchema = z
  .object({
    from: dateValueSchema('Выберите дату начала периода'),
    to: dateValueSchema('Выберите дату окончания периода'),
    format: z.enum(['csv', 'json'], { message: 'Выберите формат файла' }),
  })
  .refine(
    (values) =>
      values.from !== null &&
      values.to !== null &&
      isRangeValid(toApiDate(values.from), toApiDate(values.to)),
    {
      message: 'Дата начала периода не может быть позже даты окончания',
      path: ['to'],
    },
  );

type ExportFormValues = z.infer<typeof exportFormSchema>;

/** Triggers a browser download of the exported blob without inline styles. */
function triggerBlobDownload(blob: Blob, filename: string): void {
  const url = URL.createObjectURL(blob);
  const link = document.createElement('a');
  link.href = url;
  link.download = filename;
  document.body.appendChild(link);
  link.click();
  link.remove();
  URL.revokeObjectURL(url);
}

/** Export form: period + format, GET /export via blob download. */
export function ExportForm() {
  const settingsQuery = useSettingsQuery();

  const {
    watch,
    setValue,
    handleSubmit,
    setError,
    formState: { errors, dirtyFields },
  } = useForm<ExportFormValues>({
    resolver: standardSchemaResolver(exportFormSchema),
    defaultValues: { from: null, to: null, format: 'csv' },
  });

  const from = watch('from');
  const to = watch('to');
  const format = watch('format');

  const downloadMutation = useMutation({
    mutationFn: (params: ExportParams) => downloadExport(params),
  });

  // Default format comes from the `export.format` setting (value ?? default); csv until loaded.
  const formatSetting = settingsQuery.data?.find((setting) => setting.key === SETTING_KEYS.exportFormat);
  const isFormatDirty = dirtyFields.format === true;
  useEffect(() => {
    if (isFormatDirty) return;
    const raw = formatSetting ? (formatSetting.value ?? formatSetting.default) : undefined;
    setValue('format', raw === 'json' ? 'json' : 'csv');
  }, [formatSetting, isFormatDirty, setValue]);

  const submit = handleSubmit(async (values) => {
    if (!values.from || !values.to) return;
    try {
      const { blob, filename } = await downloadMutation.mutateAsync({
        from: toApiDate(values.from),
        to: toApiDate(values.to),
        format: values.format,
      });
      triggerBlobDownload(blob, filename);
      notifySuccess(`Файл ${filename} скачан`);
    } catch (error) {
      if (error instanceof ApiError && error.isValidationError) {
        // 422: не передан период / неверный формат — показать под полями и тостом
        applyServerErrors(error, setError);
      }
      notifyError(
        'Не удалось скачать файл экспорта',
        error instanceof Error ? error.message : undefined,
      );
    }
  });

  return (
    <div className={styles.root}>
      <form className={styles.form} onSubmit={submit} noValidate aria-label="Экспорт операций за период">
        <div className={styles.controls}>
          {/* RangeDatePicker does not support the qa prop — the marker goes on the wrapper. */}
          <div className={styles.datePickerField} data-qa="export-range-picker">
            <RangeDatePicker
              label="Период"
              format={UI_DATE_FORMAT}
              value={from && to ? { start: from, end: to } : null}
              onUpdate={(value) => {
                setValue('from', value?.start ?? null, { shouldValidate: true });
                setValue('to', value?.end ?? null, { shouldValidate: true });
              }}
              validationState={errors.from || errors.to ? 'invalid' : undefined}
              errorMessage={errors.from?.message ?? errors.to?.message}
              className={styles.stretch}
            />
          </div>
          <Select
            label="Формат"
            width="max"
            value={[format]}
            onUpdate={(values) => setValue('format', values[0] === 'json' ? 'json' : 'csv')}
            validationState={errors.format ? 'invalid' : undefined}
            errorMessage={errors.format?.message}
            qa="export-format-select"
            className={styles.formatSelect}
          >
            <Select.Option value="csv">CSV (разделитель «;»)</Select.Option>
            <Select.Option value="json">JSON</Select.Option>
          </Select>
        </div>

        <div className={styles.actions}>
          <Button
            view="action"
            onClick={submit}
            loading={downloadMutation.isPending}
            qa="export-download"
          >
            Скачать
          </Button>
        </div>
      </form>

      <Card view="filled" className={styles.hint} aria-label="Формат файла экспорта">
        <Text variant="subheader-3">Формат файла</Text>
        <Text color="secondary">Каждая строка файла — одна операция:</Text>
        <Text variant="code-2">date;amount;counterparty;purpose;vatRate</Text>
        <ul className={styles.hintList}>
          <li>
            <Text color="secondary">
              amount — знаковая сумма в копейках: доход со знаком «+», расход со знаком «−»
            </Text>
          </li>
          <li>
            <Text color="secondary">vatRate — ставка НДС, пустая, если не задана</Text>
          </li>
          <li>
            <Text color="secondary">Переводы между кошельками в экспорт не попадают</Text>
          </li>
        </ul>
      </Card>
    </div>
  );
}
