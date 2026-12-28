'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useState } from 'react';
import {
  Button,
  DropdownMenu,
  Icon,
  Label,
  Select,
  Table,
  Text,
  TextInput,
  Tooltip,
} from '@gravity-ui/uikit';
import type { DropdownMenuItem, TableColumnConfig } from '@gravity-ui/uikit';
import { EllipsisVertical, Magnifier, Pencil, Plus, TrashBin } from '@gravity-ui/icons';
import type { TaxProfile, TaxProfileStatus } from '../../../entities/tax-profile';
import { taxProfileStatus } from '../../../entities/tax-profile';
import { useAuthStore } from '../../auth/model/auth-store';
import { useLegalEntityNameMap } from '../../legal-entity/api/legal-entity-api';
import { useDebouncedValue } from '../../../shared/lib/use-debounced-value';
import { usePageState } from '../../../shared/lib/use-pagination';
import { errorToMessage } from '../../../shared/lib/form';
import { notifyError, notifySuccess } from '../../../shared/lib/toasts';
import { ApiError } from '../../../shared/api/http-client';
import {
  ConfirmDialog,
  ContentCard,
  DataPagination,
  EmptyState,
  ErrorState,
} from '../../../shared/ui';
import { TableSkeleton } from '../../../shared/ui/data-table';
import { MEDIA_MOBILE, useMediaQuery } from '../../../shared/lib/use-media-query';
import {
  useArchiveTaxProfileMutation,
  useDeleteTaxProfileMutation,
  useGenerateTaxProfileRulesMutation,
  useRestoreTaxProfileMutation,
  useTaxProfilesQuery,
} from '../api/tax-api';
import { TAX_REGIME_LABELS, taxRegimeLabel } from './tax-labels';
import { TaxProfileFormDrawer } from './tax-profile-form-drawer';
import { formatDateRu } from '../../../shared/lib/date';
import styles from './tax-profiles.module.css';

const REGIME_FILTER_OPTIONS = [
  { value: 'all', content: 'Все режимы' },
  ...Object.entries(TAX_REGIME_LABELS).map(([value, content]) => ({ value, content })),
];

const STATUS_FILTER_OPTIONS = [
  { value: 'all', content: 'Все статусы' },
  { value: 'active', content: 'Активные' },
  { value: 'inactive', content: 'Неактивные' },
  { value: 'archived', content: 'Архив' },
];

const SORT_OPTIONS = [
  { value: 'name', content: 'По названию' },
  { value: 'regime', content: 'По режиму' },
  { value: 'createdAt', content: 'По дате создания' },
];

function statusLabel(status: TaxProfileStatus): { label: string; theme: 'success' | 'normal' | 'warning' } {
  if (status === 'active') return { label: 'Активен', theme: 'success' };
  if (status === 'archived') return { label: 'Архив', theme: 'warning' };
  return { label: 'Неактивен', theme: 'normal' };
}

function formatPeriod(profile: TaxProfile): string {
  const start = profile.periodStart ? formatDateRu(profile.periodStart) : '';
  const end = profile.periodEnd ? formatDateRu(profile.periodEnd) : '';
  if (start && end) return `${start} — ${end}`;
  if (start) return `с ${start}`;
  if (end) return `по ${end}`;
  return '—';
}

function profileName(profile: TaxProfile): string {
  return profile.name && profile.name.trim() !== '' ? profile.name : taxRegimeLabel(profile.regime);
}

