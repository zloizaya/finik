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
import type { ReactNode } from 'react';
import { Button, Label, Select, Table, Text, TextInput, Tooltip } from '@gravity-ui/uikit';
import type { SelectOption, TableColumnConfig } from '@gravity-ui/uikit';
import { TrashBin } from '@gravity-ui/icons';
import type {
  CrmUserMappingFinikUser,
  CrmUserMappingItem,
  CrmUserMappingsResponse,
} from '../../../entities/crm';
import { formatDateTimeRu } from '../../../shared/lib/date';
import { errorToMessage } from '../../../shared/lib/form';
import { notifyError, notifySuccess } from '../../../shared/lib/toasts';
import {
  ConfirmDialog,
  ContentCard,
  EmptyState,
  ErrorState,
  SectionLoader,
} from '../../../shared/ui';
import {
  DataCard,
  DataCardList,
  DataCardRow,
} from '../../../shared/ui/data-table';
import {
  useCrmUserMappingsQuery,
  useDeleteCrmUserMappingMutation,
  useSaveCrmUserMappingMutation,
} from '../api/crm-api';
import styles from './crm-user-mappings-tab.module.css';

const UNMAPPED_VALUE = '';
const FILTER_THRESHOLD = 20;

function amoUserLabel(item: CrmUserMappingItem): string {
  return item.amoName ?? item.amoEmail ?? `amoCRM #${item.amoUserId}`;
}

function formatUpdatedAt(value: string | null): string {
  if (!value) return '—';

  return formatDateTimeRu(value.replace('T', ' ').slice(0, 19));
}

function finikUserLabel(user: CrmUserMappingFinikUser): string {
  return user.name === user.email ? user.name : `${user.name} (${user.email})`;
}

