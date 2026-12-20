'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useState } from 'react';
import { Alert, Button, Icon, Label, Loader, Table, Text, TextInput } from '@gravity-ui/uikit';
import type { TableColumnConfig as TableColumn } from '@gravity-ui/uikit';
import { CircleInfo, Play, TriangleExclamation } from '@gravity-ui/icons';
import {
  type AutomationDryRunAction,
  type AutomationDryRunResult,
  type AutomationMeta,
  type AutomationRule,
  automationActionLabel,
  automationEntityLabel,
  automationEventLabel,
  automationSkippedReasonLabel,
} from '@/finik/entities/crm-automation';
import { errorToMessage } from '@/finik/shared/lib/form';
import { notifyError, notifySuccess } from '@/finik/shared/lib/toasts';
import {
  useRunAutomationRuleMutation,
  useTestAutomationRuleMutation,
} from '../api/crm-automation-api';
import { describeRuleConditions } from '../lib/rules-list-view';
import styles from './crm-automation.module.css';

interface DryRunPanelProps {
  ruleId: number | null;
  meta: AutomationMeta | undefined;
  canRun: boolean;
  onSaveDraft?: () => void;
  draftSaving?: boolean;
  /** Контекст правила для заголовка/подписи в drawer (необязательно). */
  rule?: AutomationRule | null;
  titleId?: string;
}

type DryRunStatus = 'success' | 'warning' | 'danger';

function dryRunStatus(result: AutomationDryRunResult): DryRunStatus {
  const hasErrors =
    !result.conditionsValid ||
    result.conditionsErrors.length > 0 ||
    result.plannedActions.some((action) => !action.valid);
  if (hasErrors) return 'danger';
  return result.matched ? 'success' : 'warning';
}

function dryRunStatusLabel(status: DryRunStatus): string {
  if (status === 'success') return 'Успешно';
  if (status === 'danger') return 'Ошибка';
  return 'Предупреждение';
}

function describeMatchedPath(
  path: string,
  rule: AutomationRule | null,
  meta: AutomationMeta | undefined,
): string | null {
  if (!rule) return null;
  const match = /^conditions\.(\d+)/.exec(path);
  if (!match) return null;
  const line = describeRuleConditions(rule, meta)[Number(match[1])];
  return line ?? null;
}

function actionParamsPreview(params: Record<string, unknown>): string {
  const entries = Object.entries(params).filter(
    ([key, value]) => key !== 'then' && key !== 'else' && value !== undefined,
  );
  if (entries.length === 0) return '';
  try {
    return JSON.stringify(Object.fromEntries(entries));
  } catch {
    return '';
  }
}