export function TaxProfilesTab() {
  const isMobile = useMediaQuery(MEDIA_MOBILE);
  const roles = useAuthStore((state) => state.roles);
  const permissions = useAuthStore((state) => state.permissions);
  const can = (route: string) => roles.includes('admin') || permissions.includes(route);
  const canCreate = can('tax-profile/create');
  const canUpdate = can('tax-profile/update');
  const canDelete = can('tax-profile/delete');
  const canArchive = can('tax-profile/archive');
  const canRestore = can('tax-profile/restore');
  const canGenerateRules = can('tax-profile/generate-rules');

  const [searchInput, setSearchInput] = useState('');
  const search = useDebouncedValue(searchInput.trim(), 300);
  const [regime, setRegime] = useState('all');
  const [status, setStatus] = useState('all');
  const [sort, setSort] = useState('name');
  const [order, setOrder] = useState<'asc' | 'desc'>('asc');
  const paging = usePageState(20);

  const query = useTaxProfilesQuery({
    search,
    regime,
    status: status as 'all' | TaxProfileStatus,
    page: paging.page,
    perPage: paging.perPage,
    sort: sort as 'name' | 'regime' | 'createdAt',
    order,
  });
  const items = query.data?.items ?? [];
  const legalEntityNames = useLegalEntityNameMap(
    items.map((item) => item.legalEntityId).filter((id): id is number => id !== null),
  );

  const archiveMutation = useArchiveTaxProfileMutation();
  const restoreMutation = useRestoreTaxProfileMutation();
  const deleteMutation = useDeleteTaxProfileMutation();
  const generateRulesMutation = useGenerateTaxProfileRulesMutation();

  const [formOpen, setFormOpen] = useState(false);
  const [editingProfile, setEditingProfile] = useState<TaxProfile | null>(null);
  const [archiveTarget, setArchiveTarget] = useState<TaxProfile | null>(null);
  const [restoreTarget, setRestoreTarget] = useState<TaxProfile | null>(null);
  const [deleteTarget, setDeleteTarget] = useState<TaxProfile | null>(null);
  const [deleteConflict, setDeleteConflict] = useState<TaxProfile | null>(null);
  const [generatingId, setGeneratingId] = useState<number | null>(null);

  const openCreate = () => {
    setEditingProfile(null);
    setFormOpen(true);
  };
  const openEdit = (profile: TaxProfile) => {
    setEditingProfile(profile);
    setFormOpen(true);
  };

  const handleArchive = async () => {
    if (!archiveTarget) return;
    try {
      await archiveMutation.mutateAsync(archiveTarget.id);
      notifySuccess('Профиль архивирован', profileName(archiveTarget));
      setArchiveTarget(null);
    } catch (error) {
      notifyError('Не удалось архивировать профиль', errorToMessage(error));
    }
  };

  const handleRestore = async () => {
    if (!restoreTarget) return;
    try {
      await restoreMutation.mutateAsync(restoreTarget.id);
      notifySuccess('Профиль восстановлен', profileName(restoreTarget));
      setRestoreTarget(null);
    } catch (error) {
      notifyError('Не удалось восстановить профиль', errorToMessage(error));
    }
  };

  const handleDelete = async () => {
    if (!deleteTarget) return;
    const target = deleteTarget;
    setDeleteTarget(null);
    try {
      await deleteMutation.mutateAsync(target.id);
      notifySuccess('Профиль удалён', profileName(target));
    } catch (error) {
      if (error instanceof ApiError && error.status === 409) {
        setDeleteConflict(target);
        return;
      }
      notifyError('Не удалось удалить профиль', errorToMessage(error));
    }
  };

  const handleGenerateRules = async (profile: TaxProfile) => {
    setGeneratingId(profile.id);
    try {
      const result = await generateRulesMutation.mutateAsync(profile.id);
      notifySuccess(
        'Правила по профилю сгенерированы',
        `Создано: ${result.created}, активировано: ${result.activated}, пропущено: ${result.skipped}`,
      );
    } catch (error) {
      notifyError('Не удалось сгенерировать правила', errorToMessage(error));
    } finally {
      setGeneratingId(null);
    }
  };

  const rowActions = (profile: TaxProfile) => {
    const state = taxProfileStatus(profile);
    const items: DropdownMenuItem[] = [
      {
        text: 'Редактировать',
        iconStart: <Pencil width={16} height={16} aria-hidden />,
        action: () => openEdit(profile),
        disabled: !canUpdate,
        qa: `tax-profile-edit-${profile.id}`,
      },
      {
        text: 'Сгенерировать правила',
        action: () => void handleGenerateRules(profile),
        disabled: !canGenerateRules || state === 'archived',
        qa: `tax-profile-generate-${profile.id}`,
      },
      state === 'archived'
        ? {
            text: 'Восстановить',
            action: () => setRestoreTarget(profile),
            disabled: !canRestore,
            qa: `tax-profile-restore-${profile.id}`,
          }
        : {
            text: 'Архивировать',
            action: () => setArchiveTarget(profile),
            disabled: !canArchive,
            qa: `tax-profile-archive-${profile.id}`,
          },
      {
        text: 'Удалить',
        iconStart: <TrashBin width={16} height={16} aria-hidden />,
        action: () => setDeleteTarget(profile),
        disabled: !canDelete,
        theme: 'danger',
        qa: `tax-profile-delete-${profile.id}`,
      },
    ];
    return (
      <span
        data-qa={`tax-profile-actions-${profile.id}`}
        onClick={(event) => event.stopPropagation()}
        onPointerDown={(event) => event.stopPropagation()}
      >
        <DropdownMenu
          aria-label={`Действия с профилем ${profileName(profile)}`}
          icon={<Icon data={EllipsisVertical} size={16} />}
          size="m"
          items={items}
          disabled={generatingId === profile.id}
        />
      </span>
    );
  };

  const columns: Array<TableColumnConfig<TaxProfile>> = [
    {
      id: 'name',
      name: 'Название',
      template: (profile) => (
        <div className={styles.nameCell}>
          <Text variant="body-2">{profileName(profile)}</Text>
          {profile.region ? <Text color="secondary" variant="caption-2">Регион: {profile.region}</Text> : null}
        </div>
      ),
    },
    {
      id: 'regime',
      name: 'Режим',
      width: 200,
      template: (profile) => <Text>{taxRegimeLabel(profile.regime)}</Text>,
    },
    {
      id: 'legalEntity',
      name: 'Юрлицо',
      width: 220,
      template: (profile) =>
        profile.legalEntityId !== null ? (
          <Text>{legalEntityNames.get(profile.legalEntityId) ?? `#${profile.legalEntityId}`}</Text>
        ) : (
          <Text color="secondary">Все юрлица</Text>
        ),
    },
    {
      id: 'rates',
      name: 'Ставки',
      width: 150,
      template: (profile) => (
        <div className={styles.ratesCell}>
          <Text>{profile.rate !== null ? `${profile.rate}%` : '—'}</Text>
          {profile.regime === 'osno' ? (
            <Text color="secondary" variant="caption-2">НДС — в системных настройках</Text>
          ) : null}
        </div>
      ),
    },
    {
      id: 'period',
      name: 'Период',
      width: 190,
      template: (profile) => <Text>{formatPeriod(profile)}</Text>,
    },
    {
      id: 'status',
      name: 'Статус',
      width: 120,
      template: (profile) => {
        const state = statusLabel(taxProfileStatus(profile));
        return <Label size="s" theme={state.theme}>{state.label}</Label>;
      },
    },
    {
      id: 'actions',
      name: 'Действия',
      align: 'end',
      sticky: 'end',
      width: 72,
      template: (profile) => rowActions(profile),
    },
  ];

  let content: React.ReactNode;
  if (query.isLoading) {
    content = <TableSkeleton rows={5} columns={6} label="Загрузка налоговых профилей" />;
  } else if (query.isError) {
    content = <ErrorState message={errorToMessage(query.error)} onRetry={() => void query.refetch()} />;
  } else if (items.length === 0) {
    const filtered = search !== '' || regime !== 'all' || status !== 'all';
    content = (
      <div className={styles.emptyWrap} data-qa="tax-profiles-empty">
        <EmptyState
          title={filtered ? 'Профили не найдены' : 'Профилей пока нет'}
          description={
            filtered
              ? 'Измените поисковый запрос или фильтры.'
              : 'Налоговый профиль определяет режим, ставку и период, на основе которых создаются правила налогового календаря и обязательства.'
          }
          action={
            filtered ? (
              <Button
                view="outlined"
                onClick={() => {
                  setSearchInput('');
                  setRegime('all');
                  setStatus('all');
                  paging.reset();
                }}
              >
                Сбросить фильтры
              </Button>
            ) : canCreate ? (
              <Button view="action" onClick={openCreate} qa="tax-profiles-empty-create">
                <Button.Icon><Plus width={16} height={16} aria-hidden /></Button.Icon>
                Создать профиль
              </Button>
            ) : null
          }
        />
      </div>
    );
  } else {
    content = (
      <>
        {isMobile ? (
          <div className={styles.mobileCards} data-qa="tax-profiles-cards">
            {items.map((profile) => {
              const state = statusLabel(taxProfileStatus(profile));
              return (
                <article key={profile.id} className={styles.mobileCard} data-qa={`tax-profile-card-${profile.id}`}>
                  <div className={styles.mobileCardHead}>
                    <div className={styles.nameCell}>
                      <Text variant="subheader-2">{profileName(profile)}</Text>
                      <Text color="secondary" variant="caption-2">{taxRegimeLabel(profile.regime)}</Text>
                    </div>
                    {rowActions(profile)}
                  </div>
                  <div className={styles.mobileMeta}>
                    <div><Text color="secondary" variant="caption-2">Юрлицо</Text><Text>{profile.legalEntityId !== null ? legalEntityNames.get(profile.legalEntityId) ?? `#${profile.legalEntityId}` : 'Все юрлица'}</Text></div>
                    <div><Text color="secondary" variant="caption-2">Ставка</Text><Text>{profile.rate !== null ? `${profile.rate}%` : '—'}</Text></div>
                    <div><Text color="secondary" variant="caption-2">Период</Text><Text>{formatPeriod(profile)}</Text></div>
                    <div><Text color="secondary" variant="caption-2">Статус</Text><Label size="s" theme={state.theme}>{state.label}</Label></div>
                  </div>
                </article>
              );
            })}
          </div>
        ) : (
          <div className={styles.tableWrap}>
            <Table
              columns={columns}
              data={items}
              getRowId={(profile) => String(profile.id)}
              width="max"
              qa="tax-profiles-table"
            />
          </div>
        )}
        <DataPagination page={query.data} onPageChange={(page, perPage) => paging.onPageChange(page, perPage)} />
      </>
    );
  }

  return (
    <div className={styles.root} data-qa="tax-profiles-tab">
      <ContentCard className={styles.filtersCard} ariaLabel="Фильтры налоговых профилей">
        <div className={styles.toolbar}>
          <div className={styles.search}>
            <TextInput
              placeholder="Поиск по названию"
              value={searchInput}
              onUpdate={(value) => {
                setSearchInput(value);
                paging.reset();
              }}
              hasClear
              startContent={<Icon data={Magnifier} size={16} />}
              aria-label="Поиск налоговых профилей"
              qa="tax-profiles-search"
            />
          </div>
          <Select
            width={190}
            value={[regime]}
            options={REGIME_FILTER_OPTIONS}
            onUpdate={(values) => {
              setRegime(values[0] ?? 'all');
              paging.reset();
            }}
            aria-label="Фильтр по налоговому режиму"
            qa="tax-profiles-regime-filter"
          />
          <Select
            width={170}
            value={[status]}
            options={STATUS_FILTER_OPTIONS}
            onUpdate={(values) => {
              setStatus(values[0] ?? 'all');
              paging.reset();
            }}
            aria-label="Фильтр по статусу профиля"
            qa="tax-profiles-status-filter"
          />
          <Select
            width={180}
            value={[sort]}
            options={SORT_OPTIONS}
            onUpdate={(values) => setSort(values[0] ?? 'name')}
            aria-label="Сортировка профилей"
            qa="tax-profiles-sort"
          />
          <Button
            view="flat"
            size="m"
            aria-label="Изменить направление сортировки"
            onClick={() => setOrder((prev) => (prev === 'asc' ? 'desc' : 'asc'))}
            qa="tax-profiles-order"
          >
            {order === 'asc' ? 'По возрастанию' : 'По убыванию'}
          </Button>
          <Tooltip content={!canCreate ? 'Нужны права администратора' : 'Создать налоговый профиль'}>
            <span className={styles.createAction}>
              <Button
                view="action"
                disabled={!canCreate}
                onClick={openCreate}
                qa="tax-profiles-create"
              >
                <Button.Icon><Plus width={16} height={16} aria-hidden /></Button.Icon>
                Создать профиль
              </Button>
            </span>
          </Tooltip>
        </div>
      </ContentCard>

      <ContentCard className={styles.listCard} ariaLabel="Список налоговых профилей">
        {content}
      </ContentCard>

      {formOpen ? (
        <TaxProfileFormDrawer
          open
          profile={editingProfile}
          onClose={() => {
            setFormOpen(false);
            setEditingProfile(null);
          }}
        />
      ) : null}

      <ConfirmDialog
        open={archiveTarget !== null}
        title="Архивировать профиль?"
        message={<>Профиль «{archiveTarget ? profileName(archiveTarget) : ''}» будет скрыт из выбора новых правил. Старые обязательства останутся доступны.</>}
        confirmLabel="Архивировать"
        loading={archiveMutation.isPending}
        onConfirm={() => void handleArchive()}
        onClose={() => setArchiveTarget(null)}
        qa="tax-profile-archive-confirm"
      />
      <ConfirmDialog
        open={restoreTarget !== null}
        title="Восстановить профиль?"
        message={<>Профиль «{restoreTarget ? profileName(restoreTarget) : ''}» вернётся в список как неактивный.</>}
        confirmLabel="Восстановить"
        loading={restoreMutation.isPending}
        onConfirm={() => void handleRestore()}
        onClose={() => setRestoreTarget(null)}
        qa="tax-profile-restore-confirm"
      />
      <ConfirmDialog
        open={deleteTarget !== null}
        title="Удалить профиль?"
        message={<>Профиль «{deleteTarget ? profileName(deleteTarget) : ''}» будет удалён безвозвратно. Если он используется в правилах или обязательствах, удаление будет отклонено — его можно будет архивировать.</>}
        confirmLabel="Удалить"
        danger
        loading={deleteMutation.isPending}
        onConfirm={() => void handleDelete()}
        onClose={() => setDeleteTarget(null)}
        qa="tax-profile-delete-confirm"
      />
      <ConfirmDialog
        open={deleteConflict !== null}
        title="Профиль используется"
        message={<>Профиль «{deleteConflict ? profileName(deleteConflict) : ''}» используется в правилах или сформированных обязательствах, поэтому удалить его нельзя. Архивировать профиль?</>}
        confirmLabel="Архивировать"
        loading={archiveMutation.isPending}
        onConfirm={() => {
          const target = deleteConflict;
          setDeleteConflict(null);
          if (target) {
            setArchiveTarget(target);
          }
        }}
        onClose={() => setDeleteConflict(null)}
        qa="tax-profile-delete-conflict"
      />
    </div>
  );
}
