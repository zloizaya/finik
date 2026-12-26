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

import { useEffect, useState, type ReactNode } from 'react';
import { Avatar, Button, DropdownMenu, Label, Text, Tooltip } from '@gravity-ui/uikit';
import type { DropdownMenuItem } from '@gravity-ui/uikit';
import { ArrowLeft, EllipsisVertical, Pencil, PersonXmark, TrashBin } from '@gravity-ui/icons';
import { currentEmployeeId, navigate } from '../../app/router';
import { useAuthStore } from '../../features/auth/model/auth-store';
import { useAuditLogsQuery } from '../../features/audit/api/audit-api';
import { summarizeChanges } from '../../features/audit/model/audit-descriptions';
import { useAbsencesQuery } from '../../features/absences/api/absences-api';
import {
  useDeleteEmployeeMutation,
  useEmployeeQuery,
  useTerminateEmployeeMutation,
} from '../../features/payroll/api/payroll-api';
import { EmployeeFormModal } from '../../features/payroll/ui/employee-form-modal';
import { EmployeeDocumentsPanel } from '../../features/employee/ui/employee-documents-panel';
import { SickLeavesPanel } from '../../features/payroll/ui/sick-leaves-panel';
import {
  BenefitsPanel,
  SeverancePanel,
  VacationsPanel,
} from '../../features/payroll/ui/stage8-panels';
import { EnforcementPanel } from '../../features/payroll/ui/payroll-enforcement-panel';
import { EmployeeHistoryPanel, EmploymentContractsPanel, HrOrdersPanel } from '../../features/employee/ui/employee-hr-panel';
import { EmployeeProfilePanel } from '../../features/employee/ui/employee-profile-panel';
import { useEmployeeContractsQuery } from '../../features/employee/api/employee-hr-api';
import { useStaffUnitsQuery } from '../../features/employee/api/staffing-api';
import {
  AUDIT_ACTION_LABELS,
  AUDIT_ACTION_THEMES,
} from '../../entities/audit';
import {
  EMPLOYEE_STATUS_LABEL,
  NDFL_PAYER_LABEL,
  PAYOUT_FREQUENCY_LABEL,
  type EmployeeStatus,
} from '../../entities/employee';
import { formatDateRu, formatDateTimeRu } from '../../shared/lib/date';
import { asKopecks, formatKopecks } from '../../shared/lib/money';
import { PERMISSIONS, usePermission } from '../../shared/lib/permissions';
import { notifyError, notifySuccess } from '../../shared/lib/toasts';
import { ConfirmDialog, ContentCard, ErrorState } from '../../shared/ui';
import { StatusLabel, TableSkeleton } from '../../shared/ui/data-table';
import styles from './employee-detail-page.module.css';

const STATUS_THEMES: Record<EmployeeStatus, 'success' | 'info' | 'unknown'> = {
  active: 'success',
  on_leave: 'info',
  terminated: 'unknown',
};

const PERMISSION_DENIED = 'Недостаточно прав';

function MutedDash() {
  return <span className={styles.muted}>—</span>;
}

function optional(value: string | null | undefined): ReactNode {
  return value !== null && value !== undefined && value.trim() !== '' ? value : <MutedDash />;
}

function optionalDate(value: string | null | undefined): ReactNode {
  return value ? formatDateRu(value) : <MutedDash />;
}

function initials(fullName: string): string {
  const parts = fullName.trim().split(/\s+/).filter(Boolean);
  return parts.slice(0, 2).map((part) => part[0]?.toUpperCase() ?? '').join('');
}

function Field({
  label,
  children,
  align = 'start',
  monospace = false,
}: {
  label: string;
  children: ReactNode;
  align?: 'start' | 'end';
  monospace?: boolean;
}) {
  const valueClass = [
    styles.fieldValue,
    align === 'end' ? styles.fieldValueEnd : '',
    monospace ? styles.monospace : '',
  ]
    .filter(Boolean)
    .join(' ');

  return (
    <div className={styles.field}>
      <span className={styles.fieldLabel}>{label}</span>
      <span className={valueClass}>{children}</span>
    </div>
  );
}

