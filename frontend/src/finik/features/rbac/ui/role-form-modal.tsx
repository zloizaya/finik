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

import { useEffect, useMemo, useState } from 'react';
import { useForm } from 'react-hook-form';
import { standardSchemaResolver } from '@hookform/resolvers/standard-schema';
import { z } from 'zod';
import { Button, Checkbox, Text, TextInput } from '@gravity-ui/uikit';
import { Dialog } from '@/finik/shared/ui/app-dialog';
import type { RbacModuleMetadata, Role } from '../../../entities/rbac';
import type { CreateRolePayload, UpdateRolePayload } from '../../../entities/rbac';
import { useWalletsQuery } from '../../wallets/api/wallet-api';
import { useBudgetsQuery } from '../../budgets/api/budget-api';
import { applyServerErrors } from '../../../shared/lib/form';
import { ApiError } from '../../../shared/api/http-client';
import { notifyError } from '../../../shared/lib/toasts';
import styles from './role-form-modal.module.css';

const roleSchema = z.object({
  name: z
    .string()
    .trim()
    .min(2, 'Не короче 2 символов')
    .max(50, 'Не больше 50 символов')
    .regex(/^[a-z][a-z0-9._-]*$/, 'Латиница, начинается с буквы; допустимы a-z, 0-9, точка, дефис, подчёркивание'),
  description: z.string().trim().min(1, 'Введите описание').max(255, 'Не больше 255 символов'),
  permissions: z.array(z.string()),
  walletIds: z.array(z.number().int().positive()),
  budgetIds: z.array(z.number().int().positive()),
});

type RoleFormValues = z.infer<typeof roleSchema>;

export interface RoleFormModalProps {
  open: boolean;
  mode: 'create' | 'edit';
  /** Existing role — only for edit mode. */
  role?: Role | null;
  /** All permissions available in the system (used as the checkbox list). */
  permissions: string[];
  /** Module metadata for grouping permissions. */
  modules?: RbacModuleMetadata[];
  /** Route permission -> module key map. */
  permissionModules?: Record<string, string>;
  onClose: () => void;
  /** Create: POST /rbac/roles; Edit: PATCH /rbac/roles/{name}. */
  onSubmit: (payload: CreateRolePayload | UpdateRolePayload) => Promise<void>;
}

