'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useState } from 'react';
import { Alert, Button, Icon, Label, Table, Text, TextInput } from '@gravity-ui/uikit';
import type { TableColumnConfig as TableColumn } from '@gravity-ui/uikit';
import { CircleInfo, Play, TriangleExclamation } from '@gravity-ui/icons';
import {
  type AutomationDryRunAction,
  type AutomationDryRunResult,
  type AutomationMeta,
  automationActionLabel,
  automationSkippedReasonLabel,
} from '../../../entities/crm-automation';
import { errorToMessage } from '../../../shared/lib/form';
import { notifyError, notifySuccess } from '../../../shared/lib/toasts';
import {
  useRunAutomationRuleMutation,
  useTestAutomationRuleMutation,
} from '../api/crm-automation-api';
import styles from './crm-automation.module.css';

interface DryRunPanelProps {
  ruleId: number | null;
  meta: AutomationMeta | undefined;
  canRun: boolean;
  onSaveDraft?: () => void;
  draftSaving?: boolean;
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

export function DryRunPanel({
  ruleId,
  meta,
  canRun,
  onSaveDraft,
  draftSaving = false,
}: DryRunPanelProps) {
  const [entityId, setEntityId] = useState('');
  const [result, setResult] = useState<AutomationDryRunResult | null>(null);
  const [lastJobId, setLastJobId] = useState<number | null>(null);
  const testMutation = useTestAutomationRuleMutation();
  const runMutation = useRunAutomationRuleMutation();

  const parsedEntityId = Number(entityId);
  const entityIdValid = Number.isInteger(parsedEntityId) && parsedEntityId > 0;
  const unavailable = ruleId === null;
  const status = result ? dryRunStatus(result) : null;

  const handleTest = () => {
    if (ruleId === null || !entityIdValid) return;
    setLastJobId(null);
    testMutation.mutate(
      { id: ruleId, entityId: parsedEntityId },
      {
        onSuccess: (data) => setResult(data),
        onError: (error) => notifyError('Не удалось выполнить проверку', errorToMessage(error)),
      },
    );
  };

  const handleRun = () => {
    if (ruleId === null || !entityIdValid) return;
    runMutation.mutate(
      { id: ruleId, entityId: parsedEntityId },
      {
        onSuccess: (data) => {
          setLastJobId(data.jobId);
          notifySuccess('Правило поставлено в очередь', `Job #${data.jobId}`);
        },
        onError: (error) => notifyError('Не удалось запустить правило', errorToMessage(error)),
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
      template: (action) => (
        <span className={styles.nowrap}>
          {automationActionLabel(meta, action.type)}
          {action.type === 'branch' ? (
            <Label size="xs" theme="utility" className={styles.inlineLabel}>
              branch
            </Label>
          ) : null}
        </span>
      ),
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
            {action.errors.map((error, index) => (
              <li key={`${error.path}-${index}`}>
                <Text variant="caption-2" color="danger-heavy">
                  {error.path}: {error.message}
                </Text>
              </li>
            ))}
          </ul>
        ),
    },
  ];

  return (
    <section className={styles.dryRunPanel} aria-labelledby="dry-run-title">
      <div className={styles.dryRunIntro}>
        <Text variant="subheader-2" as="h3" id="dry-run-title">
          Проверка на сущности
        </Text>
        <Text variant="caption-2" color="complementary">
          Dry-run не пишет в БД и не выполняет внешние вызовы.
        </Text>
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
              controlProps={{ inputMode: 'numeric' }}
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

          <div aria-live="polite" className={styles.dryRunResult}>
            {result && status ? (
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

                {result.matchedPaths.length > 0 ? (
                  <div>
                    <Text variant="subheader-2" as="h3">
                      Совпавшие условия
                    </Text>
                    <ul className={styles.plainList}>
                      {result.matchedPaths.map((path) => (
                        <li key={path}>
                          <Text variant="code-1" as="span">
                            {path}
                          </Text>
                        </li>
                      ))}
                    </ul>
                  </div>
                ) : null}

                {result.conditionsErrors.length > 0 ? (
                  <div>
                    <Text variant="subheader-2" as="h3">
                      Ошибки условий
                    </Text>
                    <ul className={styles.errorList}>
                      {result.conditionsErrors.map((error, index) => (
                        <li key={`${error.path}-${index}`}>
                          <Text variant="caption-2" color="danger-heavy">
                            {error.path}: {error.message}
                          </Text>
                        </li>
                      ))}
                    </ul>
                  </div>
                ) : null}

                {result.plannedActions.length > 0 ? (
                  <Table
                    columns={plannedColumns}
                    data={result.plannedActions}
                    width="max"
                    qa="automation-dry-run-actions"
                  />
                ) : (
                  <Text variant="caption-2" color="complementary">
                    <TriangleExclamation width={14} height={14} aria-hidden /> Нет запланированных действий.
                  </Text>
                )}
              </>
            ) : null}
          </div>
        </>
      )}
    </section>
  );
}
