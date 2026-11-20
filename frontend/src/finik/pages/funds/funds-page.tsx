'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useMemo, useState } from 'react';
import {
  Button,
  Card,
  DropdownMenu,
  Icon,
  Label,
  Progress,
  Text,
  Tooltip,
  type DropdownMenuItem,
  type ProgressTheme,
} from '@gravity-ui/uikit';
import { CircleInfo, Pencil, Plus, TrashBin } from '@gravity-ui/icons';
import { formatKopecks, type Kopecks } from '../../shared/lib/money';
import { formatDateRu } from '../../shared/lib/date';
import { notifyError, notifySuccess } from '../../shared/lib/toasts';
import {
  ConfirmDialog,
  DataPagination,
  EmptyState,
  ErrorState,
  PageHeader,
  ReportWarnings,
} from '../../shared/ui';
import { usePageState } from '../../shared/lib/use-pagination';
import type { Fund } from '../../entities/fund';
import {
  useDeleteFundMutation,
  useFundFreeCashQuery,
  useFundsQuery,
} from '../../features/funds/api/fund-api';
import { FundFormModal } from '../../features/funds/ui/fund-form-modal';
import { FundAllocationModal } from '../../features/funds/ui/fund-allocation-modal';
import { FundAllocationsDialog } from '../../features/funds/ui/fund-allocations-dialog';
import styles from './funds-page.module.css';

const SUMMARY_TOOLTIP =
  'Свободные деньги = остатки на всех кошельках − суммы, закреплённые за активными фондами. ' +
  'Резерв — рекомендуемая доля свободных денег, которую стоит оставить неприкосновенной.';

const RESERVE_TOOLTIP =
  'Резерв задаётся в настройках. Он показывает рекомендуемую долю свободных денег, ' +
  'которую лучше не расходовать, и не уменьшает свободные деньги автоматически.';

type GoalState = 'none' | 'normal' | 'close' | 'reached' | 'exceeded';

interface GoalPresentation {
  state: GoalState;
  progressTheme: ProgressTheme;
  labelTheme: 'utility' | 'warning' | 'success' | 'info';
  label: string;
}

function goalPresentation(fund: Fund): GoalPresentation {
  if (fund.targetAmount === null || fund.targetAmount <= 0) {
    return { state: 'none', progressTheme: 'default', labelTheme: 'utility', label: 'Цель не задана' };
  }

  const percent = fund.progressPercent ?? (fund.balance / fund.targetAmount) * 100;

  if (percent > 100) {
    return { state: 'exceeded', progressTheme: 'info', labelTheme: 'info', label: 'Цель превышена' };
  }
  if (percent >= 100) {
    return { state: 'reached', progressTheme: 'success', labelTheme: 'success', label: 'Цель достигнута' };
  }
  if (percent >= 80) {
    return { state: 'close', progressTheme: 'warning', labelTheme: 'warning', label: 'Близко к цели' };
  }
  return { state: 'normal', progressTheme: 'info', labelTheme: 'utility', label: 'В работе' };
}

function formatPercent(value: number): string {
  return `${new Intl.NumberFormat('ru-RU', { maximumFractionDigits: 1 }).format(value)}%`;
}

function formatReserve(permille: number): string {
  const percent = permille / 10;
  return `${new Intl.NumberFormat('ru-RU', { maximumFractionDigits: 1 }).format(percent)}%`;
}

function SummarySkeleton() {
  return (
    <Card view="filled" className={styles.summaryCard} aria-busy="true" aria-label="Загрузка сводки">
      <div className={styles.summaryTop}>
        <div className={styles.summaryMain}>
          <div className={styles.skeletonTitle} />
          <div className={styles.skeletonHero} />
          <div className={styles.skeletonMeta} />
        </div>
        <div className={styles.skeletonReserve} />
      </div>
    </Card>
  );
}

