'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useMemo, useState } from 'react';
import { Button, Checkbox, Label, Text, Tooltip } from '@gravity-ui/uikit';
import { AppDialog, ConfirmDialog } from '@/finik/shared/ui/app-dialog';
import { RangeDatePicker } from '@gravity-ui/date-components';
import type { RangeValue } from '@gravity-ui/date-components';
import type { DateTime } from '@gravity-ui/date-utils';
import { useQueryClient } from '@tanstack/react-query';
import { formatDateRu, fromApiDate, toApiDate, today } from '../../../shared/lib/date';
import { asKopecks, formatKopecks } from '../../../shared/lib/money';
import { notifyError, notifySuccess } from '../../../shared/lib/toasts';
import { TableSkeleton } from '../../../shared/ui/data-table';
import {
  useVatRetroAnalyzeMutation,
  useVatRetroApplyMutation,
} from '../api/vat-retro-api';
import {
  isVatRateChanged,
  type VatRetroReport,
} from '../../../entities/vat-retro';
import { computeVatRetroTotals } from '../model/vat-retro-totals';
import styles from './vat-retro-modal.module.css';

/** Период по умолчанию — как у бэкенда: последний год. */
function defaultRetroPeriod(): { from: string; to: string } {
  const to = today();
  const toDt = fromApiDate(to);
  return { from: toDt === null ? to : toApiDate(toDt.subtract(365, 'day')), to };
}

function rateCell(rate: number, included: boolean): string {
  return `${rate}% · ${included ? 'НДС включён' : 'без НДС'}`;
}

export interface VatRetroModalProps {
  open: boolean;
  onClose: () => void;
}

/**
 * Ретро-разбор НДС (N5.4) в правой offcanvas-панели:
 * analyze (dry-run) → предложения с чекбоксами → apply выбранных.
 */
