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

import { useState } from 'react';
import { Button, Card, DropdownMenu, Label, Progress, Text, TextInput } from '@gravity-ui/uikit';
import { Dialog } from '@/finik/shared/ui/app-dialog';
import type { DropdownMenuItem, ProgressTheme } from '@gravity-ui/uikit';
import { ArrowRight, Pencil, Plus, TrashBin, TriangleExclamation } from '@gravity-ui/icons';
import { dateTime } from '@gravity-ui/date-utils';
import { ApiError } from '../../shared/api/http-client';
import { formatKopecks, parseRublesInput } from '../../shared/lib/money';
import { API_DATE_FORMAT, UI_DATE_FORMAT } from '../../shared/lib/date';
import { notifyConflict, notifyError, notifySuccess } from '../../shared/lib/toasts';
import {
  ConfirmDialog,
  DataPagination,
  EmptyState,
  ErrorState,
  PageHeader,
  SectionLoader,
} from '../../shared/ui';
import { usePageState } from '../../shared/lib/use-pagination';
import type { Budget, BudgetUsage } from '../../entities/budget';
import {
  useBudgetPlanQuery,
  useBudgetUsageQuery,
  useBudgetsQuery,
  useDeleteBudgetMutation,
  usePlanVsFactQuery,
  useSetBudgetPlanMutation,
} from '../../features/budgets/api/budget-api';
import { BudgetFormModal } from '../../features/budgets/ui/budget-form-modal';
import { useProjectNameMap } from '../../features/projects/api/projects-api';
import { useAuthStore } from '../../features/auth/model/auth-store';
import { AuditHistoryTab } from '../../features/audit/ui/audit-history-tab';
import styles from './budgets-page.module.css';

/**
 * Local API-date formatter: shared/lib/date.ts still calls dateTime(value, format)
 * positionally, which @gravity-ui/date-utils 2.7 ignores (parses as "now") —
 * use object-signature call until the shared helper is fixed.
 */
function formatDateRu(value: string): string {
  const parsed = dateTime({ input: value, format: API_DATE_FORMAT });
  return parsed.isValid() ? parsed.format(UI_DATE_FORMAT) : value;
}

function budgetTitle(budget: Budget): string {
  return budget.categoryName ?? 'Все расходы';
}

/** Progress color by consumption: over limit — danger, threshold reached — warning, else success. */
function usageProgressTheme(usage: BudgetUsage): ProgressTheme {
  if (usage.percent >= 100 || usage.thresholdExceeded) return 'danger';
  if (usage.percent >= 50) return 'warning';
  return 'success';
}

/**
 * Single budget card with a live usage query (GET /budgets/{id}/usage).
 * The uikit Progress bar switches its theme by consumption (theme/color — the only
 * supported styling knobs of Progress in uikit 7.49).
 */
