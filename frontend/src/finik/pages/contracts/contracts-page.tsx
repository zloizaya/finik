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
import { Button, DropdownMenu, Label, Select, Table, Text, TextInput } from '@gravity-ui/uikit';
import type { DropdownMenuItem, TableColumnConfig } from '@gravity-ui/uikit';
import { FileArrowDown, Pencil, Plus, TrashBin } from '@gravity-ui/icons';
import {
  CONTRACT_STATUS_LABELS,
  CONTRACT_STATUS_THEMES,
  type Contract,
  type ContractStatus,
} from '../../entities/contract';
import { isInteractiveRowClick } from '../../shared/lib/table';
import { formatKopecks } from '../../shared/lib/money';
import { formatDateRu } from '../../shared/lib/date';
import { notifyError, notifySuccess } from '../../shared/lib/toasts';
import {
  ConfirmDialog,
  ContentCard,
  DataPagination,
  EmptyState,
  ErrorState,
  FilterBar,
  LegalEntityName,
  PageHeader,
  SectionLoader,
} from '../../shared/ui';
import { usePageState } from '../../shared/lib/use-pagination';
import {
  useActivateContractMutation,
  useContractsQuery,
  useDeleteContractMutation,
  useTerminateContractMutation,
} from '../../features/contracts/api/contracts-api';
import { ContractFormModal } from '../../features/contracts/ui/contract-form-modal';
import { useProjectNameMap } from '../../features/projects/api/projects-api';
import { useDownloadPdfMutation } from '../../features/pdf/api/pdf-api';
import { navigateToContract } from '../../app/router';
import styles from './contracts-page.module.css';

function RowActions({
  contract,
  onEdit,
  onDelete,
  onActivate,
  onTerminate,
  onDownloadPdf,
}: {
  contract: Contract;
  onEdit: (contract: Contract) => void;
  onDelete: (contract: Contract) => void;
  onActivate: (contract: Contract) => void;
  onTerminate: (contract: Contract) => void;
  onDownloadPdf: (contract: Contract) => void;
}) {
  const items: DropdownMenuItem[] = [];
  if (contract.status !== 'active') {
    items.push({ action: () => onActivate(contract), text: 'Активировать' });
  }
  if (contract.status === 'active') {
    items.push({ action: () => onTerminate(contract), text: 'Расторгнуть' });
  }
  items.push(
    {
      action: () => onDownloadPdf(contract),
      text: 'Скачать PDF',
      iconStart: <FileArrowDown width={16} height={16} />,
    },
    { action: () => onEdit(contract), text: 'Изменить', iconStart: <Pencil width={16} height={16} /> },
    { action: () => onDelete(contract), text: 'Удалить', theme: 'danger', iconStart: <TrashBin width={16} height={16} /> },
  );

  return <DropdownMenu aria-label={`Действия с договором ${contract.number}`} items={items} />;
}

