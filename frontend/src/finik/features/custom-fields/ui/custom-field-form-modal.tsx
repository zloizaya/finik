'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

/* eslint-disable react-hooks/set-state-in-effect -- форма сбрасывается при открытии модалки/смене типа */

import { useEffect, useRef, useState } from 'react';
import { Button, Checkbox, NumberInput, Select, Text, TextArea, TextInput } from '@gravity-ui/uikit';
import { Dialog } from '@/finik/shared/ui/app-dialog';
import { Plus, TrashBin } from '@gravity-ui/icons';
import {
  CUSTOM_FIELD_ENTITY_LABELS,
  CUSTOM_FIELD_REFERENCE_TARGETS,
  CUSTOM_FIELD_REFERENCE_TARGET_LABELS,
  CUSTOM_FIELD_TYPES,
  CUSTOM_FIELD_TYPE_LABELS,
  type CustomField,
  type CustomFieldEntityType,
  type CustomFieldOption,
  type CustomFieldReferenceTarget,
  type CustomFieldType,
} from '../../../entities/custom-field';
import { ApiError } from '../../../shared/api/http-client';
import { errorToMessage } from '../../../shared/lib/form';
import { asKopecks, minorUnitsToInput, parseRublesInput } from '../../../shared/lib/money';
import { notifyConflict, notifyError, notifySuccess } from '../../../shared/lib/toasts';
import { MoneyInput } from '../../../shared/ui';
import {
  useCreateCustomFieldMutation,
  useUpdateCustomFieldMutation,
  type CustomFieldPayload,
} from '../api/custom-fields-api';
import {
  customFieldCodeFromName,
  isCustomFieldCodeValid,
} from '../lib/custom-fields';
import styles from '../../../shared/ui/crm-dictionaries.module.css';

interface OptionDraft {
  value: string;
  label: string;
}

interface FieldErrors {
  name?: string;
  code?: string;
  type?: string;
  options?: string;
  defaultValue?: string;
  sortOrder?: string;
  general?: string;
}

const SELECT_TYPES: CustomFieldType[] = ['select', 'multiselect'];

const USAGE_PLURAL: Record<CustomFieldEntityType, string> = {
  deal: 'сделках',
  contact: 'контактах',
  counterparty: 'контрагентах',
};

const VALUE_LOCATION: Record<CustomFieldEntityType, string> = {
  deal: 'сделке',
  contact: 'контакте',
  counterparty: 'контрагенте',
};

function defaultCodeState(field: CustomField | null): { code: string; touched: boolean } {
  return { code: field?.code ?? '', touched: field !== null };
}

function optionsFromField(field: CustomField | null): OptionDraft[] {
  if (!field || !SELECT_TYPES.includes(field.type)) return [];
  return (field.options ?? []).map((option) => ({ value: option.value, label: option.label }));
}

function defaultTextFromField(field: CustomField | null): string {
  if (!field || field.defaultValue === null || field.defaultValue === undefined) return '';
  switch (field.type) {
    case 'money':
      return typeof field.defaultValue === 'number' && Number.isInteger(field.defaultValue)
        ? minorUnitsToInput(asKopecks(field.defaultValue), 2)
        : String(field.defaultValue);
    case 'boolean':
    case 'multiselect':
      return '';
    default:
      return String(field.defaultValue);
  }
}

function defaultMultiFromField(field: CustomField | null): string[] {
  return field?.type === 'multiselect' && Array.isArray(field.defaultValue)
    ? field.defaultValue.map((value) => String(value))
    : [];
}

function defaultBoolFromField(field: CustomField | null): boolean | null {
  return field?.type === 'boolean' && typeof field.defaultValue === 'boolean'
    ? field.defaultValue
    : null;
}

