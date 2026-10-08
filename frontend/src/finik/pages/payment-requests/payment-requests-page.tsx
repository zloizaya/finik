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

import { useEffect, useMemo, useState } from 'react';
import {
  Button,
  DropdownMenu,
  Label,
  Select,
  Table,
} from '@gravity-ui/uikit';
import type { DropdownMenuItem, TableColumnConfig } from '@gravity-ui/uikit';
import {
  ArrowRotateRight,
  CircleCheck,
  CircleDollar,
  Eye,
  Pencil,
  Plus,
  TrashBin,
} from '@gravity-ui/icons';
import {
  PAYMENT_REQUEST_STATUS_LABELS,
  PAYMENT_REQUEST_STATUS_THEMES,
  type PaymentRequest,
  type PaymentRequestStatus,
} from '../../entities/payment-request';
import { formatKopecks } from '../../shared/lib/money';
import { formatDateRu } from '../../shared/lib/date';
import { notifyError, notifySuccess } from '../../shared/lib/toasts';
import {
  ConfirmDialog,
  ContentCard,
  DataPagination,
  EmptyState,
  ErrorState,
  FilterBar,
  PageHeader,
  SectionLoader,
} from '../../shared/ui';
import { usePageState } from '../../shared/lib/use-pagination';
import { isInteractiveRowClick } from '../../shared/lib/table';
import { useAllProjectsQuery } from '../../features/projects/api/projects-api';
import {
  useDeletePaymentRequestMutation,
  usePaymentRequestsQuery,
  useResendApprovalMutation,
  useSubmitPaymentRequestMutation,
  usePaymentRequestQuery,
} from '../../features/payment-requests/api/payment-request-api';
import { PaymentRequestFormModal } from '../../features/payment-requests/ui/payment-request-form-modal';
import { PaymentRequestDecideModal } from '../../features/payment-requests/ui/payment-request-decide-modal';
import { PaymentRequestPayModal } from '../../features/payment-requests/ui/payment-request-pay-modal';
import { PaymentRequestDetailModal } from '../../features/payment-requests/ui/payment-request-detail-modal';
import { TrafficLightBadge } from '../../features/payment-requests/ui/traffic-light-badge';
import styles from './payment-requests-page.module.css';

function RowActions({
  request,
  onView,
  onEdit,
  onDelete,
  onSubmit,
  onDecide,
  onPay,
  onResend,
}: {
  request: PaymentRequest;
  onView: (request: PaymentRequest) => void;
  onEdit: (request: PaymentRequest) => void;
  onDelete: (request: PaymentRequest) => void;
  onSubmit: (request: PaymentRequest) => void;
  onDecide: (request: PaymentRequest) => void;
  onPay: (request: PaymentRequest) => void;
  onResend: (request: PaymentRequest) => void;
}) {
  const items: DropdownMenuItem[] = [
    {
      action: () => onView(request),
      text: 'Просмотреть',
      iconStart: <Eye width={16} height={16} />,
    },
  ];
  if (request.status === 'draft') {
    items.push(
      {
        action: () => onSubmit(request),
        text: 'Отправить на согласование',
        iconStart: <CircleCheck width={16} height={16} />,
      },
      {
        action: () => onEdit(request),
        text: 'Изменить',
        iconStart: <Pencil width={16} height={16} />,
      },
      {
        action: () => onDelete(request),
        text: 'Удалить',
        theme: 'danger',
        iconStart: <TrashBin width={16} height={16} />,
      },
    );
  }
  if (request.status === 'pending') {
    items.push(
      {
        action: () => onDecide(request),
        text: 'Согласовать / отклонить',
        iconStart: <CircleCheck width={16} height={16} />,
      },
      {
        action: () => onResend(request),
        text: 'Повторно отправить ссылки',
        iconStart: <ArrowRotateRight width={16} height={16} />,
      },
    );
  }
  if (request.status === 'approved') {
    items.push({
      action: () => onPay(request),
      text: 'Оплатить',
      iconStart: <CircleDollar width={16} height={16} />,
    });
  }
  if (request.status === 'rejected') {
    items.push(
      {
        action: () => onEdit(request),
        text: 'Изменить',
        iconStart: <Pencil width={16} height={16} />,
      },
      {
        action: () => onDelete(request),
        text: 'Удалить',
        theme: 'danger',
        iconStart: <TrashBin width={16} height={16} />,
      },
    );
  }

  return <DropdownMenu aria-label={`Действия с заявкой ${request.number}`} items={items} />;
}