export function DryRunPanel({
  ruleId,
  meta,
  canRun,
  onSaveDraft,
  draftSaving = false,
  rule = null,
  titleId = 'dry-run-title',
}: DryRunPanelProps) {
  const [entityId, setEntityId] = useState('');
  const [result, setResult] = useState<AutomationDryRunResult | null>(null);
  const [lastJobId, setLastJobId] = useState<number | null>(null);
  const [error, setError] = useState<string | null>(null);
  const testMutation = useTestAutomationRuleMutation();
  const runMutation = useRunAutomationRuleMutation();

  const parsedEntityId = Number(entityId);
  const entityIdValid = Number.isInteger(parsedEntityId) && parsedEntityId > 0;
  const unavailable = ruleId === null;
  const status = result ? dryRunStatus(result) : null;
  const loading = testMutation.isPending;

  const handleTest = () => {
    if (ruleId === null || !entityIdValid || testMutation.isPending) return;
    setLastJobId(null);
    setError(null);
    setResult(null);
    testMutation.mutate(
      { id: ruleId, entityId: parsedEntityId },
      {
        onSuccess: (data) => {
          setResult(data);
          notifySuccess(
            'Проверка выполнена',
            data.matched
              ? `Правило будет выполнено. Плановых действий: ${data.plannedActions.length}.`
              : automationSkippedReasonLabel(data.skippedReason),
          );
        },
        onError: (mutationError) => {
          const message = errorToMessage(mutationError);
          setError(message);
          notifyError('Не удалось выполнить проверку', message);
        },
      },
    );
  };

  const handleRun = () => {
    if (ruleId === null || !entityIdValid || runMutation.isPending) return;
    setError(null);
    runMutation.mutate(
      { id: ruleId, entityId: parsedEntityId },
      {
        onSuccess: (data) => {
          setLastJobId(data.jobId);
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

  const plannedColumns: TableColumn<AutomationDryRunAction>[] = [
    {
      id: 'index',
      name: '#',
      width: 40,
      template: (action) => action.index + 1,
    },
    {
      id: 'type',
      name: 'Действие',
      template: (action) => {
        const paramsPreview = actionParamsPreview(action.params);
        return (
          <div className={styles.actionCell}>
            <span className={styles.nowrap}>
              {automationActionLabel(meta, action.type)}
              {action.type === 'branch' ? (
                <Label size="xs" theme="utility" className={styles.inlineLabel}>
                  branch
                </Label>
              ) : null}
            </span>
            {paramsPreview !== '' ? (
              <code className={styles.actionParams} title={paramsPreview}>
                {paramsPreview}
              </code>
            ) : null}
          </div>
        );
      },
    },
    {
      id: 'valid',
      name: 'Валидно',
      template: (action) =>
        action.valid ? (
          <Label size="xs" theme="success">
            Да
          </Label>
        ) : (
          <Label size="xs" theme="danger">
            Нет
          </Label>
        ),
    },
    {
      id: 'errors',
      name: 'Ошибки',
      template: (action) =>
        action.errors.length === 0 ? (
          '—'
        ) : (
          <ul className={styles.errorList}>
            {action.errors.map((errorEntry, index) => (
              <li key={`${errorEntry.path}-${index}`}>
                <Text variant="caption-2" color="danger-heavy">
                  {errorEntry.path}: {errorEntry.message}
                </Text>
              </li>
            ))}
          </ul>
        ),
    },
  ];

  return (
    <section className={styles.dryRunPanel} aria-labelledby={titleId}>
      <div className={styles.dryRunIntro}>
        <Text variant="subheader-2" as="h3" id={titleId}>
          Проверка на сущности
        </Text>
        <Text variant="caption-2" color="complementary">
          Dry-run не пишет в БД и не выполняет внешние вызовы.
        </Text>
        {rule ? (
          <Text variant="caption-2" color="secondary" qa="automation-dry-run-rule-context">
            {automationEntityLabel(meta, rule.entity)} · {automationEventLabel(meta, rule.event)}
          </Text>
        ) : null}
      </div>

      {unavailable ? (
        <div className={styles.unsavedPanel} role="status" data-qa="automation-dry-run-unsaved">
          <Icon data={CircleInfo} size={18} className={styles.unsavedIcon} aria-hidden />
          <div className={styles.unsavedText}>
            <Text variant="body-1">Сначала сохраните правило…</Text>
            <Text variant="caption-2" color="complementary">
              Проверка доступна только для сохранённого правила. Сохранённый черновик не создаёт
              правило — после него нажмите «Создать правило».
            </Text>
          </div>
          {onSaveDraft ? (
            <Button
              view="outlined"
              size="s"
              loading={draftSaving}
              onClick={onSaveDraft}
              qa="automation-dry-run-save-draft"
            >
              Сохранить черновик
            </Button>
          ) : null}
        </div>
      ) : (
        <>
          <div className={styles.dryRunControls}>
            <TextInput
              label="ID сущности"
              value={entityId}
              controlProps={{ inputMode: 'numeric', 'aria-label': 'ID сущности для проверки' }}
              placeholder="Например, 42"
              onUpdate={setEntityId}
              validationState={entityId !== '' && !entityIdValid ? 'invalid' : undefined}
              errorMessage={entityId !== '' && !entityIdValid ? 'Укажите положительный ID.' : undefined}
              qa="automation-dry-run-entity-id"
            />
            <Button
              view="action"
              loading={testMutation.isPending}
              disabled={!entityIdValid || testMutation.isPending}
              onClick={handleTest}
              qa="automation-dry-run-test"
            >
              Проверить
            </Button>
            {canRun ? (
              <Button
                view="outlined"
                loading={runMutation.isPending}
                disabled={!entityIdValid || runMutation.isPending}
                onClick={handleRun}
                qa="automation-dry-run-run"
              >
                <Button.Icon>
                  <Play width={16} height={16} aria-hidden />
                </Button.Icon>
                Запустить
              </Button>
            ) : null}
          </div>

          {lastJobId !== null ? (
            <Alert
              theme="success"
              title="Запуск поставлен в очередь"
              message={`Job #${lastJobId}. Результат появится в журнале срабатываний.`}
              qa="automation-run-queued"
            />
          ) : null}

          <div aria-live="polite" aria-busy={loading} className={styles.dryRunResult}>
            {loading ? (
              <div className={styles.dryRunLoading} role="status" data-qa="automation-dry-run-loading">
                <Loader size="m" />
                <Text variant="body-2">Проверка правила…</Text>
              </div>
            ) : error !== null ? (
              <Alert
                theme="danger"
                title="Не удалось выполнить проверку"
                message={error}
                qa="automation-dry-run-error"
                actions={
                  <Button
                    view="outlined"
                    size="s"
                    disabled={!entityIdValid}
                    onClick={handleTest}
                    qa="automation-dry-run-retry"
                  >
                    Повторить
                  </Button>
                }
              />
            ) : result && status ? (
              <>
                <div className={styles.resultSummary}>
                  <Label size="s" theme={status} className={styles.statusLabel}>
                    {dryRunStatusLabel(status)}
                  </Label>
                  <Text variant="caption-2" color="complementary">
                    {result.matched
                      ? 'Правило будет выполнено для выбранной сущности.'
                      : 'Правило не будет выполнено для выбранной сущности.'}
                  </Text>
                </div>
                <Alert
                  theme={status === 'danger' ? 'danger' : status}
                  title={
                    result.matched
                      ? 'Условия совпали'
                      : automationSkippedReasonLabel(result.skippedReason)
                  }
                  qa="automation-dry-run-result"
                  message={
                    result.matched
                      ? `Плановых действий: ${result.plannedActions.length}.`
                      : 'Правило не будет выполнено для этой сущности.'
                  }
                />

                <div className={styles.dryRunSection} data-qa="automation-dry-run-conditions">
                  <Text variant="subheader-2" as="h4">
                    Пройденные условия
                  </Text>
                  {result.matchedPaths.length > 0 ? (
                    <ul className={styles.plainList}>
                      {result.matchedPaths.map((path) => {
                        const human = describeMatchedPath(path, rule, meta);
                        return (
                          <li key={path}>
                            {human ? (
                              <Text as="span" className={styles.matchedConditionText}>
                                {human}
                                {' '}
                              </Text>
                            ) : null}
                            <Text variant="code-1" as="span" color={human ? 'complementary' : undefined}>
                              {path}
                            </Text>
                          </li>
                        );
                      })}
                    </ul>
                  ) : (
                    <Text variant="body-1" color="complementary">
                      {result.matched ? 'Все условия пройдены.' : 'Нет пройденных условий.'}
                    </Text>
                  )}

                  {!result.matched ? (
                    <div className={styles.dryRunSubsection}>
                      <Text variant="subheader-2" as="h4">
                        Не пройденные условия
                      </Text>
                      <Text variant="body-1" color="warning-heavy">
                        {automationSkippedReasonLabel(result.skippedReason)}
                      </Text>
                    </div>
                  ) : null}

                  {result.conditionsErrors.length > 0 ? (
                    <div className={styles.dryRunSubsection}>
                      <Text variant="subheader-2" as="h4">
                        Ошибки условий
                      </Text>
                      <ul className={styles.errorList}>
                        {result.conditionsErrors.map((errorEntry, index) => (
                          <li key={`${errorEntry.path}-${index}`}>
                            <Text variant="caption-2" color="danger-heavy">
                              {errorEntry.path}: {errorEntry.message}
                            </Text>
                          </li>
                        ))}
                      </ul>
                    </div>
                  ) : null}
                </div>

                <div className={styles.dryRunSection} data-qa="automation-dry-run-planned-actions">
                  <Text variant="subheader-2" as="h4">
                    Запланированные действия
                  </Text>
                  {result.plannedActions.length > 0 ? (
                    <Table
                      columns={plannedColumns}
                      data={result.plannedActions}
                      width="max"
                      qa="automation-dry-run-actions"
                    />
                  ) : (
                    <Text
                      variant="body-1"
                      color="complementary"
                      qa="automation-dry-run-actions-empty"
                    >
                      <Icon data={TriangleExclamation} size={14} aria-hidden /> Нет запланированных действий.
                    </Text>
                  )}
                </div>
              </>
            ) : (
              <div className={styles.dryRunEmpty} data-qa="automation-dry-run-empty">
                <Icon data={CircleInfo} size={18} className={styles.unsavedIcon} aria-hidden />
                <Text variant="body-1" color="secondary">
                  Укажите ID сущности и нажмите «Проверить» — результаты проверки появятся здесь.
                </Text>
              </div>
            )}
          </div>
        </>
      )}
    </section>
  );
}