/** Список договоров (GET /contracts). */
export function ContractsPage() {
  const [status, setStatus] = useState<ContractStatus | null>(null);
  const [search, setSearch] = useState('');
  const [createOpen, setCreateOpen] = useState(false);
  const [editing, setEditing] = useState<Contract | null>(null);
  const [deleting, setDeleting] = useState<Contract | null>(null);
  const [activating, setActivating] = useState<Contract | null>(null);
  const [terminating, setTerminating] = useState<Contract | null>(null);
  const paging = usePageState();

  useEffect(() => {
    paging.reset();
  }, [status, paging.reset]);

  const contractsQuery = useContractsQuery({
    counterpartyId: null,
    status,
    expiringDays: null,
    ...paging.params,
  });
  const deleteMutation = useDeleteContractMutation();
  const pdfMutation = useDownloadPdfMutation();
  const activateMutation = useActivateContractMutation();
  const terminateMutation = useTerminateContractMutation();
  const projectNames = useProjectNameMap();

  /** Поиск по текущей странице: сортировка по номеру идёт по данным страницы. */
  const visibleContracts = useMemo(() => {
    const all = contractsQuery.data?.items ?? [];
    const query = search.trim().toLowerCase();
    const filtered = query
      ? all.filter(
          (contract) =>
            contract.number.toLowerCase().includes(query) ||
            contract.subject.toLowerCase().includes(query) ||
            (contract.counterpartyName ?? '').toLowerCase().includes(query),
        )
      : all;
    return [...filtered].sort((a, b) => (a.number < b.number ? 1 : a.number > b.number ? -1 : 0));
  }, [contractsQuery.data, search]);

  const columns: TableColumnConfig<Contract>[] = [
    { id: 'number', name: 'Номер', template: (contract) => <span className={styles.number}>{contract.number}</span> },
    { id: 'counterparty', name: 'Контрагент', template: (contract) => contract.counterpartyName ?? '—' },
    {
      id: 'project',
      name: 'Проект',
      template: (contract) =>
        contract.projectId !== null
          ? (projectNames.get(contract.projectId) ?? `#${contract.projectId}`)
          : '—',
    },
    { id: 'subject', name: 'Предмет', template: (contract) => contract.subject },
    { id: 'validFrom', name: 'Действует с', template: (contract) => formatDateRu(contract.validFrom) },
    { id: 'validTo', name: 'По', template: (contract) => (contract.validTo ? formatDateRu(contract.validTo) : '—') },
    {
      id: 'legalEntityId',
      name: 'Юрлицо',
      template: (contract) => <LegalEntityName legalEntityId={contract.legalEntityId} />,
    },
    {
      id: 'amount',
      name: 'Сумма',
      align: 'end',
      template: (contract) =>
        contract.amount === null ? <Text color="secondary">—</Text> : <span className={styles.amount}>{formatKopecks(contract.amount)}</span>,
    },
    {
      id: 'status',
      name: 'Статус',
      template: (contract) => (
        <Label size="xs" theme={CONTRACT_STATUS_THEMES[contract.status]} qa={`contract-status-${contract.id}`}>
          {CONTRACT_STATUS_LABELS[contract.status]}
        </Label>
      ),
    },
    {
      id: 'actions',
      name: '',
      align: 'end',
      sticky: 'end',
      template: (contract) => (
        <RowActions
          contract={contract}
          onEdit={setEditing}
          onDelete={setDeleting}
          onActivate={setActivating}
          onTerminate={setTerminating}
          onDownloadPdf={(target) => pdfMutation.mutate({ kind: 'contract', id: target.id, number: target.number })}
        />
      ),
    },
  ];

  const handleDelete = () => {
    if (!deleting) return;
    const target = deleting;
    deleteMutation.mutate(target.id, {
      onSuccess: () => {
        notifySuccess('Договор удалён', target.number);
        setDeleting(null);
      },
      onError: (error) => {
        notifyError('Не удалось удалить договор', error.message);
        setDeleting(null);
      },
    });
  };

  const handleActivate = () => {
    if (!activating) return;
    const target = activating;
    activateMutation.mutate(target.id, {
      onSuccess: () => {
        notifySuccess('Договор активирован', target.number);
        setActivating(null);
      },
      onError: (error) => {
        notifyError('Не удалось активировать договор', error.message);
        setActivating(null);
      },
    });
  };

  const handleTerminate = () => {
    if (!terminating) return;
    const target = terminating;
    terminateMutation.mutate(target.id, {
      onSuccess: () => {
        notifySuccess('Договор расторгнут', target.number);
        setTerminating(null);
      },
      onError: (error) => {
        notifyError('Не удалось расторгнуть договор', error.message);
        setTerminating(null);
      },
    });
  };

  const hasActiveFilters = status !== null || search.trim() !== '';

  let content: React.ReactNode;
  if (contractsQuery.isLoading) {
    content = <SectionLoader />;
  } else if (contractsQuery.isError) {
    content = <ErrorState message={contractsQuery.error.message} onRetry={() => void contractsQuery.refetch()} />;
  } else if (visibleContracts.length === 0) {
    content = hasActiveFilters ? (
      <EmptyState title="Ничего не найдено" description="Попробуйте изменить фильтры" />
    ) : (
      <EmptyState
        title="Договоров пока нет"
        description="Создайте первый договор с контрагентом"
        action={
          <Button view="action" onClick={() => setCreateOpen(true)}>
            <Plus width={16} height={16} aria-hidden />
            Новый договор
          </Button>
        }
      />
    );
  } else {
    content = (
      <>
        <Table
          columns={columns}
          data={visibleContracts}
          onRowClick={(contract, _index, event) => {
            // Клик по «…» всплывает до строки — иначе меню уводит на карточку.
            if (!isInteractiveRowClick(event)) navigateToContract(contract.id);
          }}
          getRowId={(contract) => String(contract.id)}
          width="max"
          qa="contracts-table"
        />
        <DataPagination page={contractsQuery.data} onPageChange={paging.onPageChange} />
      </>
    );
  }

  return (
    <div className={styles.page}>
      <PageHeader
        title="Договоры"
        subtitle="Договоры с контрагентами: сроки действия, суммы и статусы"
        actions={
          <>
            <Button view="action" onClick={() => setCreateOpen(true)} qa="contract-create-button">
              <Plus width={16} height={16} aria-hidden />
              Новый договор
            </Button>
            <TextInput label="Поиск" placeholder="Номер или предмет" value={search} onUpdate={setSearch} hasClear qa="contract-search" />
          </>
        }
      />

      <FilterBar>
        <div className={styles.statusField}>
          <Select
            label="Статус"
            width="max"
            value={[status ?? 'all']}
            options={[
              { value: 'all', content: 'Все статусы' },
              { value: 'draft', content: 'Черновик' },
              { value: 'active', content: 'Действует' },
              { value: 'expired', content: 'Истёк' },
              { value: 'terminated', content: 'Расторгнут' },
            ]}
            onUpdate={(value) => {
              const next = value[0] ?? 'all';
              setStatus(next === 'all' ? null : (next as ContractStatus));
            }}
            qa="contract-status-select"
          />
        </div>
      </FilterBar>

      <ContentCard className={styles.tableCard} ariaLabel="Список договоров">
        {content}
      </ContentCard>

      <ContractFormModal open={createOpen} contract={null} onClose={() => setCreateOpen(false)} />
      <ContractFormModal open={editing !== null} contract={editing} onClose={() => setEditing(null)} />

      <ConfirmDialog
        open={deleting !== null}
        title="Удалить договор?"
        message={<>Договор {deleting?.number} будет удалён безвозвратно.</>}
        confirmLabel="Удалить"
        danger
        loading={deleteMutation.isPending}
        onConfirm={handleDelete}
        onClose={() => setDeleting(null)}
      />

      <ConfirmDialog
        open={activating !== null}
        title="Активировать договор?"
        message={<>Договор {activating?.number} перейдёт в статус «Действует».</>}
        confirmLabel="Активировать"
        loading={activateMutation.isPending}
        onConfirm={handleActivate}
        onClose={() => setActivating(null)}
      />

      <ConfirmDialog
        open={terminating !== null}
        title="Расторгнуть договор?"
        message={<>Договор {terminating?.number} будет помечен как расторгнутый.</>}
        confirmLabel="Расторгнуть"
        danger
        loading={terminateMutation.isPending}
        onConfirm={handleTerminate}
        onClose={() => setTerminating(null)}
      />
    </div>
  );
}