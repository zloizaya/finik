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
import { Button, Checkbox, Table, Text } from '@gravity-ui/uikit';
import { Dialog } from '@/finik/shared/ui/app-dialog';
import type { TableColumnConfig } from '@gravity-ui/uikit';
import { RangeDatePicker } from '@gravity-ui/date-components';
import type { RangeValue } from '@gravity-ui/date-components';
import type { DateTime } from '@gravity-ui/date-utils';
import { currentMonthRange, formatDateRu, fromApiDate, toApiDate } from '../../../shared/lib/date';
import { formatKopecks } from '../../../shared/lib/money';
import { notifyError, notifySuccess } from '../../../shared/lib/toasts';
import { EmptyState, SectionLoader } from '../../../shared/ui';
import { EMPTY_TRANSACTION_FILTERS } from '../../../entities/transaction-filters';
import { useTransactionsQuery } from '../../transactions/api/transaction-api';
import {
  useCategorizationApplyMutation,
  useCategorizationDryRunMutation,
} from '../api/categorization-api';
import { useAllCategoriesQuery } from '../../categories/api/category-api';
import { useProjectNameMap } from '../../projects/api/projects-api';
import {
  isApplicableSuggestion,
  type CategorizationDryRunResult,
} from '../../../entities/categorization';
import type { Transaction } from '../../../entities/transaction';
import styles from './categorization-dry-run-modal.module.css';

const MAX_PERIOD_TRANSACTIONS = 200;

interface DryRunRow {
  transaction: Transaction;
  categoryId: number | null;
  projectId: number | null;
  confidence: number;
  rulesCount: number;
  matchedConditions: string[];
  applicable: boolean;
}

export interface CategorizationDryRunModalProps {
  open: boolean;
  onClose: () => void;
}

/**
 * Авторазнесение (N5.1): dry-run по операциям без категории за период
 * → список предложений с чекбоксами → apply.
 */
