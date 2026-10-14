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

import { Button, Dialog, Label, Select } from '@gravity-ui/uikit';
import { useState, type ReactNode } from 'react';
import { formatKopecks } from '../../../shared/lib/money';
import { formatDateRu, formatDateTimeRu } from '../../../shared/lib/date';
import { TrafficLightBadge } from './traffic-light-badge';
import { notifySuccess, notifyError } from '../../../shared/lib/toasts';
import type {
  PaymentRequestDetail,
  PaymentRequestApproval,
  PaymentSubmission,
  PaymentSubmissionChannel,
} from '../../../entities/payment-request';
import {
  PAYMENT_SUBMISSION_STATUS_LABELS,
  PAYMENT_SUBMISSION_STATUS_THEMES,
  PAYMENT_SUBMISSION_CHANNEL_LABELS,
} from '../../../entities/payment-request';
import {
  useBankStatusQuery,
  useBankSubmitMutation,
  useBankUnsubmitMutation,
  useDownloadPaymentExportMutation,
} from '../api/payment-request-api';
import styles from './payment-request-detail-modal.module.css';

function Field({ label, value }: { label: string; value: ReactNode }) {
  return (
    <div className={styles.field}>
      <span className={styles.fieldLabel}>{label}</span>
      <span className={styles.fieldValue}>{value}</span>
    </div>
  );
}

const APPROVAL_STATUS_THEMES: Record<
  PaymentRequestApproval['status'],
  'warning' | 'success' | 'danger'
> = {
  pending: 'warning',
  approved: 'success',
  rejected: 'danger',
};

function ApproverName({ approval }: { approval: PaymentRequestApproval }) {
  if (approval.approverName !== null) {
    return `${approval.approverName}${approval.approverEmail ? ` (${approval.approverEmail})` : ''}`;
  }
  return approval.approverEmail ?? `Пользователь ${approval.approverId}`;
}

/** Терминальные статусы: активной передачи нет, можно отправить снова. */
const FINAL_STATUSES: ReadonlyArray<PaymentSubmission['status']> = [
  'executed',
  'rejected',
  'failed',
];

/** Активные и отзывable: из них можно отозвать передачу. */
const WITHDRAWABLE_ACTIVE: ReadonlyArray<PaymentSubmission['status']> = [
  'pending_signature',
  'sent',
];

const CHANNEL_OPTIONS = (
  Object.entries(PAYMENT_SUBMISSION_CHANNEL_LABELS) as Array<[PaymentSubmissionChannel, string]>
).map(([value, content]) => ({ value, content }));

/**
 * Секция «Передача в банк»: статус последней передачи, выбор канала и
 * действия (отправить / отозвать / скачать выгрузку 1С).
 */
function BankSubmissionSection({ requestId }: { requestId: number }) {
  const [channel, setChannel] = useState<PaymentSubmissionChannel>('file_1c');
  const statusQuery = useBankStatusQuery(requestId);
  const submitMutation = useBankSubmitMutation();
  const unsubmitMutation = useBankUnsubmitMutation();
  const downloadMutation = useDownloadPaymentExportMutation();
  const submission = statusQuery.data ?? null;

  // Активной передачи нет: ещё не отправлялась или последняя терминальная.
  const canSubmit =
    submission === null || FINAL_STATUSES.includes(submission.status);
  // Отзыв только из активных «отзываемых» статусов (pending_signature/sent).
  const canUnsubmit = submission !== null && WITHDRAWABLE_ACTIVE.includes(submission.status);

  const handleSubmit = () => {
    submitMutation.mutate(
      { id: requestId, channel },
      {
        onSuccess: () => {
          notifySuccess('Заявка передана в банк', PAYMENT_SUBMISSION_CHANNEL_LABELS[channel]);
        },
        onError: (error) => {
          notifyError('Не удалось передать заявку в банк', error.message);
        },
      },
    );
  };

  const handleUnsubmit = () => {
    unsubmitMutation.mutate(requestId, {
      onSuccess: () => {
        notifySuccess('Передача в банк отозвана');
      },
      onError: (error) => {
        notifyError('Не удалось отозвать передачу', error.message);
      },
    });
  };

  return (
    <>
      <div className={styles.sectionTitle}>Передача в банк</div>
      {statusQuery.isLoading ? (
        <div className={styles.empty}>Загрузка статуса…</div>
      ) : (
        <div className={styles.bankSection} data-qa="payment-bank-section">
          {submission === null ? (
            <div className={styles.empty}>Заявка ещё не передавалась в банк.</div>
          ) : (
            <div className={styles.grid}>
              <Field label="Статус" value={
                <Label size="xs" theme={PAYMENT_SUBMISSION_STATUS_THEMES[submission.status]}
                  qa="payment-bank-status">
                  {PAYMENT_SUBMISSION_STATUS_LABELS[submission.status]}
                </Label>
              } />
              <Field label="Канал" value={PAYMENT_SUBMISSION_CHANNEL_LABELS[submission.channel] ?? submission.channel} />
              <Field label="Внешний id" value={submission.externalId ?? '—'} />
              <Field label="Сообщение" value={submission.message ?? '—'} />
              <Field label="Создана" value={submission.createdAt === null ? '—' : formatDateTimeRu(submission.createdAt)} />
              <Field label="Обновлена" value={submission.updatedAt === null ? '—' : formatDateTimeRu(submission.updatedAt)} />
            </div>
          )}
          <div className={styles.bankActions}>
            <Select
              label="Канал"
              value={[channel]}
              options={CHANNEL_OPTIONS}
              onUpdate={(value) => {
                const next = (value[0] ?? 'file_1c') as PaymentSubmissionChannel;
                setChannel(next);
              }}
              qa="payment-bank-channel-select"
            />
            <Button
              view="action"
              size="s"
              disabled={!canSubmit || submitMutation.isPending}
              loading={submitMutation.isPending}
              onClick={handleSubmit}
              qa="payment-bank-submit"
            >
              Отправить в банк
            </Button>
            <Button
              view="outlined-danger"
              size="s"
              disabled={!canUnsubmit || unsubmitMutation.isPending}
              loading={unsubmitMutation.isPending}
              onClick={handleUnsubmit}
              qa="payment-bank-unsubmit"
            >
              Отозвать
            </Button>
            {submission !== null && submission.exportId !== null ? (
              <Button
                view="flat"
                size="s"
                loading={downloadMutation.isPending}
                onClick={() => downloadMutation.mutate(submission.exportId as number)}
                qa="payment-bank-export-download"
              >
                Скачать выгрузку 1С
              </Button>
            ) : null}
          </div>
        </div>
      )}
    </>
  );
}

