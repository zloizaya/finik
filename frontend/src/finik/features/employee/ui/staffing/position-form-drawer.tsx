'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useEffect, useId, useMemo, useRef } from 'react';
import { useForm, useWatch } from 'react-hook-form';
import { standardSchemaResolver } from '@hookform/resolvers/standard-schema';
import { Button, Icon, Select, TextInput } from '@gravity-ui/uikit';
import { AppDrawer as Drawer } from '@/finik/shared/ui/app-dialog';
import { Xmark } from '@gravity-ui/icons';
import { ApiError } from '../../../../shared/api/http-client';
import { errorToMessage } from '../../../../shared/lib/form';
import { parseRublesInput } from '../../../../shared/lib/money';
import { notifyError, notifySuccess } from '../../../../shared/lib/toasts';
import { MoneyInput } from '../../../../shared/ui';
import { useDepartmentsQuery } from '../../../departments/api/departments-api';
import type { StaffPosition, StaffPositionPayload } from '../../api/staffing-api';
import {
  useCreateStaffPositionMutation,
  useUpdateStaffPositionMutation,
} from '../../api/staffing-api';
import {
  POSITION_CODE_HINT,
  buildPositionFormSchema,
  type PositionFormValues,
} from '../../lib/staffing-form-schemas';
import {
  formatRate,
  isPositionCodeConflict,
  mapStaffPositionServerField,
  parseRateValue,
  salaryInputFromKopecks,
} from '../../lib/staffing-view-model';
import styles from './staffing.module.css';

export interface PositionFormDrawerProps {
  open: boolean;
  position: StaffPosition | null;
  onClose: () => void;
}

function fromPosition(position: StaffPosition | null): PositionFormValues {
  const isRange =
    position !== null && position.salaryMaxKopecks > position.salaryMinKopecks;
  return {
    name: position?.name ?? '',
    code: position?.code ?? '',
    departmentId: position?.departmentId ? String(position.departmentId) : '',
    rate: position ? formatRate(position.rate) : '1,00',
    salary:
      position && !isRange ? salaryInputFromKopecks(position.salaryMinKopecks) : '',
    salaryFrom:
      position && isRange ? salaryInputFromKopecks(position.salaryMinKopecks) : '',
    salaryTo:
      position && isRange ? salaryInputFromKopecks(position.salaryMaxKopecks) : '',
  };
}

function firstServerMessage(value: unknown): string | null {
  if (Array.isArray(value) && value.length > 0) return String(value[0]);
  if (typeof value === 'string' && value !== '') return value;
  return null;
}

