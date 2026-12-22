'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useEffect, useState } from 'react';
import { Alert, Text, TextInput } from '@gravity-ui/uikit';
import { Dialog } from '@/finik/shared/ui/app-dialog';
import type { AutomationRule } from '@/finik/entities/crm-automation';
import { errorToMessage } from '@/finik/shared/lib/form';
import { notifyError, notifySuccess } from '@/finik/shared/lib/toasts';
import { useRunAutomationRuleMutation } from '../api/crm-automation-api';

export interface RunAutomationRuleDialogProps {
  open: boolean;
  rule: AutomationRule | null;
  onClose: () => void;
}

/** Ручной запуск правила на сущности (admin/manager). */
export function RunAutomationRuleDialog({ open, rule, onClose }: RunAutomationRuleDialogProps) {
  const [entityId, setEntityId] = useState('');
  const [jobId, setJobId] = useState<number | null>(null);
  const [error, setError] = useState<string | null>(null);
  const mutation = useRunAutomationRuleMutation();

  useEffect(() => {
    if (!open) return;
    // eslint-disable-next-line react-hooks/set-state-in-effect -- сброс формы при каждом открытии диалога
    setEntityId('');
    setJobId(null);
    setError(null);
  }, [open, rule]);

  const parsed = Number(entityId);
  const valid = Number.isInteger(parsed) && parsed > 0;

  const submit = () => {
    if (!rule || !valid || mutation.isPending) return;
    setError(null);
    mutation.mutate(
      { id: rule.id, entityId: parsed },
      {
        onSuccess: (data) => {
          setJobId(data.jobId);
          notifySuccess('Правило поставлено в очередь', `Job #${data.jobId}`);
        },
        onError: (mutationError) => {
          const message = errorToMessage(mutationError);
          setError(message);
          notifyError('Не удалось запустить правило', message);
        },
      },
    );
  };

  return (
    <Dialog open={open} onClose={onClose} size="s" qa="automation-run-dialog">
      <Dialog.Header caption="Запустить правило" />
      <Dialog.Body>
        <div style={{ display: 'flex', flexDirection: 'column', gap: 12 }}>
          <Text variant="body-1">
            Правило «{rule?.name ?? ''}» будет выполнено на выбранной сущности. Запуск асинхронный.
          </Text>
          <TextInput
            autoFocus
            label="ID сущности"
            value={entityId}
            controlProps={{ inputMode: 'numeric' }}
            placeholder="Например, 42"
            onUpdate={setEntityId}
            validationState={entityId !== '' && !valid ? 'invalid' : undefined}
            errorMessage={entityId !== '' && !valid ? 'Укажите положительный ID.' : undefined}
            qa="automation-run-entity-id"
          />
          {error !== null ? (
            <Alert theme="danger" title="Не удалось запустить правило" message={error} qa="automation-run-error" />
          ) : null}
          {jobId !== null ? (
            <Text variant="body-1" color="positive" qa="automation-run-job-id" role="status" aria-live="polite">
              Задача поставлена в очередь: Job #{jobId}
            </Text>
          ) : null}
        </div>
      </Dialog.Body>
      <Dialog.Footer
        onClickButtonCancel={onClose}
        onClickButtonApply={submit}
        textButtonCancel="Закрыть"
        textButtonApply={jobId === null ? 'Запустить' : 'Ещё раз'}
        loading={mutation.isPending}
        propsButtonApply={{ disabled: !valid || mutation.isPending, qa: 'automation-run-submit' }}
      />
    </Dialog>
  );
}