export function CategorizationDryRunModal({ open, onClose }: CategorizationDryRunModalProps) {
  const [period, setPeriod] = useState<{ from: string; to: string }>(() => currentMonthRange());
  const [dryRun, setDryRun] = useState<CategorizationDryRunResult | null>(null);
  const [selected, setSelected] = useState<Set<number>>(new Set());

  const transactionsQuery = useTransactionsQuery(
    {
      ...EMPTY_TRANSACTION_FILTERS,
      from: period.from,
      to: period.to,
      page: 1,
      perPage: MAX_PERIOD_TRANSACTIONS,
    },
    open,
  );
  const categoriesQuery = useAllCategoriesQuery();
  const projectNames = useProjectNameMap(
    (dryRun?.suggestions ?? [])
      .map((suggestion) => suggestion.projectId)
      .filter((id): id is number => id !== null),
  );
  const dryRunMutation = useCategorizationDryRunMutation();
  const applyMutation = useCategorizationApplyMutation();

  /** Сброс состояния в обработчике события (lint: setState-in-effect запрещён). */
  const resetPreview = () => {
    setDryRun(null);
    setSelected(new Set());
  };

  const handleClose = () => {
    resetPreview();
    setPeriod(currentMonthRange());
    onClose();
  };

  /** Кандидаты — операции без категории (переводы категорий не имеют). */
  const candidates = useMemo(() => {
    const items = transactionsQuery.data?.items ?? [];
    return items.filter(
      (transaction) => transaction.type !== 'transfer' && transaction.categoryId === null,
    );
  }, [transactionsQuery.data]);

  const categoryNames = useMemo(() => {
    const map = new Map<number, string>();
    for (const category of categoriesQuery.data ?? []) map.set(category.id, category.name);
    return map;
  }, [categoriesQuery.data]);

  const rows: DryRunRow[] = useMemo(() => {
    if (!dryRun) return [];
    const byId = new Map(candidates.map((transaction) => [transaction.id, transaction]));
    const result: DryRunRow[] = [];
    for (const suggestion of dryRun.suggestions) {
      const transaction = byId.get(suggestion.transactionId);
      if (!transaction) continue;
      const applicable = isApplicableSuggestion(suggestion);
      const first = suggestion.matchedRules[0];
      result.push({
        transaction,
        categoryId: suggestion.categoryId,
        projectId: suggestion.projectId,
        confidence: suggestion.confidence,
        rulesCount: suggestion.matchedRules.length,
        matchedConditions: first ? first.matchedConditions : [],
        applicable,
      });
    }
    return result;
  }, [dryRun, candidates]);

  const periodValue = useMemo<RangeValue<DateTime> | null>(() => {
    const start = fromApiDate(period.from);
    const end = fromApiDate(period.to);
    return start && end ? { start, end } : null;
  }, [period]);

  const runDryRun = () => {
    if (candidates.length === 0) return;
    dryRunMutation.mutate(candidates.map((transaction) => transaction.id), {
      onSuccess: (result) => {
        setDryRun(result);
        setSelected(
          new Set(
            result.suggestions.filter(isApplicableSuggestion).map((suggestion) => suggestion.transactionId),
          ),
        );
      },
      onError: (error) => notifyError('Не удалось выполнить предпросмотр', error.message),
    });
  };

  const runApply = () => {
    const ids = [...selected];
    if (ids.length === 0) return;
    applyMutation.mutate(ids, {
      onSuccess: (result) => {
        if (result.errors.length > 0) {
          notifyError(
            `Применено: ${result.applied}, ошибок: ${result.errors.length}`,
            result.errors.map((error) => `#${error.transactionId}: ${error.message}`).join('; '),
          );
        } else {
          notifySuccess('Авторазнесение применено', `Обновлено: ${result.applied}, пропущено: ${result.skipped}`);
        }
        handleClose();
      },
      onError: (error) => notifyError('Не удалось применить категории', error.message),
    });
  };

  const toggleSelected = (transactionId: number, checked: boolean) => {
    setSelected((previous) => {
      const next = new Set(previous);
      if (checked) next.add(transactionId);
      else next.delete(transactionId);
      return next;
    });
  };

  const applicableRows = rows.filter((row) => row.applicable);

  const columns: TableColumnConfig<DryRunRow>[] = [
    {
      id: 'select',
      name: '',
      width: 40,
      template: (row) => (
        <Checkbox
          checked={selected.has(row.transaction.id)}
          disabled={!row.applicable}
          onUpdate={(checked) => toggleSelected(row.transaction.id, checked)}
          aria-label={`Выбрать операцию #${row.transaction.id}`}
          qa={`categorization-checkbox-${row.transaction.id}`}
        />
      ),
    },
    {
      id: 'date',
      name: 'Дата',
      template: (row) => formatDateRu(row.transaction.date),
    },
    {
      id: 'description',
      name: 'Операция',
      template: (row) => row.transaction.description ?? 'без описания',
    },
    {
      id: 'amount',
      name: 'Сумма',
      align: 'end',
      template: (row) => formatKopecks(row.transaction.amount),
    },
    {
      id: 'category',
      name: 'Предлагаемая категория',
      template: (row) =>
        row.categoryId === null ? (
          <Text color="secondary">—</Text>
        ) : (
          (categoryNames.get(row.categoryId) ?? `#${row.categoryId}`)
        ),
    },
    {
      id: 'project',
      name: 'Проект',
      template: (row) =>
        row.projectId === null ? '—' : (projectNames.get(row.projectId) ?? `#${row.projectId}`),
    },
    {
      id: 'confidence',
      name: 'Уверенность',
      align: 'end',
      template: (row) => `${Math.round(row.confidence * 100)}%`,
    },
    {
      id: 'rules',
      name: 'Правила',
      template: (row) =>
        row.rulesCount === 0
          ? 'нет совпадений'
          : `${row.rulesCount}${row.matchedConditions.length > 0 ? ` · ${row.matchedConditions.join(', ')}` : ''}`,
    },
  ];

  let body: React.ReactNode;
  if (transactionsQuery.isLoading) {
    body = <SectionLoader />;
  } else if (transactionsQuery.isError) {
    body = (
      <Text variant="body-2" color="danger">
        {transactionsQuery.error.message}
      </Text>
    );
  } else if (candidates.length === 0) {
    body = (
      <EmptyState
        title="Нет операций без категории"
        description="За выбранный период все операции уже категоризированы"
      />
    );
  } else if (!dryRun) {
    body = (
      <div className={styles.stack}>
        <Text variant="body-2" color="secondary">
          Кандидатов без категории за период: {candidates.length}. Запустите предпросмотр —
          правила авторазнесения подберут категорию, ничего не меняя.
        </Text>
        <Button
          view="action"
          size="m"
          loading={dryRunMutation.isPending}
          onClick={runDryRun}
          qa="categorization-dry-run"
        >
          Предпросмотр
        </Button>
      </div>
    );
  } else {
    body = (
      <div className={styles.stack}>
        <Text variant="body-2" color="secondary" data-qa="categorization-summary">
          Проверено: {dryRun.summary.total} · совпало: {dryRun.summary.matched} · без
          совпадений: {dryRun.summary.unmatched}
        </Text>
        {rows.length === 0 ? (
          <Text variant="body-2">Предложений не найдено.</Text>
        ) : (
          <div className={styles.tableWrapper}>
            <Table
              columns={columns}
              data={rows}
              getRowId={(row) => String(row.transaction.id)}
              width="max"
              qa="categorization-suggestions-table"
            />
          </div>
        )}
        <Button
          view="outlined"
          size="s"
          onClick={() => setDryRun(null)}
          qa="categorization-rerun"
        >
          Изменить период и повторить
        </Button>
      </div>
    );
  }

  return (
    <Dialog open={open} onClose={handleClose} aria-labelledby="categorization-title" qa="categorization-modal">
      <Dialog.Header id="categorization-title" caption="Авторазнесение операций" />
      <Dialog.Body>
        <div className={styles.stack}>
          <div data-qa="categorization-period-picker">
            <RangeDatePicker
              label="Период"
              format="DD.MM.YYYY"
              value={periodValue}
              onUpdate={(value) => {
                if (!value) return;
                // Смена периода обесценивает прошлый предпросмотр.
                resetPreview();
                setPeriod({ from: toApiDate(value.start), to: toApiDate(value.end) });
              }}
              aria-label="Период авторазнесения"
            />
          </div>
          {body}
        </div>
      </Dialog.Body>
      <Dialog.Footer
        onClickButtonCancel={handleClose}
        textButtonCancel="Закрыть"
        textButtonApply={`Применить (${selected.size})`}
        onClickButtonApply={runApply}
        loading={applyMutation.isPending}
        propsButtonApply={{
          qa: 'categorization-apply',
          disabled: selected.size === 0 || dryRun === null || applicableRows.length === 0,
        }}
      />
    </Dialog>
  );
}
