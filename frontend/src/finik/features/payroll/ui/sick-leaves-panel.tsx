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
import { Button, Select } from '@gravity-ui/uikit';
import { Dialog } from '@/finik/shared/ui/app-dialog';
import { Check, CircleInfo, Pencil, Plus, TrashBin, Xmark } from '@gravity-ui/icons';
import { navigateToEditSickLeave, navigateToNewSickLeave } from '../../../app/router';
import { ApiError } from '../../../shared/api/http-client';
import { errorToMessage } from '../../../shared/lib/form';
import { PERMISSIONS, usePermission } from '../../../shared/lib/permissions';
import { notifyError, notifySuccess } from '../../../shared/lib/toasts';
import { formatDateRu } from '../../../shared/lib/date';
import { formatKopecks } from '../../../shared/lib/money';
import {
  ConfirmDialog,
  DataPagination,
  ErrorState,
} from '../../../shared/ui';
import { TableSkeleton } from '../../../shared/ui/data-table';
import {
  useAllEmployeesQuery,
  useApproveSickLeaveMutation,
  useCancelSickLeaveMutation,
  useDeleteSickLeaveMutation,
  usePayrollSickLeavesQuery,
} from '../api/payroll-api';
import {
  SICK_LEAVE_CAUSE_LABEL,
  type SickLeave,
  type SickLeaveBreakdown,
  type SickLeaveCause,
  type SickLeaveStatus,
} from '../../../entities/payroll';
import { humanizePayrollWarnings } from '../lib/payroll-warnings';
import { PayrollBadge, PayrollEmptyState } from './payroll-ui';
import { SickLeaveResultView, type SickLeaveResultData } from './sick-leave-result';
import styles from './sick-leaves.module.css';

const STATUS_OPTIONS = [
  { value: 'all', content: 'Все статусы' },
  { value: 'draft', content: 'Черновик' },
  { value: 'approved', content: 'Утверждён' },
  { value: 'cancelled', content: 'Отменён' },
];

const CAUSE_OPTIONS = [
  { value: 'general_illness', content: SICK_LEAVE_CAUSE_LABEL.general_illness },
  { value: 'work_injury', content: SICK_LEAVE_CAUSE_LABEL.work_injury },
  { value: 'childcare', content: SICK_LEAVE_CAUSE_LABEL.childcare },
  { value: 'other', content: SICK_LEAVE_CAUSE_LABEL.other },
];

const CAUSE_FILTER_OPTIONS = [{ value: 'all', content: 'Все причины' }, ...CAUSE_OPTIONS];

function errorMessage(error: unknown): string {
  if (error instanceof ApiError) return error.message;
  return errorToMessage(error);
}

export interface SickLeaveBreakdownSummaryProps {
  breakdown: SickLeaveBreakdown | null;
  currency?: string;
  employerAmount?: number | null;
  sfrAmount?: number | null;
  grossAmount?: number | null;
  ndfl?: number | null;
  ndflEmployer?: number | null;
  ndflSfr?: number | null;
  contributions?: number | null;
  netAmount?: number | null;
  netSfrAmount?: number | null;
  totalNetAmount?: number | null;
  warnings?: string[];
}

/** Детали расчёта больничного: KPI, детали, месяцы, замечания и пояснение по СФР. */
export function SickLeaveBreakdownSummary({
  breakdown,
  currency = 'RUB',
  employerAmount,
  sfrAmount,
  grossAmount,
  ndfl,
  ndflEmployer,
  ndflSfr,
  contributions,
  netAmount,
  netSfrAmount,
  totalNetAmount,
  warnings,
}: SickLeaveBreakdownSummaryProps) {
  const result: SickLeaveResultData = {
    currency,
    employerAmount,
    sfrAmount,
    grossAmount,
    ndfl,
    ndflEmployer,
    ndflSfr,
    contributions,
    netAmount,
    netSfrAmount,
    totalNetAmount,
    breakdown,
    warnings: warnings ?? [],
  };
  return <SickLeaveResultView result={result} />;
}

