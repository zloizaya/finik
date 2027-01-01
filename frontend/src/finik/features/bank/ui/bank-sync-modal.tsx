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
import { Text } from '@gravity-ui/uikit';
import { Dialog } from '@/finik/shared/ui/app-dialog';
import { DatePicker } from '@gravity-ui/date-components';
import type { DateTime } from '@gravity-ui/date-utils';
import type { BankConnection } from '../../../entities/bank';
import { currentMonthRange, fromApiDate, toApiDate } from '../../../shared/lib/date';
import { notifyError, notifySuccess } from '../../../shared/lib/toasts';
import { useSyncBankStatementMutation } from '../api/bank-api';
import styles from './bank-sync-modal.module.css';

export interface BankSyncModalProps {
  open: boolean;
  onClose: () => void;
  connection: BankConnection | null;
}

/**
 * Синхронизация выписки подключения за период: POST /bank/statements/sync.
 * Компонент перемонтируется через `key` при открытии, поэтому даты
 * инициализируются один раз — текущим месяцем.
 */
export function BankSyncModal({ open, onClose, connection }: BankSyncModalProps) {
  const syncMutation = useSyncBankStatementMutation();

  const [from, setFrom] = useState<DateTime | null>(() => fromApiDate(currentMonthRange().from));
  const [to, setTo] = useState<DateTime | null>(() => fromApiDate(currentMonthRange().to));

  const validation = useMemo(() => {
    if (!from || !to) return { error: 'Укажите обе даты' };
    if (from.isAfter(to)) return { error: 'Дата «с» не может быть позже «по»' };
    return { error: null };
  }, [from, to]);

  const submit = async () => {
    if (!connection || !from || !to || validation.error) return;

    try {
      const result = await syncMutation.mutateAsync({
        connectionId: connection.id,
        from: toApiDate(from),
        to: toApiDate(to),
      });
      const errorsText = result.errors.length > 0 ? `, ошибок: ${result.errors.length}` : '';
      notifySuccess(
        'Синхронизация завершена',
        `Импортировано: ${result.operationsImported}, пропущено: ${result.operationsSkipped}${errorsText}`,
      );
      onClose();
    } catch (error) {
      notifyError('Не удалось синхронизировать выписку', error instanceof Error ? error.message : undefined);
    }
  };

  return (
    <Dialog open={open} onClose={onClose} qa="bank-sync-dialog" size="m">
      <Dialog.Header
        caption={`Синхронизация выписки — ${connection?.displayName ?? connection?.externalAccountNumber ?? ''}`}
      />
      <Dialog.Body>
        <div className={styles.stack}>
          <Text variant="body-1" color="secondary">
            Банковские операции за выбранный период будут созданы как расходы/доходы в
            привязанном кошельке. Юридические лица и ИП пополнят справочник контрагентов,
            физические лица — справочник контактов.
          </Text>
          <div className={styles.grid}>
            <div>
              <div className={styles.fieldLabel}>Период с</div>
              <DatePicker
                value={from}
                onUpdate={(value) => setFrom(value)}
                format="DD.MM.YYYY"
              />
            </div>
            <div>
              <div className={styles.fieldLabel}>Период по</div>
              <DatePicker
                value={to}
                onUpdate={(value) => setTo(value)}
                format="DD.MM.YYYY"
              />
            </div>
          </div>
          {validation.error ? (
            <Text variant="body-2" color="danger">
              {validation.error}
            </Text>
          ) : null}
        </div>
      </Dialog.Body>
      <Dialog.Footer
        onClickButtonCancel={onClose}
        onClickButtonApply={() => void submit()}
        textButtonCancel="Отмена"
        textButtonApply="Синхронизировать"
        loading={syncMutation.isPending}
        propsButtonApply={{ view: 'action', qa: 'bank-sync-submit' }}
      />
    </Dialog>
  );
}