function BudgetUsageCard({
  budget,
  projectNames,
  onEdit,
  onDelete,
}: {
  budget: Budget;
  projectNames: Map<number, string>;
  onEdit: (budget: Budget) => void;
  onDelete: (budget: Budget) => void;
}) {
  const usageQuery = useBudgetUsageQuery(budget.id);
  const usage = usageQuery.data;
  const exceeded = usage?.thresholdExceeded ?? false;
  const canViewHistory = useAuthStore((s) => s.grants.settings === true);
  const [detailsOpen, setDetailsOpen] = useState(false);

  const items: DropdownMenuItem[] = [
    {
      action: () => onEdit(budget),
      text: 'Редактировать',
      iconStart: <Pencil width={16} height={16} />,
      qa: `budget-edit-${budget.id}`,
    },
    {
      action: () => setDetailsOpen(true),
      text: 'Перейти к деталям',
      iconStart: <ArrowRight width={16} height={16} />,
    },
    {
      action: () => onDelete(budget),
      text: 'Удалить',
      theme: 'danger',
      iconStart: <TrashBin width={16} height={16} />,
      qa: `budget-delete-${budget.id}`,
    },
  ];

  return (
    <Card
      view="outlined"
      className={styles.card}
      qa={`budget-card-${budget.id}`}
    >
      <div className={styles.cardHeader}>
        <h3 className={styles.cardTitle}>{budgetTitle(budget)}</h3>
        <DropdownMenu
          aria-label={`Действия с бюджетом «${budgetTitle(budget)}»`}
          items={items}
        />
      </div>

      <div className={styles.cardLabel}>
        <Label theme="info"
          size="xs"
          qa={`budget-period-${budget.id}`}>{`${formatDateRu(budget.periodStart)} — ${formatDateRu(budget.periodEnd)}`}</Label>
        {budget.projectId !== null ? (
          <Label size="xs" qa={`budget-project-${budget.id}`}>
            {projectNames.get(budget.projectId) ?? `#${budget.projectId}`}
          </Label>
        ) : null}
        {budget.departmentName !== null ? (
          <Label size="xs" qa={`budget-department-${budget.id}`}>{budget.departmentName}</Label>
        ) : null}
      </div>

      <div className={styles.dataRow}>
        <Text variant="body-2" color="secondary">
          Лимит
        </Text>
        <Text variant="body-2" className={styles.dataValue}>
          {formatKopecks(budget.limit)}
        </Text>
      </div>

      {usageQuery.isLoading ? (
        <Progress value={0} size="s" loading qa={`budget-progress-loading-${budget.id}`} />
      ) : usageQuery.isError || !usage ? (
        <div className={styles.usageError}>
          <Text variant="body-1" color="danger">
            Не удалось загрузить расход
          </Text>
          <Button size="s" view="outlined" onClick={() => void usageQuery.refetch()}>
            Повторить
          </Button>
        </div>
      ) : (
        <>
          <Progress
            value={Math.min(usage.percent, 100)}
            theme={usageProgressTheme(usage)}
            size="s"
            qa={`budget-progress-${budget.id}`}
          />
          <div className={styles.dataRow}>
            <Text variant="body-2" color="secondary">
              Потрачено
            </Text>
            <Text
              variant="body-2"
              className={exceeded ? styles.dataValueDanger : styles.dataValue}
            >
              {formatKopecks(usage.spent)} · {usage.percent}%
            </Text>
          </div>
        </>
      )}

      {exceeded ? (
        <div className={styles.thresholdWarning}>
          <TriangleExclamation width={16} height={16} aria-hidden />
          <Text variant="body-2">Порог превышен</Text>
        </div>
      ) : null}

      <div className={styles.cardFooter}>
        <Button view="flat" size="s" onClick={() => setDetailsOpen(true)} qa={`budget-details-${budget.id}`}>
          Подробнее
          <ArrowRight width={16} height={16} />
        </Button>
      </div>

      <Dialog
        open={detailsOpen}
        onClose={() => setDetailsOpen(false)}
        size="l"
        aria-label={`Детали бюджета «${budgetTitle(budget)}»`}
      >
        <Dialog.Header caption={`Бюджет: ${budgetTitle(budget)}`} />
        <Dialog.Body>
          <div className={styles.detailsBody}>
            <PlanFactSection budget={budget} />
            {canViewHistory ? (
              <div className={styles.historyBlock}>
                <Text variant="subheader-2">История</Text>
                <AuditHistoryTab entityType="budget" entityId={String(budget.id)} />
              </div>
            ) : null}
          </div>
        </Dialog.Body>
        <Dialog.Footer
          onClickButtonCancel={() => setDetailsOpen(false)}
          textButtonCancel="Закрыть"
        />
      </Dialog>
    </Card>
  );
}