/** Детали больничного листа с разбивкой расчёта. */
export function SickLeaveDetailsModal({
  open,
  sickLeave,
  onClose,
}: {
  open: boolean;
  sickLeave: SickLeave | null;
  onClose: () => void;
}) {
  return (
    <Dialog open={open} onClose={onClose} size="l" qa="sick-leave-details-dialog">
      <Dialog.Header caption="Детали больничного листа" />
      <Dialog.Body>
        {sickLeave ? (
          <div className={styles.formStack}>
            <div className={styles.modalSummary}>
              <div className={styles.field}>
                <span className={styles.label}>Сотрудник</span>
                <span>{sickLeave.employeeName}</span>
              </div>
              <div className={styles.field}>
                <span className={styles.label}>Больничный</span>
                <span>{sickLeave.certificateNumber}</span>
              </div>
              <div className={styles.field}>
                <span className={styles.label}>Статус</span>
                <span>
                  <PayrollBadge
                    tone={sickLeave.status === 'approved' ? 'success' : sickLeave.status === 'draft' ? 'info' : 'neutral'}
                  >
                    {sickLeave.statusLabel}
                  </PayrollBadge>
                </span>
              </div>
              <div className={styles.field}>
                <span className={styles.label}>Период</span>
                <span>
                  {formatDateRu(sickLeave.startDate)} — {formatDateRu(sickLeave.endDate)}
                </span>
              </div>
              <div className={styles.field}>
                <span className={styles.label}>Причина</span>
                <span>{sickLeave.causeLabel}</span>
              </div>
              <div className={styles.field}>
                <span className={styles.label}>Дата выдачи</span>
                <span>{formatDateRu(sickLeave.issueDate)}</span>
              </div>
            </div>
            <SickLeaveBreakdownSummary
              breakdown={sickLeave.breakdown}
              currency="RUB"
              employerAmount={sickLeave.employerAmount}
              sfrAmount={sickLeave.sfrAmount}
              grossAmount={sickLeave.grossAmount}
              ndfl={sickLeave.ndfl}
              ndflEmployer={sickLeave.ndflEmployer}
              ndflSfr={sickLeave.ndflSfr}
              contributions={sickLeave.contributions}
              netAmount={sickLeave.netAmount}
              netSfrAmount={sickLeave.netSfrAmount}
              totalNetAmount={sickLeave.totalNetAmount}
              warnings={sickLeave.warnings}
            />
          </div>
        ) : null}
      </Dialog.Body>
      <Dialog.Footer
        onClickButtonCancel={onClose}
        textButtonCancel="Закрыть"
        propsButtonCancel={{ view: 'action' }}
      />
    </Dialog>
  );
}

