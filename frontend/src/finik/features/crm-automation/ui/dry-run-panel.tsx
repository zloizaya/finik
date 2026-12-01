'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useState } from 'react';
import { Alert, Button, Label, Table, Text, TextInput } from '@gravity-ui/uikit';
import type { TableColumnConfig as TableColumn } from '@gravity-ui/uikit';
import { Play, TriangleExclamation } from '@gravity-ui/icons';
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
}

export function DryRunPanel({ ruleId, meta, canRun }: DryRunPanelProps) {
  const [entityId, setEntityId] = useState('');
  const [result, setResult] = useState<AutomationDryRunResult | null>(null);
  const [lastJobId, setLastJobId] = useState<number | null>(null);
  const testMutation = useTestAutomationRuleMutation();
  const runMutation = useRunAutomationRuleMutation();

  const parsedEntityId = Number(entityId);
  const entityIdValid = Number.isInteger(parsedEntityId) && parsedEntityId > 0;
  const unavailable = ruleId === null;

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
                <Text variant="caption-2" color="danger">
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
      <div className={styles.sectionHeader}>
        <div>
          <Text variant="subheader-1" as="h2" id="dry-run-title">
            Проверка на сущности
          </Text>
          <Text variant="caption-2" color="secondary">
            Dry-run не пишет в БД и не выполняет внешние вызовы.
          </Text>
        </div>
      </div>

      {unavailable ? (
        <Alert
          theme="info"
          title="Сначала сохраните правило"
          message="Проверка доступна только для сохранённого правила."
        />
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
            {result ? (
              <>
                <Alert
                  theme={result.matched ? 'success' : result.conditionsValid ? 'warning' : 'danger'}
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
                          <Text variant="caption-2" color="danger">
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
                  <Text variant="caption-2" color="secondary">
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
