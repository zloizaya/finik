/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

'use client';

/* eslint-disable react-hooks/set-state-in-effect -- форма сбрасывается при открытии модалки */

import { useEffect, useMemo, useState } from 'react';
import { Button, Select, Text, TextArea } from '@gravity-ui/uikit';
import { Dialog } from '@/finik/shared/ui/app-dialog';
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

  const selectableTypes = useMemo(() => {
    if (absence === null) return types.filter((type) => type.isActive);
    return types.filter((type) => type.isActive || type.id === absence.typeId);
  }, [absence, types]);

  const initialEmployeeId =
    absence?.employeeId ?? defaults?.employeeId ?? employees[0]?.employeeId ?? null;
  const initialTypeId = absence?.typeId ?? selectableTypes[0]?.id ?? null;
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
  }, [open, absence, initialEmployeeId, initialTypeId, initialDate]);

  const saving = createMutation.isPending || updateMutation.isPending;

  const save = async () => {
    setFormError(null);
    setConflict(null);

    if (employeeId === null || typeId === null) {
      setFormError('Выберите сотрудника и тип отсутствия.');
      return;
    }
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
            <Select
              width="max"
              value={employeeId === null ? [] : [String(employeeId)]}
              onUpdate={(values) => {
                const value = values[0];
                setEmployeeId(value === undefined ? null : Number(value));
              }}
              disabled={!canEdit}
              qa="absence-employee"
            >
              {employees.map((employee) => (
                <Select.Option key={employee.employeeId} value={String(employee.employeeId)}>
                  {employee.fullName}
                </Select.Option>
              ))}
            </Select>
          </div>

          <div className={styles.formField}>
            <Text variant="caption-2" color="secondary">
              Тип отсутствия
            </Text>
            <Select
              width="max"
              value={typeId === null ? [] : [String(typeId)]}
              onUpdate={(values) => {
                const value = values[0];
                setTypeId(value === undefined ? null : Number(value));
              }}
              disabled={!canEdit}
              qa="absence-type"
            >
              {selectableTypes.map((type) => (
                <Select.Option key={type.id} value={String(type.id)}>
                  {type.name}
                </Select.Option>
              ))}
            </Select>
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
