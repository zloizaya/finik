'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useState } from 'react';
import { Button, DropdownMenu, Icon, Tooltip } from '@gravity-ui/uikit';
import type { DropdownMenuItem } from '@gravity-ui/uikit';
import {
  Archive,
  ArrowRotateLeft,
  EllipsisVertical,
  Pencil,
  Plus,
  TrashBin,
} from '@gravity-ui/icons';
import { ApiError } from '../../../../shared/api/http-client';
import { errorToMessage } from '../../../../shared/lib/form';
import { notifyError, notifySuccess } from '../../../../shared/lib/toasts';
import { ContentCard, EmptyState, ErrorState } from '../../../../shared/ui';
import { TableSkeleton } from '../../../../shared/ui/data-table';
import type { StaffPosition } from '../../api/staffing-api';
import {
  useDeleteStaffPositionMutation,
  useUpdateStaffPositionMutation,
} from '../../api/staffing-api';
import {
  formatRate,
  formatSalaryRange,
  positionUsageCountFromError,
} from '../../lib/staffing-view-model';
import { PositionStatusBadge } from './staffing-status-badge';
import { StaffingConfirmDialog } from './staffing-confirm-dialog';
import { StaffingIconButton } from './staffing-icon-button';
import styles from './staffing.module.css';

export interface PositionsCardProps {
  positions: StaffPosition[];
  totalCount: number;
  isLoading: boolean;
  isError: boolean;
  onRetry: () => void;
  activeFiltersCount: number;
  onResetFilters: () => void;
  canCreate: boolean;
  canUpdate: boolean;
  canDelete: boolean;
  onAdd: () => void;
  onEdit: (position: StaffPosition) => void;
}

function pluralUnits(count: number): string {
  const mod10 = count % 10;
  const mod100 = count % 100;
  if (mod10 === 1 && mod100 !== 11) return 'штатная единица';
  if (mod10 >= 2 && mod10 <= 4 && (mod100 < 12 || mod100 > 14)) return 'штатные единицы';
  return 'штатных единиц';
}

function RateWithTooltip({ rate }: { rate: string }) {
  const formatted = formatRate(rate);
  const tooltip = `Штатная ставка: ${formatted}. Полная ставка — 1,00`;
  return (
    <Tooltip content={tooltip} openDelay={300}>
      <span className={styles.rateValue} tabIndex={0} title={tooltip}>
        {formatted}
      </span>
    </Tooltip>
  );
}

function PositionRowActions({
  position,
  canUpdate,
  canDelete,
  onEdit,
  onArchive,
  onRestore,
  onDelete,
}: {
  position: StaffPosition;
  canUpdate: boolean;
  canDelete: boolean;
  onEdit: (position: StaffPosition) => void;
  onArchive: (position: StaffPosition) => void;
  onRestore: (position: StaffPosition) => void;
  onDelete: (position: StaffPosition) => void;
}) {
  if (!canUpdate && !canDelete) return null;

  const menuItems: DropdownMenuItem[] = [];
  if (canUpdate && position.status === 'active') {
    menuItems.push({
      text: 'Архивировать',
      iconStart: <Icon data={Archive} size={16} aria-hidden />,
      action: () => onArchive(position),
      qa: `staff-position-archive-${position.id}`,
    });
  }
  if (canUpdate && position.status === 'archived') {
    menuItems.push({
      text: 'Восстановить',
      iconStart: <Icon data={ArrowRotateLeft} size={16} aria-hidden />,
      action: () => onRestore(position),
      qa: `staff-position-restore-${position.id}`,
    });
  }
  if (canDelete) {
    menuItems.push({
      text: 'Удалить',
      theme: 'danger',
      iconStart: <Icon data={TrashBin} size={16} aria-hidden />,
      action: () => onDelete(position),
      qa: `staff-position-delete-${position.id}`,
    });
  }

  return (
    <div className={styles.rowActions} data-qa={`staff-position-actions-${position.id}`}>
      {canUpdate ? (
        <StaffingIconButton
          label={`Редактировать должность «${position.name}»`}
          tooltip="Редактировать"
          icon={Pencil}
          onClick={() => onEdit(position)}
          qa={`staff-position-edit-${position.id}`}
        />
      ) : null}
      {menuItems.length > 0 ? (
        <Tooltip content="Действия" openDelay={300}>
          <span className={styles.tooltipAnchor}>
            <DropdownMenu
              items={menuItems}
              size="m"
              renderSwitcher={(props) => (
                <Button
                  {...props}
                  view="flat"
                  size="m"
                  className={styles.iconButton}
                  aria-label={`Действия с должностью «${position.name}»`}
                  title="Действия"
                  qa={`staff-position-menu-${position.id}`}
                >
                  <Icon data={EllipsisVertical} size={16} aria-hidden />
                </Button>
              )}
            />
          </span>
        </Tooltip>
      ) : null}
    </div>
  );
}