/** Заявки на оплату с «бюджетными светофорами» и согласованием. */
export function PaymentRequestsPage() {
  const [status, setStatus] = useState<PaymentRequestStatus | null>(null);
  const [projectFilter, setProjectFilter] = useState<number | null>(null);
  const [createOpen, setCreateOpen] = useState(false);
  const [editing, setEditing] = useState<PaymentRequest | null>(null);
  const [deleting, setDeleting] = useState<PaymentRequest | null>(null);
  const [submitting, setSubmitting] = useState<PaymentRequest | null>(null);
  const [deciding, setDeciding] = useState<PaymentRequest | null>(null);
  const [paying, setPaying] = useState<PaymentRequest | null>(null);
  const [viewing, setViewing] = useState<PaymentRequest | null>(null);
  const [resending, setResending] = useState<PaymentRequest | null>(null);
  const paging = usePageState();

  useEffect(() => {
    paging.reset();
  }, [status, projectFilter, paging.reset]);

  const requestsQuery = usePaymentRequestsQuery({
    status,
    projectId: projectFilter,
    ...paging.params,
  });
  const deleteMutation = useDeletePaymentRequestMutation();
  const submitMutation = useSubmitPaymentRequestMutation();
  const resendMutation = useResendApprovalMutation();
  const projectsQuery = useAllProjectsQuery();
  const detailQuery = usePaymentRequestQuery(viewing !== null ? viewing.id : null);

  const projectFilterOptions = useMemo(
    () => [
      { value: '', content: 'Все проекты' },
      ...(projectsQuery.data ?? []).map((project) => ({
        value: String(project.id),
        content: project.name,
      })),
    ],
    [projectsQuery.data],
  );

  const visible = requestsQuery.data?.items ?? [];

  const columns: TableColumnConfig<PaymentRequest>[] = [
    {
      id: 'number',
      name: 'Номер',
      template: (request) => <span className={styles.number}>{request.number}</span>,
    },
    {
      id: 'status',
      name: 'Статус',
      template: (request) => (
        <Label
          size="xs"
          theme={PAYMENT_REQUEST_STATUS_THEMES[request.status]}
          qa={`payment-request-status-${request.id}`}
        >
          {PAYMENT_REQUEST_STATUS_LABELS[request.status]}
        </Label>
      ),
    },
    {
      id: 'amount',
      name: 'Сумма',
      align: 'end',
      template: (request) => (
        <span className={styles.amount}>
          {formatKopecks(request.amount, request.currency)}
        </span>
      ),
    },
    { id: 'dueDate', name: 'Дата платежа', template: (request) => formatDateRu(request.dueDate) },
    {
      id: 'project',
      name: 'Проект',
      template: (request) => request.projectName ?? '—',
    },
    { id: 'wallet', name: 'Кошелёк', template: (request) => request.walletName ?? '—' },
    {
      id: 'counterparty',
      name: 'Контрагент',
      template: (request) => request.counterpartyName ?? '—',
    },
    { id: 'category', name: 'Категория', template: (request) => request.categoryName ?? '—' },
    {
      id: 'trafficLight',
      name: 'Светофор',
      template: (request) => <TrafficLightBadge trafficLight={request.trafficLight} />,
    },
    {
      id: 'actions',
      name: '',
      align: 'end',
      sticky: 'end',
      template: (request) => (
        <RowActions
          request={request}
          onView={setViewing}
          onEdit={setEditing}
          onDelete={setDeleting}
          onSubmit={setSubmitting}
          onDecide={setDeciding}
          onPay={setPaying}
          onResend={setResending}
        />
      ),
    },
  ];

  const handleDelete = () => {
    if (!deleting) return;
    const target = deleting;
    deleteMutation.mutate(target.id, {
      onSuccess: () => {
        notifySuccess('Заявка удалена', target.number);
        setDeleting(null);
      },
      onError: (error) => {
        notifyError('Не удалось удалить заявку', error.message);
        setDeleting(null);
      },
    });
  };

  const handleSubmit = () => {
    if (!submitting) return;
    const target = submitting;
    submitMutation.mutate(target.id, {
      onSuccess: () => {
        notifySuccess('Заявка отправлена на согласование', target.number);
        setSubmitting(null);
      },
      onError: (error) => {
        notifyError('Не удалось отправить заявку', error.message);
        setSubmitting(null);
      },
    });
  };

  const handleResend = () => {
    if (!resending) return;
    const target = resending;
    resendMutation.mutate({ id: target.id }, {
      onSuccess: (data) => {
        notifySuccess(
          'Ссылки-токены отправлены повторно',
          `Получателей: ${data.resent}`,
        );
        setResending(null);
      },
      onError: (error) => {
        notifyError('Не удалось отправить ссылки повторно', error.message);
        setResending(null);
      },
    });
  };

  const hasActiveFilters = status !== null || projectFilter !== null;

  let content: React.ReactNode;
  if (requestsQuery.isLoading) {
    content = <SectionLoader />;
  } else if (requestsQuery.isError) {
    content = (
      <ErrorState message={requestsQuery.error.message} onRetry={() => void requestsQuery.refetch()} />
    );
  } else if (visible.length === 0) {
    content = hasActiveFilters ? (
      <EmptyState title="Ничего не найдено" description="Попробуйте изменить фильтры" />
    ) : (
      <EmptyState
        title="Заявок пока нет"
        description="Создайте заявку на оплату с привязкой к бюджету"
        action={
          <Button view="action" onClick={() => setCreateOpen(true)}>
            <Plus width={16} height={16} aria-hidden />
            Новая заявка
          </Button>
        }
      />
    );
  } else {
    content = (
      <>
        <Table
          columns={columns}
          data={visible}
          onRowClick={(request, _index, event) => {
            // Клик по «…» всплывает до строки — иначе меню открывает карточку.
            if (!isInteractiveRowClick(event)) setViewing(request);
          }}
          getRowId={(request) => String(request.id)}
          width="max"
          qa="payment-requests-table"
        />
        <DataPagination page={requestsQuery.data} onPageChange={paging.onPageChange} />
      </>
    );
  }

  return (
    <div className={styles.page}>
      <PageHeader
        title="Заявки на оплату"
        subtitle="Согласование платежей с контролем лимитов бюджетов"
        actions={
          <Button view="action" onClick={() => setCreateOpen(true)} qa="payment-request-create-button">
            <Plus width={16} height={16} aria-hidden />
            Новая заявка
          </Button>
        }
      />

      <FilterBar>
        <div className={styles.statusField}>
          <Select
            label="Статус"
            width="max"
            value={[status ?? 'all']}
            options={[
              { value: 'all', content: 'Все статусы' },
              { value: 'draft', content: 'Черновик' },
              { value: 'pending', content: 'На согласовании' },
              { value: 'approved', content: 'Согласована' },
              { value: 'rejected', content: 'Отклонена' },
              { value: 'paid', content: 'Оплачена' },
              { value: 'cancelled', content: 'Отменена' },
            ]}
            onUpdate={(value) => {
              const next = value[0] ?? 'all';
              setStatus(next === 'all' ? null : (next as PaymentRequestStatus));
            }}
            qa="payment-request-status-filter"
          />
        </div>
        <div className={styles.statusField}>
          <Select
            label="Проект"
            width="max"
            value={projectFilter === null ? [''] : [String(projectFilter)]}
            options={projectFilterOptions}
            loading={projectsQuery.isLoading}
            onUpdate={(value) => {
              const next = value[0] ?? '';
              setProjectFilter(next === '' ? null : Number(next));
            }}
            qa="payment-request-project-filter"
          />
        </div>
      </FilterBar>

      <ContentCard className={styles.tableCard} ariaLabel="Список заявок на оплату">
        {content}
      </ContentCard>

      <PaymentRequestFormModal open={createOpen} request={null} onClose={() => setCreateOpen(false)} />
      <PaymentRequestFormModal open={editing !== null} request={editing} onClose={() => setEditing(null)} />
      {deciding !== null ? (
        <PaymentRequestDecideModal request={deciding} onClose={() => setDeciding(null)} />
      ) : null}
      {paying !== null ? (
        <PaymentRequestPayModal request={paying} onClose={() => setPaying(null)} />
      ) : null}
      <PaymentRequestDetailModal
        open={viewing !== null}
        detail={viewing !== null ? detailQuery.data ?? null : null}
        onClose={() => setViewing(null)}
      />

      <ConfirmDialog
        open={deleting !== null}
        title="Удалить заявку?"
        message={<>Заявка {deleting?.number} будет удалена безвозвратно.</>}
        confirmLabel="Удалить"
        danger
        loading={deleteMutation.isPending}
        onConfirm={handleDelete}
        onClose={() => setDeleting(null)}
      />

      <ConfirmDialog
        open={submitting !== null}
        title="Отправить заявку на согласование?"
        message={<>Заявка {submitting?.number} перейдёт в статус «На согласовании».</>}
        confirmLabel="Отправить"
        loading={submitMutation.isPending}
        onConfirm={handleSubmit}
        onClose={() => setSubmitting(null)}
      />

      <ConfirmDialog
        open={resending !== null}
        title="Повторно отправить ссылки-токены?"
        message={
          <>
            Прежние ссылки перестанут действовать, согласующим придут новые
            уведомления (Заявка {resending?.number}).
          </>
        }
        confirmLabel="Отправить"
        loading={resendMutation.isPending}
        onConfirm={handleResend}
        onClose={() => setResending(null)}
      />
    </div>
  );
}