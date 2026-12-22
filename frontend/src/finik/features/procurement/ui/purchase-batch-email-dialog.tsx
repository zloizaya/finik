'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useState } from 'react';
import { Text, TextInput } from '@gravity-ui/uikit';
import { Dialog } from '@/finik/shared/ui/app-dialog';
import type { PurchaseBatch } from '../../../entities/purchase-batch';
import { ApiError } from '../../../shared/api/http-client';
import { notifyError, notifySuccess } from '../../../shared/lib/toasts';
import { useEmailPurchaseBatchMutation } from '../api/purchase-batch-api';
import styles from './purchase-batch-email-dialog.module.css';

export interface PurchaseBatchEmailDialogProps {
  batch: PurchaseBatch;
  onClose: () => void;
}

const EMAIL_RE = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

/** Отправка PDF партии по email. Получатель по умолчанию — e-mail поставщика. */
export function PurchaseBatchEmailDialog({ batch, onClose }: PurchaseBatchEmailDialogProps) {
  const emailMutation = useEmailPurchaseBatchMutation();
  const [recipient, setRecipient] = useState(batch.supplierEmail ?? '');
  const [error, setError] = useState<string | null>(null);
  const [formError, setFormError] = useState<string | null>(null);

  const busy = emailMutation.isPending;

  const submit = async () => {
    const trimmed = recipient.trim();
    if (trimmed === '') {
      setError('Укажите email получателя');
      return;
    }
    if (!EMAIL_RE.test(trimmed)) {
      setError('Введите корректный email');
      return;
    }

    setError(null);
    setFormError(null);

    try {
      const result = await emailMutation.mutateAsync({
        id: batch.id,
        recipient: trimmed,
      });
      notifySuccess(
        'PDF отправлен по email',
        result.emailRecipient ?? trimmed,
      );
      onClose();
    } catch (caught) {
      if (caught instanceof ApiError) {
        setFormError(
          caught.status === 403
            ? 'Недостаточно прав для отправки партии по email.'
            : caught.message,
        );
        return;
      }
      const message = caught instanceof Error ? caught.message : 'Не удалось отправить письмо';
      setFormError(message);
      notifyError('Не удалось отправить PDF', message);
    }
  };

  return (
    <Dialog
      open
      onClose={busy ? () => undefined : onClose}
      qa="purchase-batch-email-dialog"
    >
      <Dialog.Header caption={`Отправить партию ${batch.number}`} />
      <Dialog.Body>
        <div className={styles.stack}>
          <Text color="secondary">
            PDF будет сформирован и отправлен вложением через настроенный почтовый транспорт.
            Статус «Отправлена» автоматически не меняется.
          </Text>
          <TextInput
            label="Email получателя"
            value={recipient}
            onUpdate={(value) => {
              setRecipient(value);
              setError(null);
              setFormError(null);
            }}
            placeholder="supplier@example.com"
            controlProps={{ type: 'email', autoComplete: 'email' }}
            validationState={error ? 'invalid' : undefined}
            errorMessage={error ?? undefined}
            disabled={busy}
            qa="purchase-batch-email-recipient"
          />
          {batch.supplierEmail === null || batch.supplierEmail === '' ? (
            <Text variant="caption-2" color="secondary">
              У поставщика не указан email — введите адрес вручную.
            </Text>
          ) : null}
          {formError ? (
            <Text variant="body-2" color="danger" role="alert" qa="purchase-batch-email-error">
              {formError}
            </Text>
          ) : null}
        </div>
      </Dialog.Body>
      <Dialog.Footer
        onClickButtonCancel={busy ? () => undefined : onClose}
        onClickButtonApply={() => void submit()}
        textButtonCancel="Отмена"
        textButtonApply="Отправить"
        loading={busy}
        propsButtonApply={{
          view: 'action',
          disabled: busy,
          qa: 'purchase-batch-email-submit',
        }}
      />
    </Dialog>
  );
}