/** Карточка должностей: таблица/мобильные карточки, архивирование, удаление и конфликт 409. */
export function PositionsCard({
  positions,
  totalCount,
  isLoading,
  isError,
  onRetry,
  activeFiltersCount,
  onResetFilters,
  canCreate,
  canUpdate,
  canDelete,
  onAdd,
  onEdit,
}: PositionsCardProps) {
  const updateMutation = useUpdateStaffPositionMutation();
  const deleteMutation = useDeleteStaffPositionMutation();
  const [archiving, setArchiving] = useState<StaffPosition | null>(null);
  const [deleting, setDeleting] = useState<StaffPosition | null>(null);
  const [usageConflict, setUsageConflict] = useState<{
    position: StaffPosition;
    count: number;
  } | null>(null);

  const archive = (position: StaffPosition) => {
    updateMutation
      .mutateAsync({ id: position.id, payload: { status: 'archived' } })
      .then(() => {
        setArchiving(null);
        setUsageConflict(null);
        notifySuccess('Должность архивирована', position.name);
      })
      .catch((error: unknown) => {
        notifyError('Не удалось архивировать должность', errorToMessage(error));
      });
  };

  const restore = (position: StaffPosition) => {
    updateMutation
      .mutateAsync({ id: position.id, payload: { status: 'active' } })
      .then(() => notifySuccess('Должность восстановлена', position.name))
      .catch((error: unknown) => {
        notifyError('Не удалось восстановить должность', errorToMessage(error));
      });
  };

  const remove = (position: StaffPosition) => {
    deleteMutation
      .mutateAsync(position.id)
      .then(() => {
        setDeleting(null);
        notifySuccess('Должность удалена', position.name);
      })
      .catch((error: unknown) => {
        const usageCount = positionUsageCountFromError(error);
        if (usageCount !== null) {
          setDeleting(null);
          setUsageConflict({ position, count: usageCount });
          return;
        }
        if (error instanceof ApiError && error.status === 409) {
          setDeleting(null);
          setUsageConflict({ position, count: 0 });
          return;
        }
        notifyError('Не удалось удалить должность', errorToMessage(error));
      });
  };

  const filtered = activeFiltersCount > 0;
  let body: React.ReactNode;

  if (isLoading) {
    body = <TableSkeleton rows={5} columns={6} label="Загрузка должностей" />;
  } else if (isError) {
    body = (
      <ErrorState
        message="Не удалось загрузить должности. Проверьте соединение и повторите попытку."
        onRetry={onRetry}
      />
    );
  } else if (positions.length === 0) {
    body = filtered ? (
      <div data-qa="staffing-positions-empty-filtered">
        <EmptyState
          title="Ничего не найдено"
          description="Измените общие фильтры или сбросьте их"
          action={
            <Button view="outlined" onClick={onResetFilters} qa="staffing-positions-reset">
              Сбросить фильтры
            </Button>
          }
        />
      </div>
    ) : (
      <div data-qa="staffing-positions-empty">
        <EmptyState
          title="Должностей пока нет"
          description="Добавьте первую должность, чтобы создавать штатные единицы и отслеживать покрытие"
          action={
            canCreate ? (
              <Button view="action" onClick={onAdd} qa="staffing-positions-empty-add">
                <Button.Icon>
                  <Plus />
                </Button.Icon>
                Добавить должность
              </Button>
            ) : undefined
          }
        />
      </div>
    );
  } else {
    const rowActions = (position: StaffPosition) => (
      <PositionRowActions
        position={position}
        canUpdate={canUpdate}
        canDelete={canDelete}
        onEdit={onEdit}
        onArchive={setArchiving}
        onRestore={restore}
        onDelete={setDeleting}
      />
    );

    body = (
      <>
        <div className={styles.tableScroll}>
          <table
            className={styles.table}
            aria-label="Штатные должности"
            data-qa="staffing-positions-table"
          >
            <caption className={styles.srOnly}>Список штатных должностей</caption>
            <thead>
              <tr>
                <th scope="col" className={styles.stickyFirstCol}>
                  Название
                </th>
                <th scope="col">Код</th>
                <th scope="col">Статус</th>
                <th scope="col" className={styles.rightCell}>
                  Ставка
                </th>
                <th scope="col" className={styles.rightCell}>
                  Оклад
                </th>
                <th scope="col" className={styles.actionsHeader}>
                  Действия
                </th>
              </tr>
            </thead>
            <tbody>
              {positions.map((position) => (
                <tr key={position.id} data-qa={`staff-position-${position.id}`}>
                  <td className={styles.stickyFirstCol}>
                    <div className={styles.nameCell}>
                      <span className={styles.rowTitle}>{position.name}</span>
                      {position.departmentName ? (
                        <span className={styles.rowMeta}>{position.departmentName}</span>
                      ) : null}
                    </div>
                  </td>
                  <td>
                    <span className={styles.codeCell}>{position.code}</span>
                  </td>
                  <td>
                    <PositionStatusBadge
                      position={position}
                      qa={`staff-position-status-${position.id}`}
                    />
                  </td>
                  <td className={styles.rightCell}>
                    <RateWithTooltip rate={position.rate} />
                  </td>
                  <td className={`${styles.rightCell} ${styles.salaryCell}`}>
                    {formatSalaryRange(
                      position.salaryMinKopecks,
                      position.salaryMaxKopecks,
                    )}
                  </td>
                  <td className={styles.actionsCell}>{rowActions(position)}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>

        <div className={styles.mobileCards} data-qa="staffing-positions-cards">
          <div role="list" aria-label="Штатные должности" className={styles.mobileCardList}>
            {positions.map((position) => (
              <article
                key={position.id}
                role="listitem"
                className={styles.mobileCard}
                aria-label={position.name}
                data-qa={`staff-position-card-${position.id}`}
              >
                <div className={styles.mobileCardHeader}>
                  <div className={styles.nameCell}>
                    <span className={styles.rowTitle}>{position.name}</span>
                    <span className={styles.codeCell}>{position.code}</span>
                  </div>
                  <PositionStatusBadge position={position} />
                </div>
                <dl className={styles.mobileMeta}>
                  <div className={styles.mobileMetaRow}>
                    <dt>Подразделение</dt>
                    <dd>{position.departmentName ?? <span className={styles.muted}>Не указано</span>}</dd>
                  </div>
                  <div className={styles.mobileMetaRow}>
                    <dt>Ставка</dt>
                    <dd>
                      <RateWithTooltip rate={position.rate} />
                    </dd>
                  </div>
                  <div className={styles.mobileMetaRow}>
                    <dt>Оклад</dt>
                    <dd className={styles.tabular}>
                      {formatSalaryRange(
                        position.salaryMinKopecks,
                        position.salaryMaxKopecks,
                      )}
                    </dd>
                  </div>
                </dl>
                <div className={styles.mobileCardActions}>{rowActions(position)}</div>
              </article>
            ))}
          </div>
        </div>
      </>
    );
  }

  return (
    <>
      <div data-qa="staffing-positions-card" className={styles.cardWrap}>
        <ContentCard className={styles.card} role="region" ariaLabel="Должности">
          <div className={styles.cardHeader}>
            <div className={styles.cardTitleWrap}>
              <div className={styles.cardTitleLine}>
                <h2 className={styles.cardTitle}>Должности</h2>
                <span className={styles.countBadge} data-qa="staffing-positions-count">
                  {positions.length}
                  {totalCount !== positions.length ? ` из ${totalCount}` : ''}
                </span>
              </div>
              <p className={styles.cardSubtitle}>Штатные должности, ставки и оклады</p>
            </div>
            {canCreate ? (
              <Button
                view="outlined"
                size="m"
                onClick={onAdd}
                qa="staffing-position-add"
              >
                <Button.Icon>
                  <Plus />
                </Button.Icon>
                Добавить
              </Button>
            ) : null}
          </div>
          {body}
        </ContentCard>
      </div>

      <StaffingConfirmDialog
        open={archiving !== null}
        title="Архивировать должность?"
        message={
          archiving
            ? `Должность «${archiving.name}» будет скрыта из активных должностей и покрытия. Связанные штатные единицы сохранятся.`
            : ''
        }
        confirmLabel="Архивировать"
        cancelLabel="Отмена"
        loading={updateMutation.isPending}
        onConfirm={() => {
          if (archiving) archive(archiving);
        }}
        onClose={() => setArchiving(null)}
        qa="staffing-position-archive-dialog"
      />

      <StaffingConfirmDialog
        open={deleting !== null}
        title="Удалить должность?"
        message={
          deleting
            ? `Должность «${deleting.name}» можно удалить только если она не используется в штатных единицах.`
            : ''
        }
        confirmLabel="Удалить"
        cancelLabel="Отмена"
        danger
        loading={deleteMutation.isPending}
        onConfirm={() => {
          if (deleting) remove(deleting);
        }}
        onClose={() => setDeleting(null)}
        qa="staffing-position-delete-dialog"
      />

      <StaffingConfirmDialog
        open={usageConflict !== null}
        title="Должность используется"
        message={
          usageConflict ? (
            <>
              <p className={styles.confirmMessage}>
                Должность «{usageConflict.position.name}» используется: {usageConflict.count}{' '}
                {pluralUnits(usageConflict.count)}.
              </p>
              <p className={styles.confirmMessage}>
                Удалить её нельзя, пока есть связанные штатные единицы.
                {canUpdate
                  ? ' Можно архивировать должность — она останется в истории, но не будет участвовать в покрытии.'
                  : ''}
              </p>
            </>
          ) : (
            ''
          )
        }
        confirmLabel={canUpdate ? 'Архивировать' : undefined}
        cancelLabel="Закрыть"
        loading={updateMutation.isPending}
        onConfirm={
          canUpdate && usageConflict
            ? () => archive(usageConflict.position)
            : undefined
        }
        onClose={() => setUsageConflict(null)}
        qa="staffing-position-usage-dialog"
      />
    </>
  );
}
