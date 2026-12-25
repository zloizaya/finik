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

import { useForm } from 'react-hook-form';
import { standardSchemaResolver } from '@hookform/resolvers/standard-schema';
import { z } from 'zod';
import { NumberInput, Text, TextInput } from '@gravity-ui/uikit';
import { Dialog } from '@/finik/shared/ui/app-dialog';
import { ApiError } from '../../../shared/api/http-client';
import { applyServerErrors } from '../../../shared/lib/form';
import { notifyError, notifySuccess } from '../../../shared/lib/toasts';
import { SETTING_KEYS, type Setting } from '../../../entities/setting';
import { useUpdateSettingMutation } from '../api/settings-api';
import styles from './setting-edit-modal.module.css';

type SettingFormValues = {
  value: number | string | null;
};

/**
 * Builds a zod schema for a setting value by its key and type.
 * Output and input both match SettingFormValues, so a cleared control (`null`)
 * produces a human-readable message instead of a type error.
 */
export function schemaForKey(
  key: string,
  type: Setting['type'],
): z.ZodType<SettingFormValues, SettingFormValues> {
  if (type === 'int') {
    return z.object({
      value: z
        .number({ message: 'Введите целое число' })
        .int('Значение должно быть целым числом')
        .gt(0, 'Значение должно быть больше нуля'),
    });
  }

  const valueSchema =
    key === SETTING_KEYS.exportFormat
      ? z.enum(['csv', 'json'], { message: 'Допустимые значения: csv или json' })
      : key === SETTING_KEYS.currencyDefault
        ? z.string().regex(/^[A-Z]{3}$/, 'Код валюты: три заглавные латинские буквы, например RUB')
        : z.string().trim().min(1, 'Введите значение');

  return z.object({ value: valueSchema });
}

function normalizeInitialValue(setting: Setting): number | string {
  if (setting.type === 'int') {
    return typeof setting.value === 'number' ? setting.value : Number(setting.value);
  }
  return typeof setting.value === 'string' ? setting.value : String(setting.value ?? '');
}

function settingHint(key: string): string | undefined {
  if (key === SETTING_KEYS.vatRate) return 'Ставка НДС в процентах: целое число больше нуля';
  if (key === SETTING_KEYS.exportFormat) return 'Формат выгрузки для 1С: csv или json';
  if (key === SETTING_KEYS.currencyDefault) return 'Код валюты по ISO-4217, например RUB';
  return undefined;
}

export interface SettingEditModalProps {
  setting: Setting | null;
  open: boolean;
  onClose: () => void;
}

/** Edit dialog for one setting: PATCH /settings/{key} with a typed value. */
export function SettingEditModal({ setting, open, onClose }: SettingEditModalProps) {
  return (
    <Dialog open={open && setting !== null} onClose={onClose} aria-labelledby="setting-edit-title">
      <Dialog.Header
        id="setting-edit-title"
        caption={setting ? `Настройка «${setting.label}»` : 'Настройка'}
      />
      {setting ? <SettingEditForm key={setting.key} setting={setting} onClose={onClose} /> : null}
    </Dialog>
  );
}

function SettingEditForm({ setting, onClose }: { setting: Setting; onClose: () => void }) {
  const updateMutation = useUpdateSettingMutation();

  const {
    watch,
    setValue,
    handleSubmit,
    setError,
    formState: { errors, isSubmitting },
  } = useForm<SettingFormValues>({
    resolver: standardSchemaResolver(schemaForKey(setting.key, setting.type)),
    defaultValues: { value: normalizeInitialValue(setting) },
  });

  // eslint-disable-next-line react-hooks/incompatible-library -- RHF watch() drives controlled Gravity inputs; useWatch migration is tracked separately.
  const watchedValue = watch('value');

  const submit = handleSubmit(async (values) => {
    const payload: number | string =
      setting.type === 'int'
        ? Number(values.value)
        : typeof values.value === 'string'
          ? values.value
          : String(values.value ?? '');
    try {
      await updateMutation.mutateAsync({ key: setting.key, value: payload });
      notifySuccess('Настройка сохранена', setting.label);
      onClose();
    } catch (error) {
      if (error instanceof ApiError && error.isValidationError) {
        applyServerErrors(error, setError);
        return;
      }
      notifyError(
        'Не удалось сохранить настройку',
        error instanceof Error ? error.message : undefined,
      );
    }
  });

  const hint = settingHint(setting.key);

  return (
    <>
      <Dialog.Body>
        <form
          className={styles.stack}
          onSubmit={submit}
          noValidate
          aria-label={`Изменение настройки ${setting.key}`}
        >
          <div className={styles.metaRow}>
            <Text variant="code-2">{setting.key}</Text>
            <Text color="secondary">{setting.type === 'int' ? 'число' : 'строка'}</Text>
          </div>

          {setting.type === 'int' ? (
            <NumberInput
              label="Значение"
              value={
                typeof watchedValue === 'number' && Number.isFinite(watchedValue)
                  ? watchedValue
                  : null
              }
              onUpdate={(value) => setValue('value', value, { shouldValidate: true })}
              validationState={errors.value ? 'invalid' : undefined}
              errorMessage={errors.value?.message}
              qa="setting-value-input"
            />
          ) : (
            <TextInput
              label="Значение"
              value={typeof watchedValue === 'string' ? watchedValue : ''}
              onUpdate={(value) => setValue('value', value, { shouldValidate: true })}
              validationState={errors.value ? 'invalid' : undefined}
              errorMessage={errors.value?.message}
              qa="setting-value-input"
            />
          )}

          {hint ? <Text color="secondary">{hint}</Text> : null}
        </form>
      </Dialog.Body>
      <Dialog.Footer
        onClickButtonApply={() => void submit()}
        onClickButtonCancel={onClose}
        textButtonApply="Сохранить"
        textButtonCancel="Отмена"
        loading={isSubmitting || updateMutation.isPending}
        propsButtonApply={{ view: 'action' }}
      />
    </>
  );
}