/** Вкладка «Больничные» в ФОТ и блок в карточке сотрудника. */
export function SickLeavesPanel({ employeeId }: { employeeId?: number | null } = {}) {
  const fixedEmployeeId = employeeId ?? null;
  const canRead = usePermission(PERMISSIONS.payrollSickLeaveRead);
  const canCreate = usePermission(PERMISSIONS.payrollSickLeaveCreate);
  const canUpdate = usePermission(PERMISSIONS.payrollSickLeaveUpdate);
  const canDelete = usePermission(PERMISSIONS.payrollSickLeaveDelete);
  const canApprove = usePermission(PERMISSIONS.payrollSickLeaveApprove);
  const canCancel = usePermission(PERMISSIONS.payrollSickLeaveCancel);

  const [employeeFilter, setEmployeeFilter] = useState('all');
  const [statusFilter, setStatusFilter] = useState<'all' | SickLeaveStatus>('all');
  const [causeFilter, setCauseFilter] = useState<'all' | SickLeaveCause>('all');
  const [page, setPage] = useState(1);
  const [details, setDetails] = useState<SickLeave | null>(null);
  const [approving, setApproving] = useState<SickLeave | null>(null);
  const [cancelling, setCancelling] = useState<SickLeave | null>(null);
  const [deleting, setDeleting] = useState<SickLeave | null>(null);

  const employeesQuery = useAllEmployeesQuery(canCreate && fixedEmployeeId === null);
  const approveMutation = useApproveSickLeaveMutation();
  const cancelMutation = useCancelSickLeaveMutation();
  const deleteMutation = useDeleteSickLeaveMutation();

  const query = usePayrollSickLeavesQuery(
    {
      employeeId:
        fixedEmployeeId !== null
          ? fixedEmployeeId
          : employeeFilter === 'all'
            ? null
            : Number(employeeFilter),
      status: statusFilter === 'all' ? null : statusFilter,
      cause: causeFilter === 'all' ? null : causeFilter,
    },
    page,
    20,
    canRead,
  );

  const employeeOptions = [
    { value: 'all', content: 'Все сотрудники' },
    ...(employeesQuery.data ?? []).map((employee) => ({
      value: String(employee.id),
      content: `${employee.fullName} · ${employee.position}`,
    })),
  ];

  if (!canRead) {
    return (
      <PayrollEmptyState
        title="Недостаточно прав"
        description="Просмотр больничных доступен администратору и бухгалтеру."
        qa="sick-leaves-access-denied"
      />
    );
  }

  const runApprove = async (sickLeave: SickLeave): Promise<void> => {
    try {
      const approved = await approveMutation.mutateAsync(sickLeave.id);
      setApproving(null);
      const warnings = humanizePayrollWarnings(approved.warnings ?? []);
      notifySuccess(
        'Больничный утверждён',
        warnings.length > 0 ? warnings.join('; ') : sickLeave.employeeName,
      );
      if (warnings.length > 0) setDetails(approved);
    } catch (error) {
      setApproving(null);
      notifyError('Не удалось утвердить больничный', errorMessage(error));
    }
  };

  const runCancel = async (sickLeave: SickLeave): Promise<void> => {
    try {
      await cancelMutation.mutateAsync(sickLeave.id);
      setCancelling(null);
      notifySuccess('Больничный отменён', sickLeave.certificateNumber);
    } catch (error) {
      setCancelling(null);
      notifyError('Не удалось отменить больничный', errorMessage(error));
    }
  };

  const runDelete = async (sickLeave: SickLeave): Promise<void> => {
    try {
      await deleteMutation.mutateAsync(sickLeave.id);
      setDeleting(null);
      notifySuccess('Черновик удалён', sickLeave.certificateNumber);
    } catch (error) {
      setDeleting(null);
      notifyError('Не удалось удалить черновик', errorMessage(error));
    }
  };

  return (
    <div className={styles.panel} data-qa="sick-leaves-panel">
      <div className={styles.toolbar}>
        {fixedEmployeeId === null ? (
          <Select
            label="Сотрудник"
            width={260}
            filterable
            value={[employeeFilter]}
            options={employeeOptions}
            onUpdate={(value) => {
              setEmployeeFilter(value[0] ?? 'all');
              setPage(1);
            }}
            qa="sick-leaves-filter-employee"
          />
        ) : null}
        <Select
          label="Статус"
          width={180}
          value={[statusFilter]}
          options={STATUS_OPTIONS}
          onUpdate={(value) => {
            setStatusFilter((value[0] ?? 'all') as 'all' | SickLeaveStatus);
            setPage(1);
          }}
          qa="sick-leaves-filter-status"
        />
        <Select
          label="Причина"
          width={220}
          value={[causeFilter]}
          options={CAUSE_FILTER_OPTIONS}
          onUpdate={(value) => {
            setCauseFilter((value[0] ?? 'all') as 'all' | SickLeaveCause);
            setPage(1);
          }}
          qa="sick-leaves-filter-cause"
        />
        <span className={styles.spacer} />
        {canCreate ? (
          <Button
            view="action"
            onClick={() => navigateToNewSickLeave(fixedEmployeeId)}
            qa="sick-leave-create"
          >
            <Button.Icon>
              <Plus width={16} height={16} aria-hidden />
            </Button.Icon>
            Новый больничный
          </Button>
        ) : null}
      </div>

      {query.isLoading ? (
        <TableSkeleton rows={5} columns={6} label="Загрузка больничных" />
      ) : query.isError ? (
        <ErrorState
          message="Не удалось загрузить больничные. Проверьте соединение и повторите попытку."
          onRetry={() => void query.refetch()}
        />
      ) : !query.data || query.data.items.length === 0 ? (
        <PayrollEmptyState
          title="Больничных нет"
          description={
            fixedEmployeeId !== null
              ? 'У сотрудника пока нет больничных листов'
              : 'Создайте больничный лист, чтобы рассчитать пособие: первые дни оплачивает работодатель, остальные — СФР информационно'
          }
          action={
            canCreate ? (
              <Button view="action" onClick={() => navigateToNewSickLeave(fixedEmployeeId)}>
                <Button.Icon>
                  <Plus aria-hidden />
                </Button.Icon>
                Новый больничный
              </Button>
            ) : undefined
          }
          qa="sick-leaves-empty"
        />
      ) : (
        <>
          <div className={styles.tableScroll}>
            <table className={styles.table} data-qa="sick-leaves-table">
              <thead>
                <tr>
                  <th>Сотрудник</th>
                  <th>Период и причина</th>
                  <th>Статус</th>
                  <th className={styles.right}>Работодатель</th>
                  <th className={styles.right}>СФР (инфо)</th>
                  <th className={styles.right}>НДФЛ</th>
                  <th className={styles.right}>Взносы</th>
                  <th />
                </tr>
              </thead>
              <tbody>
                {query.data.items.map((sickLeave) => (
                  <tr key={sickLeave.id} data-qa={`sick-leave-row-${sickLeave.id}`}>
                    <td>
                      <div>{sickLeave.employeeName}</div>
                      <div className={styles.muted}>{sickLeave.certificateNumber}</div>
                    </td>
                    <td>
                      <div>
                        {formatDateRu(sickLeave.startDate)} — {formatDateRu(sickLeave.endDate)}
                      </div>
                      <div className={styles.muted}>{sickLeave.causeLabel}</div>
                    </td>
                    <td>
                      <PayrollBadge
                        tone={sickLeave.status === 'approved' ? 'success' : sickLeave.status === 'draft' ? 'info' : 'neutral'}
                      >
                        {sickLeave.statusLabel}
                      </PayrollBadge>
                    </td>
                    <td className={styles.right}>
                      {formatKopecks(sickLeave.employerAmount)}
                      <div className={styles.muted}>
                        к выплате {formatKopecks(sickLeave.netAmount)}
                      </div>
                    </td>
                    <td className={styles.right}>
                      <span className={styles.muted}>{formatKopecks(sickLeave.sfrAmount)}</span>
                    </td>
                    <td className={styles.right}>{formatKopecks(sickLeave.ndfl)}</td>
                    <td className={styles.right}>{formatKopecks(sickLeave.contributions)}</td>
                    <td>
                      <div className={styles.actions}>
                        <Button
                          view="flat"
                          size="s"
                          onClick={() => setDetails(sickLeave)}
                          aria-label={`Детали больничного ${sickLeave.certificateNumber}`}
                          qa={`sick-leave-details-${sickLeave.id}`}
                        >
                          <CircleInfo width={16} height={16} />
                        </Button>
                        {sickLeave.status === 'draft' && canUpdate ? (
                          <Button
                            view="flat"
                            size="s"
                            onClick={() => navigateToEditSickLeave(sickLeave.id)}
                            aria-label={`Изменить больничный ${sickLeave.certificateNumber}`}
                            qa={`sick-leave-edit-${sickLeave.id}`}
                          >
                            <Pencil width={16} height={16} aria-hidden />
                          </Button>
                        ) : null}
                        {sickLeave.status === 'draft' && canApprove ? (
                          <Button
                            view="flat"
                            size="s"
                            onClick={() => setApproving(sickLeave)}
                            aria-label={`Утвердить больничный ${sickLeave.certificateNumber}`}
                            qa={`sick-leave-approve-${sickLeave.id}`}
                          >
                            <Check width={16} height={16} />
                          </Button>
                        ) : null}
                        {sickLeave.status !== 'cancelled' && canCancel ? (
                          <Button
                            view="flat"
                            size="s"
                            onClick={() => setCancelling(sickLeave)}
                            aria-label={`Отменить больничный ${sickLeave.certificateNumber}`}
                          >
                            <Xmark width={16} height={16} />
                          </Button>
                        ) : null}
                        {sickLeave.status === 'draft' && canDelete ? (
                          <Button
                            view="flat"
                            size="s"
                            onClick={() => setDeleting(sickLeave)}
                            aria-label={`Удалить больничный ${sickLeave.certificateNumber}`}
                            qa={`sick-leave-delete-${sickLeave.id}`}
                          >
                            <TrashBin width={16} height={16} />
                          </Button>
                        ) : null}
                      </div>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
          <DataPagination page={query.data} onPageChange={(nextPage) => setPage(nextPage)} />
        </>
      )}

      <SickLeaveDetailsModal
        open={details !== null}
        sickLeave={details}
        onClose={() => setDetails(null)}
      />

      <ConfirmDialog
        open={approving !== null}
        title="Утвердить больничный?"
        message={
          <>
            Больничный <b>{approving?.certificateNumber}</b> ({approving?.employeeName}) будет
            утверждён. Если период пересекается с выплаченным начислением ФОТ, оно не будет
            пересчитано — появится предупреждение.
          </>
        }
        confirmLabel="Утвердить"
        loading={approveMutation.isPending}
        onConfirm={() => approving && void runApprove(approving)}
        onClose={() => setApproving(null)}
      />

      <ConfirmDialog
        open={cancelling !== null}
        title="Отменить больничный?"
        message={
          <>
            Больничный <b>{cancelling?.certificateNumber}</b> будет отменён. Утверждённый больничный,
            пересекающий выплаченное начисление, отменить нельзя.
          </>
        }
        confirmLabel="Отменить"
        danger
        loading={cancelMutation.isPending}
        onConfirm={() => cancelling && void runCancel(cancelling)}
        onClose={() => setCancelling(null)}
      />

      <ConfirmDialog
        open={deleting !== null}
        title="Удалить черновик?"
        message={
          <>
            Черновик <b>{deleting?.certificateNumber}</b> будет удалён безвозвратно.
          </>
        }
        confirmLabel="Удалить"
        danger
        loading={deleteMutation.isPending}
        onConfirm={() => deleting && void runDelete(deleting)}
        onClose={() => setDeleting(null)}
      />
    </div>
  );
}