export function VatRetroModal({ open, onClose }: VatRetroModalProps) {
  const [period, setPeriod] = useState<{ from: string; to: string }>(defaultRetroPeriod);
  const [report, setReport] = useState<VatRetroReport | null>(null);
  const [selected, setSelected] = useState<Set<number>>(new Set());
  const [confirmClose, setConfirmClose] = useState(false);

  const queryClient = useQueryClient();
  const analyzeMutation = useVatRetroAnalyzeMutation();
  const applyMutation = useVatRetroApplyMutation();

  const resetReport = () => {
    setReport(null);
    setSelected(new Set());
  };

  const performClose = () => {
    resetReport();
    setPeriod(defaultRetroPeriod());
    setConfirmClose(false);
    onClose();
  };

  const requestClose = () => {
    if (applyMutation.isPending || analyzeMutation.isPending) return;
    if (report !== null || selected.size > 0) {
      setConfirmClose(true);
      return;
    }
    performClose();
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
              result.suggestions
                .filter(isVatRateChanged)
                .map((suggestion) => suggestion.transactionId),
            ),
          );
        },
        onError: (error) =>
          notifyError('Не удалось выполнить анализ', error.message),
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
          notifySuccess(
            'Ретро-разбор применён',
            `Обновлено: ${result.applied}, пропущено: ${result.skipped}`,
          );
        }
        void queryClient.invalidateQueries({ queryKey: ['report'] });
        performClose();
      },
      onError: (error) => notifyError('Не удалось применить ставки', error.message),
    });
  };

  const rows = useMemo(() => report?.suggestions ?? [], [report]);
  const totals = useMemo(() => computeVatRetroTotals(rows, selected), [rows, selected]);
  const canApply = selected.size > 0 && report !== null;
  const applyDisabledReason = !report
    ? 'Сначала выполните анализ'
    : selected.size === 0
      ? 'Выберите хотя бы одно предложение'
      : undefined;

  const toggleSelected = (transactionId: number, checked: boolean) => {
    setSelected((previous) => {
      const next = new Set(previous);
      if (checked) next.add(transactionId);
      else next.delete(transactionId);
      return next;
    });
  };

  const footer = (
    <div className={styles.footerBar}>
      <Text variant="body-2" color="secondary">
        {report
          ? `Найдено: ${report.summary.total} · выбрано: ${selected.size}`
          : 'Анализ выполняется без изменения данных'}
      </Text>
      <div className={styles.footerButtons}>
        <Button view="outlined" onClick={requestClose} disabled={applyMutation.isPending}>
          Закрыть
        </Button>
        <Tooltip content={applyDisabledReason ?? 'Применить выбранные предложения к операциям'}>
          <span className={styles.actionAnchor} tabIndex={canApply ? undefined : 0}>
            <Button
              view="action"
              onClick={runApply}
              loading={applyMutation.isPending}
              disabled={!canApply}
              qa="vat-retro-apply"
            >
              Применить ({selected.size})
            </Button>
          </span>
        </Tooltip>
      </div>
    </div>
  );

  return (
    <>
      <AppDialog
        open={open}
        onClose={requestClose}
        title="Ретро-разбор НДС"
        titleId="vat-retro-title"
        subtitle={`Период: ${formatDateRu(period.from)} — ${formatDateRu(period.to)}`}
        variant="offcanvas"
        placement="right"
        size="l"
        width={560}
        qa="vat-retro-modal"
        closeLabel="Закрыть ретро-разбор НДС"
        footer={footer}
      >
        <div className={styles.stack}>
          <section className={styles.section} aria-label="Период анализа">
            <div className={styles.periodPicker} data-qa="vat-retro-period-picker">
              <RangeDatePicker
                label="Период"
                format="DD.MM.YYYY"
                value={periodValue}
                onUpdate={(value) => {
                  if (!value) return;
                  resetReport();
                  setPeriod({ from: toApiDate(value.start), to: toApiDate(value.end) });
                }}
                aria-label="Период ретро-разбора"
                disabled={analyzeMutation.isPending || applyMutation.isPending}
              />
            </div>
          </section>

          <div className={styles.callout}>
            <Text variant="body-2" color="secondary">
              Анализ пересчитает НДС по правилам за период. Данные не изменятся, пока вы не
              примените выбранные предложения.
            </Text>
          </div>

          {analyzeMutation.isPending ? (
            <TableSkeleton rows={4} columns={3} label="Анализ ретро-НДС" />
          ) : !report ? (
            <section className={styles.section} aria-label="Запуск анализа">
              <div>
                <Button
                  view="action"
                  onClick={runAnalyze}
                  loading={analyzeMutation.isPending}
                  qa="vat-retro-analyze"
                >
                  Проанализировать
                </Button>
              </div>
              {analyzeMutation.isError ? (
                <Text variant="body-2" color="danger" role="alert">
                  Не удалось выполнить анализ: {analyzeMutation.error.message}
                </Text>
              ) : null}
            </section>
          ) : (
            <>
              <section className={styles.section} aria-label="Итоги анализа">
                <Text
                  variant="body-2"
                  color="secondary"
                  className={styles.summaryText}
                  data-qa="vat-retro-summary"
                >
                  Проверено: {report.summary.total} · к изменению: {report.summary.suggested} · без
                  изменений: {report.summary.unchanged} · без правил: {report.summary.noRule}
                  {report.summary.truncated ? ' · список обрезан' : ''}
                </Text>
                <div className={styles.totalsGrid} data-qa="vat-retro-totals">
                  <div className={styles.totalsItem}>
                    <Text variant="caption-2" color="secondary">
                      НДС по выбранным: было
                    </Text>
                    <span className={styles.totalsValue}>
                      {formatKopecks(asKopecks(totals.before))}
                    </span>
                  </div>
                  <div className={styles.totalsItem}>
                    <Text variant="caption-2" color="secondary">
                      НДС по выбранным: станет
                    </Text>
                    <span className={styles.totalsValue}>
                      {formatKopecks(asKopecks(totals.after))}
                    </span>
                  </div>
                  <div className={styles.totalsItem}>
                    <Text variant="caption-2" color="secondary">
                      Изменение НДС
                    </Text>
                    <span className={styles.totalsValue}>
                      {totals.delta > 0 ? '+' : ''}
                      {formatKopecks(asKopecks(totals.delta))}
                    </span>
                  </div>
                </div>
              </section>

              <section className={styles.section} aria-label="Предложения по ставкам">
                {rows.length === 0 ? (
                  <Text variant="body-2">Предложений не найдено.</Text>
                ) : (
                  <div
                    className={styles.suggestions}
                    role="list"
                    data-qa="vat-retro-suggestions-table"
                  >
                    {rows.map((row) => {
                      const changed = isVatRateChanged(row);
                      return (
                        <div
                          key={row.transactionId}
                          role="listitem"
                          className={
                            changed
                              ? `${styles.suggestionCard} ${styles.suggestionCardChanged}`
                              : styles.suggestionCard
                          }
                        >
                          <Checkbox
                            checked={selected.has(row.transactionId)}
                            disabled={!changed}
                            onUpdate={(checked) => toggleSelected(row.transactionId, checked)}
                            aria-label={`Выбрать операцию #${row.transactionId}`}
                            qa={`vat-retro-checkbox-${row.transactionId}`}
                          />
                          <div className={styles.suggestionBody}>
                            <div className={styles.suggestionTop}>
                              <span className={styles.suggestionTitle}>
                                {row.description || 'без описания'} · #{row.transactionId}
                              </span>
                              <span className={styles.amount}>
                                {formatKopecks(asKopecks(row.amount))}
                              </span>
                            </div>
                            <div className={styles.suggestionMeta}>
                              {formatDateRu(row.date)} · уверенность{' '}
                              {Math.round(row.confidence * 100)}% · правило: {row.matchedRule}
                            </div>
                            <Text variant="body-2" className={styles.summaryText}>
                              Текущая ставка:{' '}
                              {row.currentRate === null ? (
                                <Label size="xs" theme="utility">
                                  ставки нет
                                </Label>
                              ) : (
                                rateCell(row.currentRate, row.currentIncluded)
                              )}{' '}
                              →{' '}
                              <span className={changed ? styles.suggested : undefined}>
                                {rateCell(row.suggestedRate, row.suggestedIncluded)}
                              </span>
                            </Text>
                            <span className={styles.suggestionMeta}>{row.reason}</span>
                          </div>
                        </div>
                      );
                    })}
                  </div>
                )}
                <div>
                  <Button
                    view="outlined"
                    size="s"
                    onClick={() => {
                      resetReport();
                    }}
                    qa="vat-retro-rerun"
                  >
                    Изменить период и повторить
                  </Button>
                </div>
              </section>
            </>
          )}
        </div>
      </AppDialog>

      <ConfirmDialog
        open={confirmClose}
        title="Закрыть без применения?"
        message="Результаты анализа и выбранные предложения не будут применены. Счёт и отчёты не изменятся."
        confirmLabel="Закрыть без применения"
        cancelLabel="Продолжить работу"
        danger
        onConfirm={performClose}
        onClose={() => setConfirmClose(false)}
        qa="vat-retro-discard-confirm"
      />
    </>
  );
}
