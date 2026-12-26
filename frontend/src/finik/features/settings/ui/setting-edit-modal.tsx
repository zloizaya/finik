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
  Checkbox,
  NumberInput,
  Select,
  Text,
  TextArea,
  TextInput,
} from '@gravity-ui/uikit';
import { Dialog } from '@/finik/shared/ui/app-dialog';
import { ApiError } from '../../../shared/api/http-client';
import { notifyError, notifySuccess } from '../../../shared/lib/toasts';
import { MoneyInput } from '../../../shared/ui';
import type { Setting } from '../../../entities/setting';
import { useCurrencyCodesQuery } from '../../currency/api/currencies-api';
import { useUpdateSettingMutation } from '../api/settings-api';
import {
  makeInitialDraft,
  resolveSettingMetadata,
  serializeSettingDraft,
  validateSettingDraft,
  type SettingDraft,
} from '../lib/settings-metadata';
import styles from './setting-edit-modal.module.css';

export interface SettingEditModalProps {
  setting: Setting | null;
  open: boolean;
  onClose: () => void;
}

/** Edit dialog for one setting: PATCH /settings/{key} with a typed value. */
export function SettingEditModal({ setting, open, onClose }: SettingEditModalProps) {
  const label = setting ? resolveSettingMetadata(setting).label : 'Настройка';
  return (
    <Dialog open={open && setting !== null} onClose={onClose} aria-labelledby="setting-edit-title">
      <Dialog.Header id="setting-edit-title" caption={label} />
      {setting ? <SettingEditForm key={setting.key} setting={setting} onClose={onClose} /> : null}
    </Dialog>
  );
}

function SettingEditForm({ setting, onClose }: { setting: Setting; onClose: () => void }) {
  const meta = resolveSettingMetadata(setting);
  const updateMutation = useUpdateSettingMutation();
  const currenciesQuery = useCurrencyCodesQuery({ enabled: meta.control === 'currency' });
  const [draft, setDraft] = useState<SettingDraft>(() => makeInitialDraft(setting));
  const [error, setError] = useState<string | null>(null);

  const submit = async (): Promise<void> => {
    const validationError = validateSettingDraft(meta, draft);
    if (validationError) {
      setError(validationError);
      return;
    }
    setError(null);
    try {
      const payload = serializeSettingDraft(meta, draft);
      await updateMutation.mutateAsync({ key: setting.key, value: payload });
      notifySuccess('Настройка сохранена', meta.label);
      onClose();
    } catch (caught) {
      if (caught instanceof ApiError && caught.isValidationError) {
        const serverMessage =
          Object.values(caught.errorData ?? {})
            .flat()
            .find((item) => item.trim() !== '') ?? caught.message;
        setError(serverMessage || 'Проверьте введённое значение');
        return;
      }
      notifyError(
        'Не удалось сохранить настройку',
        caught instanceof Error ? caught.message : undefined,
      );
    }
  };

  const label = meta.valueLabel ?? 'Значение';
  const invalid = error ? ('invalid' as const) : undefined;
  const errorMessage = error ?? undefined;

  const currencyOptions = [
    ...(currenciesQuery.data ?? []).map((currency) => ({
      value: currency.code,
      content: `${currency.code} — ${currency.name}`,
    })),
  ];
  if (
    draft.control === 'currency' &&
    draft.value !== '' &&
    !currencyOptions.some((option) => option.value === draft.value)
  ) {
    currencyOptions.unshift({ value: draft.value, content: draft.value });
  }

  return (
    <>
      <Dialog.Body>
        <form
          className={styles.stack}
          onSubmit={(event) => {
            event.preventDefault();
            void submit();
          }}
          noValidate
          aria-label={`Изменение настройки «${meta.label}»`}
        >
          {meta.description ? <Text color="secondary">{meta.description}</Text> : null}

          {draft.control === 'select' ? (
            <Select
              label={label}
              width="max"
              value={draft.value === '' ? [] : [draft.value]}
              options={(meta.options ?? []).map((option) => ({
                value: option.value,
                content: option.label,
              }))}
              onUpdate={(values) =>
                setDraft({ control: 'select', value: values[0] ?? '' })
              }
              validationState={invalid}
              errorMessage={errorMessage}
              qa="setting-value-input"
            />
          ) : null}

          {draft.control === 'currency' ? (
            <Select
              label={label}
              width="max"
              value={draft.value === '' ? [] : [draft.value]}
              options={currencyOptions}
              placeholder={meta.emptyLabel ?? 'Выберите валюту'}
              hasClear={meta.allowEmpty}
              onUpdate={(values) => setDraft({ control: 'currency', value: values[0] ?? '' })}
              validationState={invalid}
              errorMessage={errorMessage}
              qa="setting-value-input"
            />
          ) : null}

          {draft.control === 'boolean' ? (
            <div className={styles.field}>
              <Checkbox
                checked={draft.value}
                onUpdate={(checked) => setDraft({ control: 'boolean', value: checked })}
                qa="setting-value-input"
              >
                {meta.booleanLabel ?? meta.label}
              </Checkbox>
              {error ? (
                <Text color="danger" role="alert">
                  {error}
                </Text>
              ) : null}
            </div>
          ) : null}

          {draft.control === 'integer' ||
          draft.control === 'percent' ||
          draft.control === 'ratioPercent' ? (
            <NumberInput
              label={meta.suffix ? `${label}, ${meta.suffix}` : label}
              value={draft.value}
              onUpdate={(value) =>
                setDraft({
                  control: draft.control,
                  value,
                })
              }
              min={meta.min}
              max={meta.max}
              step={draft.control === 'integer' ? 1 : 0.01}
              allowDecimal={draft.control !== 'integer'}
              validationState={invalid}
              errorMessage={errorMessage}
              qa="setting-value-input"
            />
          ) : null}

          {draft.control === 'money' ? (
            <MoneyInput
              label={label}
              value={draft.value}
              onUpdate={(value) => setDraft({ control: 'money', value })}
              formatThousands
              align="end"
              validationState={invalid}
              errorMessage={errorMessage}
              qa="setting-value-input"
            />
          ) : null}

          {draft.control === 'json' ? (
            <div className={styles.field}>
              <Text variant="subheader-2">{label}</Text>
              <TextArea
                value={draft.value}
                onUpdate={(value) => setDraft({ control: 'json', value })}
                placeholder={meta.placeholder}
                minRows={8}
                maxRows={18}
                validationState={invalid}
                errorMessage={errorMessage}
                qa="setting-value-input"
              />
            </div>
          ) : null}

          {draft.control === 'url' || draft.control === 'text' ? (
            <TextInput
              label={label}
              value={draft.value}
              onUpdate={(value) => setDraft({ control: draft.control, value })}
              placeholder={meta.placeholder}
              validationState={invalid}
              errorMessage={errorMessage}
              qa="setting-value-input"
            />
          ) : null}
        </form>
      </Dialog.Body>
      <Dialog.Footer
        onClickButtonApply={() => void submit()}
        onClickButtonCancel={onClose}
        textButtonApply="Сохранить"
        textButtonCancel="Отмена"
        loading={updateMutation.isPending}
        propsButtonApply={{ view: 'action' }}
      />
    </>
  );
}
