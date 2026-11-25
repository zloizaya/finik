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
import { Checkbox, Label, Text } from '@gravity-ui/uikit';
import { ContentCard, ErrorState, SectionLoader } from '../../../shared/ui';
import { notifyError, notifySuccess } from '../../../shared/lib/toasts';
import { useModulesQuery, useUpdateModuleMutation } from '../api/modules-api';
import type { ModuleDefinition } from '../../../entities/module';
import styles from './modules-settings-tab.module.css';

export function ModulesSettingsTab() {
  const modulesQuery = useModulesQuery();
  const updateMutation = useUpdateModuleMutation();
  const [pendingKey, setPendingKey] = useState<string | null>(null);

  const groups = useMemo(() => {
    const map = new Map<string, ModuleDefinition[]>();
    for (const item of modulesQuery.data ?? []) {
      const list = map.get(item.group) ?? [];
      list.push(item);
      map.set(item.group, list);
    }
    return [...map.entries()];
  }, [modulesQuery.data]);

  if (modulesQuery.isLoading) {
    return <SectionLoader label="Загрузка модулей…" />;
  }

  if (modulesQuery.isError) {
    return (
      <ErrorState
        message="Не удалось загрузить список модулей."
        onRetry={() => void modulesQuery.refetch()}
      />
    );
  }

  const toggle = (item: ModuleDefinition, enabled: boolean) => {
    setPendingKey(item.key);
    updateMutation.mutate(
      { key: item.key, enabled },
      {
        onSuccess: () => {
          notifySuccess(
            enabled ? 'Модуль включён' : 'Модуль отключён',
            item.title,
          );
        },
        onError: (error) => {
          const message = error instanceof Error ? error.message : 'Не удалось изменить модуль';
          notifyError('Ошибка', message);
        },
        onSettled: () => setPendingKey(null),
      },
    );
  };

  return (
    <div className={styles.tab}>
      <Text variant="body-1" color="secondary">
        Отключённые модули скрывают свои разделы в меню и возвращают 404 на API-запросах.
        Данные при этом сохраняются — модуль можно включить обратно.
      </Text>

      {groups.map(([group, modules]) => (
        <ContentCard key={group}>
          <div className={styles.group}>
            <Text variant="subheader-2">{group}</Text>
            <div className={styles.list}>
              {modules.map((item) => {
                const busy = pendingKey === item.key;
                return (
                  <div key={item.key} className={styles.row}>
                    <Checkbox
                      checked={item.enabled}
                      disabled={item.core || busy}
                      onUpdate={(checked) => toggle(item, checked)}
                      qa={`module-toggle-${item.key}`}
                    >
                      <span className={styles.titleRow}>
                        <Text variant="body-2">{item.title}</Text>
                        {item.core && (
                          <Label theme="utility" size="xs">
                            ядро
                          </Label>
                        )}
                      </span>
                    </Checkbox>
                    <Text variant="body-1" color="secondary" className={styles.description}>
                      {item.description}
                    </Text>
                  </div>
                );
              })}
            </div>
          </div>
        </ContentCard>
      ))}
    </div>
  );
}