/** Вкладка «Пользователи»: маппинг пользователей amoCRM на сотрудников Finik. */
export function CrmUserMappingsTab() {
  const mappingsQuery = useCrmUserMappingsQuery();
  const saveMutation = useSaveCrmUserMappingMutation();
  const deleteMutation = useDeleteCrmUserMappingMutation();

  const [filter, setFilter] = useState('');
  const [drafts, setDrafts] = useState<Record<number, number | null>>({});
  const [savingAmoUserId, setSavingAmoUserId] = useState<number | null>(null);
  const [deleteTarget, setDeleteTarget] = useState<CrmUserMappingItem | null>(null);

  const data: CrmUserMappingsResponse = mappingsQuery.data ?? { items: [], users: [] };
  const items = data.items;
  const users = data.users;

  const selectOptions = useMemo<SelectOption[]>(
    () => [
      { value: UNMAPPED_VALUE, content: 'Не сопоставлен' },
      ...users.map((user) => ({
        value: String(user.id),
        content: finikUserLabel(user),
      })),
    ],
    [users],
  );

  const normalizedFilter = filter.trim().toLowerCase();
  const visibleItems = useMemo(() => {
    if (normalizedFilter === '') return items;

    return items.filter((item) =>
      [item.amoName, item.amoEmail, String(item.amoUserId)]
        .filter((value): value is string => Boolean(value))
        .some((value) => value.toLowerCase().includes(normalizedFilter)),
    );
  }, [items, normalizedFilter]);

  const valueFor = (item: CrmUserMappingItem): number | null =>
    Object.prototype.hasOwnProperty.call(drafts, item.amoUserId)
      ? drafts[item.amoUserId]
      : item.finikUserId;

  const isDirty = (item: CrmUserMappingItem): boolean => valueFor(item) !== item.finikUserId;

  const setDraft = (amoUserId: number, finikUserId: number | null) => {
    setDrafts((previous) => ({ ...previous, [amoUserId]: finikUserId }));
  };

  const saveMapping = async (item: CrmUserMappingItem) => {
    const finikUserId = valueFor(item);
    if (finikUserId === item.finikUserId) return;

    setSavingAmoUserId(item.amoUserId);
    try {
      await saveMutation.mutateAsync({ amoUserId: item.amoUserId, finikUserId });
      notifySuccess(
        'Сопоставление сохранено',
        finikUserId === null ? `${amoUserLabel(item)} — не сопоставлен` : amoUserLabel(item),
      );
    } catch (error) {
      notifyError('Не удалось сохранить сопоставление', errorToMessage(error));
    } finally {
      setSavingAmoUserId(null);
    }
  };

  const deleteMapping = async () => {
    if (!deleteTarget) return;

    try {
      await deleteMutation.mutateAsync(deleteTarget.amoUserId);
      setDrafts((previous) => {
        const next = { ...previous };
        delete next[deleteTarget.amoUserId];
        return next;
      });
      notifySuccess('Сопоставление удалено', amoUserLabel(deleteTarget));
      setDeleteTarget(null);
    } catch (error) {
      notifyError('Не удалось удалить сопоставление', errorToMessage(error));
    }
  };

  const editor = (item: CrmUserMappingItem) => {
    const value = valueFor(item);
    const dirty = isDirty(item);
    const saving = savingAmoUserId === item.amoUserId;

    return (
      <div className={styles.editor}>
        <Select
          value={[value === null ? UNMAPPED_VALUE : String(value)]}
          options={selectOptions}
          onUpdate={(next) => {
            const selected = next[0] ?? UNMAPPED_VALUE;
            setDraft(item.amoUserId, selected === UNMAPPED_VALUE ? null : Number(selected));
          }}
          disabled={saving}
          width="max"
          aria-label={`Сотрудник Finik для ${amoUserLabel(item)}`}
          qa={`crm-user-mapping-select-${item.amoUserId}`}
        />
        <Button
          view="action"
          size="s"
          loading={saving}
          disabled={!dirty || saving}
          onClick={() => void saveMapping(item)}
          qa={`crm-user-mapping-save-${item.amoUserId}`}
        >
          Сохранить
        </Button>
        {item.updatedAt ? (
          <Tooltip content="Удалить строку маппинга. Пользователь останется в списке как не сопоставленный.">
            <Button
              view="flat-danger"
              size="s"
              aria-label={`Удалить сопоставление ${amoUserLabel(item)}`}
              disabled={saving}
              onClick={() => setDeleteTarget(item)}
              qa={`crm-user-mapping-delete-${item.amoUserId}`}
            >
              <TrashBin width={16} height={16} aria-hidden />
            </Button>
          </Tooltip>
        ) : null}
      </div>
    );
  };

  const columns: TableColumnConfig<CrmUserMappingItem>[] = [
    {
      id: 'amoUser',
      name: 'Пользователь amoCRM',
      width: '36%',
      template: (item) => (
        <div className={styles.amoCell} data-qa={`crm-user-mapping-row-${item.amoUserId}`}>
          <span className={styles.amoName}>{amoUserLabel(item)}</span>
          <span className={styles.amoEmail}>{item.amoEmail ?? 'Email не указан'}</span>
        </div>
      ),
    },
    {
      id: 'status',
      name: 'Статус',
      width: '16%',
      template: (item) =>
        item.finikUserId === null ? (
          <Label theme="normal" size="xs">
            Не сопоставлен
          </Label>
        ) : (
          <Label theme="success" size="xs">
            Сопоставлен
          </Label>
        ),
    },
    {
      id: 'finikUser',
      name: 'Сотрудник Finik',
      template: (item) => editor(item),
    },
    {
      id: 'updatedAt',
      name: 'Обновлено',
      width: '150px',
      template: (item) => (
        <span className={styles.updatedAt}>{formatUpdatedAt(item.updatedAt)}</span>
      ),
    },
  ];

  let content: ReactNode;
  if (mappingsQuery.isLoading) {
    content = <SectionLoader label="Загрузка сопоставлений пользователей" />;
  } else if (mappingsQuery.isError) {
    content = (
      <ErrorState
        message={
          mappingsQuery.error
            ? errorToMessage(mappingsQuery.error)
            : 'Не удалось загрузить сопоставления пользователей'
        }
        onRetry={() => void mappingsQuery.refetch()}
      />
    );
  } else if (items.length === 0) {
    content = (
      <EmptyState
        title="Пользователи amoCRM ещё не выгружены"
        description="Сначала выгрузите пользователей из amoCRM: Настройки → CRM → Интеграция → «Извлечь из amoCRM» (или crm:amocrm:extract --entity=users). После выгрузки здесь появится список для сопоставления."
        action={
          <Button view="outlined" onClick={() => void mappingsQuery.refetch()}>
            Обновить
          </Button>
        }
      />
    );
  } else if (visibleItems.length === 0) {
    content = (
      <EmptyState
        title="Ничего не найдено"
        description="Попробуйте изменить поисковый запрос."
        action={
          <Button view="outlined" onClick={() => setFilter('')}>
            Сбросить фильтр
          </Button>
        }
      />
    );
  } else {
    content = (
      <>
        <div className={styles.desktopOnly}>
          <div className={styles.tableFrame}>
            <Table
              data={visibleItems}
              columns={columns}
              getRowId={(item) => String(item.amoUserId)}
              width="max"
              qa="crm-user-mappings-table"
            />
          </div>
        </div>
        <DataCardList label="Сопоставления пользователей amoCRM" busy={mappingsQuery.isFetching}>
          {visibleItems.map((item) => (
            <DataCard
              key={item.amoUserId}
              title={amoUserLabel(item)}
              subtitle={item.amoEmail ?? 'Email не указан'}
              badge={
                item.finikUserId === null ? (
                  <Label theme="normal" size="xs">
                    Не сопоставлен
                  </Label>
                ) : (
                  <Label theme="success" size="xs">
                    Сопоставлен
                  </Label>
                )
              }
            >
              <div className={styles.cardEditor}>{editor(item)}</div>
              <DataCardRow label="Обновлено">{formatUpdatedAt(item.updatedAt)}</DataCardRow>
            </DataCard>
          ))}
        </DataCardList>
      </>
    );
  }

  const mappedCount = items.filter((item) => item.finikUserId !== null).length;

  return (
    <div className={styles.page} data-qa="crm-user-mappings-tab">
      <ContentCard className={styles.card}>
        <section className={styles.section} aria-labelledby="crm-user-mappings-title">
          <header className={styles.header}>
            <div>
              <h2 id="crm-user-mappings-title" className={styles.title}>
                Пользователи
              </h2>
              <p className={styles.intro}>
                Сопоставьте пользователей amoCRM с сотрудниками Finik. Ответственный в сделках
                будет проставляться по этому маппингу.
              </p>
            </div>
            {items.length > 0 ? (
              <Text variant="body-1" color="secondary" className={styles.counter}>
                Сопоставлено {mappedCount} из {items.length}
              </Text>
            ) : null}
          </header>

          {items.length >= FILTER_THRESHOLD ? (
            <div className={styles.toolbar}>
              <TextInput
                value={filter}
                onUpdate={setFilter}
                placeholder="Поиск по имени, email или ID"
                aria-label="Поиск пользователей amoCRM"
                hasClear
                qa="crm-user-mapping-search"
              />
            </div>
          ) : null}

          {content}

          <Text variant="body-1" color="secondary" className={styles.note}>
            Изменения применяются к уже загруженным сделкам при следующей загрузке «Загрузить в
            Finik» или командой <code>make yii crm:amocrm:apply-user-mappings</code>. Новая загрузка
            сделок также проставит ответственного по текущему маппингу. Если сотрудник не выбран,
            ответственный в существующих сделках не меняется.
          </Text>
        </section>
      </ContentCard>

      <ConfirmDialog
        open={deleteTarget !== null}
        title="Удалить сопоставление?"
        message={
          <>
            Пользователь amoCRM «{deleteTarget ? amoUserLabel(deleteTarget) : ''}» останется в
            списке, но перестанет быть сопоставленным. Существующие сделки сохранят прежнего
            ответственного.
          </>
        }
        confirmLabel="Удалить"
        danger
        loading={deleteMutation.isPending}
        onConfirm={() => void deleteMapping()}
        onClose={() => setDeleteTarget(null)}
      />
    </div>
  );
}