export function CustomFieldFormModal({
  entityType,
  open,
  field,
  onClose,
}: {
  entityType: CustomFieldEntityType;
  open: boolean;
  field: CustomField | null;
  onClose: () => void;
}) {
  const createMutation = useCreateCustomFieldMutation(entityType);
  const updateMutation = useUpdateCustomFieldMutation(entityType);
  const codeTouchedRef = useRef(false);
  const entityLabel = CUSTOM_FIELD_ENTITY_LABELS[entityType];
  const qaPrefix = `crm-${entityType}-field`;

  const [name, setName] = useState('');
  const [code, setCode] = useState('');
  const [type, setType] = useState<CustomFieldType>('text');
  const [description, setDescription] = useState('');
  const [options, setOptions] = useState<OptionDraft[]>([]);
  const [referenceTarget, setReferenceTarget] =
    useState<CustomFieldReferenceTarget>('counterparty');
  const [defaultText, setDefaultText] = useState('');
  const [defaultMulti, setDefaultMulti] = useState<string[]>([]);
  const [defaultBool, setDefaultBool] = useState<boolean | null>(null);
  const [isRequired, setIsRequired] = useState(false);
  const [isActive, setIsActive] = useState(true);
  const [showInCard, setShowInCard] = useState(true);
  const [showInForm, setShowInForm] = useState(true);
  const [sortOrder, setSortOrder] = useState<number | null>(null);
  const [errors, setErrors] = useState<FieldErrors>({});

  useEffect(() => {
    if (!open) return;
    const codeState = defaultCodeState(field);
    setName(field?.name ?? '');
    setCode(codeState.code);
    setType(field?.type ?? 'text');
    setDescription(field?.description ?? '');
    setOptions(optionsFromField(field));
    setReferenceTarget(field?.referenceTarget ?? 'counterparty');
    setDefaultText(defaultTextFromField(field));
    setDefaultMulti(defaultMultiFromField(field));
    setDefaultBool(defaultBoolFromField(field));
    setIsRequired(field?.isRequired ?? false);
    setIsActive(field?.isActive ?? true);
    setShowInCard(field?.showInCard ?? true);
    setShowInForm(field?.showInForm ?? true);
    setSortOrder(field?.sortOrder ?? null);
    setErrors({});
    codeTouchedRef.current = codeState.touched;
  }, [open, field]);

  const setFieldError = (key: keyof FieldErrors, message: string | null) => {
    setErrors((previous) => ({ ...previous, [key]: message ?? undefined }));
  };

  const handleName = (next: string) => {
    setName(next);
    setFieldError('name', null);
    if (!codeTouchedRef.current) {
      setCode(customFieldCodeFromName(next));
    }
  };

  const handleCode = (next: string) => {
    setCode(next.toLowerCase());
    codeTouchedRef.current = true;
    setFieldError('code', null);
  };

  const handleType = (next: CustomFieldType) => {
    if (next === type) return;
    setType(next);
    setDefaultText('');
    setDefaultMulti([]);
    setDefaultBool(null);
    setErrors({});
    if (SELECT_TYPES.includes(next)) {
      setOptions((previous) => (previous.length > 0 ? previous : [{ value: '', label: '' }]));
    } else {
      setOptions([]);
    }
  };

  const updateOption = (index: number, patch: Partial<OptionDraft>) => {
    setOptions((previous) =>
      previous.map((option, optionIndex) =>
        optionIndex === index ? { ...option, ...patch } : option,
      ),
    );
    setFieldError('options', null);
  };

  const removeOption = (index: number) => {
    setOptions((previous) => previous.filter((_, optionIndex) => optionIndex !== index));
  };

  const normalizedOptions = (): CustomFieldOption[] =>
    options.map((option) => ({
      value: option.value.trim(),
      label: option.label.trim() || option.value.trim(),
    }));

  const validateDefaultValue = (): { ok: true; value: unknown } | { ok: false; message: string } => {
    if (SELECT_TYPES.includes(type)) {
      if (type === 'multiselect') {
        if (defaultMulti.length === 0) return { ok: true, value: null };
        const allowed = new Set(normalizedOptions().map((option) => option.value));
        return defaultMulti.every((value) => allowed.has(value))
          ? { ok: true, value: defaultMulti }
          : { ok: false, message: 'Значение по умолчанию отсутствует в списке опций.' };
      }
      const raw = defaultText.trim();
      if (raw === '') return { ok: true, value: null };
      return normalizedOptions().some((option) => option.value === raw)
        ? { ok: true, value: raw }
        : { ok: false, message: 'Значение по умолчанию отсутствует в списке опций.' };
    }

    if (type === 'boolean') return { ok: true, value: defaultBool };
    if (type === 'reference') {
      const raw = defaultText.trim();
      if (raw === '') return { ok: true, value: null };
      const id = Number(raw);
      return Number.isInteger(id) && id > 0
        ? { ok: true, value: id }
        : { ok: false, message: 'Укажите положительный ID справочника.' };
    }

    const raw = defaultText.trim();
    if (raw === '') return { ok: true, value: null };

    switch (type) {
      case 'integer': {
        if (!/^-?\d{1,14}$/.test(raw)) {
          return { ok: false, message: 'Значение по умолчанию должно быть целым числом.' };
        }
        const parsed = Number(raw);
        return Number.isSafeInteger(parsed)
          ? { ok: true, value: parsed }
          : { ok: false, message: 'Слишком большое число.' };
      }
      case 'money': {
        const parsed = parseRublesInput(raw);
        return parsed === null
          ? { ok: false, message: 'Сумма по умолчанию — неотрицательное число в рублях.' }
          : { ok: true, value: parsed };
      }
      case 'number': {
        const normalized = raw.replace(/\s/g, '').replace(',', '.');
        return /^-?\d{1,14}(\.\d{1,6})?$/.test(normalized)
          ? { ok: true, value: normalized }
          : { ok: false, message: 'Число: до 6 знаков после запятой.' };
      }
      case 'date':
        return /^\d{4}-\d{2}-\d{2}$/.test(raw) &&
          !Number.isNaN(Date.parse(`${raw}T00:00:00Z`))
          ? { ok: true, value: raw }
          : { ok: false, message: 'Дата должна быть в формате ГГГГ-ММ-ДД.' };
      case 'datetime':
        return Number.isNaN(Date.parse(raw))
          ? { ok: false, message: 'Дата и время должны быть в формате ISO 8601.' }
          : { ok: true, value: raw };
      default:
        return { ok: true, value: raw };
    }
  };

  const save = async () => {
    const nextErrors: FieldErrors = {};
    const trimmedName = name.trim();
    const trimmedCode = code.trim();

    if (trimmedName === '') nextErrors.name = 'Введите название поля.';
    if (trimmedCode === '') nextErrors.code = 'Введите код поля.';
    else if (!isCustomFieldCodeValid(trimmedCode)) {
      nextErrors.code =
        'Код начинается с латинской буквы и содержит только a-z, 0-9 и подчёркивания.';
    }

    let payloadOptions: CustomFieldPayload['options'];
    if (SELECT_TYPES.includes(type)) {
      const prepared = normalizedOptions();
      const values = prepared.map((option) => option.value);
      if (prepared.length === 0 || prepared.some((option) => option.value === '')) {
        nextErrors.options = 'Добавьте хотя бы одну опцию без пустого значения.';
      } else if (new Set(values).size !== values.length) {
        nextErrors.options = 'Значения опций не должны повторяться.';
      } else {
        payloadOptions = prepared;
      }
    } else if (type === 'reference') {
      payloadOptions = { target: referenceTarget };
    }

    const defaultValue = validateDefaultValue();
    if (!defaultValue.ok) nextErrors.defaultValue = defaultValue.message;

    if (Object.keys(nextErrors).length > 0) {
      setErrors(nextErrors);
      return;
    }

    const payload: CustomFieldPayload = {
      name: trimmedName,
      type,
      description: description.trim() === '' ? null : description.trim(),
      ...(payloadOptions !== undefined ? { options: payloadOptions } : {}),
      defaultValue: defaultValue.ok ? defaultValue.value : null,
      isRequired,
      isActive,
      showInCard,
      showInForm,
      ...(sortOrder !== null ? { sortOrder } : {}),
    };
    if (!field) payload.code = trimmedCode;

    try {
      if (field) {
        await updateMutation.mutateAsync({ id: field.id, payload });
        notifySuccess('Поле обновлено', trimmedName);
      } else {
        await createMutation.mutateAsync(payload);
        notifySuccess('Поле создано', trimmedName);
      }
      onClose();
    } catch (error) {
      if (error instanceof ApiError && error.isValidationError) {
        const serverErrors: FieldErrors = {};
        for (const [key, messages] of Object.entries(error.errorData)) {
          const message = messages?.[0];
          if (!message) continue;
          if (key === 'name' || key === 'code' || key === 'type' || key === 'options' || key === 'defaultValue' || key === 'sortOrder') {
            serverErrors[key] = message;
          } else {
            serverErrors.general ??= message;
          }
        }
        setErrors(serverErrors);
        return;
      }
      if (error instanceof ApiError && error.status === 409) {
        const message = error.message || 'Поле с такими данными уже существует.';
        if (/code/i.test(message)) setFieldError('code', 'Поле с таким кодом уже существует.');
        else if (/name/i.test(message)) {
          setFieldError('name', 'Поле с таким названием уже существует.');
        } else if (/type/i.test(message)) {
          setFieldError(
            'type',
            `Тип используемого поля изменить нельзя: в ${USAGE_PLURAL[entityType]} уже есть значения.`,
          );
        } else {
          setFieldError('general', message);
        }
        notifyConflict(message);
        return;
      }
      notifyError(
        field ? 'Не удалось обновить поле' : 'Не удалось создать поле',
        errorToMessage(error),
      );
    }
  };

  const isSubmitting = createMutation.isPending || updateMutation.isPending;
  const typeLocked = field !== null && field.usageCount > 0;

  const defaultEditor = (() => {
    if (SELECT_TYPES.includes(type)) {
      const optionList = normalizedOptions()
        .filter((option) => option.value !== '')
        .map((option) => ({ value: option.value, content: option.label }));
      if (type === 'multiselect') {
        return (
          <Select
            label="Значение по умолчанию"
            width="max"
            multiple
            value={defaultMulti}
            options={optionList}
            onUpdate={setDefaultMulti}
            qa={`${qaPrefix}-default`}
          />
        );
      }
      return (
        <Select
          label="Значение по умолчанию"
          width="max"
          value={defaultText === '' ? [] : [defaultText]}
          options={optionList}
          placeholder="Не задано"
          onUpdate={(next) => setDefaultText(next[0] ?? '')}
          qa={`${qaPrefix}-default`}
        />
      );
    }

    if (type === 'boolean') {
      return (
        <Select
          label="Значение по умолчанию"
          width="max"
          value={defaultBool === null ? [''] : [defaultBool ? 'true' : 'false']}
          options={[
            { value: '', content: 'Не задано' },
            { value: 'true', content: 'Да' },
            { value: 'false', content: 'Нет' },
          ]}
          onUpdate={(next) => {
            const selected = next[0];
            setDefaultBool(selected === 'true' ? true : selected === 'false' ? false : null);
          }}
          qa={`${qaPrefix}-default`}
        />
      );
    }

    if (type === 'money') {
      return (
        <MoneyInput
          label="Значение по умолчанию"
          value={defaultText}
          onUpdate={setDefaultText}
          formatThousands
          qa={`${qaPrefix}-default`}
        />
      );
    }

    if (type === 'textarea') {
      return (
        <>
          <div className={styles.hint}>Значение по умолчанию</div>
          <TextArea
            value={defaultText}
            onUpdate={setDefaultText}
            minRows={2}
            qa={`${qaPrefix}-default`}
          />
        </>
      );
    }

    return (
      <TextInput
        label="Значение по умолчанию"
        value={defaultText}
        onUpdate={setDefaultText}
        placeholder={
          type === 'date'
            ? 'ГГГГ-ММ-ДД'
            : type === 'datetime'
              ? 'ГГГГ-ММ-ДДTЧЧ:ММ'
              : type === 'reference'
                ? 'ID записи справочника'
                : undefined
        }
        controlProps={
          type === 'integer' || type === 'reference'
            ? { inputMode: 'numeric' }
            : type === 'number'
              ? { inputMode: 'decimal' }
              : undefined
        }
        qa={`${qaPrefix}-default`}
      />
    );
  })();

  return (
    <Dialog open={open} onClose={onClose} size="l" qa={`${qaPrefix}-dialog`}>
      <Dialog.Header
        caption={
          field ? `Изменить поле ${entityLabel.toLowerCase()}` : `Новое поле ${entityLabel.toLowerCase()}`
        }
      />
      <Dialog.Body>
        <div className={styles.formGrid}>
          <div className={styles.span2}>
            <TextInput
              label="Название"
              value={name}
              onUpdate={handleName}
              controlProps={{ maxLength: 255 }}
              validationState={errors.name ? 'invalid' : undefined}
              errorMessage={errors.name}
              qa={`${qaPrefix}-name`}
            />
          </div>

          <TextInput
            label="Код (стабильный слаг)"
            value={code}
            onUpdate={handleCode}
            disabled={field !== null}
            controlProps={{ maxLength: 64 }}
            validationState={errors.code ? 'invalid' : undefined}
            errorMessage={errors.code}
            qa={`${qaPrefix}-code`}
          />

          <Select
            label="Тип"
            width="max"
            value={[type]}
            options={CUSTOM_FIELD_TYPES.map((item) => ({
              value: item,
              content: CUSTOM_FIELD_TYPE_LABELS[item],
            }))}
            disabled={typeLocked}
            onUpdate={(next) => handleType((next[0] ?? 'text') as CustomFieldType)}
            validationState={errors.type ? 'invalid' : undefined}
            errorMessage={errors.type}
            qa={`${qaPrefix}-type`}
          />

          <div className={styles.span2}>
            <div className={styles.hint}>Описание / подсказка</div>
            <TextArea
              value={description}
              onUpdate={setDescription}
              minRows={2}
              controlProps={{ maxLength: 1000 }}
              qa={`${qaPrefix}-description`}
            />
          </div>

          {typeLocked ? (
            <div className={styles.span2}>
              <Text variant="caption-2" color="warning-heavy">
                Тип нельзя изменить: поле используется в {field?.usageCount ?? 0}{' '}
                {USAGE_PLURAL[entityType]}. Архивируйте поле и создайте новое, если нужен другой
                тип.
              </Text>
            </div>
          ) : null}

          {SELECT_TYPES.includes(type) ? (
            <div className={styles.span2}>
              <div className={styles.optionsEditor} data-qa={`${qaPrefix}-options-editor`}>
                <div className={styles.sectionHeader}>
                  <div>
                    <Text className={styles.sectionTitle}>Опции списка</Text>
                    <div className={styles.hint}>
                      Значение хранится в {VALUE_LOCATION[entityType]}, подпись показывается
                      пользователю.
                    </div>
                  </div>
                  <Button
                    view="outlined"
                    size="s"
                    onClick={() =>
                      setOptions((previous) => [...previous, { value: '', label: '' }])
                    }
                    qa={`${qaPrefix}-option-add`}
                  >
                    <Plus width={14} height={14} />
                    Опция
                  </Button>
                </div>
                {errors.options ? (
                  <Text variant="caption-2" color="danger-heavy" role="alert">
                    {errors.options}
                  </Text>
                ) : null}
                {options.length === 0 ? (
                  <div className={styles.hint}>Добавьте хотя бы одну опцию.</div>
                ) : (
                  options.map((option, index) => (
                    <div className={styles.optionRow} key={index}>
                      <TextInput
                        label="Значение"
                        value={option.value}
                        onUpdate={(next) => updateOption(index, { value: next })}
                        controlProps={{ maxLength: 128 }}
                        qa={`${qaPrefix}-option-value-${index}`}
                      />
                      <TextInput
                        label="Подпись"
                        value={option.label}
                        onUpdate={(next) => updateOption(index, { label: next })}
                        controlProps={{ maxLength: 255 }}
                        qa={`${qaPrefix}-option-label-${index}`}
                      />
                      <Button
                        view="flat-danger"
                        size="s"
                        onClick={() => removeOption(index)}
                        aria-label={`Удалить опцию ${index + 1}`}
                        qa={`${qaPrefix}-option-remove-${index}`}
                      >
                        <TrashBin width={16} height={16} />
                      </Button>
                    </div>
                  ))
                )}
              </div>
            </div>
          ) : null}

          {type === 'reference' ? (
            <Select
              label="Справочник"
              width="max"
              value={[referenceTarget]}
              options={CUSTOM_FIELD_REFERENCE_TARGETS.map((target) => ({
                value: target,
                content: CUSTOM_FIELD_REFERENCE_TARGET_LABELS[target],
              }))}
              onUpdate={(next) =>
                setReferenceTarget((next[0] ?? 'counterparty') as CustomFieldReferenceTarget)
              }
              qa={`${qaPrefix}-reference-target`}
            />
          ) : null}

          <div className={styles.span2}>
            <div data-qa={`${qaPrefix}-default-wrap`}>{defaultEditor}</div>
            {errors.defaultValue ? (
              <Text variant="caption-2" color="danger-heavy" role="alert">
                {errors.defaultValue}
              </Text>
            ) : null}
          </div>

          <NumberInput
            label="Порядок"
            value={sortOrder}
            onUpdate={setSortOrder}
            min={0}
            step={1}
            allowDecimal={false}
            qa={`${qaPrefix}-sort-order`}
          />

          <div className={styles.fieldFlags}>
            <Checkbox
              checked={isRequired}
              onUpdate={setIsRequired}
              content="Обязательное"
              qa={`${qaPrefix}-required`}
            />
            <Checkbox
              checked={isActive}
              onUpdate={setIsActive}
              content="Активное"
              qa={`${qaPrefix}-active`}
            />
            <Checkbox
              checked={showInCard}
              onUpdate={setShowInCard}
              content="Показывать в карточке"
              qa={`${qaPrefix}-show-card`}
            />
            <Checkbox
              checked={showInForm}
              onUpdate={setShowInForm}
              content="Показывать в форме"
              qa={`${qaPrefix}-show-form`}
            />
          </div>

          {errors.general ? (
            <div className={styles.span2}>
              <Text variant="caption-2" color="danger-heavy" role="alert">
                {errors.general}
              </Text>
            </div>
          ) : null}
        </div>
      </Dialog.Body>
      <Dialog.Footer
        onClickButtonCancel={onClose}
        textButtonCancel="Отмена"
        textButtonApply="Сохранить"
        onClickButtonApply={() => void save()}
        propsButtonApply={{
          loading: isSubmitting,
          disabled: name.trim() === '' || code.trim() === '',
          qa: `${qaPrefix}-submit`,
        }}
      />
    </Dialog>
  );
}
