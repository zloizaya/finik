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
import { Button, Dialog, Select, TextInput } from '@gravity-ui/uikit';
import { Plus, TrashBin } from '@gravity-ui/icons';
import { ApiError } from '../../../shared/api/http-client';
import { asKopecks } from '../../../shared/lib/money';
import { MoneyInput } from '../../../shared/ui';
import { notifyError, notifySuccess } from '../../../shared/lib/toasts';
import { useAllProjectsQuery } from '../../projects/api/projects-api';
import { useCategoriesQuery } from '../../categories/api/category-api';
import { useRolesQuery } from '../../rbac/api/rbac-api';
import { useUsersQuery } from '../../auth/api/auth-api';
import {
  useCreateApprovalRouteMutation,
  useUpdateApprovalRouteMutation,
} from '../../payment-requests/api/payment-request-api';
import type {
  ApprovalRoute,
  CreateApprovalRoutePayload,
  StepMode,
} from '../../../entities/payment-request';
import styles from './approval-route-form-modal.module.css';

interface StepDraft {
  mode: StepMode;
  assigneeType: 'role' | 'user';
  role: string;
  userId: string;
}

function fromSteps(steps: ApprovalRoute['steps']): StepDraft[] {
  return steps.map((step) => ({
    mode: step.mode,
    assigneeType: step.role !== undefined ? 'role' : 'user',
    role: step.role ?? '',
    userId: step.userId === undefined ? '' : String(step.userId),
  }));
}

function userLabel(user: { lastName: string | null; firstName: string | null; middleName: string | null; email: string }): string {
  const fio = [user.lastName, user.firstName, user.middleName].filter(Boolean).join(' ');
  return fio.length > 0 ? `${fio} (${user.email})` : user.email;
}

/**
 * Маршрут согласования: условие срабатывания (сумма, проект, категория)
 * и последовательность шагов (все/любой из роли или конкретный пользователь).
 * Монтируется при открытии (`key`), поэтому состояние инициализируется
 * один раз из props.
 */