function SectionCard({
  title,
  children,
  className,
  qa,
}: {
  title: string;
  children: ReactNode;
  className?: string;
  qa?: string;
}) {
  return (
    <ContentCard className={[styles.card, className].filter(Boolean).join(' ')} ariaLabel={title}>
      <Text variant="subheader-2" as="h2" className={styles.sectionTitle} qa={qa}>
        {title}
      </Text>
      {children}
    </ContentCard>
  );
}

function EmployeeAbsencesPanel({ employeeId }: { employeeId: number }) {
  const query = useAbsencesQuery({ employeeId }, true);

  if (query.isLoading) {
    return <TableSkeleton rows={3} columns={2} label="Загрузка отсутствий" />;
  }
  if (query.isError) {
    return (
      <div className={styles.historyState}>
        <Text color="danger">
          {query.error instanceof Error ? query.error.message : 'Не удалось загрузить отсутствия.'}
        </Text>
        <Button view="outlined" size="s" onClick={() => void query.refetch()}>
          Повторить
        </Button>
      </div>
    );
  }

  const absences = query.data ?? [];
  if (absences.length === 0) {
    return (
      <Text color="secondary" qa="employee-absences-empty">
        Отсутствий нет
      </Text>
    );
  }

  return (
    <div className={styles.payRows} data-qa="employee-absences-list">
      {absences.map((absence) => (
        <div key={absence.id} className={styles.payRow} data-qa={`employee-absence-${absence.id}`}>
          <div className={styles.field}>
            <span className={styles.fieldLabel}>{absence.typeName ?? 'Отсутствие'}</span>
            <span>
              {formatDateRu(absence.startDate)} — {formatDateRu(absence.endDate)}
            </span>
            {absence.comment ? <span className={styles.muted}>{absence.comment}</span> : null}
          </div>
        </div>
      ))}
    </div>
  );
}

/** Карточка сотрудника (`#/employees/{id}`). */
export function EmployeeDetailPage() {
  const [, setTick] = useState(0);

  useEffect(() => {
    const onHashChange = () => setTick((value) => value + 1);
    window.addEventListener('hashchange', onHashChange);
    return () => window.removeEventListener('hashchange', onHashChange);
  }, []);

  const id = currentEmployeeId();

  if (id === null) {
    return (
      <div className={styles.page} data-qa="employee-detail-page">
        <ErrorState
          message="Некорректный идентификатор сотрудника"
          onRetry={() => navigate('employees')}
        />
      </div>
    );
  }

  return <EmployeeDetailContent key={id} id={id} />;
}

