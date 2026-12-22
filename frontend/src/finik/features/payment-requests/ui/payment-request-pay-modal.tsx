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

import { useMemo, useState } from 'react';
import { Select } from '@gravity-ui/uikit';
import { Dialog } from '@/finik/shared/ui/app-dialog';
import { DatePicker } from '@gravity-ui/date-components';
import { dateTime, isValid as isDateTimeValid } from '@gravity-ui/date-utils';
import type { DateTime } from '@gravity-ui/date-utils';
import { ApiError } from '../../../shared/api/http-client';
import { toApiDate, today } from '../../../shared/lib/date';
import { notifyError, notifySuccess } from '../../../shared/lib/toasts';
import { useWalletsQuery } from '../../wallets/api/wallet-api';
import { usePayPaymentRequestMutation } from '../api/payment-request-api';
import { PAYMENT_MODES, type PaymentMode } from '../../../entities/payment-request';
import type { PaymentRequest } from '../../../entities/payment-request';
import styles from './payment-request-pay-modal.module.css';

/**
 * Оплата согласованной заявки: сразу (создать расходную операцию)
 * или запланировать (создать платёж в календаре). Монтируется при
 * открытии (`key`), поэтому состояние инициализируется один раз.
 */
export function PaymentRequestPayModal({
  request,
  onClose,
}: {
  request: PaymentRequest;
  onClose: () => void;
}) {
  const payMutation = usePayPaymentRequestMutation();
  const walletsQuery = useWalletsQuery(undefined, { enabled: true });

  const [mode, setMode] = useState<PaymentMode>('immediate');
  const [walletId, setWalletId] = useState<string>(
    request.walletId === null ? '' : String(request.walletId),
  );
  const [paidAt, setPaidAt] = useState<string>(today());

  const walletOptions = useMemo(
    () => [
      { value: '', content: 'Без кошелька' },
      ...(walletsQuery.data?.items ?? []).map((wallet) => ({
        value: String(wallet.id),
        content: `${wallet.name}${wallet.currency !== 'RUB' ? ` (${wallet.currency})` : ''}`,
      })),
    ],
    [walletsQuery.data],
  );

  const needsWallet = mode === 'immediate' && request.walletId === null;

  const paidAtValue = paidAt ? dateTime({ input: paidAt, format: 'YYYY-MM-DD' }) : null;
  const handlePaidAtUpdate = (value: DateTime | null): void => {
    if (value && isDateTimeValid(value)) {
      setPaidAt(toApiDate(value));
    }
  };

  const pay = async (): Promise<void> => {
    if (needsWallet && walletId === '') {
      notifyError('Не удалось оплатить', 'Укажите кошелёк списания');
      return;
    }
    try {
      await payMutation.mutateAsync({
        id: request.id,
        payload: {
          mode,
          walletId: walletId === '' ? null : Number(walletId),
          paidAt: paidAt === '' ? null : paidAt,
        },
      });
      notifySuccess(
        mode === 'immediate' ? 'Заявка оплачена' : 'Оплата запланирована',
        request.number,
      );
      onClose();
    } catch (error) {
      if (error instanceof ApiError) {
        notifyError('Не удалось оплатить заявку', error.message);
        return;
      }
      notifyError('Не удалось оплатить заявку', error instanceof Error ? error.message : undefined);
    }
  };

  return (
    <Dialog open onClose={payMutation.isPending ? () => undefined : onClose} qa="payment-request-pay-dialog">
      <Dialog.Header caption={`Оплатить ${request.number}`} />
      <Dialog.Body>
        <div className={styles.stack}>
          <div className={styles.field}>
            <Select
              label="Способ"
              width="max"
              value={[mode]}
              options={[
                { value: 'immediate', content: PAYMENT_MODES.immediate },
                { value: 'schedule', content: PAYMENT_MODES.schedule },
              ]}
              onUpdate={(value) => setMode((value[0] ?? 'immediate') as PaymentMode)}
              qa="payment-request-pay-mode-select"
            />
          </div>
          <div className={styles.field}>
            <Select
              label="Кошелёк"
              width="max"
              value={walletId === '' ? [] : [walletId]}
              options={walletOptions}
              loading={walletsQuery.isLoading}
              onUpdate={(value) => setWalletId(value[0] ?? '')}
              validationState={needsWallet && walletId === '' ? 'invalid' : undefined}
              errorMessage={needsWallet && walletId === '' ? 'Укажите кошелёк списания' : undefined}
              qa="payment-request-pay-wallet-select"
            />
          </div>
          <div className={styles.field}>
            <span className={styles.label}>Дата оплаты</span>
            <DatePicker
              format="DD.MM.YYYY"
              value={paidAtValue}
              onUpdate={handlePaidAtUpdate}
              className={styles.dateControl}
            />
          </div>
          <div className={styles.hint}>
            {mode === 'immediate'
              ? 'Будет создана расходная операция на сумму заявки.'
              : 'Будет создан плановый платёж в платёжном календаре.'}
          </div>
        </div>
      </Dialog.Body>
      <Dialog.Footer
        onClickButtonApply={() => void pay()}
        onClickButtonCancel={onClose}
        textButtonApply="Оплатить"
        textButtonCancel="Отмена"
        loading={payMutation.isPending}
        propsButtonApply={{ view: 'action' }}
      />
    </Dialog>
  );
}