/** «План-факт»: месячный план бюджета + отклонение факта от плана по месяцам. */
function PlanFactSection({ budget }: { budget: Budget }) {
  const planQuery = useBudgetPlanQuery(budget.id);
  const vsFactQuery = usePlanVsFactQuery(budget.id, budget.periodStart, budget.periodEnd);
  const setPlanMutation = useSetBudgetPlanMutation();
  const [amountInput, setAmountInput] = useState('');
  const [saving, setSaving] = useState(false);

  const planAmount = planQuery.data?.planAmount ?? null;

  const handleSave = () => {
    const trimmed = amountInput.trim();
    if (trimmed === '') {
      setSaving(true);
      setPlanMutation.mutate(
        { id: budget.id, planAmount: null },
        {
          onSuccess: () => {
            notifySuccess('Месячный план очищен', budgetTitle(budget));
            setAmountInput('');
            setSaving(false);
          },
          onError: (error) => {
            notifyError('Не удалось обновить план', error.message);
            setSaving(false);
          },
        },
      );
      return;
    }
    const parsed = parseRublesInput(trimmed);
    if (parsed === null) {
      notifyError('Некорректная сумма', 'Введите сумму в рублях, например 100000');
      return;
    }
    setSaving(true);
    setPlanMutation.mutate(
      { id: budget.id, planAmount: parsed },
      {
        onSuccess: () => {
          notifySuccess('Месячный план сохранён', budgetTitle(budget));
          setAmountInput('');
          setSaving(false);
        },
        onError: (error) => {
          notifyError('Не удалось обновить план', error.message);
          setSaving(false);
        },
      },
    );
  };

  if (planQuery.isLoading || vsFactQuery.isLoading) return <SectionLoader />;
  if (planQuery.isError || vsFactQuery.isError) {
    return (
      <ErrorState
        message={planQuery.error?.message ?? vsFactQuery.error?.message ?? 'Не удалось загрузить план-факт'}
        onRetry={() => {
          void planQuery.refetch();
          void vsFactQuery.refetch();
        }}
      />
    );
  }
  const vsFact = vsFactQuery.data;
  const rows = vsFact?.byPeriod ?? [];
  const loadingPlan = saving || setPlanMutation.isPending;
  const currentText = planAmount === null ? 'План не задан' : `${formatKopecks(planAmount)} в месяц`;

  return (
    <div className={styles.planFact} data-qa={`budget-plan-fact-${budget.id}`}>
      <div className={styles.planEditor}>
        <Text variant="caption-1" color="secondary">
          Месячный план: {currentText}
        </Text>
        <div className={styles.planEditorRow}>
          <TextInput
            placeholder="Сумма в рублях"
            value={amountInput}
            onUpdate={setAmountInput}
            disabled={loadingPlan}
            className={styles.planInput}
            qa={`budget-plan-input-${budget.id}`}
          />
          <Button view="action" size="m" onClick={handleSave} loading={loadingPlan} qa={`budget-plan-save-${budget.id}`}>
            Сохранить
          </Button>
          <Button view="outlined" size="m" onClick={() => setAmountInput('')} disabled={loadingPlan} qa={`budget-plan-clear-${budget.id}`}>
            Очистить
          </Button>
        </div>
        <Text variant="caption-1" color="secondary">
          Оставьте пустым, чтобы снять план для месяцев без явного расписания.
        </Text>
      </div>

      {vsFact ? (
        <div className={styles.planFactTableWrap}>
          <table className={styles.planFactTable}>
            <thead>
              <tr>
                <th>Период</th>
                <th>План</th>
                <th>Факт</th>
                <th>Отклонение</th>
                <th>%</th>
              </tr>
            </thead>
            <tbody>
              {rows.length === 0 ? (
                <tr>
                  <td colSpan={5} className={styles.planFactEmpty}>
                    По плану на период нет данных
                  </td>
                </tr>
              ) : (
                rows.map((row) => (
                  <tr key={row.periodStart}>
                    <td>
                      {formatDateRu(row.periodStart)} — {formatDateRu(row.periodEnd)}
                    </td>
                    <td>{formatKopecks(row.planned)}</td>
                    <td>{formatKopecks(row.actual)}</td>
                    <td className={row.variance < 0 ? styles.varianceDanger : undefined}>
                      {formatKopecks(row.variance)}
                    </td>
                    <td>{row.variancePercent === null ? '—' : `${row.variancePercent}%`}</td>
                  </tr>
                ))
              )}
            </tbody>
            <tfoot>
              <tr>
                <td>Итого</td>
                <td>{formatKopecks(vsFact.planned)}</td>
                <td>{formatKopecks(vsFact.actual)}</td>
                <td className={vsFact.variance < 0 ? styles.varianceDanger : undefined}>
                  {formatKopecks(vsFact.variance)}
                </td>
                <td>{vsFact.variancePercent === null ? '—' : `${vsFact.variancePercent}%`}</td>
              </tr>
            </tfoot>
          </table>
        </div>
      ) : null}
    </div>
  );
}

