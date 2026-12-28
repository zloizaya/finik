/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

'use client';

import { useMemo, useState } from 'react';
import { Select, Text } from '@gravity-ui/uikit';
import { Dialog } from '@/finik/shared/ui/app-dialog';
import type { Counterparty } from '../../../entities/counterparty';
import { notifyError, notifySuccess } from '../../../shared/lib/toasts';
import { useMergeCounterpartiesMutation } from '../api/counterparties-api';

export interface CounterpartyMergeDialogProps {
  open: boolean;
  items: Counterparty[];
  suggestedCanonicalId?: number;
  onClose: () => void;
  onMerged?: () => void;
}

/** Подтверждение объединения выбранных дублей с выбором основной карточки. */
export function CounterpartyMergeDialog({
  open,
  items,
  suggestedCanonicalId,
  onClose,
  onMerged,
}: CounterpartyMergeDialogProps) {
  const mergeMutation = useMergeCounterpartiesMutation();
  const [canonicalId, setCanonicalId] = useState<number | null>(
    suggestedCanonicalId ?? items[0]?.id ?? null,
  );
  const [error, setError] = useState<string | null>(null);

  const options = useMemo(
    () =>
      items.map((item) => ({
        value: String(item.id),
        content: `${item.name}${item.inn ? ` · ИНН ${item.inn}` : ''}`,
      })),
    [items],
  );

  const selectedCanonical = canonicalId ?? items[0]?.id ?? null;
  const mergedItems = items.filter((item) => item.id !== selectedCanonical);

  const confirm = async () => {
    if (selectedCanonical === null || mergedItems.length === 0) return;
    setError(null);
    try {
      for (const item of mergedItems) {
        await mergeMutation.mutateAsync({ canonical_id: selectedCanonical, merged_id: item.id });
      }
      notifySuccess('Дубли объединены', `Перенесено карточек: ${mergedItems.length}`);
      onMerged?.();
      onClose();
    } catch (mutationError) {
      const message = mutationError instanceof Error ? mutationError.message : 'Не удалось объединить контрагентов';
      setError(message);
      notifyError('Не удалось объединить дубли', message);
    }
  };

  return (
    <Dialog open={open} onClose={onClose} size="m" qa="counterparty-merge-dialog">
      <Dialog.Header caption="Объединить дубли" subtitle={`Выбрано карточек: ${items.length}`} />
      <Dialog.Body>
        <div style={{ display: 'grid', gap: 'var(--g-spacing-3)' }}>
          <Text color="secondary">
            Выберите основную карточку — остальные будут объединены с ней. Связанные данные и реквизиты
            перенесутся в основную карточку.
          </Text>
          {items.length > 0 ? (
            <Select
              label="Основная карточка"
              width="max"
              value={selectedCanonical === null ? [] : [String(selectedCanonical)]}
              options={options}
              onUpdate={(values) => {
                const next = Number(values[0]);
                if (Number.isFinite(next)) setCanonicalId(next);
              }}
              qa="counterparty-merge-canonical"
            />
          ) : null}
          {mergedItems.length > 0 ? (
            <Text variant="caption-1" color="secondary">
              Будут объединены: {mergedItems.map((item) => item.name).join(', ')}
            </Text>
          ) : null}
          {error ? (
            <Text color="danger" variant="caption-1" role="alert">
              {error}
            </Text>
          ) : null}
        </div>
      </Dialog.Body>
      <Dialog.Footer
        onClickButtonCancel={onClose}
        onClickButtonApply={() => void confirm()}
        loading={mergeMutation.isPending}
        textButtonCancel="Отмена"
        textButtonApply="Объединить"
        propsButtonApply={{ qa: 'counterparty-merge-confirm', disabled: mergedItems.length === 0 }}
        propsButtonCancel={{ qa: 'counterparty-merge-cancel' }}
      />
    </Dialog>
  );
}
