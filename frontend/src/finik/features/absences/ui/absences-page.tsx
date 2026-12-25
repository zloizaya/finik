/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

'use client';

import { useMemo, useState, type ReactNode } from 'react';
import { Button, Card, Label, SegmentedRadioGroup, Text } from '@gravity-ui/uikit';
import { ArrowLeft, ArrowRight, Plus } from '@gravity-ui/icons';
import { ConfirmDialog, ContentCard, EmptyState, ErrorState, PageHeader, SectionLoader } from '../../../shared/ui';
import { errorToMessage } from '../../../shared/lib/form';
import { MEDIA_MOBILE, useMediaQuery } from '../../../shared/lib/use-media-query';
import { formatDateRu, today } from '../../../shared/lib/date';
import { canViewAbsenceSettings, PERMISSIONS, usePermission } from '../../../shared/lib/permissions';
import { useAuthStore } from '../../auth/model/auth-store';
import { notifyError, notifySuccess } from '../../../shared/lib/toasts';
import type { Absence } from '../../../entities/absence';
import {
  useAbsenceCalendarQuery,
  useAbsenceEmployeesQuery,
  useAbsencesQuery,
  useAbsenceTypesQuery,
  useDeleteAbsenceMutation,
} from '../api/absences-api';
import {
  periodRange,
  periodTitle,
  shiftAnchor,
  type AbsenceView,
} from '../model/absence-calendar';
import { AbsenceCalendarView } from './absence-calendar';
import { AbsenceFilters } from './absence-filters';
import { AbsenceFormModal, type AbsenceFormDefaults } from './absence-form-modal';
import styles from './absences.module.css';

interface ModalState {
  open: boolean;
  absence: Absence | null;
  defaults: AbsenceFormDefaults | null;
}

const CLOSED_MODAL: ModalState = { open: false, absence: null, defaults: null };