/**
 * Детальная карточка заявки: реквизиты, «бюджетный светофор» и список
 * шагов согласования с их статусами.
 */
export function PaymentRequestDetailModal({
  open,
  detail,
  onClose,
}: {
  open: boolean;
  detail: PaymentRequestDetail | null;
  onClose: () => void;
}) {
  if (detail === null) return null;

  return (
    <Dialog open={open} onClose={onClose} qa="payment-request-detail-dialog">
      <Dialog.Header caption={`Заявка ${detail.number}`} />
      <Dialog.Body>
        <div className={styles.grid}>
          <Field label="Статус" value={detail.statusLabel} />
          <Field label="Сумма" value={formatKopecks(detail.amount, detail.currency)} />
          <Field label="Дата платежа" value={formatDateRu(detail.dueDate)} />
          <Field label="Светофор" value={<TrafficLightBadge trafficLight={detail.trafficLight} />} />
          <Field label="Проект" value={detail.projectName ?? '—'} />
          <Field label="Бюджет" value={`${detail.budgetId === null ? '—' : `#${detail.budgetId}`}`} />
          <Field label="Контрагент" value={detail.counterpartyName ?? '—'} />
          <Field label="Кошелёк" value={detail.walletName ?? '—'} />
          <Field label="Категория" value={detail.categoryName ?? '—'} />
          <Field label="Создана" value={formatDateTimeRu(detail.createdAt)} />
          <Field label="Обновлена" value={detail.updatedAt === null ? '—' : formatDateTimeRu(detail.updatedAt)} />
          <Field
            label="Решение"
            value={
              detail.decidedAt === null ? '—' : formatDateTimeRu(detail.decidedAt)
            }
          />
        </div>
        {detail.description !== null ? (
          <div className={styles.description}>{detail.description}</div>
        ) : null}

        {detail.status === 'approved' || detail.status === 'paid' ? (
          <BankSubmissionSection requestId={detail.id} />
        ) : null}

        <div className={styles.sectionTitle}>Согласование</div>
        {detail.approvals.length === 0 ? (
          <div className={styles.empty}>Шаги согласования не заданы.</div>
        ) : (
          <div className={styles.approvals}>
            {detail.approvals.map((approval, index) => (
              <div key={approval.id} className={styles.approval}>
                <div className={styles.approvalHeader}>
                  <span className={styles.approvalOrder}>
                    Шаг {approval.order} · {approval.mode === 'all' ? 'все' : 'любой'}
                  </span>
                  <Label size="xs" theme={APPROVAL_STATUS_THEMES[approval.status]}
                    qa={`payment-request-approval-${index}`}>
                    {approval.status === 'pending'
                      ? 'Ожидает'
                      : approval.status === 'approved'
                        ? 'Согласовано'
                        : 'Отклонено'}
                  </Label>
                </div>
                <div className={styles.approver}>
                  <ApproverName approval={approval} />
                </div>
                {approval.comment !== null ? (
                  <div className={styles.comment}>{approval.comment}</div>
                ) : null}
                {approval.decidedAt !== null ? (
                  <div className={styles.decidedAt}>
                    {formatDateTimeRu(approval.decidedAt)} · {approval.decidedVia}
                  </div>
                ) : null}
                {approval.approvalUrl ? (
                  <div className={styles.approvalUrl} data-qa="payment-request-approval-url">
                    <span className={styles.approvalUrlLabel}>Ссылка для согласования</span>
                    <code className={styles.approvalUrlValue}>{approval.approvalUrl}</code>
                    <Button
                      view="flat"
                      size="s"
                      qa="payment-request-approval-url-copy"
                      onClick={() => {
                        const url = approval.approvalUrl;
                        if (url) {
                          void navigator.clipboard.writeText(url).then(() => {
                            notifySuccess('Ссылка скопирована');
                          });
                        }
                      }}
                    >
                      Копировать
                    </Button>
                  </div>
                ) : null}
              </div>
            ))}
          </div>
        )}
      </Dialog.Body>
      <Dialog.Footer
        onClickButtonCancel={onClose}
        textButtonCancel="Закрыть"
      />
    </Dialog>
  );
}