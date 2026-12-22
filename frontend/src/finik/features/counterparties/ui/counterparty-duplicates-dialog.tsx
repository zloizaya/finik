/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useState } from 'react';
import { Button, Label, Text, TextInput } from '@gravity-ui/uikit';
import { Dialog } from '@/finik/shared/ui/app-dialog';
import {
  useBulkEnrichCounterpartiesMutation,
  useDeduplicateCounterpartiesMutation,
  useMergeCounterpartiesMutation,
} from '../api/counterparties-api';
import type { CounterpartyDuplicateGroup } from '../../../entities/counterparty';
import { notifyError, notifySuccess } from '../../../shared/lib/toasts';

interface CounterpartyDuplicatesDialogProps {
  open: boolean;
  onClose: () => void;
}

/** Поиск дублей, выбор канонической карточки, объединение и preview bulk-enrich. */
export function CounterpartyDuplicatesDialog({ open, onClose }: CounterpartyDuplicatesDialogProps) {
  const deduplicate = useDeduplicateCounterpartiesMutation();
  const merge = useMergeCounterpartiesMutation();
  const enrichPreview = useBulkEnrichCounterpartiesMutation();
  const enrichApply = useBulkEnrichCounterpartiesMutation();

  const [groups, setGroups] = useState<CounterpartyDuplicateGroup[] | null>(null);
  const [canonical, setCanonical] = useState<Record<string, number>>({});
  const [error, setError] = useState<string | null>(null);
  const [filter, setFilter] = useState('');
  const [limit, setLimit] = useState('100');

  const findDuplicates = () => {
    setError(null);
    deduplicate.mutate(undefined, {
      onSuccess: (result) => {
        setGroups(result.groups);
        setCanonical(Object.fromEntries(result.groups.map((group) => [group.key, group.suggestedCanonicalId])));
      },
      onError: (mutationError) => setError(mutationError.message),
    });
  };

  const mergeGroup = async (group: CounterpartyDuplicateGroup) => {
    const canonicalId = canonical[group.key] ?? group.suggestedCanonicalId;
    const mergedIds = group.counterparties
      .map((counterparty) => counterparty.id)
      .filter((id) => id !== canonicalId);
    if (mergedIds.length === 0) return;

    setError(null);
    try {
      for (const mergedId of mergedIds) {
        await merge.mutateAsync({ canonical_id: canonicalId, merged_id: mergedId });
      }
      setGroups((current) => (current ?? []).filter((item) => item.key !== group.key));
      notifySuccess('Дубли объединены', `${mergedIds.length} карточек перенесено в #${canonicalId}`);
    } catch (mutationError) {
      const message = mutationError instanceof Error ? mutationError.message : 'Не удалось объединить контрагентов';
      setError(message);
      notifyError('Не удалось объединить дубли', message);
    }
  };

  const bulkPayload = {
    apply: false,
    filter: filter.trim(),
    limit: Math.max(1, Math.min(1000, Number(limit) || 100)),
  };

  return (
    <Dialog open={open} onClose={onClose} size="l" aria-label="Дубли контрагентов">
      <Dialog.Header caption="Дубли и массовое обогащение" />
      <Dialog.Body>
        <div style={{ display: 'grid', gap: 16 }}>
          <section style={{ display: 'grid', gap: 8 }}>
            <Text variant="subheader-3">Дубли контрагентов</Text>
            <Text color="secondary">
              Группировка по ИНН, ОГРН, телефону, email и нормализованному названию. Выберите карточку,
              которая останется основной.
            </Text>
            <div>
              <Button view="action" loading={deduplicate.isPending} onClick={findDuplicates} qa="counterparty-deduplicate-run">
                Найти дубли
              </Button>
            </div>

            {groups !== null && groups.length === 0 ? (
              <Text color="secondary">Дублей не найдено.</Text>
            ) : null}

            {(groups ?? []).map((group) => (
              <div
                key={group.key}
                style={{
                  display: 'grid',
                  gap: 8,
                  padding: 12,
                  border: '1px solid var(--g-color-line-generic)',
                  borderRadius: 'var(--g-border-radius-m)',
                }}
              >
                <div style={{ display: 'flex', gap: 8, alignItems: 'center', flexWrap: 'wrap' }}>
                  <Label size="xs" theme="info">{group.matchType}</Label>
                  <Text color="secondary">{group.key}</Text>
                </div>
                <ul style={{ margin: 0, paddingInlineStart: 20 }}>
                  {group.counterparties.map((counterparty) => (
                    <li key={counterparty.id}>
                      <label style={{ display: 'flex', gap: 8, alignItems: 'center' }}>
                        <input
                          type="radio"
                          name={`canonical-${group.key}`}
                          checked={(canonical[group.key] ?? group.suggestedCanonicalId) === counterparty.id}
                          onChange={() => setCanonical((current) => ({ ...current, [group.key]: counterparty.id }))}
                        />
                        <span>
                          #{counterparty.id} · {counterparty.name}
                          {counterparty.inn ? ` · ИНН ${counterparty.inn}` : ''}
                          {counterparty.id === group.suggestedCanonicalId ? ' · рекомендуется' : ''}
                        </span>
                      </label>
                    </li>
                  ))}
                </ul>
                <div>
                  <Button
                    view="outlined"
                    loading={merge.isPending}
                    onClick={() => void mergeGroup(group)}
                    qa={`counterparty-merge-${group.key}`}
                  >
                    Объединить группу
                  </Button>
                </div>
              </div>
            ))}
          </section>

          <section style={{ display: 'grid', gap: 8 }}>
            <Text variant="subheader-3">Массовое обогащение</Text>
            <Text color="secondary">
              Сначала предпросмотр: сервис покажет кандидатов без вызова DaData. Затем примените обогащение.
            </Text>
            <div style={{ display: 'flex', gap: 8, alignItems: 'end', flexWrap: 'wrap' }}>
              <TextInput label="Фильтр (имя или ИНН)" value={filter} onUpdate={setFilter} hasClear qa="counterparty-bulk-filter" />
              <TextInput label="Лимит (1..1000)" value={limit} onUpdate={setLimit} qa="counterparty-bulk-limit" />
              <Button
                view="outlined"
                loading={enrichPreview.isPending}
                onClick={() => enrichPreview.mutate(bulkPayload, {
                  onError: (mutationError) => setError(mutationError.message),
                })}
                qa="counterparty-bulk-preview"
              >
                Предпросмотр
              </Button>
              <Button
                view="action"
                loading={enrichApply.isPending}
                disabled={!enrichPreview.data || enrichPreview.data.candidates.length === 0}
                onClick={() => enrichApply.mutate({ ...bulkPayload, apply: true }, {
                  onSuccess: (result) => notifySuccess(
                    'Массовое обогащение завершено',
                    `Обновлено: ${result.applied}, пропущено: ${result.skipped}, ошибок: ${result.errors.length}`,
                  ),
                  onError: (mutationError) => setError(mutationError.message),
                })}
                qa="counterparty-bulk-apply"
              >
                Применить
              </Button>
            </div>
            {enrichPreview.data ? (
              <Text color="secondary">
                Кандидатов: {enrichPreview.data.candidates.length}.
                {enrichPreview.data.candidates.slice(0, 10).map((candidate) => ` #${candidate.id} ${candidate.name}`).join(' ·')}
              </Text>
            ) : null}
            {enrichApply.data ? (
              <Text color="secondary">
                Обновлено: {enrichApply.data.applied}, пропущено: {enrichApply.data.skipped}, ошибок:{' '}
                {enrichApply.data.errors.length}.
              </Text>
            ) : null}
          </section>

          {error ? <Text color="danger">{error}</Text> : null}
        </div>
      </Dialog.Body>
      <Dialog.Footer onClickButtonCancel={onClose} textButtonCancel="Закрыть" />
    </Dialog>
  );
}
