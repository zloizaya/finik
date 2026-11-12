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

import { Card, DropdownMenu, Label, Text } from '@gravity-ui/uikit';
import type { DropdownMenuItem } from '@gravity-ui/uikit';
import { EllipsisVertical, Pencil, Power, TrashBin } from '@gravity-ui/icons';
import type { ApprovalRoute, ApprovalRouteStep } from '../../../entities/payment-request';
import { formatKopecks, type Kopecks } from '../../../shared/lib/money';
import styles from './approval-routes.module.css';

function isKopecks(value: Kopecks | null | undefined): value is Kopecks {
  return value !== null && value !== undefined;
}

/** Человекочитаемые строки условия маршрута. */
function conditionLines(
  route: ApprovalRoute,
  projectName?: string,
  categoryName?: string,
): string[] {
  const lines: string[] = [];
  const amount = route.condition.amount;

  if (amount !== undefined) {
    const from = amount.from;
    const to = amount.to;
    if (isKopecks(from) && isKopecks(to)) {
      lines.push(`Сумма: от ${formatKopecks(from)} до ${formatKopecks(to)}`);
    } else if (isKopecks(from)) {
      lines.push(`Сумма: от ${formatKopecks(from)}`);
    } else if (isKopecks(to)) {
      lines.push(`Сумма: до ${formatKopecks(to)}`);
    }
  }

  const categoryId = route.condition.categoryId;
  if (categoryId !== null && categoryId !== undefined) {
    lines.push(`Категория: ${categoryName ?? `#${categoryId}`}`);
  }

  const projectId = route.condition.projectId;
  if (projectId !== null && projectId !== undefined) {
    lines.push(`Проект: ${projectName ?? `#${projectId}`}`);
  }

  return lines;
}

/** Описание одного шага: режим и согласующий (роль или пользователь). */
function stepAssignee(step: ApprovalRouteStep): string {
  if (step.role !== undefined && step.role !== '') {
    return `${step.mode === 'all' ? 'Все' : 'Любой'} из роли «${step.role}»`;
  }
  if (step.userId !== undefined && step.userId !== null) {
    return `Пользователь #${step.userId}`;
  }
  return 'Согласующий не задан';
}

/** Карточка маршрута: название, статус, условие и шаги согласования. */
export function ApprovalRouteCard({
  route,
  projectName,
  categoryName,
  onEdit,
  onDelete,
  onToggle,
}: {
  route: ApprovalRoute;
  projectName?: string;
  categoryName?: string;
  onEdit: (route: ApprovalRoute) => void;
  onDelete: (route: ApprovalRoute) => void;
  onToggle: (route: ApprovalRoute) => void;
}) {
  const conditions = conditionLines(route, projectName, categoryName);
  const steps = [...route.steps].sort((left, right) => left.order - right.order);

  const menuItems: DropdownMenuItem[] = [
    {
      action: () => onEdit(route),
      text: 'Редактировать',
      iconStart: <Pencil width={16} height={16} aria-hidden />,
    },
    {
      action: () => onToggle(route),
      text: route.isActive ? 'Архивировать' : 'Вернуть из архива',
      iconStart: <Power width={16} height={16} aria-hidden />,
    },
    {
      action: () => onDelete(route),
      text: 'Удалить',
      theme: 'danger',
      iconStart: <TrashBin width={16} height={16} aria-hidden />,
    },
  ];

  return (
    <Card view="outlined" className={styles.card} qa="approval-route-card">
      <div className={styles.cardHeader}>
        <Text variant="body-2" className={styles.cardTitle}>
          {route.name}
        </Text>
        <div className={styles.cardHeaderActions}>
          <Label
            size="xs"
            theme={route.isActive ? 'success' : 'unknown'}
            qa={`approval-route-active-${route.id}`}
          >
            {route.isActive ? 'Активен' : 'Архив'}
          </Label>
          <DropdownMenu
            aria-label={`Действия с маршрутом ${route.name}`}
            icon={<EllipsisVertical width={16} height={16} />}
            items={menuItems}
            size="s"
          />
        </div>
      </div>

      <div className={styles.cardSection}>
        <Text variant="caption-2" color="secondary" className={styles.sectionLabel}>
          Условие
        </Text>
        {conditions.length === 0 ? (
          <Text variant="body-2" color="secondary">
            Любой платёж
          </Text>
        ) : (
          <ul className={styles.conditionList}>
            {conditions.map((line) => (
              <li key={line}>
                <Text variant="body-2" className={styles.conditionItem}>
                  {line}
                </Text>
              </li>
            ))}
          </ul>
        )}
      </div>

      <div className={styles.cardSection}>
        <Text variant="caption-2" color="secondary" className={styles.sectionLabel}>
          Шаги согласования
        </Text>
        {steps.length === 0 ? (
          <Text variant="body-2" color="secondary">
            Шаги не заданы
          </Text>
        ) : (
          <ol className={styles.stepsList}>
            {steps.map((step) => (
              <li key={step.order} className={styles.stepItem}>
                <span className={styles.stepOrder} aria-hidden>
                  {step.order}
                </span>
                <Text variant="body-2">{stepAssignee(step)}</Text>
              </li>
            ))}
          </ol>
        )}
      </div>
    </Card>
  );
}
