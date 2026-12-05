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
import { Button } from '@gravity-ui/uikit';
import { Smartphone } from '@gravity-ui/icons';
import { ConfirmDialog } from '../../../shared/ui';
import { notifyError, notifySuccess } from '../../../shared/lib/toasts';
import { errorToMessage } from '../../../shared/lib/form';
import { useUisCallbackMutation, useUisMeQuery } from '../api/uis-api';

interface UisCallButtonProps {
  toNumber: string | null | undefined;
  dealId?: number | null;
  counterpartyId?: number | null;
  size?: 's' | 'm' | 'l' | 'xl';
  view?: 'action' | 'outlined' | 'outlined-action' | 'flat' | 'flat-action';
  qa?: string;
}

/** Кнопка click-to-call: подтверждение и звонок с внутреннего номера. */
export function UisCallButton({
  toNumber,
  dealId = null,
  counterpartyId = null,
  size = 'm',
  view = 'outlined-action',
  qa = 'uis-call-button',
}: UisCallButtonProps) {
  const meQuery = useUisMeQuery();
  const callbackMutation = useUisCallbackMutation();
  const [confirmOpen, setConfirmOpen] = useState(false);

  const phone = (toNumber ?? '').trim();
  const configured = meQuery.data?.configured === true;

  return (
    <>
      <Button
        view={view}
        size={size}
        disabled={phone === ''}
        onClick={() => {
          if (!configured) {
            notifyError(
              'Звонки не настроены',
              meQuery.data?.extension
                ? 'Внутренний номер не привязан к вашему пользователю.'
                : 'Обратитесь к администратору: добавьте внутренний номер в настройках UIS.',
            );
            return;
          }
          setConfirmOpen(true);
        }}
        qa={qa}
      >
        <Smartphone width={16} height={16} aria-hidden />
        Позвонить
      </Button>
      <ConfirmDialog
        open={confirmOpen}
        title="Позвонить"
        message={`Набрать ${phone} с внутреннего номера ${meQuery.data?.extension ?? ''}?`}
        confirmLabel="Позвонить"
        loading={callbackMutation.isPending}
        onConfirm={() => {
          callbackMutation.mutate(
            {
              toNumber: phone,
              dealId: dealId ?? null,
              counterpartyId: counterpartyId ?? null,
            },
            {
              onSuccess: () => {
                setConfirmOpen(false);
                notifySuccess('Звонок инициирован');
              },
              onError: (error) => {
                notifyError('Не удалось позвонить', errorToMessage(error));
              },
            },
          );
        }}
        onClose={() => setConfirmOpen(false)}
      />
    </>
  );
}
