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

import { useState, type ReactNode } from 'react';
import {
  Box,
  Button,
  Card,
  Flex,
  Icon,
  Label,
  Text,
} from '@gravity-ui/uikit';
import {
  ArrowLeft,
  Briefcase,
  Pencil,
  Person,
  Wallet,
} from '@gravity-ui/icons';
import { ErrorState, SectionLoader } from '../../shared/ui';
import { formatDateRu } from '../../shared/lib/date';
import { formatSignedKopecks } from '../../shared/lib/money';
import { currentTransactionId, navigate } from '../../app/router';
import { useTransactionQuery } from '../../features/transactions/api/transaction-api';
import { TransactionFormModal } from '../../features/transactions/ui/transaction-form-modal';
import { useModuleEnabled } from '../../features/modules/ui/module-gate';
import { useProjectNameMap } from '../../features/projects/api/projects-api';
import type { TransactionType } from '../../entities/transaction';
import styles from './transaction-detail-page.module.css';

const TYPE_META: Record<
  TransactionType,
  {
    label: string;
    theme: 'success' | 'danger' | 'info';
    amountColor: 'positive-heavy' | 'danger-heavy' | 'primary';
  }
> = {
  income: { label: 'Доход', theme: 'success', amountColor: 'positive-heavy' },
  expense: { label: 'Расход', theme: 'danger', amountColor: 'danger-heavy' },
  transfer: { label: 'Перевод', theme: 'info', amountColor: 'primary' },
};

interface DetailItem {
  label: string;
  value: ReactNode;
  muted?: boolean;
}

function DetailField({ label, value, muted = false }: DetailItem) {
  return (
    <Box>
      <Text as="div" variant="caption-2" color="secondary" className={styles.fieldLabel}>
        {label}
      </Text>
      <Text
        as="div"
        variant="body-2"
        color={muted ? 'secondary' : undefined}
        className={muted ? styles.muted : undefined}
      >
        {value}
      </Text>
    </Box>
  );
}

