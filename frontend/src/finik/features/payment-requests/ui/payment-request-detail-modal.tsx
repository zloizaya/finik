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

import { Button, Dialog, Label } from '@gravity-ui/uikit';
import type { ReactNode } from 'react';
import { formatKopecks } from '../../../shared/lib/money';
import { formatDateRu, formatDateTimeRu } from '../../../shared/lib/date';
import { TrafficLightBadge } from './traffic-light-badge';
import { notifySuccess } from '../../../shared/lib/toasts';
import type {
  PaymentRequestDetail,
  PaymentRequestApproval,
} from '../../../entities/payment-request';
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