/** Budgets page: card grid with live usage, create/edit dialog, delete confirmation. */
export function BudgetsPage() {
  const paging = usePageState();
  const budgetsQuery = useBudgetsQuery(paging.params);
  const projectNames = useProjectNameMap(
    (budgetsQuery.data?.items ?? [])
      .map((budget) => budget.projectId)
      .filter((id): id is number => id !== null),
  );
  const deleteMutation = useDeleteBudgetMutation();

  const [creating, setCreating] = useState(false);
  const [editing, setEditing] = useState<Budget | null>(null);
  const [deleting, setDeleting] = useState<Budget | null>(null);

  const handleDelete = () => {
    if (!deleting) return;
    const target = deleting;
    deleteMutation.mutate(target.id, {
      onSuccess: () => {
        notifySuccess('Бюджет удалён', budgetTitle(target));
        setDeleting(null);
      },
      onError: (error) => {
        if (error instanceof ApiError && error.status === 409) {
          notifyConflict(error.message);
        } else {
          notifyError('Не удалось удалить бюджет', error.message);
        }
        setDeleting(null);
      },
    });
  };

  let content: React.ReactNode;
  if (budgetsQuery.isLoading) {
    content = <SectionLoader />;
  } else if (budgetsQuery.isError) {
    content = (
      <ErrorState
        message={budgetsQuery.error.message}
        onRetry={() => void budgetsQuery.refetch()}
      />
    );
  } else if (!budgetsQuery.data || budgetsQuery.data.items.length === 0) {
    content = (
      <EmptyState
        title="Бюджетов пока нет"
        description="Создайте бюджет, чтобы следить за расходами по категориям"
        action={
          <Button view="action" onClick={() => setCreating(true)} qa="budget-create-empty">
            <Plus width={16} height={16} aria-hidden />
            Создать бюджет
          </Button>
        }
      />
    );
  } else {
    content = (
      <>
        <div className={styles.cardsGrid} aria-label="Бюджеты">
          {budgetsQuery.data.items.map((budget) => (
            <BudgetUsageCard
              key={budget.id}
              budget={budget}
              projectNames={projectNames}
              onEdit={setEditing}
              onDelete={setDeleting}
            />
          ))}
        </div>
        <DataPagination page={budgetsQuery.data} onPageChange={paging.onPageChange} />
      </>
    );
  }

  return (
    <div className={styles.page}>
      <PageHeader
        title="Бюджеты"
        subtitle="Лимиты расходов по категориям и контроль порогов"
        actions={
          <Button view="action" onClick={() => setCreating(true)} qa="budget-create">
            <Plus width={16} height={16} aria-hidden />
            Создать бюджет
          </Button>
        }
      />
      {content}

      <BudgetFormModal
        open={creating || editing !== null}
        mode={editing ? 'edit' : 'create'}
        budget={editing}
        onClose={() => {
          setCreating(false);
          setEditing(null);
        }}
      />

      <ConfirmDialog
        open={deleting !== null}
        title="Удалить бюджет?"
        message={
          <>
            Бюджет «{deleting ? budgetTitle(deleting) : ''}» на период{' '}
            {deleting
              ? `${formatDateRu(deleting.periodStart)} — ${formatDateRu(deleting.periodEnd)}`
              : ''}{' '}
            будет удалён безвозвратно. Историю расходов это не затронет.
          </>
        }
        confirmLabel="Удалить"
        danger
        loading={deleteMutation.isPending}
        onConfirm={handleDelete}
        onClose={() => setDeleting(null)}
      />
    </div>
  );
}