function FundsSkeleton() {
  return (
    <div className={styles.grid} aria-busy="true" aria-label="Загрузка фондов">
      {Array.from({ length: 6 }, (_, index) => (
        <Card key={index} view="outlined" className={styles.card}>
          <div className={styles.cardHeader}>
            <div className={styles.skeletonCardTitle} />
            <div className={styles.skeletonIcon} />
          </div>
          <div className={styles.skeletonText} />
          <div className={styles.skeletonTextShort} />
          <div className={styles.skeletonBalance} />
          <div className={styles.skeletonProgress} />
          <div className={styles.skeletonActions} />
        </Card>
      ))}
    </div>
  );
}

function FundCard({
  fund,
  onEdit,
  onAllocate,
  onHistory,
  onDelete,
}: {
  fund: Fund;
  onEdit: (fund: Fund) => void;
  onAllocate: (fund: Fund, mode: 'deposit' | 'withdraw') => void;
  onHistory: (fund: Fund) => void;
  onDelete: (fund: Fund) => void;
}) {
  const goal = goalPresentation(fund);
  const hasGoal = goal.state !== 'none';
  const percent =
    fund.targetAmount !== null && fund.targetAmount > 0
      ? (fund.balance / fund.targetAmount) * 100
      : 0;
  const progressValue = Math.min(100, Math.max(0, percent));
  const canWithdraw = fund.isActive && fund.balance > 0;
  const canDeposit = fund.isActive;

  const menuItems: DropdownMenuItem[] = [
    {
      action: () => onEdit(fund),
      text: 'Редактировать',
      iconStart: <Icon data={Pencil} size={16} />,
    },
    {
      action: () => onDelete(fund),
      text: 'Удалить',
      theme: 'danger',
      iconStart: <Icon data={TrashBin} size={16} />,
    },
  ];

  return (
    <Card
      view="outlined"
      className={styles.card}
      tabIndex={0}
      aria-labelledby={`fund-title-${fund.id}`}
      qa={`fund-card-${fund.id}`}
    >
      <div className={styles.cardHeader}>
        <div className={styles.cardHeading}>
          <Tooltip content={fund.name} openDelay={400}>
            <h3 id={`fund-title-${fund.id}`} className={styles.cardTitle} title={fund.name}>
              {fund.name}
            </h3>
          </Tooltip>
          <div className={styles.cardLabels}>
            <Label size="xs" theme={fund.isActive ? 'success' : 'utility'}>
              {fund.isActive ? 'Активен' : 'Неактивен'}
            </Label>
            {fund.legalEntityName && <Label size="xs">{fund.legalEntityName}</Label>}
          </div>
        </div>
        <DropdownMenu
          items={menuItems}
          aria-label={`Действия с фондом «${fund.name}»`}
        />
      </div>

      <p className={styles.description} title={fund.description ?? undefined}>
        {fund.description?.trim() || 'Без описания'}
      </p>

      <div className={styles.balanceRow}>
        <Text color="secondary">Остаток фонда</Text>
        <span className={styles.balance}>{formatKopecks(fund.balance, fund.currency)}</span>
      </div>

      <div className={styles.goal}>
        {hasGoal ? (
          <>
            <div className={styles.goalRow}>
              <Text color="secondary">Цель</Text>
              <span className={styles.goalAmount}>
                {formatKopecks(fund.targetAmount as Kopecks, fund.currency)}
              </span>
            </div>
            <Progress
              value={progressValue}
              theme={goal.progressTheme}
              size="xs"
              className={styles.progress}
              aria-hidden="true"
            />
            <div
              className={styles.progressMeta}
              role="progressbar"
              aria-label={`Прогресс фонда «${fund.name}»`}
              aria-valuemin={0}
              aria-valuemax={100}
              aria-valuenow={Math.round(progressValue)}
              aria-valuetext={`${formatPercent(percent)}, ${goal.label}`}
            >
              <Text variant="caption-2" color="secondary">
                {formatPercent(percent)}
              </Text>
              <Label size="xs" theme={goal.labelTheme}>
                {goal.label}
              </Label>
            </div>
          </>
        ) : (
          <div className={styles.goalEmpty}>
            <Text color="secondary">Цель не задана</Text>
            <Text variant="caption-2" color="hint">
              Задайте цель при редактировании фонда
            </Text>
          </div>
        )}
      </div>

      <div className={styles.cardMeta}>
        <Text variant="caption-2" color="secondary">
          {fund.walletName ? `Кошелёк: ${fund.walletName}` : 'Без привязки к кошельку'}
        </Text>
      </div>

      <div className={styles.actions}>
        <Button
          view="action"
          size="m"
          onClick={() => onAllocate(fund, 'deposit')}
          disabled={!canDeposit}
          title={!canDeposit ? 'Фонд неактивен' : undefined}
          qa={`fund-deposit-${fund.id}`}
        >
          Пополнить
        </Button>
        <Button
          view="outlined"
          size="m"
          onClick={() => onAllocate(fund, 'withdraw')}
          disabled={!canWithdraw}
          title={!canWithdraw ? 'В фонде нет средств для изъятия' : undefined}
          qa={`fund-withdraw-${fund.id}`}
        >
          Изъять
        </Button>
        <Button view="flat" size="m" onClick={() => onHistory(fund)} qa={`fund-history-${fund.id}`}>
          Движения
        </Button>
      </div>
    </Card>
  );
}