/** Create/edit role dialog: name (create), description, permission checklist and wallet/budget scopes. */
export function RoleFormModal({
  open,
  mode,
  role,
  permissions,
  modules,
  permissionModules,
  onClose,
  onSubmit,
}: RoleFormModalProps) {
  const isCreate = mode === 'create';
  const [permissionSearch, setPermissionSearch] = useState('');
  const [activeModuleKey, setActiveModuleKey] = useState<string | null>(null);
  const walletsQuery = useWalletsQuery(undefined, { enabled: open });
  const budgetsQuery = useBudgetsQuery();

  const {
    watch,
    setValue,
    handleSubmit,
    reset,
    setError,
    formState: { errors, isSubmitting },
  } = useForm<RoleFormValues>({
    resolver: standardSchemaResolver(roleSchema),
    defaultValues: { name: '', description: '', permissions: [], walletIds: [], budgetIds: [] },
  });

  // eslint-disable-next-line react-hooks/incompatible-library -- RHF watch() drives controlled Gravity inputs; useWatch migration is tracked separately.
  const nameValue = watch('name');
  const descriptionValue = watch('description');
  const selectedPermissions = watch('permissions');
  const selectedWalletIds = watch('walletIds');
  const selectedBudgetIds = watch('budgetIds');

  const permissionGroups = useMemo(() => {
    const moduleTitles = new Map((modules ?? []).map((module) => [module.key, module.title]));
    const moduleOrder = new Map((modules ?? []).map((module, index) => [module.key, index]));
    const groups = new Map<string, string[]>();

    for (const permission of permissions) {
      const moduleKey = permissionModules?.[permission] ?? '__other';
      const items = groups.get(moduleKey) ?? [];
      items.push(permission);
      groups.set(moduleKey, items);
    }

    return [...groups.entries()]
      .map(([key, items]) => ({
        key,
        title: moduleTitles.get(key) ?? (key === '__other' ? 'Прочее' : key),
        items,
      }))
      .sort((left, right) => {
        const leftOrder = moduleOrder.get(left.key) ?? Number.MAX_SAFE_INTEGER;
        const rightOrder = moduleOrder.get(right.key) ?? Number.MAX_SAFE_INTEGER;
        return leftOrder - rightOrder || left.title.localeCompare(right.title, 'ru');
      });
  }, [modules, permissionModules, permissions]);

  const walletPermissions = useMemo(
    () => permissions.filter((permission) => permission.startsWith('wallet/')),
    [permissions],
  );

  const normalizedSearch = permissionSearch.trim().toLocaleLowerCase('ru');
  const visiblePermissionGroups = useMemo(() => {
    return permissionGroups
      .filter((group) => activeModuleKey === null || group.key === activeModuleKey)
      .map((group) => {
        if (normalizedSearch === '') return group;

        const moduleMatches =
          group.title.toLocaleLowerCase('ru').includes(normalizedSearch) ||
          group.key.toLocaleLowerCase('ru').includes(normalizedSearch);
        const items = moduleMatches
          ? group.items
          : group.items.filter((permission) =>
              permission.toLocaleLowerCase('ru').includes(normalizedSearch),
            );

        return { ...group, items };
      })
      .filter((group) => group.items.length > 0);
  }, [activeModuleKey, normalizedSearch, permissionGroups]);

  const selectedWalletPermissions = walletPermissions.filter((permission) =>
    selectedPermissions.includes(permission),
  );
  const allWalletPermissionsSelected =
    walletPermissions.length > 0 && selectedWalletPermissions.length === walletPermissions.length;
  const hasSelectedWalletScope = selectedWalletIds.length > 0;
  const hasWalletPermission =
    walletPermissions.length > 0
      ? selectedWalletPermissions.length > 0
      : selectedPermissions.some((permission) => permission.startsWith('wallet/'));

  useEffect(() => {
    if (!open) return;
    setPermissionSearch('');
    setActiveModuleKey(null);
    if (isCreate) {
      reset({ name: '', description: '', permissions: [], walletIds: [], budgetIds: [] });
    } else if (role) {
      reset({
        name: role.name,
        description: role.description,
        permissions: role.permissions,
        walletIds: role.walletIds,
        budgetIds: role.budgetIds,
      });
    }
  }, [open, isCreate, role, reset]);

  const togglePermission = (permission: string) => {
    const next = selectedPermissions.includes(permission)
      ? selectedPermissions.filter((item) => item !== permission)
      : [...selectedPermissions, permission];
    setValue('permissions', next, { shouldValidate: true });
  };

  const setPermissionsSelection = (items: string[], selected: boolean) => {
    const next = selected
      ? [...selectedPermissions, ...items.filter((item) => !selectedPermissions.includes(item))]
      : selectedPermissions.filter((item) => !items.includes(item));
    setValue('permissions', next, { shouldValidate: true });
  };

  const togglePermissionGroup = (items: string[]) => {
    setPermissionsSelection(items, !items.every((item) => selectedPermissions.includes(item)));
  };

  const resetPermissionFilters = () => {
    setPermissionSearch('');
    setActiveModuleKey(null);
  };

  const toggleId = (field: 'walletIds' | 'budgetIds', id: number) => {
    const current = field === 'walletIds' ? selectedWalletIds : selectedBudgetIds;
    const next = current.includes(id) ? current.filter((item) => item !== id) : [...current, id];
    setValue(field, next, { shouldValidate: true });
  };

  const submit = handleSubmit(async (values) => {
    const description = values.description.trim();
    const common = { description, permissions: values.permissions };
    const payload: CreateRolePayload | UpdateRolePayload = isCreate
      ? { name: values.name.trim(), ...common, walletIds: values.walletIds, budgetIds: values.budgetIds }
      : { ...common, walletIds: values.walletIds, budgetIds: values.budgetIds };
    try {
      await onSubmit(payload);
    } catch (error) {
      if (error instanceof ApiError && error.isValidationError) {
        applyServerErrors(error, setError);
        return;
      }
      notifyError('Не удалось сохранить роль', error instanceof Error ? error.message : undefined);
    }
  });

  return (
    <Dialog open={open} onClose={onClose} qa="role-form-dialog" size="l">
      <Dialog.Header caption={isCreate ? 'Новая роль' : `Роль «${role?.name ?? ''}»`} />
      <Dialog.Body>
        <form onSubmit={submit} noValidate aria-label={isCreate ? 'Форма создания роли' : 'Форма изменения роли'}>
          <div className={styles.stack}>
            {isCreate ? (
              <TextInput
                label="Имя роли"
                placeholder="auditor"
                value={nameValue}
                onUpdate={(value) => setValue('name', value)}
                validationState={errors.name ? 'invalid' : undefined}
                errorMessage={errors.name?.message}
                qa="role-name-input"
              />
            ) : (
              <div className={styles.metaRow}>
                <Text variant="code-2">{role?.name}</Text>
                {role?.system ? <Text color="secondary">системная роль</Text> : null}
              </div>
            )}

            <TextInput
              label="Описание"
              placeholder="Кто и зачем использует эту роль"
              value={descriptionValue}
              onUpdate={(value) => setValue('description', value)}
              validationState={errors.description ? 'invalid' : undefined}
              errorMessage={errors.description?.message}
              qa="role-description-input"
            />

            <div className={styles.permissionsBlock}>
              <Text variant="subheader-3">Права</Text>
              {permissions.length === 0 ? (
                <Text color="secondary">Список прав пуст — выполните синхронизацию прав.</Text>
              ) : (
                <>
                  <div className={styles.permissionFilters}>
                    <TextInput
                      placeholder="Поиск по праву или модулю"
                      value={permissionSearch}
                      onUpdate={setPermissionSearch}
                      hasClear
                      qa="role-permission-search"
                    />
                    <div className={styles.moduleChips} role="group" aria-label="Фильтр прав по модулям">
                      <Button
                        size="s"
                        view={activeModuleKey === null ? 'action' : 'outlined'}
                        selected={activeModuleKey === null}
                        onClick={() => setActiveModuleKey(null)}
                        qa="role-module-all"
                      >
                        Все · {permissions.length}
                      </Button>
                      {permissionGroups.map((group) => {
                        const active = activeModuleKey === group.key;
                        return (
                          <Button
                            key={group.key}
                            size="s"
                            view={active ? 'action' : 'outlined'}
                            selected={active}
                            onClick={() => setActiveModuleKey(active ? null : group.key)}
                            qa={`role-module-${group.key}`}
                          >
                            {group.key === '__other' ? group.title : `${group.title} (${group.key})`}
                            {' · '}
                            {group.items.length}
                          </Button>
                        );
                      })}
                    </div>
                  </div>

                  <div className={styles.permissionToolbar}>
                    <Text color="secondary">
                      Выбрано: {selectedPermissions.length} из {permissions.length}
                    </Text>
                    {walletPermissions.length > 0 ? (
                      <Checkbox
                        checked={allWalletPermissionsSelected}
                        indeterminate={selectedWalletPermissions.length > 0 && !allWalletPermissionsSelected}
                        onUpdate={() =>
                          setPermissionsSelection(walletPermissions, !allWalletPermissionsSelected)
                        }
                        content="Доступ к кошелькам"
                        qa="role-wallet-access-toggle"
                      />
                    ) : null}
                  </div>

                  {visiblePermissionGroups.length === 0 ? (
                    <div className={styles.permissionEmpty}>
                      <Text color="secondary">Права не найдены.</Text>
                      <Button
                        size="s"
                        view="outlined"
                        onClick={resetPermissionFilters}
                        qa="role-permission-reset"
                      >
                        Сбросить фильтры
                      </Button>
                    </div>
                  ) : (
                    <div className={styles.permissionGroups}>
                      {visiblePermissionGroups.map((group) => {
                        const selectedInGroup = group.items.filter((permission) =>
                          selectedPermissions.includes(permission),
                        ).length;
                        const allGroupSelected = selectedInGroup === group.items.length;
                        return (
                          <section key={group.key} className={styles.permissionGroup}>
                            <div className={styles.permissionGroupHeader}>
                              <div className={styles.permissionGroupTitle}>
                                <Text variant="subheader-3">{group.title}</Text>
                                {group.key !== '__other' ? (
                                  <Text variant="code-2" color="secondary">
                                    {group.key}
                                  </Text>
                                ) : null}
                              </div>
                              <div className={styles.permissionGroupActions}>
                                <Text variant="caption-1" color="secondary">
                                  {selectedInGroup} / {group.items.length}
                                </Text>
                                <Button
                                  size="s"
                                  view="flat"
                                  onClick={() => togglePermissionGroup(group.items)}
                                  qa={`role-group-toggle-${group.key}`}
                                >
                                  {allGroupSelected ? 'Снять все' : 'Выбрать все'}
                                </Button>
                              </div>
                            </div>
                            <div className={styles.permissionGrid}>
                              {group.items.map((permission) => (
                                <Checkbox
                                  key={permission}
                                  checked={selectedPermissions.includes(permission)}
                                  onUpdate={() => togglePermission(permission)}
                                  content={permission}
                                  qa={`role-permission-${permission}`}
                                />
                              ))}
                            </div>
                          </section>
                        );
                      })}
                    </div>
                  )}
                </>
              )}
            </div>

            <div className={styles.permissionsBlock}>
              <Text variant="subheader-3">Кошельки</Text>
              <Text color="secondary">
                Эти галочки только ограничивают, какие счета доступны роли. Сам доступ выдаётся
                правами <Text variant="code-2">wallet/*</Text> в блоке «Права» — минимум{' '}
                <Text variant="code-2">wallet/index</Text>. Без права на счета роль не увидит их,
                даже если счета отмечены здесь.
              </Text>
              {hasSelectedWalletScope && !hasWalletPermission ? (
                <div className={styles.walletAccessWarning} role="alert" data-qa="role-wallet-access-warning">
                  <Text color="warning">
                    Кошельки выбраны, но доступ к счетам не выдан: отметьте{' '}
                    <Text variant="code-2" color="warning">
                      wallet/index
                    </Text>{' '}
                    в блоке «Права» (или включите «Доступ к кошелькам»).
                  </Text>
                </div>
              ) : null}
              <Text color="secondary">
                {selectedWalletIds.length === 0
                  ? 'Не ограничен: доступ ко всем кошелькам.'
                  : `Ограничен: доступ только к выбранным (${selectedWalletIds.length}).`}
              </Text>
              {walletsQuery.isLoading ? (
                <Text color="secondary">Загрузка кошельков…</Text>
              ) : walletsQuery.data?.items.length ? (
                <div className={styles.permissionGrid}>
                  {walletsQuery.data.items.map((wallet) => (
                    <Checkbox
                      key={wallet.id}
                      checked={selectedWalletIds.includes(wallet.id)}
                      onUpdate={() => toggleId('walletIds', wallet.id)}
                      content={wallet.name}
                      qa={`role-wallet-${wallet.id}`}
                    />
                  ))}
                </div>
              ) : (
                <Text color="secondary">Кошельки не созданы.</Text>
              )}
            </div>

            <div className={styles.permissionsBlock}>
              <Text variant="subheader-3">Бюджеты</Text>
              <Text color="secondary">
                {selectedBudgetIds.length === 0
                  ? 'Не ограничен: доступ ко всем бюджетам.'
                  : `Ограничен: доступ только к выбранным (${selectedBudgetIds.length}).`}
              </Text>
              {budgetsQuery.isLoading ? (
                <Text color="secondary">Загрузка бюджетов…</Text>
              ) : budgetsQuery.data?.items.length ? (
                <div className={styles.permissionGrid}>
                  {budgetsQuery.data.items.map((budget) => (
                    <Checkbox
                      key={budget.id}
                      checked={selectedBudgetIds.includes(budget.id)}
                      onUpdate={() => toggleId('budgetIds', budget.id)}
                      content={`#${budget.id} ${budget.categoryName ?? 'Без категории'} · ${budget.periodStart} — ${budget.periodEnd}`}
                      qa={`role-budget-${budget.id}`}
                    />
                  ))}
                </div>
              ) : (
                <Text color="secondary">Бюджеты не созданы.</Text>
              )}
            </div>
          </div>
        </form>
      </Dialog.Body>
      <Dialog.Footer
        onClickButtonCancel={onClose}
        onClickButtonApply={() => void submit()}
        textButtonCancel="Отмена"
        textButtonApply={isCreate ? 'Создать' : 'Сохранить'}
        loading={isSubmitting}
        propsButtonApply={{ view: 'action', qa: 'role-submit' }}
      />
    </Dialog>
  );
}