function EmployeeDetailContent({ id }: { id: number }) {
  const employeeQuery = useEmployeeQuery(id);
  const deleteMutation = useDeleteEmployeeMutation();
  const terminateMutation = useTerminateEmployeeMutation();
  const canEdit = usePermission(PERMISSIONS.employeeUpdate);
  const canTerminate = usePermission(PERMISSIONS.employeeTerminate);
  const canDelete = usePermission(PERMISSIONS.employeeDelete);
  const isAdmin = useAuthStore((state) => state.roles.includes('admin'));
  const canViewDocuments = usePermission(PERMISSIONS.employeeDocumentRead);
  const canViewContracts = usePermission(PERMISSIONS.employeeContractRead);
  const canViewOrders = usePermission(PERMISSIONS.hrOrderRead);
  const canViewHistory = usePermission(PERMISSIONS.employeeHistoryRead);
  const canViewEducation = usePermission(PERMISSIONS.employeeEducationRead);
  const canViewCertifications = usePermission(PERMISSIONS.employeeCertificationRead);
  const canViewMilitary = usePermission(PERMISSIONS.employeeMilitaryRead);
  const canViewConsents = usePermission(PERMISSIONS.employeeConsentRead);
  const canViewContacts = usePermission(PERMISSIONS.employeeContactRead);
  const canViewProfile = canViewEducation || canViewCertifications || canViewMilitary || canViewConsents || canViewContacts;
  const canViewAbsences = usePermission(PERMISSIONS.absenceRead);
  const canViewSickLeaves = usePermission(PERMISSIONS.payrollSickLeaveRead);
  const canViewVacations = usePermission(PERMISSIONS.payrollVacationRead);
  const canViewBenefits = usePermission(PERMISSIONS.payrollBenefitRead);
  const canViewSeverance = usePermission(PERMISSIONS.payrollSeveranceRead);
  const canViewEnforcement = usePermission(PERMISSIONS.payrollEnforcementRead);
  const canViewStaffUnit = usePermission(PERMISSIONS.staffUnitRead);
  const [activeTab, setActiveTab] = useState<'overview' | 'documents' | 'contracts' | 'orders' | 'history' | 'profile' | 'absences' | 'sick-leaves' | 'vacations' | 'benefits' | 'severance' | 'enforcement'>('overview');

  const [editing, setEditing] = useState(false);
  const [terminating, setTerminating] = useState(false);
  const [deleting, setDeleting] = useState(false);

  const employee = employeeQuery.data;
  const fullName = employee?.fullName;
  const staffUnitsQuery = useStaffUnitsQuery({ employeeId: id }, canViewStaffUnit);
  const contractsQuery = useEmployeeContractsQuery(id, canViewContracts && employee !== undefined);
  const activeMainContract =
    (contractsQuery.data ?? []).find(
      (contract) => contract.type === 'main' && contract.status === 'active',
    ) ?? null;
  const salaryMismatch =
    employee !== undefined &&
    activeMainContract !== null &&
    activeMainContract.salaryKopecks !== employee.salary;

  const auditQuery = useAuditLogsQuery(
    {
      entityType: 'employee',
      entityId: String(id),
      perPage: 10,
    },
    isAdmin,
  );

  useEffect(() => {
    if (!fullName) return;
    const previous = document.title;
    document.title = `${fullName} — Finik`;

    return () => {
      document.title = previous;
    };
  }, [fullName]);

  if (employeeQuery.isLoading) {
    return (
      <div className={styles.page} data-qa="employee-detail-page">
        <BackLink />
        <TableSkeleton rows={8} columns={2} label="Загрузка карточки сотрудника" />
      </div>
    );
  }

  if (employeeQuery.isError || !employee) {
    return (
      <div className={styles.page} data-qa="employee-detail-page">
        <BackLink />
        <ErrorState
          message={
            employeeQuery.error?.message ??
            'Не удалось загрузить карточку сотрудника. Проверьте соединение и повторите попытку.'
          }
          onRetry={() => void employeeQuery.refetch()}
        />
        <div>
          <Button view="outlined" onClick={() => navigate('employees')}>
            К сотрудникам
          </Button>
        </div>
      </div>
    );
  }

  const terminated = employee.status === 'terminated';

  const handleTerminate = (): void => {
    terminateMutation.mutate(
      { id: employee.id },
      {
        onSuccess: () => {
          setTerminating(false);
          notifySuccess('Сотрудник уволен', employee.fullName);
        },
        onError: (error) => {
          notifyError(
            'Не удалось уволить сотрудника',
            error instanceof Error ? error.message : 'Не удалось выполнить операцию. Повторите попытку.',
          );
        },
      },
    );
  };

  const handleDelete = (): void => {
    deleteMutation.mutate(employee.id, {
      onSuccess: () => {
        setDeleting(false);
        notifySuccess('Сотрудник удалён', employee.fullName);
        navigate('employees');
      },
      onError: (error) => {
        notifyError(
          'Не удалось удалить сотрудника',
          error instanceof Error ? error.message : 'Не удалось выполнить операцию. Повторите попытку.',
        );
      },
    });
  };

  const menuItems: DropdownMenuItem[] = [
    {
      action: () => setDeleting(true),
      text: 'Удалить',
      theme: 'danger',
      iconStart: <TrashBin width={16} height={16} aria-hidden />,
      disabled: !canDelete,
    },
  ];

  return (
    <div className={styles.page} data-qa="employee-detail-page">
      <BackLink />

      <header className={styles.header}>
        <div className={styles.identity}>
          <Avatar size="xl" theme="brand" text={initials(employee.fullName)} />
          <div className={styles.identityText}>
            <div className={styles.nameRow}>
              <h1 className={styles.name}>{employee.fullName}</h1>
              <StatusLabel theme={STATUS_THEMES[employee.status]}>
                {EMPLOYEE_STATUS_LABEL[employee.status]}
              </StatusLabel>
            </div>
            <p className={styles.subtitle}>
              {employee.position}
              {employee.departmentName ? ` · ${employee.departmentName}` : ''}
            </p>
            {terminated && employee.terminationDate ? (
              <p className={styles.termination}>
                Уволен {formatDateRu(employee.terminationDate)}
              </p>
            ) : null}
          </div>
        </div>

        <div className={styles.headerActions}>
          <Tooltip content={canEdit ? undefined : PERMISSION_DENIED} disabled={canEdit}>
            <span className={styles.tooltipAnchor}>
              <Button
                view="outlined"
                disabled={!canEdit}
                onClick={() => setEditing(true)}
                qa="employee-edit-button"
              >
                <Button.Icon>
                  <Pencil width={16} height={16} aria-hidden />
                </Button.Icon>
                Изменить
              </Button>
            </span>
          </Tooltip>

          {terminated ? null : (
            <Tooltip content={canTerminate ? undefined : PERMISSION_DENIED} disabled={canTerminate}>
              <span className={styles.tooltipAnchor}>
                <Button
                  view="outlined-danger"
                  disabled={!canTerminate}
                  onClick={() => setTerminating(true)}
                  qa="employee-terminate-button"
                >
                  <Button.Icon>
                    <PersonXmark width={16} height={16} aria-hidden />
                  </Button.Icon>
                  Уволить
                </Button>
              </span>
            </Tooltip>
          )}

          <Tooltip content={canDelete ? undefined : PERMISSION_DENIED} disabled={canDelete}>
            <span className={styles.tooltipAnchor}>
              <DropdownMenu
                items={menuItems}
                switcher={
                  <Button
                    view="outlined"
                    disabled={!canDelete}
                    aria-label="Действия с сотрудником"
                    qa="employee-actions-menu"
                  >
                    <Button.Icon>
                      <EllipsisVertical width={16} height={16} aria-hidden />
                    </Button.Icon>
                  </Button>
                }
              />
            </span>
          </Tooltip>
        </div>
      </header>

      {(canViewDocuments || canViewContracts || canViewOrders || canViewHistory || canViewProfile || canViewAbsences || canViewSickLeaves || canViewVacations || canViewBenefits || canViewSeverance || canViewEnforcement) ? (
        <div className={styles.tabs} role="tablist" aria-label="Разделы карточки сотрудника">
          <button type="button" role="tab" aria-selected={activeTab === 'overview'} className={activeTab === 'overview' ? styles.tabActive : styles.tab} onClick={() => setActiveTab('overview')}>Карточка</button>
          {canViewDocuments ? <button type="button" role="tab" aria-selected={activeTab === 'documents'} className={activeTab === 'documents' ? styles.tabActive : styles.tab} onClick={() => setActiveTab('documents')}>Документы</button> : null}
          {canViewContracts ? <button type="button" role="tab" aria-selected={activeTab === 'contracts'} className={activeTab === 'contracts' ? styles.tabActive : styles.tab} onClick={() => setActiveTab('contracts')}>Договоры</button> : null}
          {canViewOrders ? <button type="button" role="tab" aria-selected={activeTab === 'orders'} className={activeTab === 'orders' ? styles.tabActive : styles.tab} onClick={() => setActiveTab('orders')}>Приказы</button> : null}
          {canViewHistory ? <button type="button" role="tab" aria-selected={activeTab === 'history'} className={activeTab === 'history' ? styles.tabActive : styles.tab} onClick={() => setActiveTab('history')}>История</button> : null}
          {canViewAbsences ? <button type="button" role="tab" aria-selected={activeTab === 'absences'} className={activeTab === 'absences' ? styles.tabActive : styles.tab} onClick={() => setActiveTab('absences')}>Отсутствия</button> : null}
          {canViewSickLeaves ? <button type="button" role="tab" aria-selected={activeTab === 'sick-leaves'} className={activeTab === 'sick-leaves' ? styles.tabActive : styles.tab} onClick={() => setActiveTab('sick-leaves')}>Больничные</button> : null}
          {canViewVacations ? <button type="button" role="tab" aria-selected={activeTab === 'vacations'} className={activeTab === 'vacations' ? styles.tabActive : styles.tab} onClick={() => setActiveTab('vacations')}>Отпускные</button> : null}
          {canViewBenefits ? <button type="button" role="tab" aria-selected={activeTab === 'benefits'} className={activeTab === 'benefits' ? styles.tabActive : styles.tab} onClick={() => setActiveTab('benefits')}>Пособия</button> : null}
          {canViewSeverance ? <button type="button" role="tab" aria-selected={activeTab === 'severance'} className={activeTab === 'severance' ? styles.tabActive : styles.tab} onClick={() => setActiveTab('severance')}>Увольнение</button> : null}
          {canViewEnforcement ? <button type="button" role="tab" aria-selected={activeTab === 'enforcement'} className={activeTab === 'enforcement' ? styles.tabActive : styles.tab} onClick={() => setActiveTab('enforcement')}>Удержания</button> : null}
          {canViewProfile ? <button type="button" role="tab" aria-selected={activeTab === 'profile'} className={activeTab === 'profile' ? styles.tabActive : styles.tab} onClick={() => setActiveTab('profile')}>Анкета</button> : null}
        </div>
      ) : null}

      {activeTab === 'documents' ? (
        <SectionCard title="Документы сотрудника" qa="employee-documents-card">
          <EmployeeDocumentsPanel employeeId={employee.id} />
        </SectionCard>
      ) : activeTab === 'contracts' ? (
        <SectionCard title="Договоры" qa="employee-contracts-card">
          <EmploymentContractsPanel employeeId={employee.id} />
        </SectionCard>
      ) : activeTab === 'orders' ? (
        <SectionCard title="Приказы" qa="employee-orders-card">
          <HrOrdersPanel employeeId={employee.id} />
        </SectionCard>
      ) : activeTab === 'history' ? (
        <SectionCard title="Кадровая история" qa="employee-hr-history-card">
          <EmployeeHistoryPanel employeeId={employee.id} />
        </SectionCard>
      ) : activeTab === 'absences' ? (
        <SectionCard title="Отсутствия" qa="employee-absences-card">
          <EmployeeAbsencesPanel employeeId={employee.id} />
        </SectionCard>
      ) : activeTab === 'sick-leaves' ? (
        <SectionCard title="Больничные" qa="employee-sick-leaves-card">
          <SickLeavesPanel employeeId={employee.id} />
        </SectionCard>
      ) : activeTab === 'vacations' ? (
        <SectionCard title="Отпускные" qa="employee-vacations-card">
          <VacationsPanel employeeId={employee.id} />
        </SectionCard>
      ) : activeTab === 'benefits' ? (
        <SectionCard title="Пособия" qa="employee-benefits-card">
          <BenefitsPanel employeeId={employee.id} />
        </SectionCard>
      ) : activeTab === 'severance' ? (
        <SectionCard title="Расчёт при увольнении" qa="employee-severance-card">
          <SeverancePanel employeeId={employee.id} />
        </SectionCard>
      ) : activeTab === 'enforcement' ? (
        <SectionCard title="Удержания по исполнительным документам" qa="employee-enforcement-card">
          <EnforcementPanel employeeId={employee.id} />
        </SectionCard>
      ) : activeTab === 'profile' ? (
        <SectionCard title="Анкета сотрудника" qa="employee-profile-card">
          <EmployeeProfilePanel employeeId={employee.id} />
        </SectionCard>
      ) : (
      <div className={styles.cards}>
        <SectionCard title="Личные данные" qa="employee-personal-card">
          <div className={styles.fieldsGrid}>
            <Field label="ФИО">{employee.fullName}</Field>
            <Field label="Дата рождения">{optionalDate(employee.birthDate)}</Field>
            <Field label="Телефон">{optional(employee.phone)}</Field>
            <Field label="Email">{optional(employee.email)}</Field>
            <Field label="Адрес">{optional(employee.address)}</Field>
          </div>
        </SectionCard>

        <SectionCard title="Работа" qa="employee-work-card">
          <div className={styles.fieldsGrid}>
            <Field label="Должность">{employee.position}</Field>
            <Field label="Подразделение">{optional(employee.departmentName)}</Field>
            <Field label="Руководитель">{optional(employee.managerName)}</Field>
            <Field label="Дата приёма">{formatDateRu(employee.hireDate)}</Field>
            <Field label="Испытательный срок">
              {optionalDate(employee.probationEndDate)}
            </Field>
            <Field label="Тип занятости">{optional(employee.employmentType)}</Field>
            <Field label="График">{optional(employee.schedule)}</Field>
            <Field label="Статус">
              <StatusLabel theme={STATUS_THEMES[employee.status]}>
                {EMPLOYEE_STATUS_LABEL[employee.status]}
              </StatusLabel>
            </Field>
            {terminated ? (
              <Field label="Дата увольнения">
                {optionalDate(employee.terminationDate)}
              </Field>
            ) : null}
          </div>
        </SectionCard>

        <SectionCard title="Оплата труда" qa="employee-payroll-card">
          <div className={styles.payRows}>
            <div className={styles.payRow}>
              <span className={styles.fieldLabel}>Оклад (гросс)</span>
              <span className={`${styles.payValue} ${styles.monospace}`}>
                {formatKopecks(employee.salary, employee.currency)}
              </span>
            </div>
            <div className={styles.payRow}>
              <span className={styles.fieldLabel}>Оклад для расчёта ФОТ</span>
              <span className={`${styles.payValue} ${styles.monospace}`} data-qa="employee-payroll-salary-source">
                {activeMainContract
                  ? `${formatKopecks(asKopecks(activeMainContract.salaryKopecks), employee.currency)} · основной договор`
                  : `${formatKopecks(employee.salary, employee.currency)} · карточка сотрудника`}
              </span>
            </div>
            {salaryMismatch && activeMainContract ? (
              <div className={styles.warningNotice} role="status" data-qa="employee-salary-mismatch">
                <span className={styles.warningTitle}>Оклад карточки и основного договора отличаются</span>
                <span>
                  Для расчёта ФОТ используется оклад основного договора{' '}
                  {formatKopecks(asKopecks(activeMainContract.salaryKopecks), employee.currency)}.
                  Измените оклад в карточке сотрудника и сохраните — основной договор синхронизируется.
                </span>
              </div>
            ) : null}
            <div className={styles.payRow}>
              <span className={styles.fieldLabel}>Валюта</span>
              <span className={styles.payValue}>{employee.currency}</span>
            </div>
            <div className={styles.payRow}>
              <span className={styles.fieldLabel}>День выплаты</span>
              <span className={styles.payValue}>{employee.paymentDay}</span>
            </div>
            <div className={styles.payRow}>
              <span className={styles.fieldLabel}>Периодичность</span>
              <span className={styles.payValue} data-qa="employee-payout-frequency">
                {PAYOUT_FREQUENCY_LABEL[employee.payoutFrequency ?? 'monthly']}
              </span>
            </div>
            <div className={styles.payRow}>
              <span className={styles.fieldLabel}>График выплат</span>
              <span className={styles.payValue}>
                {employee.payoutFrequency === 'twice_monthly'
                  ? `${employee.paymentDay} и ${employee.paymentDay2 ?? '—'} число`
                  : employee.payoutFrequency === 'weekly'
                    ? `день недели ${employee.paymentWeekday ?? '—'} (1=пн … 7=вс)`
                    : `${employee.paymentDay} число`}
              </span>
            </div>
            <div className={styles.payRow}>
              <span className={styles.fieldLabel}>Плательщик НДФЛ</span>
              <span className={styles.payValue} data-qa="employee-ndfl-payer">
                {NDFL_PAYER_LABEL[employee.ndflPayer ?? 'company']}
              </span>
            </div>
          </div>
          <a
            className={styles.payrollLink}
            href={`#/payroll?employeeId=${employee.id}`}
            data-qa="employee-payroll-link"
          >
            Начисления сотрудника
          </a>
        </SectionCard>

        {canViewStaffUnit ? (
          <SectionCard title="Штатная единица" qa="employee-staff-unit-card">
            {staffUnitsQuery.isLoading ? (
              <Text color="secondary">Загрузка…</Text>
            ) : (staffUnitsQuery.data ?? []).length === 0 ? (
              <Text color="secondary" qa="employee-staff-unit-empty">Штатная единица не назначена.</Text>
            ) : (
              <div className={styles.payRows}>
                {(staffUnitsQuery.data ?? []).map((unit) => (
                  <div key={unit.id} className={styles.payRow} data-qa={`employee-staff-unit-${unit.id}`}>
                    <span className={styles.fieldLabel}>{unit.positionName ?? 'Должность'}</span>
                    <span className={styles.payValue}>
                      {unit.rate} ставки · {formatKopecks(asKopecks(unit.salaryKopecks), employee.currency)} · с {formatDateRu(unit.startDate)}
                      {unit.endDate ? ` по ${formatDateRu(unit.endDate)}` : ''}
                    </span>
                  </div>
                ))}
              </div>
            )}
          </SectionCard>
        ) : null}

        <SectionCard title="История" className={styles.historyCard} qa="employee-history-card">
          {!isAdmin ? (
            <Text color="secondary" qa="employee-history-restricted">
              История изменений доступна только администратору.
            </Text>
          ) : auditQuery.isLoading ? (
            <TableSkeleton rows={4} columns={3} label="Загрузка истории сотрудника" />
          ) : auditQuery.isError ? (
            <div className={styles.historyState}>
              <Text color="danger">
                {auditQuery.error instanceof Error
                  ? auditQuery.error.message
                  : 'Не удалось загрузить историю.'}
              </Text>
              <Button view="outlined" size="s" onClick={() => void auditQuery.refetch()}>
                Повторить
              </Button>
            </div>
          ) : !auditQuery.data || auditQuery.data.items.length === 0 ? (
            <Text color="secondary">Изменений пока нет</Text>
          ) : (
            <ul className={styles.historyList} aria-label="История изменений сотрудника">
              {auditQuery.data.items.map((log) => (
                <li key={log.id} className={styles.historyItem}>
                  <div className={styles.historyHead}>
                    <Label size="xs" theme={AUDIT_ACTION_THEMES[log.action]}>
                      {AUDIT_ACTION_LABELS[log.action] ?? log.action}
                    </Label>
                    <time dateTime={log.createdAt.replace(' ', 'T')}>
                      {formatDateTimeRu(log.createdAt)}
                    </time>
                  </div>
                  <span className={styles.historySummary}>{summarizeChanges(log)}</span>
                  <span className={styles.historyUser}>
                    {log.userName?.trim() || (log.userId ? `Пользователь #${log.userId}` : 'Система')}
                  </span>
                </li>
              ))}
            </ul>
          )}
        </SectionCard>
      </div>
      )}

      <EmployeeFormModal
        open={editing}
        employee={employee}
        onClose={() => setEditing(false)}
      />

      <ConfirmDialog
        open={terminating}
        title="Уволить сотрудника?"
        message={
          <>
            Сотрудник <b>{employee.fullName}</b> будет уволен на текущую дату. Действие
            необратимо: начисления за закрытые периоды останутся в истории.
          </>
        }
        confirmLabel="Уволить"
        danger
        loading={terminateMutation.isPending}
        onConfirm={handleTerminate}
        onClose={() => setTerminating(false)}
      />

      <ConfirmDialog
        open={deleting}
        title="Удалить сотрудника?"
        message={
          <>
            Карточка <b>{employee.fullName}</b> будет удалена. Если есть начисления, удаление
            будет отклонено.
          </>
        }
        confirmLabel="Удалить"
        danger
        loading={deleteMutation.isPending}
        onConfirm={handleDelete}
        onClose={() => setDeleting(false)}
      />
    </div>
  );
}

function BackLink() {
  return (
    <div>
      <Button view="flat" onClick={() => navigate('employees')} aria-label="Назад к сотрудникам">
        <Button.Icon>
          <ArrowLeft width={16} height={16} aria-hidden />
        </Button.Icon>
        К сотрудникам
      </Button>
    </div>
  );
}
