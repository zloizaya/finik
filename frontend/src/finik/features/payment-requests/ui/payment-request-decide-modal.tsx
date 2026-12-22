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
import { Button, TextArea } from '@gravity-ui/uikit';
import { Dialog } from '@/finik/shared/ui/app-dialog';
import { ApiError } from '../../../shared/api/http-client';
import { notifyError, notifySuccess } from '../../../shared/lib/toasts';
import {
  useApprovePaymentRequestMutation,
  useRejectPaymentRequestMutation,
} from '../api/payment-request-api';
import type { PaymentRequest } from '../../../entities/payment-request';
import styles from './payment-request-decide-modal.module.css';

export type DecideAction = 'approve' | 'reject';

/**
 * Модалка решения по заявке: комментарий (необязательный) + Согласовать
 * или Отклонить. Монтируется при открытии (`key`), поэтому состояние
 * инициализируется один раз.
 */
export function PaymentRequestDecideModal({
  request,
  onClose,
}: {
  request: PaymentRequest;
  onClose: () => void;
}) {
  const approveMutation = useApprovePaymentRequestMutation();
  const rejectMutation = useRejectPaymentRequestMutation();
  const [comment, setComment] = useState('');
  const [action, setAction] = useState<DecideAction | null>(null);

  const decide = async (nextAction: DecideAction): Promise<void> => {
    setAction(nextAction);
    try {
      if (nextAction === 'approve') {
        await approveMutation.mutateAsync({
          id: request.id,
          comment: comment.trim() === '' ? undefined : comment.trim(),
        });
        notifySuccess('Заявка согласована', request.number);
      } else {
        await rejectMutation.mutateAsync({
          id: request.id,
          comment: comment.trim() === '' ? undefined : comment.trim(),
        });
        notifySuccess('Заявка отклонена', request.number);
      }
      onClose();
    } catch (error) {
      if (error instanceof ApiError) {
        notifyError('Не удалось вынести решение', error.message);
        return;
      }
      notifyError('Не удалось вынести решение', error instanceof Error ? error.message : undefined);
    } finally {
      setAction(null);
    }
  };

  const busy = approveMutation.isPending || rejectMutation.isPending;

  return (
    <Dialog open onClose={busy ? () => undefined : onClose} qa="payment-request-decide-dialog">
      <Dialog.Header caption={request.number} />
      <Dialog.Body>
        <div className={styles.stack}>
          <span className={styles.label}>Комментарий (необязательно)</span>
          <TextArea
            placeholder="Обоснование решения"
            value={comment}
            onUpdate={setComment}
            rows={3}
            qa="payment-request-comment-input"
          />
          <Button
            view="outlined-danger"
            size="m"
            loading={busy && action === 'reject'}
            disabled={busy && action !== 'reject'}
            onClick={() => void decide('reject')}
            qa="payment-request-reject-button"
          >
            Отклонить
          </Button>
        </div>
      </Dialog.Body>
      <Dialog.Footer
        onClickButtonApply={() => void decide('approve')}
        onClickButtonCancel={() => void onClose()}
        textButtonApply="Согласовать"
        textButtonCancel="Отмена"
        loading={busy && action === 'approve'}
        propsButtonApply={{ view: 'action' }}
      />
    </Dialog>
  );
}