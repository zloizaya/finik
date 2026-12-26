'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useEffect, useId, useMemo, useState } from 'react';
import { useForm, useWatch } from 'react-hook-form';
import { standardSchemaResolver } from '@hookform/resolvers/standard-schema';
import { Button, Checkbox, Icon, Select, TextInput } from '@gravity-ui/uikit';
import { AppDrawer as Drawer } from '@/finik/shared/ui/app-dialog';
import { Xmark } from '@gravity-ui/icons';
import { DatePicker } from '@gravity-ui/date-components';
import { ApiError } from '../../../../shared/api/http-client';
import { errorToMessage } from '../../../../shared/lib/form';
import { UI_DATE_FORMAT, fromApiDate, toApiDate, today } from '../../../../shared/lib/date';
import { asKopecks, formatKopecks, parseRublesInput } from '../../../../shared/lib/money';
import { notifyError, notifySuccess } from '../../../../shared/lib/toasts';
import { MoneyInput } from '../../../../shared/ui';
import type { StaffPosition, StaffUnit, StaffUnitPayload } from '../../api/staffing-api';
import {
  useCreateStaffUnitMutation,
  useUpdateStaffUnitMutation,
} from '../../api/staffing-api';
import {
  buildUnitFormSchema,
  type UnitFormValues,
} from '../../lib/staffing-form-schemas';
import {
  formatRate,
  isEmployeeAlreadyAssignedError,
  mapStaffUnitServerField,
  normalizeSearch,
  parseRateValue,
  salaryInputFromKopecks,
} from '../../lib/staffing-view-model';
import { StaffingEmployeeSelect } from './staffing-employee-select';
import { useEmployeeContractsQuery } from '../../api/employee-hr-api';
import { useEmployeeQuery, useUpdateEmployeeMutation } from '../../../payroll/api/payroll-api';
import styles from './staffing.module.css';

export interface UnitFormDrawerProps {
  open: boolean;
  unit: StaffUnit | null;
  positions: readonly StaffPosition[];
  defaultPositionId?: number | null;
  employeeLabel?: string | null;
  onClose: () => void;
}

function activePositionDefaults(
  position: StaffPosition | undefined,
): { rate: string; salary: string } {
  if (!position) return { rate: '1,00', salary: '' };
  const rate = parseRateValue(position.rate) ?? '1.00';
  return {
    rate: formatRate(rate),
    salary: salaryInputFromKopecks(position.salaryMinKopecks),
  };
}

function fromUnit(
  unit: StaffUnit | null,
  positions: readonly StaffPosition[],
  defaultPositionId: number | null,
): UnitFormValues {
  if (unit) {
    return {
      positionId: String(unit.positionId),
      employeeId: unit.employeeId === null ? 'vacancy' : String(unit.employeeId),
      startDate: unit.startDate,
      rate: formatRate(unit.rate),
      salary: salaryInputFromKopecks(unit.salaryKopecks),
    };
  }

  const defaultPosition = defaultPositionId === null
    ? undefined
    : positions.find(
        (position) => position.id === defaultPositionId && position.status === 'active',
      );
  const defaults = activePositionDefaults(defaultPosition);
  return {
    positionId: defaultPosition ? String(defaultPosition.id) : '',
    employeeId: 'vacancy',
    startDate: today(),
    rate: defaults.rate,
    salary: defaults.salary,
  };
}

const FIELD_FALLBACK: Record<string, string> = {
  positionId: 'Выберите должность',
  employeeId: 'Проверьте сотрудника',
  startDate: 'Некорректная дата начала',
  rate: 'Ставка от 0,01 до 99,99',
  salary: 'Укажите оклад в рублях',
};

