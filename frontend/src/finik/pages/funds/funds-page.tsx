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
import {
  Button,
  Card,
  DropdownMenu,
  Label,
  Progress,
  Text,
} from '@gravity-ui/uikit';
import type { DropdownMenuItem, ProgressTheme } from '@gravity-ui/uikit';
import { Pencil, Plus, TrashBin } from '@gravity-ui/icons';
import { formatKopecks } from '../../shared/lib/money';
import { notifyError, notifySuccess } from '../../shared/lib/toasts';
import {
  ContentCard,
  EmptyState,
  ErrorState,
  PageHeader,
  ReportWarnings,
  SectionLoader,
  StatRow,
} from '../../shared/ui';
import type { Fund } from '../../entities/fund';
import {
  useDeleteFundMutation,
  useFundFreeCashQuery,
  useFundsQuery,
} from '../../features/funds/api/fund-api';
import { FundFormModal } from '../../features/funds/ui/fund-form-modal';
import { FundAllocationModal, type AllocationMode } from '../../features/funds/ui/fund-allocation-modal';
import { FundAllocationsDialog } from '../../features/funds/ui/fund-allocations-dialog';
import styles from './funds-page.module.css';

function progressTheme(fund: Fund): ProgressTheme {
  if (fund.progressPercent !== null && fund.progressPercent >= 100) return 'success';
  return 'info';
}

function FundCard({
  fund,
  onEdit,
  onDelete,
  onAllocate,
  onHistory,
}: {
  fund: Fund;
  onEdit: (fund: Fund) => void;
  onDelete: (fund: Fund) => void;
  onAllocate: (fund: Fund, mode: AllocationMode) => void;
  onHistory: (fund: Fund) => void;
}) {
  const items: DropdownMenuItem[] = [
    {
      action: () => onEdit(fund),
      text: 'Редактировать',
      iconStart: <Pencil width={16} height={16} />,
      qa: `fund-edit-${fund.id}`,
    },
    {
      action: () => onDelete(fund),
      text: 'Удалить',
      theme: 'danger',
      iconStart: <TrashBin width={16} height={16} />,
      qa: `fund-delete-${fund.id}`,
    },
  ];

  return (
    <Card view="raised" className={styles.card} qa={`fund-card-${fund.id}`}>
      <div className={styles.cardHeader}>
        <div>
          <h3 className={styles.cardTitle}>{fund.name}</h3>
          <Text variant="body-1" color="secondary">
            {fund.description ?? 'Без описания'}
          </Text>
        </div>
        <div className={styles.cardHeaderActions}>
          {!fund.isActive ? (
            <Label size="xs" theme="utility">
              Неактивен
            </Label>
          ) : null}
          <DropdownMenu aria-label={`Действия с фондом «${fund.name}»`} items={items} />
        </div>
      </div>

      <div>
        <Text variant="body-2" color="secondary">
          Остаток фонда
        </Text>
        <div className={styles.amount} data-qa={`fund-balance-${fund.id}`}>
          {formatKopecks(fund.balance)} <span className={styles.currency}>{fund.currency}</span>
        </div>
      </div>

      {fund.targetAmount !== null ? (
        <div className={styles.goal}>
          <div className={styles.row}>
            <Text variant="body-2" color="secondary">
              Цель
            </Text>
            <Text variant="body-2">{formatKopecks(fund.targetAmount)}</Text>
          </div>
          <Progress
            value={fund.progressPercent ?? 0}
            theme={progressTheme(fund)}
            size="s"
            qa={`fund-progress-${fund.id}`}
          />
          <Text variant="caption-1" color="secondary">
            {fund.progressPercent === null ? 'Прогресс не рассчитан' : `${fund.progressPercent}% цели`}
          </Text>
        </div>
      ) : (
        <Text variant="body-2" color="secondary">
          Цель не задана
        </Text>
      )}

      {fund.walletName !== null ? (
        <Text variant="caption-1" color="secondary">
          Кошелёк: {fund.walletName}
          {fund.legalEntityName !== null ? ` · ${fund.legalEntityName}` : ''}
        </Text>
      ) : null}

      <div className={styles.actions}>
        <Button
          view="action"
          size="s"
          onClick={() => onAllocate(fund, 'deposit')}
          qa={`fund-deposit-${fund.id}`}
        >
          <Plus width={16} height={16} aria-hidden /> Пополнить
        </Button>
        <Button
          view="outlined"
          size="s"
          onClick={() => onAllocate(fund, 'withdraw')}
          qa={`fund-withdraw-${fund.id}`}
        >
          Изъять
        </Button>
        <Button
          view="flat"
          size="s"
          onClick={() => onHistory(fund)}
          qa={`fund-history-${fund.id}`}
        >
          Движения
        </Button>
      </div>
    </Card>
  );
}

