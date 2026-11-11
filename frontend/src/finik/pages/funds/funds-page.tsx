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
  Flex,
  Icon,
  Label,
  Progress,
  Text,
  Tooltip,
} from '@gravity-ui/uikit';
import type { DropdownMenuItem, ProgressTheme } from '@gravity-ui/uikit';
import { CircleInfo, Pencil, Plus, TrashBin } from '@gravity-ui/icons';
import { formatKopecks } from '../../shared/lib/money';
import { notifyError, notifySuccess } from '../../shared/lib/toasts';
import {
  ContentCard,
  EmptyState,
  ErrorState,
  PageHeader,
  ReportWarnings,
  SectionLoader,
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
  const percent = fund.progressPercent ?? 0;
  if (percent >= 80) return 'danger';
  if (percent >= 50) return 'warning';
  return 'success';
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
    <Card view="outlined" className={styles.card} qa={`fund-card-${fund.id}`}>
      <div className={styles.cardHeader}>
        <div className={styles.cardHeading}>
          <h3 className={styles.cardTitle}>{fund.name}</h3>
          <Text variant="caption-2" color="secondary" className={styles.description}>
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
        <Flex alignItems="baseline" gap="2" className={styles.amount} data-qa={`fund-balance-${fund.id}`}>
          <span>{formatKopecks(fund.balance)}</span>
          <Label size="s" theme="normal">{fund.currency}</Label>
        </Flex>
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
          <Flex justifyContent="space-between" alignItems="center" gap="2">
            <Text variant="caption-1" color="secondary">
              {fund.progressPercent === null ? 'Прогресс не рассчитан' : `${fund.progressPercent}% цели`}
            </Text>
            {fund.progressPercent !== null && fund.progressPercent >= 100 ? (
              <Label size="s" theme="warning">Цель достигнута</Label>
            ) : null}
          </Flex>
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
        <Card view="outlined" className={styles.summaryCard} qa="funds-summary">
          <div className={styles.summaryHeader}>
            <div className={styles.summaryMain}>
              <Flex alignItems="center" gap="1">
                <Text variant="subheader-2">Свободные деньги</Text>
                <Tooltip content="Кошельки минус активные фонды, без учёта резервов дашборда собственника.">
                  <button type="button" className={styles.infoButton} aria-label="Методология">
                    <Icon data={CircleInfo} size={16} />
                  </button>
                </Tooltip>
              </Flex>
              <div
                className={
                  freeCash.free < 0 ? styles.summaryValueDanger : styles.summaryValue
                }
              >
                {formatKopecks(freeCash.free)}
              </div>
              <Text variant="caption-1" color="secondary">
                На {freeCash.asOf} · Всего на кошельках: {formatKopecks(freeCash.total)} ·
                Закреплено за фондами: {formatKopecks(freeCash.allocated)}
              </Text>
            </div>
            <Label theme="info" size="s">
              Резерв {(freeCash.safetyRatioPermille / 10).toFixed(1)}%
            </Label>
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