export function FundsPage() {
  const paging = usePageState(12);
  const funds = useFundsQuery(paging.params);
  const freeCash = useFundFreeCashQuery();
  const removeFund = useDeleteFundMutation();

  const [formOpen, setFormOpen] = useState(false);
  const [editingFund, setEditingFund] = useState<Fund | undefined>();
  const [allocationFund, setAllocationFund] = useState<Fund | null>(null);
  const [allocationMode, setAllocationMode] = useState<'deposit' | 'withdraw'>('deposit');
  const [historyFund, setHistoryFund] = useState<Fund | null>(null);
  const [deleteTarget, setDeleteTarget] = useState<Fund | null>(null);

  const summary = freeCash.data;
  const items = funds.data?.items ?? [];
  const total = funds.data?.total ?? 0;

  const summaryMeta = useMemo(() => {
    if (!summary) return null;
    return [
      `На ${formatDateRu(summary.asOf)}`,
      `Всего на кошельках: ${formatKopecks(summary.total, summary.baseCurrency)}`,
      `Закреплено за фондами: ${formatKopecks(summary.allocated, summary.baseCurrency)}`,
    ];
  }, [summary]);

  const openCreate = () => {
    setEditingFund(undefined);
    setFormOpen(true);
  };

  const openEdit = (fund: Fund) => {
    setEditingFund(fund);
    setFormOpen(true);
  };

  const openAllocation = (fund: Fund, mode: 'deposit' | 'withdraw') => {
    setAllocationFund(fund);
    setAllocationMode(mode);
  };

  const confirmDelete = () => {
    if (!deleteTarget || removeFund.isPending) return;
    const shouldGoBack = items.length === 1 && paging.page > 1;

    removeFund.mutate(deleteTarget.id, {
      onSuccess: () => {
        setDeleteTarget(null);
        notifySuccess('Фонд удалён');
        if (shouldGoBack) paging.setPage(paging.page - 1);
      },
      onError: (error) => notifyError('Не удалось удалить фонд', error.message),
    });
  };

  return (
    <div className={styles.page}>
      <PageHeader
        title="Фонды"
        subtitle="Резервируйте часть остатка под конкретные цели без движения денег между кошельками"
        actions={
          <Button view="action" onClick={openCreate} qa="fund-create">
            <Icon data={Plus} size={16} aria-hidden />
            Новый фонд
          </Button>
        }
      />

      <Card view="filled" className={styles.summaryCard} qa="funds-summary">
        {freeCash.isLoading && !summary ? (
          <SummarySkeleton />
        ) : freeCash.isError && !summary ? (
          <div className={styles.summaryError} role="alert">
            <div>
              <Text variant="subheader-2">Не удалось загрузить сводку</Text>
              <Text color="secondary">Проверьте соединение и попробуйте ещё раз.</Text>
            </div>
            <Button view="outlined" onClick={() => void freeCash.refetch()}>
              Повторить
            </Button>
          </div>
        ) : summary ? (
          <>
            <div className={styles.summaryTop}>
              <div className={styles.summaryMain}>
                <div className={styles.summaryTitleRow}>
                  <Text variant="subheader-2">Свободные деньги</Text>
                  <Tooltip content={SUMMARY_TOOLTIP} openDelay={200}>
                    <Button
                      view="flat"
                      size="s"
                      className={styles.infoButton}
                      aria-label="Как рассчитываются свободные деньги"
                    >
                      <Icon data={CircleInfo} size={16} />
                    </Button>
                  </Tooltip>
                </div>
                <div
                  className={
                    summary.free < 0 ? styles.summaryValueDanger : styles.summaryValue
                  }
                  aria-live="polite"
                >
                  {formatKopecks(summary.free, summary.baseCurrency)}
                </div>
                <div className={styles.summaryMeta}>
                  {summaryMeta?.map((part, index) => (
                    <span key={part}>
                      {index > 0 && <span className={styles.metaDot}>·</span>}
                      {part}
                    </span>
                  ))}
                </div>
              </div>

              <Tooltip content={RESERVE_TOOLTIP} openDelay={200}>
                <div
                  className={styles.reserve}
                  tabIndex={0}
                  aria-label={`Резерв ${formatReserve(summary.safetyRatioPermille)}. ${RESERVE_TOOLTIP}`}
                >
                  <Text variant="caption-2" color="secondary">
                    Резерв
                  </Text>
                  <span className={styles.reserveValue}>
                    {formatReserve(summary.safetyRatioPermille)}
                  </span>
                </div>
              </Tooltip>
            </div>

            {summary.warnings.length > 0 && (
              <div className={styles.summaryWarnings}>
                <ReportWarnings warnings={summary.warnings} />
              </div>
            )}
          </>
        ) : null}
      </Card>

      <div className={styles.sectionBar}>
        <Text variant="subheader-2">Все фонды</Text>
        <Text color="secondary" aria-live="polite">
          {funds.data ? `Найдено: ${total}` : 'Загрузка…'}
        </Text>
      </div>

      {funds.isLoading ? (
        <FundsSkeleton />
      ) : funds.isError && !funds.data ? (
        <ErrorState
          message={funds.error.message}
          onRetry={() => void funds.refetch()}
        />
      ) : items.length === 0 ? (
        <EmptyState
          title="Фондов пока нет"
          description="Создайте фонд, чтобы закрепить часть остатка под цель — отпуск, налоги или развитие."
          action={
            <Button view="action" onClick={openCreate}>
              Новый фонд
            </Button>
          }
        />
      ) : (
        <>
          <div className={styles.grid}>
            {items.map((fund) => (
              <FundCard
                key={fund.id}
                fund={fund}
                onEdit={openEdit}
                onAllocate={openAllocation}
                onHistory={setHistoryFund}
                onDelete={setDeleteTarget}
              />
            ))}
          </div>
          <DataPagination page={funds.data} onPageChange={paging.onPageChange} />
        </>
      )}

      <FundFormModal
        key={`${formOpen ? 'open' : 'closed'}-${editingFund?.id ?? 'new'}-${editingFund?.updatedAt ?? ''}`}
        open={formOpen}
        fund={editingFund}
        baseCurrency={summary?.baseCurrency}
        onClose={() => setFormOpen(false)}
      />

      {allocationFund && (
        <FundAllocationModal
          key={`${allocationFund.id}-${allocationMode}`}
          open
          fund={allocationFund}
          mode={allocationMode}
          onClose={() => setAllocationFund(null)}
        />
      )}

      {historyFund && (
        <FundAllocationsDialog
          key={historyFund.id}
          open
          fund={historyFund}
          onClose={() => setHistoryFund(null)}
        />
      )}

      <ConfirmDialog
        open={deleteTarget !== null}
        title="Удалить фонд?"
        message={
          deleteTarget
            ? `Фонд «${deleteTarget.name}» будет удалён. История движений и закреплённые суммы исчезнут. Это действие нельзя отменить.`
            : ''
        }
        confirmLabel="Удалить"
        cancelLabel="Отмена"
        danger
        loading={removeFund.isPending}
        onConfirm={confirmDelete}
        onClose={() => {
          if (!removeFund.isPending) setDeleteTarget(null);
        }}
      />
    </div>
  );
}