export function FundsPage() {
  const fundsQuery = useFundsQuery({ page: 1, perPage: 200 });
  const freeCashQuery = useFundFreeCashQuery();
  const remove = useDeleteFundMutation();

  const [formOpen, setFormOpen] = useState(false);
  const [editingFund, setEditingFund] = useState<Fund | null>(null);
  const [allocationFund, setAllocationFund] = useState<Fund | null>(null);
  const [allocationMode, setAllocationMode] = useState<AllocationMode>('deposit');
  const [historyFund, setHistoryFund] = useState<Fund | null>(null);

  const funds = fundsQuery.data?.items ?? [];
  const freeCash = freeCashQuery.data;

  const handleDelete = (fund: Fund): void => {
    remove.mutate(fund.id, {
      onSuccess: () => notifySuccess('Фонд удалён'),
      onError: (error) => notifyError('Не удалось удалить фонд', error.message),
    });
  };

  return (
    <div>
      <PageHeader
        title="Фонды"
        subtitle="Закрепление части остатка под цели. Фонды не переводят деньги между кошельками."
        actions={
          <Button
            view="action"
            onClick={() => {
              setEditingFund(null);
              setFormOpen(true);
            }}
            qa="fund-create"
          >
            <Plus width={16} height={16} aria-hidden /> Новый фонд
          </Button>
        }
      />

      {freeCashQuery.isLoading ? (
        <SectionLoader label="Загрузка свободных денег…" />
      ) : freeCashQuery.isError ? (
        <ErrorState
          message={freeCashQuery.error.message}
          onRetry={() => void freeCashQuery.refetch()}
        />
      ) : freeCash ? (
        <Card view="raised" className={styles.summaryCard}>
          <div className={styles.summaryHeader}>
            <div>
              <Text variant="subheader-1">Свободные деньги</Text>
              <Text variant="body-2" color="secondary">
                {freeCash.asOf}, базовая валюта {freeCash.baseCurrency}. Кошельки минус активные
                фонды, без учёта резервов дашборда собственника.
              </Text>
            </div>
            <Label theme="info" size="s">
              Резерв {(freeCash.safetyRatioPermille / 10).toFixed(1)}%
            </Label>
          </div>
          <div className={styles.summaryStats}>
            <StatRow label="Всего на кошельках" value={formatKopecks(freeCash.total)} />
            <StatRow label="Закреплено за фондами" value={formatKopecks(freeCash.allocated)} />
            <StatRow
              label="Свободно после фондов"
              value={formatKopecks(freeCash.free)}
              tone={freeCash.free < 0 ? 'danger' : 'success'}
            />
          </div>
          <ReportWarnings warnings={freeCash.warnings} qa="fund-free-cash-warnings" />
        </Card>
      ) : null}

      {fundsQuery.isLoading ? (
        <SectionLoader />
      ) : fundsQuery.isError ? (
        <ErrorState message={fundsQuery.error.message} onRetry={() => void fundsQuery.refetch()} />
      ) : funds.length === 0 ? (
        <EmptyState
          title="Фондов нет"
          description="Создайте фонд и закрепите часть остатка под цель"
        />
      ) : (
        <ContentCard ariaLabel="Фонды">
          <div className={styles.grid}>
            {funds.map((fund) => (
              <FundCard
                key={fund.id}
                fund={fund}
                onEdit={(item) => {
                  setEditingFund(item);
                  setFormOpen(true);
                }}
                onDelete={handleDelete}
                onAllocate={(item, mode) => {
                  setAllocationFund(item);
                  setAllocationMode(mode);
                }}
                onHistory={setHistoryFund}
              />
            ))}
          </div>
        </ContentCard>
      )}

      {formOpen ? (
        <FundFormModal
          open
          fund={editingFund}
          onClose={() => setFormOpen(false)}
        />
      ) : null}
      {allocationFund !== null ? (
        <FundAllocationModal
          open
          fund={allocationFund}
          mode={allocationMode}
          onClose={() => setAllocationFund(null)}
        />
      ) : null}
      {historyFund !== null ? (
        <FundAllocationsDialog
          open
          fund={historyFund}
          onClose={() => setHistoryFund(null)}
        />
      ) : null}
    </div>
  );
}
