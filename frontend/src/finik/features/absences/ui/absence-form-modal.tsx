/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

'use client';

/* eslint-disable react-hooks/set-state-in-effect -- форма сбрасывается при открытии модалки */

import { useEffect, useMemo, useState } from 'react';
import { Button, Text, TextArea } from '@gravity-ui/uikit';
import { Dialog } from '@/finik/shared/ui/app-dialog';
import { FormSelect, type FormSelectOption } from '../../../shared/ui/form-select';
import { DatePicker } from '@gravity-ui/date-components';
import { ApiError } from '../../../shared/api/http-client';
import { errorToMessage } from '../../../shared/lib/form';
import { formatDateRu, fromApiDate, toApiDate, today } from '../../../shared/lib/date';
import { notifyError, notifySuccess } from '../../../shared/lib/toasts';
import {
  absenceOverlapConflictFromApi,
  type Absence,
  type AbsenceEmployee,
  type AbsenceOverlapConflict,
  type AbsenceType,
} from '../../../entities/absence';
import {
  useCreateAbsenceMutation,
  useUpdateAbsenceMutation,
} from '../api/absences-api';
import styles from './absences.module.css';

export interface AbsenceFormDefaults {
  employeeId: number;
  date: string;
}

export interface AbsenceFormModalProps {
  open: boolean;
  absence: Absence | null;
  defaults: AbsenceFormDefaults | null;
  employees: AbsenceEmployee[];
  types: AbsenceType[];
  typesLoading?: boolean;
  typesError?: string | null;
  onRetryTypes?: () => void;
  canConfigureTypes?: boolean;
  onConfigureTypes?: () => void;
  canEdit: boolean;
  canDelete: boolean;
  onClose: () => void;
  onDelete?: (absence: Absence) => void;
}

function overlapFromError(error: unknown): AbsenceOverlapConflict | null {
  if (!(error instanceof ApiError) || error.status !== 409) return null;
  if (error.details['code'] !== 'ABSENCE_OVERLAP') return null;

  return absenceOverlapConflictFromApi(error.details['conflict']);
}