export function ApprovalRouteFormModal({
  route,
  onClose,
}: {
  route: ApprovalRoute | null;
  onClose: () => void;
}) {
  const isEdit = route !== null;
  const createMutation = useCreateApprovalRouteMutation();
  const updateMutation = useUpdateApprovalRouteMutation();

  const mountRoute = route;
  const [name, setName] = useState(() => (mountRoute === null ? '' : mountRoute.name));
  const [nameError, setNameError] = useState<string | null>(null);
  const [amountFrom, setAmountFrom] = useState(() =>
    mountRoute === null ||
    mountRoute.condition.amount?.from === undefined ||
    mountRoute.condition.amount.from === null
      ? ''
      : String(mountRoute.condition.amount.from / 100),
  );
  const [amountTo, setAmountTo] = useState(() =>
    mountRoute === null ||
    mountRoute.condition.amount?.to === undefined ||
    mountRoute.condition.amount.to === null
      ? ''
      : String(mountRoute.condition.amount.to / 100),
  );
  const [projectId, setProjectId] = useState(() =>
    mountRoute === null ||
    mountRoute.condition.projectId === undefined ||
    mountRoute.condition.projectId === null
      ? ''
      : String(mountRoute.condition.projectId),
  );
  const [categoryId, setCategoryId] = useState(() =>
    mountRoute === null ||
    mountRoute.condition.categoryId === undefined ||
    mountRoute.condition.categoryId === null
      ? ''
      : String(mountRoute.condition.categoryId),
  );
  const [steps, setSteps] = useState<StepDraft[]>(() =>
    mountRoute === null
      ? [{ mode: 'all', assigneeType: 'role', role: '', userId: '' }]
      : fromSteps(mountRoute.steps),
  );
  const [stepsError, setStepsError] = useState<string | null>(null);

  const projectsQuery = useAllProjectsQuery();
  const categoriesQuery = useCategoriesQuery('expense');
  const rolesQuery = useRolesQuery();
  const usersQuery = useUsersQuery();

  const projectOptions = useMemo(
    () => [
      { value: '', content: 'Любой проект' },
      ...(projectsQuery.data ?? []).map((project) => ({
        value: String(project.id),
        content: project.name,
      })),
    ],
    [projectsQuery.data],
  );

  const categoryOptions = useMemo(
    () => [
      { value: '', content: 'Любая категория' },
      ...(categoriesQuery.data?.items ?? [])
        .filter((category) => category.type === 'expense')
        .map((category) => ({ value: String(category.id), content: category.name })),
    ],
    [categoriesQuery.data],
  );

  const roleOptions = useMemo(
    () =>
      (rolesQuery.data ?? []).map((role) => ({
        value: role.name,
        content: role.name,
      })),
    [rolesQuery.data],
  );

  const userOptions = useMemo(
    () =>
      (usersQuery.data ?? []).map((user) => ({
        value: String(user.userId),
        content: userLabel(user),
      })),
    [usersQuery.data],
  );

  const updateStep = (index: number, patch: Partial<StepDraft>): void => {
    setSteps((prev) => prev.map((step, i) => (i === index ? { ...step, ...patch } : step)));
    setStepsError(null);
  };

  const parseAmountInput = (value: string): number | null => {
    const trimmed = value.trim();
    if (trimmed === '') return null;
    const parsed = Number(trimmed.replace(',', '.'));
    if (!Number.isFinite(parsed) || parsed <= 0) return null;
    return Math.round(parsed * 100);
  };

  const buildPayload = (): CreateApprovalRoutePayload | null => {
    for (const [index, step] of steps.entries()) {
      if ((step.assigneeType === 'role' ? step.role : step.userId) === '') {
        setStepsError(`У шага ${index + 1} не выбран согласующий`);
        return null;
      }
    }

    const amountFromNumber = parseAmountInput(amountFrom);
    const amountToNumber = parseAmountInput(amountTo);
    if (amountFromNumber !== null && amountToNumber !== null && amountFromNumber > amountToNumber) {
      setStepsError('Сумма «от» не может быть больше «до»');
      return null;
    }

    const condition: CreateApprovalRoutePayload['condition'] = {};
    if (amountFromNumber !== null) condition.amount = { ...condition.amount, from: asKopecks(amountFromNumber) };
    if (amountToNumber !== null) condition.amount = { ...condition.amount, to: asKopecks(amountToNumber) };
    if (projectId !== '') condition.projectId = Number(projectId);
    if (categoryId !== '') condition.categoryId = Number(categoryId);

    const normalizedSteps = steps.map((step, index) => {
      const base = { order: index + 1, mode: step.mode };
      return step.assigneeType === 'role'
        ? { ...base, role: step.role }
        : { ...base, userId: Number(step.userId) };
    });

    return { name: name.trim(), condition, steps: normalizedSteps };
  };

  const submit = async (): Promise<void> => {
    if (name.trim() === '') {
      setNameError('Укажите название маршрута');
      return;
    }
    const payload = buildPayload();
    if (payload === null) return;

    try {
      if (isEdit && route) {
        await updateMutation.mutateAsync({
          id: route.id,
          payload: { name: payload.name, condition: payload.condition, steps: payload.steps },
        });
        notifySuccess('Маршрут обновлён', payload.name);
      } else {
        await createMutation.mutateAsync(payload);
        notifySuccess('Маршрут создан', payload.name);
      }
      onClose();
    } catch (error) {
      if (error instanceof ApiError) {
        notifyError('Не удалось сохранить маршрут', error.message);
        return;
      }
      notifyError('Не удалось сохранить маршрут', error instanceof Error ? error.message : undefined);
    }
  };

  const submitting = createMutation.isPending || updateMutation.isPending;

  return (
    <Dialog
      open
      onClose={submitting ? () => undefined : onClose}
      qa="approval-route-dialog"
    >
      <Dialog.Header caption={isEdit ? `Маршрут «${route?.name ?? ''}»` : 'Новый маршрут согласования'} />
      <Dialog.Body>
        <div className={styles.stack}>
          <TextInput
            label="Название"
            placeholder="Например, Оплата более 100 000 ₽"
            value={name}
            onUpdate={setName}
            validationState={nameError !== null ? 'invalid' : undefined}
            errorMessage={nameError ?? undefined}
            qa="approval-route-name-input"
          />

          <div className={styles.sectionTitle}>Условие срабатывания</div>
          <div className={styles.grid}>
            <MoneyInput
              label="Сумма от (₽)"
              placeholder="Минимальная сумма"
              value={amountFrom}
              onUpdate={setAmountFrom}
              qa="approval-route-amount-from-input"
            />
            <MoneyInput
              label="Сумма до (₽)"
              placeholder="Максимальная сумма"
              value={amountTo}
              onUpdate={setAmountTo}
              qa="approval-route-amount-to-input"
            />
          </div>
          <div className={styles.grid}>
            <Select
              label="Проект"
              width="max"
              value={projectId === '' ? [] : [projectId]}
              options={projectOptions}
              loading={projectsQuery.isLoading}
              onUpdate={(value) => setProjectId(value[0] ?? '')}
              qa="approval-route-project-select"
            />
            <Select
              label="Категория расхода"
              width="max"
              value={categoryId === '' ? [] : [categoryId]}
              options={categoryOptions}
              loading={categoriesQuery.isLoading}
              onUpdate={(value) => setCategoryId(value[0] ?? '')}
              qa="approval-route-category-select"
            />
          </div>

          <div className={styles.sectionTitle}>Шаги согласования</div>
          <div className={styles.stepsList}>
            {steps.map((step, index) => (
              <div key={index} className={styles.stepRow}>
                <div className={styles.stepHeader}>
                  <span className={styles.stepOrder}>Шаг {index + 1}</span>
                  <Button
                    view="flat"
                    size="s"
                    onClick={() => setSteps((prev) => prev.filter((_, i) => i !== index))}
                    disabled={steps.length === 1}
                    qa={`approval-route-step-remove-${index}`}
                  >
                    <TrashBin width={16} height={16} />
                  </Button>
                </div>
                <div className={styles.grid}>
                  <Select
                    label="Режим"
                    width="max"
                    value={[step.mode]}
                    options={[
                      { value: 'all', content: 'Все согласующие' },
                      { value: 'any', content: 'Любой из списка' },
                    ]}
                    onUpdate={(value) => updateStep(index, { mode: (value[0] ?? 'all') as StepMode })}
                    qa={`approval-route-step-mode-${index}`}
                  />
                  <Select
                    label="Кто"
                    width="max"
                    value={[step.assigneeType]}
                    options={[
                      { value: 'role', content: 'Роль' },
                      { value: 'user', content: 'Пользователь' },
                    ]}
                    onUpdate={(value) =>
                      updateStep(index, { assigneeType: (value[0] ?? 'role') as StepDraft['assigneeType'] })
                    }
                    qa={`approval-route-step-type-${index}`}
                  />
                </div>
                <div className={styles.grid}>
                  {step.assigneeType === 'role' ? (
                    <Select
                      label="Роль"
                      width="max"
                      value={step.role === '' ? [] : [step.role]}
                      options={roleOptions}
                      loading={rolesQuery.isLoading}
                      onUpdate={(value) => updateStep(index, { role: value[0] ?? '' })}
                      className={styles.assignee}
                      qa={`approval-route-step-role-${index}`}
                    />
                  ) : (
                    <Select
                      label="Пользователь"
                      width="max"
                      value={step.userId === '' ? [] : [step.userId]}
                      options={userOptions}
                      loading={usersQuery.isLoading}
                      onUpdate={(value) => updateStep(index, { userId: value[0] ?? '' })}
                      filterable
                      className={styles.assignee}
                      qa={`approval-route-step-user-${index}`}
                    />
                  )}
                  <div className={styles.assigneeSpacer} />
                </div>
              </div>
            ))}
          </div>
          <Button view="outlined" onClick={() => setSteps((prev) => [...prev, { mode: 'all', assigneeType: 'role', role: '', userId: '' }])} qa="approval-route-add-step">
            <Plus width={16} height={16} />
            Добавить шаг
          </Button>
          {stepsError !== null ? (
            <div className={styles.error} data-qa="approval-route-steps-error">{stepsError}</div>
          ) : null}
        </div>
      </Dialog.Body>
      <Dialog.Footer
        onClickButtonApply={() => void submit()}
        onClickButtonCancel={onClose}
        textButtonApply={isEdit ? 'Сохранить' : 'Создать'}
        textButtonCancel="Отмена"
        loading={submitting}
        propsButtonApply={{ view: 'action' }}
      />
    </Dialog>
  );
}