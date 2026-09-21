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
import { Button, Card, DropdownMenu, Label, Progress, Text } from '@gravity-ui/uikit';
import type { DropdownMenuItem, ProgressTheme } from '@gravity-ui/uikit';
import { Pencil, Plus, TrashBin, TriangleExclamation } from '@gravity-ui/icons';
import { dateTime } from '@gravity-ui/date-utils';
import type { DateTime } from '@gravity-ui/date-utils';
import { ApiError } from '../../shared/api/http-client';
import { formatKopecks } from '../../shared/lib/money';
import { API_DATE_FORMAT, UI_DATE_FORMAT } from '../../shared/lib/date';
import { notifyConflict, notifyError, notifySuccess } from '../../shared/lib/toasts';
import { ConfirmDialog, EmptyState, ErrorState, PageHeader, SectionLoader } from '../../shared/ui';
import type { Budget, BudgetUsage } from '../../entities/budget';
import {
  useBudgetUsageQuery,
  useBudgetsQuery,
  useDeleteBudgetMutation,
} from '../../features/budgets/api/budget-api';
import { BudgetFormModal } from '../../features/budgets/ui/budget-form-modal';
import styles from './budgets-page.module.css';

/**
 * Local API-date formatter: shared/lib/date.ts still calls dateTime(value, format)
 * positionally, which @gravity-ui/date-utils 2.7 ignores (parses as "now") —
 * see worklog Task 4-e. Object-signature call until the shared helper is fixed.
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
  if (usage.percent >= 100) return 'danger';
  if (usage.thresholdExceeded) return 'warning';
  return 'success';
}

/**
 * Single budget card with a live usage query (GET /budgets/{id}/usage).
 * The uikit Progress bar switches its theme by consumption (theme/color — the only
 * supported styling knobs of Progress in uikit 7.49).
 */
function BudgetUsageCard({
  budget,
  onEdit,
  onDelete,
}: {
  budget: Budget;
  onEdit: (budget: Budget) => void;
  onDelete: (budget: Budget) => void;
}) {
  const usageQuery = useBudgetUsageQuery(budget.id);
  const usage = usageQuery.data;
  const exceeded = usage?.thresholdExceeded ?? false;

  const items: DropdownMenuItem[] = [
    {
      action: () => onEdit(budget),
      text: 'Редактировать',
      iconStart: <Pencil width={16} height={16} />,
      qa: `budget-edit-${budget.id}`,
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
      view="raised"
      className={exceeded ? `${styles.card} ${styles.cardExceeded}` : styles.card}
      qa={`budget-card-${budget.id}`}
    >
      <div className={styles.cardHeader}>
        <h3 className={styles.cardTitle}>{budgetTitle(budget)}</h3>
        <DropdownMenu
          aria-label={`Действия с бюджетом «${budgetTitle(budget)}»`}
          items={items}
        />
      </div>

      <div>
        <Label theme="info"
          size="xs"
          qa={`budget-period-${budget.id}`}>{`${formatDateRu(budget.periodStart)} — ${formatDateRu(budget.periodEnd)}`}</Label>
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
            <Text variant="body-2" className={styles.dataValue}>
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
    </Card>
  );
}

/** Budgets page: card grid with live usage, create/edit dialog, delete confirmation. */
export function BudgetsPage() {
  const budgetsQuery = useBudgetsQuery();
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
  } else if (!budgetsQuery.data || budgetsQuery.data.length === 0) {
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
      <div className={styles.cardsGrid} aria-label="Бюджеты">
        {budgetsQuery.data.map((budget) => (
          <BudgetUsageCard
            key={budget.id}
            budget={budget}
            onEdit={setEditing}
            onDelete={setDeleting}
          />
        ))}
      </div>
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