/** Создание/редактирование отсутствия; 409 показывает конфликтующие даты. */
export function AbsenceFormModal({
  open,
  absence,
  defaults,
  employees,
  types,
  typesLoading = false,
  typesError = null,
  onRetryTypes,
  canConfigureTypes = false,
  onConfigureTypes,
  canEdit,
  canDelete,
  onClose,
  onDelete,
}: AbsenceFormModalProps) {
  const createMutation = useCreateAbsenceMutation();
  const updateMutation = useUpdateAbsenceMutation();

  const [employeeId, setEmployeeId] = useState<number | null>(null);
  const [typeId, setTypeId] = useState<number | null>(null);
  const [startDate, setStartDate] = useState('');
  const [endDate, setEndDate] = useState('');
  const [comment, setComment] = useState('');
  const [conflict, setConflict] = useState<AbsenceOverlapConflict | null>(null);
  const [formError, setFormError] = useState<string | null>(null);
  const [employeeError, setEmployeeError] = useState<string | null>(null);
  const [typeError, setTypeError] = useState<string | null>(null);

  const selectableTypes = useMemo(() => {
    if (absence === null) return types.filter((type) => type.isActive);
    return types.filter((type) => type.isActive || type.id === absence.typeId);
  }, [absence, types]);

  const initialEmployeeId =
    absence?.employeeId ?? defaults?.employeeId ?? employees[0]?.employeeId ?? null;
  const initialTypeId = absence?.typeId ?? null;
  const initialDate = absence?.startDate ?? defaults?.date ?? today();

  useEffect(() => {
    if (!open) return;
    setEmployeeId(initialEmployeeId);
    setTypeId(initialTypeId);
    setStartDate(absence?.startDate ?? initialDate);
    setEndDate(absence?.endDate ?? initialDate);
    setComment(absence?.comment ?? '');
    setConflict(null);
    setFormError(null);
    setEmployeeError(null);
    setTypeError(null);
  }, [open, absence, initialEmployeeId, initialTypeId, initialDate]);

  const saving = createMutation.isPending || updateMutation.isPending;

  const employeeOptions = useMemo<FormSelectOption[]>(
    () =>
      employees.map((employee) => ({
        value: String(employee.employeeId),
        label: employee.fullName,
      })),
    [employees],
  );

  const typeOptions = useMemo<FormSelectOption[]>(() => {
    const options: FormSelectOption[] = selectableTypes.map((type) => ({
      value: String(type.id),
      label: type.name,
      color: type.color,
    }));
    if (
      absence !== null &&
      !options.some((option) => option.value === String(absence.typeId))
    ) {
      options.push({
        value: String(absence.typeId),
        label: absence.typeName ?? `Тип #${absence.typeId}`,
        color: absence.color,
      });
    }
    return options;
  }, [absence, selectableTypes]);

  const hasTypeChoices = typeOptions.length > 0;
  const typeSelectDisabled = !canEdit || typesLoading || !hasTypeChoices;
  const typePlaceholder = typesLoading
    ? 'Загрузка типов…'
    : typesError !== null
      ? 'Не удалось загрузить типы'
      : hasTypeChoices
        ? 'Выберите тип отсутствия'
        : 'Нет доступных типов';

  const configureTypes =
    onConfigureTypes ??
    (() => {
      window.location.hash = '#/settings?tab=absences';
    });

  const save = async () => {
    setFormError(null);
    setConflict(null);

    const missingEmployee = employeeId === null;
    const missingType = typeId === null;
    setEmployeeError(missingEmployee ? 'Выберите сотрудника.' : null);
    setTypeError(missingType ? 'Выберите тип отсутствия.' : null);
    if (missingEmployee || missingType) return;
    if (employeeId === null || typeId === null) return;
    if (startDate === '' || endDate === '') {
      setFormError('Укажите даты начала и окончания.');
      return;
    }
    if (startDate > endDate) {
      setFormError('Дата начала не может быть позже даты окончания.');
      return;
    }

    const payload = {
      employeeId,
      typeId,
      startDate,
      endDate,
      comment: comment.trim() === '' ? null : comment.trim(),
    };

    try {
      if (absence !== null) {
        await updateMutation.mutateAsync({ id: absence.id, payload });
        notifySuccess('Отсутствие обновлено', formatDateRu(startDate));
      } else {
        await createMutation.mutateAsync(payload);
        notifySuccess('Отсутствие создано', formatDateRu(startDate));
      }
      onClose();
    } catch (error) {
      const overlap = overlapFromError(error);
      if (overlap !== null) {
        setConflict(overlap);
        notifyError('Период пересекается с другим отсутствием', errorToMessage(error));
        return;
      }
      setFormError(errorToMessage(error));
      notifyError('Не удалось сохранить отсутствие', errorToMessage(error));
    }
  };

  const title = absence === null ? 'Новое отсутствие' : 'Отсутствие';

  return (
    <Dialog open={open} onClose={onClose} size="m" qa="absence-dialog">
      <Dialog.Header caption={title} />
      <Dialog.Body>
        <div className={styles.formGrid}>
          <div className={styles.formField}>
            <Text variant="caption-2" color="secondary">
              Сотрудник
            </Text>
            <FormSelect
              value={employeeId === null ? null : String(employeeId)}
              onChange={(value) => {
                setEmployeeId(value === null ? null : Number(value));
                setEmployeeError(null);
              }}
              options={employeeOptions}
              placeholder="Выберите сотрудника"
              filterable
              filterPlaceholder="Поиск сотрудника…"
              ariaLabel="Сотрудник"
              disabled={!canEdit}
              disabledReason={!canEdit ? 'Недостаточно прав для изменения отсутствий' : null}
              validationState={employeeError !== null ? 'invalid' : undefined}
              errorMessage={employeeError}
              qa="absence-employee"
            />
          </div>

          <div className={styles.formField}>
            <Text variant="caption-2" color="secondary">
              Тип отсутствия
            </Text>
            <FormSelect
              value={typeId === null ? null : String(typeId)}
              onChange={(value) => {
                setTypeId(value === null ? null : Number(value));
                setTypeError(null);
              }}
              options={typeOptions}
              placeholder={typePlaceholder}
              filterable
              filterPlaceholder="Поиск типа…"
              ariaLabel="Тип отсутствия"
              disabled={typeSelectDisabled}
              disabledReason={!canEdit ? 'Недостаточно прав для изменения отсутствий' : null}
              loading={typesLoading}
              validationState={typeError !== null ? 'invalid' : undefined}
              errorMessage={typeError}
              qa="absence-type"
              feedback={
                typesError !== null ? (
                  <div className={styles.fieldState} role="alert" data-qa="absence-types-error">
                    <Text variant="caption-2" color="danger">
                      Не удалось загрузить типы отсутствия: {typesError}
                    </Text>
                    {onRetryTypes ? (
                      <div className={styles.fieldStateActions}>
                        <Button
                          view="outlined"
                          size="s"
                          onClick={onRetryTypes}
                          qa="absence-types-retry"
                        >
                          Повторить
                        </Button>
                      </div>
                    ) : null}
                  </div>
                ) : !typesLoading && !hasTypeChoices ? (
                  <div className={styles.fieldState} data-qa="absence-types-empty">
                    <Text variant="caption-2" color="secondary">
                      Нет доступных типов отсутствия
                    </Text>
                    {canConfigureTypes ? (
                      <div className={styles.fieldStateActions}>
                        <Button
                          view="outlined"
                          size="s"
                          onClick={configureTypes}
                          qa="absence-types-configure"
                        >
                          Настроить типы
                        </Button>
                      </div>
                    ) : null}
                  </div>
                ) : null
              }
            />
          </div>

          <div className={styles.formField}>
            <Text variant="caption-2" color="secondary">
              Начало
            </Text>
            <div data-qa="absence-start-date" className={styles.dateControl}>
              <DatePicker
                format="DD.MM.YYYY"
                value={fromApiDate(startDate)}
                onUpdate={(value) => setStartDate(value === null ? '' : toApiDate(value))}
                disabled={!canEdit}
              />
            </div>
          </div>

          <div className={styles.formField}>
            <Text variant="caption-2" color="secondary">
              Окончание
            </Text>
            <div data-qa="absence-end-date" className={styles.dateControl}>
              <DatePicker
                format="DD.MM.YYYY"
                value={fromApiDate(endDate)}
                onUpdate={(value) => setEndDate(value === null ? '' : toApiDate(value))}
                disabled={!canEdit}
              />
            </div>
          </div>

          <div className={styles.formFieldFull}>
            <Text variant="caption-2" color="secondary">
              Комментарий
            </Text>
            <TextArea
              value={comment}
              onUpdate={setComment}
              rows={3}
              controlProps={{ maxLength: 2000 }}
              disabled={!canEdit}
              placeholder="Необязательно"
              qa="absence-comment"
            />
          </div>
        </div>

        {conflict !== null ? (
          <div className={styles.conflictBox} role="alert" data-qa="absence-overlap">
            <Text variant="subheader-2">Пересечение с другим отсутствием</Text>
            <Text>
              {conflict.employeeName ?? 'Сотрудник'}: {conflict.typeName},{' '}
              {formatDateRu(conflict.startDate)} — {formatDateRu(conflict.endDate)}. Выберите другие
              даты или сначала измените существующую запись.
            </Text>
          </div>
        ) : null}

        {formError !== null ? (
          <Text color="danger" qa="absence-form-error">
            {formError}
          </Text>
        ) : null}
      </Dialog.Body>
      <Dialog.Footer
        onClickButtonCancel={onClose}
        textButtonCancel={canEdit ? 'Отмена' : 'Закрыть'}
        textButtonApply="Сохранить"
        onClickButtonApply={() => void save()}
        propsButtonApply={{
          loading: saving,
          disabled: !canEdit,
          view: 'action',
          qa: 'absence-submit',
        }}
      >
        {absence !== null && canDelete && onDelete ? (
          <Button
            view="flat-danger"
            onClick={() => onDelete(absence)}
            qa="absence-delete"
          >
            Удалить
          </Button>
        ) : null}
      </Dialog.Footer>
    </Dialog>
  );
}