/** Drawer создания/редактирования должности: Drawer на desktop, fullscreen на mobile. */
export function PositionFormDrawer({ open, position, onClose }: PositionFormDrawerProps) {
  const titleId = useId();
  const isEdit = position !== null;
  const salaryMode: 'single' | 'range' =
    position !== null && position.salaryMaxKopecks > position.salaryMinKopecks
      ? 'range'
      : 'single';
  const schema = useMemo(() => buildPositionFormSchema({ salaryMode }), [salaryMode]);
  const form = useForm<PositionFormValues>({
    resolver: standardSchemaResolver(schema),
    defaultValues: fromPosition(position),
    mode: 'onBlur',
    reValidateMode: 'onChange',
  });
  const createMutation = useCreateStaffPositionMutation();
  const updateMutation = useUpdateStaffPositionMutation();
  const departmentsQuery = useDepartmentsQuery({ isActive: true });
  const saving = createMutation.isPending || updateMutation.isPending;
  const nameRef = useRef<HTMLInputElement>(null);

  const name = useWatch({ control: form.control, name: 'name' }) ?? '';
  const code = useWatch({ control: form.control, name: 'code' }) ?? '';
  const departmentId = useWatch({ control: form.control, name: 'departmentId' }) ?? '';
  const rate = useWatch({ control: form.control, name: 'rate' }) ?? '';
  const salary = useWatch({ control: form.control, name: 'salary' }) ?? '';
  const salaryFrom = useWatch({ control: form.control, name: 'salaryFrom' }) ?? '';
  const salaryTo = useWatch({ control: form.control, name: 'salaryTo' }) ?? '';
  const errors = form.formState.errors;
  const departmentOptions = useMemo(
    () => [
      { value: '', content: 'Без подразделения' },
      ...(departmentsQuery.data ?? []).map((department) => ({
        value: String(department.id),
        content: department.name,
      })),
    ],
    [departmentsQuery.data],
  );

  useEffect(() => {
    if (open) {
      form.reset(fromPosition(position));
    }
  }, [open, position, form]);

  const setField = (field: keyof PositionFormValues, value: string): void => {
    form.setValue(field, value, {
      shouldDirty: true,
      shouldValidate: form.formState.isSubmitted || Boolean(form.formState.errors[field]),
    });
  };

  const blurField = (field: keyof PositionFormValues) => () => {
    void form.trigger(field);
  };

  const submit = form.handleSubmit(async (values) => {
    if (saving) return;
    const rateValue = parseRateValue(values.rate);
    const min = parseRublesInput(
      salaryMode === 'single' ? values.salary : values.salaryFrom,
    );
    const max = parseRublesInput(
      salaryMode === 'single' ? values.salary : values.salaryTo,
    );
    if (rateValue === null || min === null || max === null) return;

    const payload: StaffPositionPayload = {
      name: values.name.trim(),
      code: values.code.trim(),
      departmentId: values.departmentId === '' ? null : Number(values.departmentId),
      rate: rateValue,
      salaryMinKopecks: Number(min),
      salaryMaxKopecks: salaryMode === 'single' ? Number(min) : Number(max),
    };

    try {
      if (position) {
        await updateMutation.mutateAsync({ id: position.id, payload });
        notifySuccess('Должность сохранена', payload.name);
      } else {
        await createMutation.mutateAsync(payload);
        notifySuccess('Должность создана', payload.name);
      }
      onClose();
    } catch (error) {
      if (isPositionCodeConflict(error)) {
        form.setError(
          'code',
          { type: 'server', message: 'Код уже используется другой должностью' },
          { shouldFocus: true },
        );
        return;
      }
      if (error instanceof ApiError && error.isValidationError) {
        let mapped = false;
        for (const [field, messages] of Object.entries(error.errorData ?? {})) {
          let target = mapStaffPositionServerField(field);
          if (salaryMode === 'range' && field === 'salaryMinKopecks') target = 'salaryFrom';
          if (salaryMode === 'range' && field === 'salaryMaxKopecks') target = 'salaryTo';
          if (!target) continue;
          mapped = true;
          form.setError(target as keyof PositionFormValues, {
            type: 'server',
            message: firstServerMessage(messages) ?? 'Проверьте значение поля',
          });
        }
        if (mapped) return;
      }
      notifyError(
        isEdit ? 'Не удалось сохранить должность' : 'Не удалось создать должность',
        errorToMessage(error),
      );
    }
  });

  const close = (): void => {
    if (!saving) onClose();
  };

  return (
    <Drawer
      open={open}
      onOpenChange={(next) => {
        if (!next) close();
      }}
      placement="right"
      size={520}
      contentOverflow="visible"
      contentClassName={styles.drawerPanel}
      className={styles.drawerRoot}
      disableEscapeKeyDown={saving}
      disableOutsideClick={saving}
      aria-labelledby={titleId}
      qa="staffing-position-drawer"
    >
      <div className={styles.drawerPanelInner}>
        <header className={styles.drawerHeader}>
          <div className={styles.drawerTitleWrap}>
            <h2 id={titleId} className={styles.drawerTitle}>
              {isEdit ? 'Редактировать должность' : 'Новая должность'}
            </h2>
            <p className={styles.drawerSubtitle}>
              {isEdit
                ? 'Измените название, оклад или ставку должности'
                : 'Добавьте должность в штатное расписание'}
            </p>
          </div>
          <Button
            view="flat"
            size="m"
            onClick={close}
            disabled={saving}
            aria-label="Закрыть форму должности"
          >
            <Icon data={Xmark} size={16} aria-hidden />
          </Button>
        </header>

        <form className={styles.drawerForm} onSubmit={(event) => void submit(event)} noValidate>
          <div className={styles.drawerBody}>
            <TextInput
              controlRef={nameRef}
              label="Название *"
              placeholder="Например, Инженер-программист"
              value={name}
              onUpdate={(value) => setField('name', value)}
              onBlur={blurField('name')}
              validationState={errors.name ? 'invalid' : undefined}
              errorMessage={errors.name?.message}
              qa="staffing-position-name"
            />

            <div className={styles.fieldStack}>
              <TextInput
                label="Код *"
                placeholder="Например, DEV-01"
                value={code}
                onUpdate={(value) => setField('code', value)}
                onBlur={blurField('code')}
                validationState={errors.code ? 'invalid' : undefined}
                errorMessage={errors.code?.message}
                qa="staffing-position-code"
              />
              {!errors.code ? <span className={styles.fieldHint}>{POSITION_CODE_HINT}</span> : null}
            </div>

            <div className={styles.fieldStack}>
              <Select
                label="Подразделение"
                aria-label="Подразделение"
                width="max"
                filterable
                loading={departmentsQuery.isLoading}
                value={departmentId === '' ? [] : [departmentId]}
                options={departmentOptions}
                placeholder="Без подразделения"
                validationState={errors.departmentId ? 'invalid' : undefined}
                onUpdate={(values) => setField('departmentId', values[0] ?? '')}
                qa="staffing-position-department"
              />
              {errors.departmentId?.message ? (
                <p className={styles.fieldError} role="alert">
                  {errors.departmentId.message}
                </p>
              ) : null}
            </div>

            <div className={styles.fieldStack}>
              <TextInput
                label="Ставка *"
                placeholder="1,00"
                value={rate}
                onUpdate={(value) => setField('rate', value)}
                onBlur={blurField('rate')}
                validationState={errors.rate ? 'invalid' : undefined}
                errorMessage={errors.rate?.message}
                controlProps={{ inputMode: 'decimal' }}
                qa="staffing-position-rate"
              />
              {!errors.rate ? (
                <span className={styles.fieldHint}>От 0,01 до 99,99; полная ставка — 1,00</span>
              ) : null}
            </div>

            {salaryMode === 'range' ? (
              <div className={styles.formGrid}>
                <MoneyInput
                  label="Оклад от *"
                  value={salaryFrom}
                  onUpdate={(value) => setField('salaryFrom', value)}
                  onBlur={blurField('salaryFrom')}
                  validationState={errors.salaryFrom ? 'invalid' : undefined}
                  errorMessage={errors.salaryFrom?.message}
                  formatThousands
                  align="end"
                  qa="staffing-position-salary-from"
                />
                <MoneyInput
                  label="Оклад до *"
                  value={salaryTo}
                  onUpdate={(value) => setField('salaryTo', value)}
                  onBlur={blurField('salaryTo')}
                  validationState={errors.salaryTo ? 'invalid' : undefined}
                  errorMessage={errors.salaryTo?.message}
                  formatThousands
                  align="end"
                  qa="staffing-position-salary-to"
                />
              </div>
            ) : (
              <MoneyInput
                label="Оклад *"
                value={salary}
                onUpdate={(value) => setField('salary', value)}
                onBlur={blurField('salary')}
                validationState={errors.salary ? 'invalid' : undefined}
                errorMessage={errors.salary?.message}
                formatThousands
                align="end"
                qa="staffing-position-salary"
              />
            )}
          </div>

          <footer className={styles.drawerFooter}>
            <Button view="outlined" size="l" onClick={close} disabled={saving}>
              Отмена
            </Button>
            <Button
              view="action"
              size="l"
              type="submit"
              loading={saving}
              qa="staffing-position-submit"
            >
              {isEdit ? 'Сохранить' : 'Добавить должность'}
            </Button>
          </footer>
        </form>
      </div>
    </Drawer>
  );
}