export function TransactionDetailPage() {
  const id = currentTransactionId();
  const projectEnabled = useModuleEnabled('project');
  const counterpartyEnabled = useModuleEnabled('counterparty');
  const query = useTransactionQuery(id);
  const projectNames = useProjectNameMap(
    query.data?.projectId ? [query.data.projectId] : [],
    projectEnabled,
  );
  const [editing, setEditing] = useState(false);

  if (id === null) {
    return (
      <ErrorState
        message="Некорректный идентификатор операции"
        onRetry={() => navigate('transactions')}
      />
    );
  }

  if (query.isLoading) {
    return <SectionLoader />;
  }

  if (query.isError || !query.data) {
    return (
      <ErrorState
        message={query.error?.message ?? 'Операция не найдена'}
        onRetry={() => void query.refetch()}
      />
    );
  }

  const transaction = query.data;
  const meta = TYPE_META[transaction.type];
  const canEdit = transaction.type !== 'transfer';
  const projectName = transaction.projectId !== null
    ? (projectNames.get(transaction.projectId) ?? `#${transaction.projectId}`)
    : null;

  const details: DetailItem[] = [
    {
      label: 'Категория',
      value: transaction.categoryName ?? 'Не указана',
      muted: transaction.categoryName === null,
    },
    { label: 'Дата и время', value: formatDateRu(transaction.date) },
    ...(transaction.articleName !== null
      ? [{ label: 'Статья', value: transaction.articleName }]
      : []),
    ...(projectEnabled && projectName !== null
      ? [{ label: 'Проект', value: projectName }]
      : []),
    ...(transaction.departmentName !== null
      ? [{ label: 'Подразделение', value: transaction.departmentName }]
      : []),
    ...(transaction.productName !== null
      ? [{ label: 'Товар', value: transaction.productName }]
      : []),
    ...(transaction.employeeName !== null
      ? [{ label: 'Сотрудник', value: transaction.employeeName }]
      : []),
    ...(transaction.vatRate !== null
      ? [{ label: 'НДС', value: `${transaction.vatRate}%` }]
      : []),
  ];

  return (
    <Box qa="transaction-detail" className={styles.page}>
      <Box qa="transaction-detail-header" className={styles.header}>
        <Flex direction="column" gap="1">
          <Text as="h1" variant="header-2" className={styles.title}>
            Операция #{transaction.id}
          </Text>
          <Text variant="caption-2" color="secondary">
            {meta.label} • {formatDateRu(transaction.date)}
          </Text>
        </Flex>
        <Flex gap="2" wrap className={styles.headerActions}>
          {canEdit ? (
            <Button
              view="action"
              onClick={() => setEditing(true)}
              qa="transaction-detail-edit"
            >
              <Icon data={Pencil} size={16} aria-hidden />
              Изменить
            </Button>
          ) : null}
          <Button
            view="flat"
            onClick={() => navigate('dashboard')}
            qa="transaction-detail-back"
          >
            <Icon data={ArrowLeft} size={16} aria-hidden />
            На дашборд
          </Button>
        </Flex>
      </Box>

      <Card view="outlined" className={styles.hero}>
        <Flex justifyContent="space-between" alignItems="flex-start" gap="5" wrap>
          <Flex direction="column" gap="2" alignItems="flex-start">
            <Text
              variant="display-1"
              color={meta.amountColor}
              className={styles.amount}
            >
              {formatSignedKopecks(transaction.amount, transaction.type)}
            </Text>
            <Label size="m" theme={meta.theme} qa="transaction-detail-type">
              {meta.label}
            </Label>
          </Flex>

          <Flex direction="column" gap="1" className={styles.heroSide}>
            <Flex alignItems="center" gap="1" className={styles.party}>
              <Icon data={Wallet} size={16} className={styles.partyIcon} aria-hidden />
              <Text variant="body-2" className={styles.partyName}>
                {transaction.walletName}
              </Text>
            </Flex>
            <Text variant="caption-2" color="secondary" aria-hidden>
              ↓
            </Text>
            {counterpartyEnabled ? (
              <Flex alignItems="center" gap="1" className={styles.party}>
                <Icon
                  data={transaction.counterpartyName !== null ? Briefcase : Person}
                  size={16}
                  className={styles.partyIcon}
                  aria-hidden
                />
                <Text
                  variant="body-2"
                  color={transaction.counterpartyName !== null ? undefined : 'secondary'}
                  className={transaction.counterpartyName !== null ? styles.partyName : styles.partyMuted}
                >
                  {transaction.counterpartyName ?? 'Наличный расчёт'}
                </Text>
              </Flex>
            ) : null}
          </Flex>
        </Flex>
      </Card>

      <Card view="outlined" className={styles.detailsCard}>
        <Box className={styles.detailsGrid}>
          {details.map((item) => (
            <DetailField key={item.label} {...item} />
          ))}
        </Box>
      </Card>

      <Card
        view="outlined"
        className={styles.descriptionCard}
        qa="transaction-description"
      >
        <Text as="h2" variant="subheader-2">
          Описание
        </Text>
        {transaction.description ? (
          <Text as="p" variant="body-2" className={styles.descriptionText}>
            {transaction.description}
          </Text>
        ) : (
          <Text
            as="p"
            variant="body-2"
            color="secondary"
            className={styles.descriptionEmpty}
          >
            Описание отсутствует
          </Text>
        )}
      </Card>

      {transaction.transferGroupId !== null ? (
        <Text variant="caption-2" color="secondary" className={styles.serviceRow}>
          Группа перевода: #{transaction.transferGroupId}
        </Text>
      ) : null}

      {canEdit ? (
        <TransactionFormModal
          open={editing}
          mode="edit"
          type={transaction.type === 'income' ? 'income' : 'expense'}
          transaction={transaction}
          onClose={() => setEditing(false)}
        />
      ) : null}
    </Box>
  );
}
