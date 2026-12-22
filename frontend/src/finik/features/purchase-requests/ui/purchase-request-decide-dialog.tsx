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
import { Button, Text, TextArea } from '@gravity-ui/uikit';
import { Dialog } from '@/finik/shared/ui/app-dialog';
import { ApiError } from '../../../shared/api/http-client';
import { formatKopecks } from '../../../shared/lib/money';
import { notifyError, notifySuccess } from '../../../shared/lib/toasts';
import type { PurchaseRequest, PurchaseRequestDetail } from '../../../entities/purchase-request';
import {
  useApprovePurchaseRequestMutation,
  useRejectPurchaseRequestMutation,
} from '../api/purchase-request-api';
import styles from './purchase-request-decide-dialog.module.css';

export interface PurchaseRequestDecideDialogProps {
  request: PurchaseRequest;
  canApprove?: boolean;
  canReject?: boolean;
  onClose: () => void;
}

/** Согласование/отклонение заявки. Отклонение требует комментарий. */
export function PurchaseRequestDecideDialog({
  request,
  canApprove = true,
  canReject = true,
  onClose,
}: PurchaseRequestDecideDialogProps) {
  const approveMutation = useApprovePurchaseRequestMutation();
  const rejectMutation = useRejectPurchaseRequestMutation();

  const [comment, setComment] = useState('');
  const [action, setAction] = useState<'approve' | 'reject' | null>(null);
  const [commentError, setCommentError] = useState<string | null>(null);
  const [formError, setFormError] = useState<string | null>(null);

  const busy = approveMutation.isPending || rejectMutation.isPending;
  const detail = request as PurchaseRequestDetail;
  const currentStep = detail.currentApprovalStep ?? null;
  const stepsTotal = detail.approvalStepsTotal ?? null;

  const decide = async (nextAction: 'approve' | 'reject') => {
    if (nextAction === 'approve' && !canApprove) return;
    if (nextAction === 'reject' && !canReject) return;

    const trimmed = comment.trim();
    if (nextAction === 'reject' && trimmed === '') {
      setCommentError('Комментарий обязателен при отклонении заявки');
      return;
    }

    setAction(nextAction);
    setCommentError(null);
    setFormError(null);

    try {
      if (nextAction === 'approve') {
        await approveMutation.mutateAsync({ id: request.id, comment: trimmed || undefined });
        const finalStep = currentStep === null
          || stepsTotal === null
          || currentStep >= stepsTotal;
        notifySuccess(
          finalStep ? 'Заявка согласована' : 'Шаг согласования пройден',
          request.number,
        );
      } else {
        await rejectMutation.mutateAsync({ id: request.id, comment: trimmed });
        notifySuccess('Заявка отклонена', request.number);
      }
      onClose();
    } catch (caught) {
      if (caught instanceof ApiError) {
        setFormError(
          caught.status === 403
            ? 'Недостаточно прав для согласования заявок.'
            : caught.message,
        );
        return;
      }
      const message = caught instanceof Error ? caught.message : 'Не удалось выполнить операцию';
      setFormError(message);
      notifyError('Не удалось вынести решение', message);
    } finally {
      setAction(null);
    }
  };

  return (
    <Dialog
      open
      onClose={busy ? () => undefined : onClose}
      qa="purchase-request-decide-dialog"
    >
      <Dialog.Header caption={`Решение по заявке ${request.number}`} />
      <Dialog.Body>
        <div className={styles.stack}>
          <div className={styles.summary}>
            <div>
              <span className={styles.label}>Автор</span>
              <span className={styles.value}>{request.requestedByName ?? '—'}</span>
            </div>
            <div>
              <span className={styles.label}>Сумма</span>
              <span className={styles.value}>{formatKopecks(request.totalAmount, request.currency)}</span>
            </div>
            {currentStep !== null && stepsTotal !== null ? (
              <div>
                <span className={styles.label}>Шаг согласования</span>
                <span className={styles.value}>{currentStep} из {stepsTotal}</span>
              </div>
            ) : null}
          </div>

          <div className={styles.field}>
            <span className={styles.label}>Комментарий</span>
            <TextArea
              placeholder="Обоснование решения"
              aria-label="Комментарий к решению"
              value={comment}
              onUpdate={(value) => {
                setComment(value);
                setCommentError(null);
                setFormError(null);
              }}
              rows={3}
              validationState={commentError ? 'invalid' : undefined}
              errorMessage={commentError ?? undefined}
              disabled={busy}
              qa="purchase-request-decision-comment"
            />
          </div>

          {formError ? (
            <Text variant="body-2" color="danger" role="alert" qa="purchase-request-decision-error">
              {formError}
            </Text>
          ) : null}

          {canReject ? (
            <Button
              view="outlined-danger"
              onClick={() => void decide('reject')}
              loading={busy && action === 'reject'}
              disabled={busy && action !== 'reject'}
              qa="purchase-request-reject-confirm"
            >
              Отклонить заявку
            </Button>
          ) : null}
        </div>
      </Dialog.Body>
      <Dialog.Footer
        onClickButtonApply={() => void decide('approve')}
        onClickButtonCancel={busy ? () => undefined : onClose}
        textButtonApply="Согласовать"
        textButtonCancel="Отмена"
        loading={busy && action === 'approve'}
        propsButtonApply={{
          view: 'action',
          qa: 'purchase-request-approve-confirm',
          disabled: busy || !canApprove,
        }}
      />
    </Dialog>
  );
}
