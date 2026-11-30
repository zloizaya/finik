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
import { Button, Table, Text } from '@gravity-ui/uikit';
import type { TableColumnConfig } from '@gravity-ui/uikit';
import { ArrowLeft, Pencil, TrashBin } from '@gravity-ui/icons';
import type {
  PurchaseRequestApproval,
  PurchaseRequestItem,
} from '../../entities/purchase-request';
import {
  PURCHASE_APPROVAL_STATUS_LABELS,
  PURCHASE_APPROVAL_STATUS_THEMES,
  PURCHASE_PRIORITY_LABELS,
  PURCHASE_PRIORITY_THEMES,
  PURCHASE_REQUEST_STATUS_THEMES,
} from '../../entities/purchase-request';
import {
  useCancelPurchaseRequestMutation,
  useDeletePurchaseRequestMutation,
  usePurchaseRequestQuery,
} from '../../features/purchase-requests/api/purchase-request-api';
import { PurchaseRequestDecideDialog } from '../../features/purchase-requests/ui/purchase-request-decide-dialog';
import { PurchaseRequestFormModal } from '../../features/purchase-requests/ui/purchase-request-form-modal';
import { useAuthStore } from '../../features/auth/model/auth-store';
import { currentPurchaseRequestId, navigate } from '../../app/router';
import { formatDateRu } from '../../shared/lib/date';
import { formatKopecks } from '../../shared/lib/money';
import { PERMISSIONS, usePermission } from '../../shared/lib/permissions';
import { notifyError, notifySuccess } from '../../shared/lib/toasts';
import {
  ConfirmDialog,
  ContentCard,
  EmptyState,
  ErrorState,
  PageHeader,
  SectionLoader,
} from '../../shared/ui';
import {
  DataCard,
  DataCardList,
  DataCardRow,
  NumberCell,
  StatusLabel,
  TwoLineCell,
} from '../../shared/ui/data-table';
import tableStyles from '../../shared/ui/data-table.module.css';
import styles from './purchase-request-detail-page.module.css';

function Field({ label, children }: { label: string; children: ReactNode }) {
  if (children === null || children === undefined || children === '') return null;
  return (
    <div className={styles.field}>
      <span className={styles.fieldLabel}>{label}</span>
      <span className={styles.fieldValue}>{children}</span>
    </div>
  );
}

function approvalText(approval: PurchaseRequestApproval): string {
  const parts: string[] = [];
  if (approval.decidedByName !== null) parts.push(approval.decidedByName);
  if (approval.decidedAt !== null) parts.push(formatDateRu(approval.decidedAt));
  return parts.join(' · ');
}

function vatLabel(rate: number | null): string {
  return rate === null ? 'Без НДС' : `${rate}%`;
}