/** Календарь отсутствий сотрудников: месяц/неделя, фильтры и CRUD. */
export function AbsencesPage() {
  const isMobile = useMediaQuery(MEDIA_MOBILE);
  const [view, setView] = useState<AbsenceView>('month');
  const [anchor, setAnchor] = useState<string>(() => today());
  const [typeId, setTypeId] = useState<number | null>(null);
  const [employeeId, setEmployeeId] = useState<number | null>(null);
  const [modal, setModal] = useState<ModalState>(CLOSED_MODAL);
  const [deleting, setDeleting] = useState<Absence | null>(null);

  const range = useMemo(() => periodRange(anchor, view), [anchor, view]);

  const typesQuery = useAbsenceTypesQuery();
  const employeesQuery = useAbsenceEmployeesQuery();
  const calendarQuery = useAbsenceCalendarQuery(range.from, range.to);
  const absencesQuery = useAbsencesQuery(
    { from: range.from, to: range.to, employeeId, typeId },
    true,
  );
  const deleteMutation = useDeleteAbsenceMutation();

  const canCreate = usePermission(PERMISSIONS.absenceCreate);
  const canEdit = usePermission(PERMISSIONS.absenceUpdate);
  const canDelete = usePermission(PERMISSIONS.absenceDelete);
  const roles = useAuthStore((state) => state.roles);
  const permissions = useAuthStore((state) => state.permissions);
  const canConfigureTypes = canViewAbsenceSettings({ roles, permissions });

  const types = useMemo(() => typesQuery.data ?? [], [typesQuery.data]);
  const employees = useMemo(() => employeesQuery.data ?? [], [employeesQuery.data]);
  const absences = useMemo(() => absencesQuery.data ?? [], [absencesQuery.data]);

  const typeNames = useMemo(() => {
    const map: Record<number, string> = {};
    for (const type of types) map[type.id] = type.name;
    return map;
  }, [types]);

  const openCreate = (defaults?: AbsenceFormDefaults) => {
    setModal({
      open: true,
      absence: null,
      defaults: defaults ?? {
        employeeId: employeeId ?? employees[0]?.employeeId ?? 0,
        date: today(),
      },
    });
  };

  const openEdit = (absenceId: number) => {
    const absence = absences.find((item) => item.id === absenceId) ?? null;
    if (absence === null) {
      notifyError('Не удалось открыть отсутствие', 'Обновите календарь и попробуйте снова.');
      return;
    }
    setModal({ open: true, absence, defaults: null });
  };

  const shift = (direction: -1 | 1) => setAnchor((current) => shiftAnchor(current, view, direction));
  const resetPeriod = () => setAnchor(today());
  const resetFilters = () => {
    setTypeId(null);
    setEmployeeId(null);
  };

  const confirmDelete = async () => {
    if (deleting === null) return;
    try {
      await deleteMutation.mutateAsync(deleting.id);
      notifySuccess('Отсутствие удалено', formatDateRu(deleting.startDate));
      setDeleting(null);
    } catch (error) {
      notifyError('Не удалось удалить отсутствие', errorToMessage(error));
      setDeleting(null);
    }
  };

  const loading = employeesQuery.isLoading || calendarQuery.isLoading || absencesQuery.isLoading;
  const error = calendarQuery.error ?? absencesQuery.error ?? employeesQuery.error;

  let content: ReactNode;
  if (loading) {
    content = <SectionLoader label="Загрузка календаря отсутствий" />;
  } else if (error) {
    content = (
      <ErrorState
        message={errorToMessage(error)}
        onRetry={() => {
          void typesQuery.refetch();
          void employeesQuery.refetch();
          void calendarQuery.refetch();
          void absencesQuery.refetch();
        }}
      />
    );
  } else if (employees.length === 0) {
    content = (
      <EmptyState
        title="Сотрудников пока нет"
        description="Отсутствия привязываются к карточкам сотрудников. Создайте сотрудников в разделе «Сотрудники»."
      />
    );
  } else if (isMobile) {
    content = (
      <div className={styles.mobileList}>
        {absences.length === 0 ? (
          <EmptyState
            title="Отсутствий не найдено"
            description="В выбранном периоде нет отпусков и больничных."
            action={
              canCreate ? (
                <Button view="action" onClick={() => openCreate()}>
                  Добавить отсутствие
                </Button>
              ) : undefined
            }
          />
        ) : (
          absences.map((absence) => (
            <Card key={absence.id} className={styles.mobileCard} qa={`absence-mobile-${absence.id}`}>
              <div className={styles.mobileCardHeader}>
                <span
                  className={styles.stageColor}
                  style={{ background: absence.color }}
                  aria-hidden
                />
                <div className={styles.mobileCardTitle}>
                  <Text variant="subheader-2">{absence.typeName ?? 'Отсутствие'}</Text>
                  <Text variant="caption-2" color="secondary">
                    {absence.employeeName ?? `Сотрудник #${absence.employeeId}`}
                  </Text>
                </div>
                <Label size="xs" theme="normal">
                  {formatDateRu(absence.startDate)} — {formatDateRu(absence.endDate)}
                </Label>
              </div>
              {absence.comment ? (
                <Text variant="body-2" color="secondary">
                  {absence.comment}
                </Text>
              ) : null}
              <div className={styles.mobileCardActions}>
                <Button view="flat" onClick={() => openEdit(absence.id)}>
                  Открыть
                </Button>
              </div>
            </Card>
          ))
        )}
      </div>
    );
  } else {
    content = (
      <ContentCard className={styles.calendarCard} ariaLabel="Календарь отсутствий">
        <AbsenceCalendarView
          calendar={calendarQuery.data ?? { from: range.from, to: range.to, employees: [], days: [] }}
          from={range.from}
          to={range.to}
          view={view}
          typeId={typeId}
          employeeId={employeeId}
          typeNames={typeNames}
          canCreate={canCreate}
          onCreate={(selectedEmployeeId, date) => openCreate({ employeeId: selectedEmployeeId, date })}
          onEdit={openEdit}
        />
      </ContentCard>
    );
  }

  return (
    <div className={styles.page}>
      <PageHeader
        title="Отсутствия"
        subtitle="Отпуска, больничные и другие отсутствия сотрудников"
        actions={
          canCreate ? (
            <Button
              view="action"
              onClick={() => openCreate()}
              disabled={employees.length === 0}
              qa="absence-create"
            >
              <Plus width={16} height={16} />
              Добавить
            </Button>
          ) : undefined
        }
      />

      <div className={styles.toolbar}>
        <div className={styles.periodNav}>
          <Button view="outlined" size="m" onClick={() => shift(-1)} aria-label="Предыдущий период">
            <ArrowLeft width={16} height={16} />
          </Button>
          <Button view="flat" size="m" onClick={resetPeriod} qa="absence-today">
            Сегодня
          </Button>
          <Button view="outlined" size="m" onClick={() => shift(1)} aria-label="Следующий период">
            <ArrowRight width={16} height={16} />
          </Button>
          <Text variant="subheader-2" className={styles.periodTitle} qa="absence-period-title">
            {periodTitle(anchor, view)}
          </Text>
        </div>

        <SegmentedRadioGroup
          size="m"
          value={view}
          onUpdate={(value) => setView(value as AbsenceView)}
          qa="absence-view-switch"
        >
          <SegmentedRadioGroup.Option value="month" content="Месяц" />
          <SegmentedRadioGroup.Option value="week" content="Неделя" />
        </SegmentedRadioGroup>
      </div>

      <AbsenceFilters
        types={types}
        employees={employees}
        typeId={typeId}
        employeeId={employeeId}
        onTypeChange={setTypeId}
        onEmployeeChange={setEmployeeId}
        onReset={resetFilters}
      />

      {content}

      <AbsenceFormModal
        open={modal.open}
        absence={modal.absence}
        defaults={modal.defaults}
        employees={employees}
        types={types}
        typesLoading={typesQuery.isLoading}
        typesError={typesQuery.error ? errorToMessage(typesQuery.error) : null}
        onRetryTypes={() => void typesQuery.refetch()}
        canConfigureTypes={canConfigureTypes}
        onConfigureTypes={() => {
          setModal(CLOSED_MODAL);
          window.location.hash = '#/settings?tab=absences';
        }}
        canEdit={canEdit}
        canDelete={canDelete}
        onClose={() => setModal(CLOSED_MODAL)}
        onDelete={(absence) => {
          setModal(CLOSED_MODAL);
          setDeleting(absence);
        }}
      />

      <ConfirmDialog
        open={deleting !== null}
        title="Удалить отсутствие?"
        message={
          <>
            {deleting?.employeeName ?? 'Сотрудник'}: {deleting ? formatDateRu(deleting.startDate) : ''}
            {deleting && deleting.endDate !== deleting.startDate
              ? ` — ${formatDateRu(deleting.endDate)}`
              : ''}
            . Запись исчезнет из календаря; период снова можно будет использовать.
          </>
        }
        confirmLabel="Удалить"
        danger
        loading={deleteMutation.isPending}
        onConfirm={() => void confirmDelete()}
        onClose={() => setDeleting(null)}
      />
    </div>
  );
}
