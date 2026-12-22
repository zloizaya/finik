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
import { Button, Checkbox, Label, Table, Text } from '@gravity-ui/uikit';
import { Dialog } from '@/finik/shared/ui/app-dialog';
import type { TableColumnConfig } from '@gravity-ui/uikit';
import { RangeDatePicker } from '@gravity-ui/date-components';
import type { RangeValue } from '@gravity-ui/date-components';
import type { DateTime } from '@gravity-ui/date-utils';
import { formatDateRu, fromApiDate, toApiDate, today } from '../../../shared/lib/date';
import { asKopecks, formatKopecks } from '../../../shared/lib/money';
import { notifyError, notifySuccess } from '../../../shared/lib/toasts';
import { SectionLoader } from '../../../shared/ui';
import {
  useVatRetroAnalyzeMutation,
  useVatRetroApplyMutation,
} from '../api/vat-retro-api';
import {
  isVatRateChanged,
  type VatRetroReport,
  type VatRetroSuggestion,
} from '../../../entities/vat-retro';
import styles from './vat-retro-modal.module.css';

/** Период по умолчанию — как у бэкенда: последний год. */
function defaultRetroPeriod(): { from: string; to: string } {
  const to = today();
  const toDt = fromApiDate(to);
  return { from: toDt === null ? to : toApiDate(toDt.subtract(1, 'year')), to };
}

function rateCell(rate: number, included: boolean): string {
  return `${rate}% · ${included ? 'НДС включён' : 'без НДС'}`;
}

export interface VatRetroModalProps {
  open: boolean;
  onClose: () => void;
}

/**
 * Ретро-разбор НДС (N5.4): analyze (обязательный dry-run) → список
 * предложений с чекбоксами → apply по выбранным операциям.
 */
export function VatRetroModal({ open, onClose }: VatRetroModalProps) {
  const [period, setPeriod] = useState<{ from: string; to: string }>(defaultRetroPeriod);
  const [report, setReport] = useState<VatRetroReport | null>(null);
  const [selected, setSelected] = useState<Set<number>>(new Set());

  const analyzeMutation = useVatRetroAnalyzeMutation();
  const applyMutation = useVatRetroApplyMutation();

  /** Сброс состояния в обработчике события (lint: setState-in-effect запрещён). */
  const resetReport = () => {
    setReport(null);
    setSelected(new Set());
  };

  const handleClose = () => {
    resetReport();
    setPeriod(defaultRetroPeriod());
    onClose();
  };

  const periodValue = useMemo<RangeValue<DateTime> | null>(() => {
    const start = fromApiDate(period.from);
    const end = fromApiDate(period.to);
    return start && end ? { start, end } : null;
  }, [period]);

  const runAnalyze = () => {
    analyzeMutation.mutate(
      { from: period.from, to: period.to },
      {
        onSuccess: (result) => {
          setReport(result);
          setSelected(
            new Set(
              result.suggestions.filter(isVatRateChanged).map((suggestion) => suggestion.transactionId),
            ),
          );
        },
        onError: (error) => notifyError('Не удалось выполнить анализ', error.message),
      },
    );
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
          notifySuccess('Ретро-разбор применён', `Обновлено: ${result.applied}, пропущено: ${result.skipped}`);
        }
        handleClose();
      },
      onError: (error) => notifyError('Не удалось применить ставки', error.message),
    });
  };

  const rows = report?.suggestions ?? [];

  const columns: TableColumnConfig<VatRetroSuggestion>[] = [
    {
      id: 'select',
      name: '',
      width: 40,
      template: (row) => (
        <Checkbox
          checked={selected.has(row.transactionId)}
          disabled={!isVatRateChanged(row)}
          onUpdate={(checked) =>
            setSelected((previous) => {
              const next = new Set(previous);
              if (checked) next.add(row.transactionId);
              else next.delete(row.transactionId);
              return next;
            })
          }
          aria-label={`Выбрать операцию #${row.transactionId}`}
          qa={`vat-retro-checkbox-${row.transactionId}`}
        />
      ),
    },
    { id: 'date', name: 'Дата', template: (row) => formatDateRu(row.date) },
    { id: 'description', name: 'Операция', template: (row) => row.description ?? 'без описания' },
    {
      id: 'amount',
      name: 'Сумма',
      align: 'end',
      template: (row) => formatKopecks(asKopecks(row.amount)),
    },
    {
      id: 'current',
      name: 'Текущая ставка',
      template: (row) =>
        row.currentRate === null ? (
          <Label size="xs" theme="utility">
            ставки нет
          </Label>
        ) : (
          rateCell(row.currentRate, row.currentIncluded)
        ),
    },
    {
      id: 'suggested',
      name: 'Предлагается',
      template: (row) => (
        <span className={isVatRateChanged(row) ? styles.suggested : undefined}>
          {rateCell(row.suggestedRate, row.suggestedIncluded)}
        </span>
      ),
    },
    {
      id: 'confidence',
      name: 'Уверенность',
      align: 'end',
      template: (row) => `${Math.round(row.confidence * 100)}%`,
    },
    {
      id: 'reason',
      name: 'Правило',
      template: (row) => `${row.matchedRule}: ${row.reason}`,
    },
  ];

  let body: React.ReactNode;
  if (analyzeMutation.isPending) {
    body = <SectionLoader />;
  } else if (!report) {
    body = (
      <div className={styles.stack}>
        <Text variant="body-2" color="secondary">
          Анализ пересчитает НДС по правилам за период. Данные не изменятся, пока вы не
          примените выбранные предложения.
        </Text>
        <Button
          view="action"
          size="m"
          loading={analyzeMutation.isPending}
          onClick={runAnalyze}
          qa="vat-retro-analyze"
        >
          Проанализировать
        </Button>
        {analyzeMutation.isError ? (
          <Text variant="body-2" color="danger">
            {analyzeMutation.error.message}
          </Text>
        ) : null}
      </div>
    );
  } else {
    const summary = report.summary;
    body = (
      <div className={styles.stack}>
        <Text variant="body-2" color="secondary" data-qa="vat-retro-summary">
          Проверено: {summary.total} · к изменению: {summary.suggested} · без изменений:{' '}
          {summary.unchanged} · без правил: {summary.noRule}
          {summary.truncated ? ' · список обрезан' : ''}
        </Text>
        {rows.length === 0 ? (
          <Text variant="body-2">Предложений не найдено.</Text>
        ) : (
          <div className={styles.tableWrapper}>
            <Table
              columns={columns}
              data={rows}
              getRowId={(row) => String(row.transactionId)}
              width="max"
              qa="vat-retro-suggestions-table"
            />
          </div>
        )}
        <Button view="outlined" size="s" onClick={() => setReport(null)} qa="vat-retro-rerun">
          Изменить период и повторить
        </Button>
      </div>
    );
  }

  return (
    <Dialog open={open} onClose={handleClose} aria-labelledby="vat-retro-title" qa="vat-retro-modal">
      <Dialog.Header id="vat-retro-title" caption="Ретро-разбор НДС" />
      <Dialog.Body>
        <div className={styles.stack}>
          <div data-qa="vat-retro-period-picker">
            <RangeDatePicker
              label="Период"
              format="DD.MM.YYYY"
              value={periodValue}
              onUpdate={(value) => {
                if (!value) return;
                // Смена периода обесценивает прошлый анализ.
                resetReport();
                setPeriod({ from: toApiDate(value.start), to: toApiDate(value.end) });
              }}
              aria-label="Период ретро-разбора"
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
          qa: 'vat-retro-apply',
          disabled: selected.size === 0 || report === null,
        }}
      />
    </Dialog>
  );
}