export function PurchaseRequestDetailPage() {
  const [, setTick] = useState(0);
  const [decideOpen, setDecideOpen] = useState(false);
  const [cancelOpen, setCancelOpen] = useState(false);
  const [editOpen, setEditOpen] = useState(false);
  const [deleteOpen, setDeleteOpen] = useState(false);

  const canApprove = usePermission(PERMISSIONS.purchaseRequestApprove);
  const canReject = usePermission(PERMISSIONS.purchaseRequestReject);
  const canDecideByPermission = canApprove || canReject;
  const canCancelByPermission = usePermission(PERMISSIONS.purchaseRequestCancel);
  const canUpdate = usePermission(PERMISSIONS.purchaseRequestUpdate);
  const canDelete = usePermission(PERMISSIONS.purchaseRequestDelete);

  useEffect(() => {
    const onHashChange = () => setTick((value) => value + 1);
    window.addEventListener('hashchange', onHashChange);
    return () => window.removeEventListener('hashchange', onHashChange);
  }, []);

  const id = currentPurchaseRequestId();
  const requestQuery = usePurchaseRequestQuery(id);
  const cancelMutation = useCancelPurchaseRequestMutation();
  const deleteMutation = useDeletePurchaseRequestMutation();
  const userId = useAuthStore((state) => state.userId);
  const isAdmin = useAuthStore((state) => state.roles.includes('admin'));

  if (id === null) {
    return (
      <div className={styles.page} data-qa="purchase-request-detail">
        <ErrorState
          message="Заявка не найдена в адресе"
          onRetry={() => navigate('purchase-requests')}
        />
      </div>
    );
  }

  if (requestQuery.isLoading) {
    return (
      <div className={styles.page} data-qa="purchase-request-detail">
        <SectionLoader label="Загрузка заявки на закупку" />
      </div>
    );
  }

  if (requestQuery.isError || !requestQuery.data) {
    return (
      <div className={styles.page} data-qa="purchase-request-detail">
        <ErrorState
          message="Не удалось загрузить заявку. Проверьте соединение и повторите попытку."
          onRetry={() => void requestQuery.refetch()}
        />
        <div>
          <Button view="outlined" onClick={() => navigate('purchase-requests')}>
            К списку заявок
          </Button>
        </div>
      </div>
    );
  }

  const request = requestQuery.data;
  const isOwn = request.requestedByUserId !== null && String(request.requestedByUserId) === userId;
  const hasDecisions = request.approvals.some((approval) => approval.status !== 'pending');
  const canDecide = request.status === 'new' && !isOwn && canDecideByPermission;
  const canCancel = canCancelByPermission && (request.status === 'new' || request.status === 'approved');
  const canChange = request.status === 'new' && !hasDecisions && (isOwn || isAdmin);
  const canEdit = canChange && canUpdate;
  const canRemove = canChange && canDelete;
  const approvalStepsTotal = request.approvalStepsTotal ?? request.approvals.length;
  const currentApprovalStep = request.currentApprovalStep ?? null;

  const deleteRequest = async () => {
    try {
      await deleteMutation.mutateAsync(request.id);
      notifySuccess('Заявка удалена', request.number);
      setDeleteOpen(false);
      navigate('purchase-requests');
    } catch (error) {
      notifyError(
        'Не удалось удалить заявку',
        error instanceof Error ? error.message : 'Не удалось выполнить операцию.',
      );
    }
  };

  const cancelRequest = async () => {
    try {
      await cancelMutation.mutateAsync(request.id);
      notifySuccess('Заявка отменена', request.number);
      setCancelOpen(false);
    } catch (error) {
      notifyError(
        'Не удалось отменить заявку',
        error instanceof Error ? error.message : 'Не удалось выполнить операцию.',
      );
    }
  };

  const itemColumns: TableColumnConfig<PurchaseRequestItem>[] = [
    {
      id: 'product',
      name: 'Товар',
      width: '36%',
      template: (item) => (
        <TwoLineCell
          primary={item.productName ?? 'Товар удалён'}
          secondary={item.productSku ?? undefined}
        />
      ),
    },
    {
      id: 'quantity',
      name: 'Количество',
      align: 'end',
      width: '12%',
      template: (item) => <NumberCell value={String(item.quantity)} unit={item.unit} />,
    },
    {
      id: 'price',
      name: 'Оценка цены',
      align: 'end',
      width: '16%',
      template: (item) => <NumberCell value={formatKopecks(item.estimatedUnitPrice)} />,
    },
    {
      id: 'vat',
      name: 'НДС',
      align: 'end',
      width: '10%',
      template: (item) => vatLabel(item.vatRate),
    },
    {
      id: 'total',
      name: 'Сумма',
      align: 'end',
      width: '14%',
      template: (item) => <NumberCell value={formatKopecks(item.totalAmount, request.currency)} />,
    },
    {
      id: 'procurement',
      name: 'Закуплено / остаток',
      align: 'end',
      width: '12%',
      template: (item) => `${item.procuredQuantity} / ${item.remainingQuantity}`,
    },
  ];

  return (
    <div className={styles.page} data-qa="purchase-request-detail">
      <PageHeader
        title={`Заявка ${request.number}`}
        subtitle={`Создана ${formatDateRu(request.createdAt)} · ${request.requestedByName ?? 'Автор не указан'}`}
        actions={
          <div className={styles.headerActions}>
            <Button
              view="flat"
              onClick={() => navigate('purchase-requests')}
              aria-label="Назад к заявкам"
            >
              <Button.Icon>
                <ArrowLeft width={16} height={16} aria-hidden />
              </Button.Icon>
              К списку
            </Button>
            {canEdit ? (
              <Button
                view="outlined"
                onClick={() => setEditOpen(true)}
                qa="purchase-request-edit-button"
              >
                <Button.Icon>
                  <Pencil width={16} height={16} aria-hidden />
                </Button.Icon>
                Изменить
              </Button>
            ) : null}
            {canDecide ? (
              <Button
                view="action"
                onClick={() => setDecideOpen(true)}
                qa="purchase-request-decide-button"
              >
                Согласовать / отклонить
              </Button>
            ) : null}
            {canCancel ? (
              <Button
                view="outlined-danger"
                onClick={() => setCancelOpen(true)}
                qa="purchase-request-cancel-button"
              >
                Отменить
              </Button>
            ) : null}
            {canRemove ? (
              <Button
                view="outlined-danger"
                onClick={() => setDeleteOpen(true)}
                qa="purchase-request-delete-button"
              >
                <Button.Icon>
                  <TrashBin width={16} height={16} aria-hidden />
                </Button.Icon>
                Удалить
              </Button>
            ) : null}
          </div>
        }
      />

      <div className={styles.badges}>
        <StatusLabel theme={PURCHASE_REQUEST_STATUS_THEMES[request.status]}>
          {request.statusLabel}
        </StatusLabel>
        <StatusLabel theme={PURCHASE_PRIORITY_THEMES[request.priority]}>
          {PURCHASE_PRIORITY_LABELS[request.priority]}
        </StatusLabel>
        <span className={styles.total}>{formatKopecks(request.totalAmount, request.currency)}</span>
      </div>

      <ContentCard className={styles.summaryCard} ariaLabel="Реквизиты заявки">
        <div className={styles.summaryGrid}>
          <Field label="Автор">{request.requestedByName ?? '—'}</Field>
          <Field label="Подразделение">{request.departmentName}</Field>
          <Field label="Проект">{request.projectName}</Field>
          <Field label="Создана">{formatDateRu(request.createdAt)}</Field>
          <Field label="Решение">
            {request.decidedByName
              ? `${request.decidedByName}${request.decidedAt ? ` · ${formatDateRu(request.decidedAt)}` : ''}`
              : null}
          </Field>
          <Field label="Согласование">
            {currentApprovalStep !== null
              ? `Шаг ${currentApprovalStep} из ${approvalStepsTotal}`
              : null}
          </Field>
          <Field label="Текущий согласующий">
            {request.currentApproverPermission
              ? `Пользователь с правом ${request.currentApproverPermission}`
              : null}
          </Field>
          <Field label="Обоснование">{request.justification}</Field>
        </div>
      </ContentCard>

      <ContentCard className={styles.sectionCard} ariaLabel="Позиции заявки">
        <Text variant="subheader-2" as="h2" className={styles.sectionTitle}>
          Позиции
        </Text>
        {request.items.length === 0 ? (
          <EmptyState title="Позиций нет" description="В заявке не осталось позиций" />
        ) : (
          <>
            <div className={tableStyles.tableOnly}>
              <Table
                columns={itemColumns}
                data={request.items}
                getRowId={(item) => String(item.id)}
                width="max"
                qa="purchase-request-items-table"
                aria-label="Позиции заявки на закупку"
              />
            </div>
            <DataCardList label="Позиции заявки" busy={requestQuery.isFetching}>
              {request.items.map((item) => (
                <DataCard
                  key={item.id}
                  title={item.productName ?? 'Товар удалён'}
                  subtitle={item.productSku ?? undefined}
                  badge={<StatusLabel theme="normal">{item.unit}</StatusLabel>}
                  ariaLabel={`Позиция ${item.productName ?? item.id}`}
                >
                  <DataCardRow label="Количество">
                    <NumberCell value={String(item.quantity)} unit={item.unit} />
                  </DataCardRow>
                  <DataCardRow label="Оценка цены">
                    {formatKopecks(item.estimatedUnitPrice)}
                  </DataCardRow>
                  <DataCardRow label="НДС">{vatLabel(item.vatRate)}</DataCardRow>
                  <DataCardRow label="Сумма">
                    {formatKopecks(item.totalAmount, request.currency)}
                  </DataCardRow>
                  <DataCardRow label="Закуплено / остаток">
                    {item.procuredQuantity} / {item.remainingQuantity}
                  </DataCardRow>
                  {item.note ? <DataCardRow label="Примечание">{item.note}</DataCardRow> : null}
                </DataCard>
              ))}
            </DataCardList>
          </>
        )}
      </ContentCard>

      <ContentCard className={styles.sectionCard} ariaLabel="История согласования">
        <Text variant="subheader-2" as="h2" className={styles.sectionTitle}>
          История и согласование
        </Text>
        <ol className={styles.timeline}>
          <li className={styles.timelineItem}>
            <span className={styles.timelineDot} aria-hidden />
            <div>
              <div className={styles.timelineTitle}>Заявка создана</div>
              <div className={styles.timelineMeta}>
                {formatDateRu(request.createdAt)} · {request.requestedByName ?? 'Автор не указан'}
              </div>
            </div>
          </li>
          {request.approvals.map((approval) => (
            <li key={approval.id} className={styles.timelineItem}>
              <span className={styles.timelineDot} aria-hidden />
              <div>
                <div className={styles.timelineTitle}>
                  <StatusLabel theme={PURCHASE_APPROVAL_STATUS_THEMES[approval.status]}>
                    {PURCHASE_APPROVAL_STATUS_LABELS[approval.status]}
                  </StatusLabel>
                  <span className={styles.timelineMeta}>
                    {' '}Шаг {approval.step}
                    {approvalStepsTotal > 0 ? ` из ${approvalStepsTotal}` : ''}
                  </span>
                </div>
                <div className={styles.timelineMeta}>
                  {[approvalText(approval), approval.comment].filter(Boolean).join(' · ')}
                </div>
              </div>
            </li>
          ))}
        </ol>
        {request.approvals.length === 0 ? (
          <Text color="secondary">Строк согласования нет</Text>
        ) : null}
      </ContentCard>

      {decideOpen && canDecide ? (
        <PurchaseRequestDecideDialog
          request={request}
          canApprove={canApprove}
          canReject={canReject}
          onClose={() => setDecideOpen(false)}
        />
      ) : null}

      {editOpen && canEdit ? (
        <PurchaseRequestFormModal
          open
          request={request}
          onClose={() => setEditOpen(false)}
          onUpdated={() => setEditOpen(false)}
        />
      ) : null}

      <ConfirmDialog
        open={deleteOpen}
        title="Удалить заявку?"
        message={
          <>
            Заявка <b>{request.number}</b> будет удалена вместе с позициями и
            историей согласования. Это действие нельзя отменить.
          </>
        }
        confirmLabel="Удалить заявку"
        danger
        loading={deleteMutation.isPending}
        onConfirm={() => void deleteRequest()}
        onClose={() => setDeleteOpen(false)}
      />

      <ConfirmDialog
        open={cancelOpen}
        title="Отменить заявку?"
        message={
          <>
            Заявка <b>{request.number}</b> будет переведена в статус «Отменена».
            {request.totalAmount > 0
              ? ` Сумма ${formatKopecks(request.totalAmount, request.currency)} останется в истории.`
              : ''}
          </>
        }
        confirmLabel="Отменить заявку"
        danger
        loading={cancelMutation.isPending}
        onConfirm={() => void cancelRequest()}
        onClose={() => setCancelOpen(false)}
      />
    </div>
  );
}