/** Drawer создания/редактирования штатной единицы и закрытия вакансии. */
export function UnitFormDrawer({
  open,
  unit,
  positions,
  defaultPositionId = null,
  employeeLabel = null,
  onClose,
}: UnitFormDrawerProps) {
  const titleId = useId();
  const isEdit = unit !== null;
  const [positionSearch, setPositionSearch] = useState('');
  const schema = useMemo(
    () => buildUnitFormSchema({ isEdit, todayDate: today() }),
    [isEdit],
  );
  const form = useForm<UnitFormValues>({
    resolver: standardSchemaResolver(schema),
    defaultValues: fromUnit(unit, positions, defaultPositionId),
    mode: 'onBlur',
    reValidateMode: 'onChange',
  });
  const createMutation = useCreateStaffUnitMutation();
  const updateMutation = useUpdateStaffUnitMutation();
  const updateEmployeeMutation = useUpdateEmployeeMutation();
  const saving =
    createMutation.isPending || updateMutation.isPending || updateEmployeeMutation.isPending;

  const positionIdValue = useWatch({ control: form.control, name: 'positionId' }) ?? '';
  const employeeIdValue = useWatch({ control: form.control, name: 'employeeId' }) ?? 'vacancy';
  const startDateValue = useWatch({ control: form.control, name: 'startDate' }) ?? '';
  const rateValue = useWatch({ control: form.control, name: 'rate' }) ?? '';
  const salaryValue = useWatch({ control: form.control, name: 'salary' }) ?? '';
  const errors = form.formState.errors;
  const [syncSalary, setSyncSalary] = useState(false);

  const selectedEmployeeId =
    employeeIdValue !== '' && employeeIdValue !== 'vacancy' ? Number(employeeIdValue) : null;
  const employeeQuery = useEmployeeQuery(selectedEmployeeId);
  const contractsQuery = useEmployeeContractsQuery(
    selectedEmployeeId ?? 0,
    open && selectedEmployeeId !== null,
  );
  const activeMainContract = useMemo(
    () =>
      (contractsQuery.data ?? []).find(
        (contract) => contract.type === 'main' && contract.status === 'active',
      ) ?? null,
    [contractsQuery.data],
  );
  const payrollSalary = activeMainContract?.salaryKopecks ?? employeeQuery.data?.salary ?? null;
  const salaryCurrency = employeeQuery.data?.currency ?? 'RUB';
  const salarySource = activeMainContract ? 'активный основной договор' : 'карточка сотрудника';
  const parsedUnitSalary = parseRublesInput(salaryValue);
  const salaryMismatch =
    selectedEmployeeId !== null &&
    payrollSalary !== null &&
    parsedUnitSalary !== null &&
    parsedUnitSalary !== payrollSalary;

  useEffect(() => {
    if (open) {
      form.reset(fromUnit(unit, positions, defaultPositionId));
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps -- сброс только при открытии/смене редактируемой единицы, не при обновлении справочника
  }, [open, unit, defaultPositionId, form]);

  const setField = (field: keyof UnitFormValues, value: string): void => {
    form.setValue(field, value, {
      shouldDirty: true,
      shouldValidate: form.formState.isSubmitted || Boolean(form.formState.errors[field]),
    });
  };

  const blurField = (field: keyof UnitFormValues) => () => {
    void form.trigger(field);
  };

  const filteredSearch = normalizeSearch(positionSearch);
  const positionOptions = useMemo(() => {
    const selectable = positions.filter(
      (position) =>
        position.status === 'active' ||
        (unit !== null && position.id === unit.positionId),
    );
    const result = selectable
      .filter((position) => {
        if (filteredSearch === '') return true;
        return normalizeSearch(`${position.name} ${position.code}`).includes(filteredSearch);
      })
      .map((position) => ({
        value: String(position.id),
        content: `${position.name} (${position.code})`,
      }));
    if (
      unit !== null &&
      !result.some((option) => option.value === String(unit.positionId))
    ) {
      const unitPosition = positions.find((position) => position.id === unit.positionId);
      if (unitPosition) {
        result.unshift({
          value: String(unitPosition.id),
          content: `${unitPosition.name} (${unitPosition.code})`,
        });
      }
    }
    return result;
  }, [filteredSearch, positions, unit]);

  const changePosition = (nextValue: string): void => {
    setField('positionId', nextValue);
    const position = positions.find((item) => String(item.id) === nextValue);
    if (!position) return;
    const defaults = activePositionDefaults(position);
    setField('rate', defaults.rate);
    if (defaults.salary !== '') setField('salary', defaults.salary);
  };

  const submit = form.handleSubmit(async (values) => {
    if (saving) return;
    const rate = parseRateValue(values.rate);
    const salary = parseRublesInput(values.salary);
    if (rate === null || salary === null) return;

    const payload: StaffUnitPayload = {
      positionId: Number(values.positionId),
      employeeId: values.employeeId === 'vacancy' ? null : Number(values.employeeId),
      startDate: values.startDate,
      rate,
      salaryKopecks: Number(salary),
    };

    try {
      const shouldSyncSalary =
        syncSalary &&
        salaryMismatch &&
        selectedEmployeeId !== null &&
        parsedUnitSalary !== null;
      if (unit) {
        await updateMutation.mutateAsync({ id: unit.id, payload });
        notifySuccess('Штатная единица обновлена', values.startDate);
      } else {
        await createMutation.mutateAsync(payload);
        notifySuccess('Штатная единица добавлена', values.startDate);
      }
      if (shouldSyncSalary) {
        await updateEmployeeMutation.mutateAsync({
          id: selectedEmployeeId,
          payload: { salary: parsedUnitSalary },
        });
        notifySuccess(
          'Оклад сотрудника синхронизирован',
          'Оклад в карточке и основном договоре обновлён',
        );
      }
      setPositionSearch('');
      setSyncSalary(false);
      onClose();
    } catch (error) {
      if (isEmployeeAlreadyAssignedError(error)) {
        form.setError(
          'employeeId',
          { type: 'server', message: 'У сотрудника уже есть активная штатная единица' },
          { shouldFocus: true },
        );
        return;
      }
      if (error instanceof ApiError && error.isValidationError) {
        let mapped = false;
        for (const field of Object.keys(error.errorData ?? {})) {
          const target = mapStaffUnitServerField(field);
          if (!target) continue;
          mapped = true;
          form.setError(target as keyof UnitFormValues, {
            type: 'server',
            message: FIELD_FALLBACK[target] ?? 'Проверьте значение поля',
          });
        }
        if (mapped) return;
      }
      notifyError(
        isEdit ? 'Не удалось сохранить штатную единицу' : 'Не удалось добавить штатную единицу',
        errorToMessage(error),
      );
    }
  });

  const close = (): void => {
    if (!saving) {
      setPositionSearch('');
      setSyncSalary(false);
      onClose();
    }
  };

  const title = unit
    ? unit.employeeId === null
      ? 'Закрыть вакансию'
      : 'Редактировать штатную единицу'
    : 'Новая штатная единица';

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
      qa="staffing-unit-drawer"
    >
      <div className={styles.drawerPanelInner}>
        <header className={styles.drawerHeader}>
          <div className={styles.drawerTitleWrap}>
            <h2 id={titleId} className={styles.drawerTitle}>
              {title}
            </h2>
            <p className={styles.drawerSubtitle}>
              {unit?.employeeId === null
                ? 'Назначьте сотрудника на вакантную единицу'
                : 'Должность, сотрудник, ставка и оклад штатной единицы'}
            </p>
          </div>
          <Button
            view="flat"
            size="m"
            onClick={close}
            disabled={saving}
            aria-label="Закрыть форму штатной единицы"
          >
            <Icon data={Xmark} size={16} aria-hidden />
          </Button>
        </header>

        <form className={styles.drawerForm} onSubmit={(event) => void submit(event)} noValidate>
          <div className={styles.drawerBody}>
            <div className={styles.fieldStack}>
              <Select
                label="Должность *"
                aria-label="Должность"
                width="max"
                filterable
                filter={positionSearch}
                onFilterChange={setPositionSearch}
                filterOption={() => true}
                filterPlaceholder="Поиск должности"
                placeholder="Выберите должность"
                value={positionIdValue === '' ? [] : [positionIdValue]}
                options={positionOptions}
                onUpdate={(values) => {
                  const next = values[0];
                  if (next === undefined) return;
                  changePosition(next);
                  setPositionSearch('');
                }}
                onOpenChange={(nextOpen) => {
                  if (!nextOpen && positionSearch !== '') setPositionSearch('');
                }}
                validationState={errors.positionId ? 'invalid' : undefined}
                renderEmptyOptions={() => <span>Должности не найдены</span>}
                qa="staffing-unit-position"
              />
              {errors.positionId?.message ? (
                <p className={styles.fieldError} role="alert" data-qa="staffing-unit-position-error">
                  {errors.positionId.message}
                </p>
              ) : null}
            </div>

            <StaffingEmployeeSelect
              value={employeeIdValue}
              onChange={(value) => {
                setField('employeeId', value);
                setSyncSalary(false);
              }}
              label="Сотрудник"
              placeholder="Выберите сотрудника или вакансию"
              vacancyOptionLabel="Вакансия"
              selectedLabel={employeeLabel ?? unit?.employeeName ?? null}
              error={errors.employeeId?.message ?? null}
              qa="staffing-unit-employee"
            />

            <div className={styles.fieldStack}>
              <DatePicker
                label="Дата начала *"
                format={UI_DATE_FORMAT}
                value={fromApiDate(startDateValue)}
                onUpdate={(value) => {
                  setField('startDate', value ? toApiDate(value) : '');
                  if (form.formState.isSubmitted || errors.startDate) {
                    void form.trigger('startDate');
                  }
                }}
                onBlur={blurField('startDate')}
                validationState={errors.startDate ? 'invalid' : undefined}
                errorMessage={errors.startDate?.message}
                className={styles.dateControl}
              />
              {!errors.startDate ? (
                <span className={styles.fieldHint}>
                  Для новой единицы дата не может быть в прошлом
                </span>
              ) : null}
            </div>

            <div className={styles.fieldStack}>
              <TextInput
                label="Ставка *"
                placeholder="1,00"
                value={rateValue}
                onUpdate={(value) => setField('rate', value)}
                onBlur={blurField('rate')}
                validationState={errors.rate ? 'invalid' : undefined}
                errorMessage={errors.rate?.message}
                controlProps={{ inputMode: 'decimal' }}
                qa="staffing-unit-rate"
              />
              {!errors.rate ? (
                <span className={styles.fieldHint}>По умолчанию берётся из должности</span>
              ) : null}
            </div>

            <div className={styles.fieldStack}>
              <MoneyInput
                label="Оклад *"
                value={salaryValue}
                onUpdate={(value) => setField('salary', value)}
                onBlur={blurField('salary')}
                validationState={errors.salary ? 'invalid' : undefined}
                errorMessage={errors.salary?.message}
                formatThousands
                align="end"
                qa="staffing-unit-salary"
              />
              {selectedEmployeeId !== null && payrollSalary !== null ? (
                <span className={styles.fieldHint} data-qa="staffing-unit-payroll-salary">
                  Оклад для расчёта ФОТ: {formatKopecks(asKopecks(payrollSalary), salaryCurrency)} (источник:{' '}
                  {salarySource})
                </span>
              ) : null}
            </div>
            {salaryMismatch && parsedUnitSalary !== null && payrollSalary !== null ? (
              <div className={styles.salaryNotice} role="status" data-qa="staffing-unit-salary-mismatch">
                <span className={styles.salaryNoticeTitle}>
                  Оклад штатной единицы отличается от оклада для расчёта ФОТ
                </span>
                <span>
                  В штатной единице указан {formatKopecks(asKopecks(parsedUnitSalary), salaryCurrency)}, а для
                  расчёта ФОТ используется {formatKopecks(asKopecks(payrollSalary), salaryCurrency)} (источник:{' '}
                  {salarySource}). Оклад штатной единицы сам по себе не участвует в расчёте ФОТ.
                </span>
                <Checkbox
                  checked={syncSalary}
                  onUpdate={setSyncSalary}
                  qa="staffing-unit-sync-salary"
                >
                  Синхронизировать оклад сотрудника и активного основного договора с окладом штатной
                  единицы
                </Checkbox>
              </div>
            ) : null}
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
              qa="staffing-unit-submit"
            >
              {isEdit ? 'Сохранить' : 'Добавить единицу'}
            </Button>
          </footer>
        </form>
      </div>
    </Drawer>
  );
}
