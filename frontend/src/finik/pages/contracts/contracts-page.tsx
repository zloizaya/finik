'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useEffect, useMemo, useState, type ReactNode } from 'react';
import { Alert, Button } from '@gravity-ui/uikit';
import { Plus } from '@gravity-ui/icons';
import { ConfirmDialog, ContentCard, DataPagination, ErrorState, PageHeader, SectionLoader } from '../../shared/ui';
import { usePageState } from '../../shared/lib/use-pagination';
import { notifyError, notifySuccess } from '../../shared/lib/toasts';
import { navigateToContract } from '../../app/router';
import type { Contract, ContractStatus } from '../../entities/contract';
import {
  useActivateContractMutation,
  useContractsQuery,
  useDeleteContractMutation,
  useTerminateContractMutation,
} from '../../features/contracts/api/contracts-api';
import {
  ContractFormModal,
  ContractsEmpty,
  ContractsTable,
  ContractsToolbar,
} from '../../features/contracts/ui';
import { useLegalEntityNameMap } from '../../features/legal-entity/api/legal-entity-api';
import { useProjectNameMap } from '../../features/projects/api/projects-api';
import { useDownloadPdfMutation } from '../../features/pdf/api/pdf-api';
import { useModuleEnabled } from '../../features/modules/ui/module-gate';
import styles from './contracts-page.module.css';

export function ContractsPage() {
  const [status, setStatus] = useState<ContractStatus | null>(null);
  const [search, setSearch] = useState('');
  const [createOpen, setCreateOpen] = useState(false);
  const [editing, setEditing] = useState<Contract | null>(null);
  const [deleting, setDeleting] = useState<Contract | null>(null);
  const [activating, setActivating] = useState<Contract | null>(null);
  const [terminating, setTerminating] = useState<Contract | null>(null);
  const counterpartyEnabled = useModuleEnabled('counterparty');
  const contactEnabled = useModuleEnabled('contact');
  const canEditRecipient = counterpartyEnabled || contactEnabled;
  const paging = usePageState();
  const resetPaging = paging.reset;

  useEffect(() => {
    resetPaging();
  }, [status, resetPaging]);

  const contractsQuery = useContractsQuery({
    counterpartyId: null,
    status,
    expiringDays: null,
    ...paging.params,
  });
  const deleteContract = useDeleteContractMutation();
  const downloadPdf = useDownloadPdfMutation();
  const activateContract = useActivateContractMutation();
  const terminateContract = useTerminateContractMutation();
  const projectNames = useProjectNameMap(
    (contractsQuery.data?.items ?? [])
      .map((contract) => contract.projectId)
      .filter((id): id is number => id !== null),
  );
  const legalEntityNames = useLegalEntityNameMap(
    (contractsQuery.data?.items ?? [])
      .map((contract) => contract.legalEntityId)
      .filter((id): id is number => id !== null),
  );

  /** Поиск работает в пределах текущей страницы: серверный фильтр `q` не предусмотрен. */
  const visibleContracts = useMemo(() => {
    const items = contractsQuery.data?.items ?? [];
    const query = search.trim().toLowerCase();
    const filtered = query === ''
      ? items
      : items.filter((contract) =>
        [contract.number, contract.subject, contract.counterpartyName]
          .some((value) => (value ?? '').toLowerCase().includes(query)),
      );
    return [...filtered].sort((a, b) => (a.number < b.number ? 1 : a.number > b.number ? -1 : 0));
  }, [contractsQuery.data, search]);

  const handleDelete = () => {
    if (!deleting) return;
    deleteContract.mutate(deleting.id, {
      onSuccess: () => {
        notifySuccess('Договор удалён', deleting.number);
        setDeleting(null);
      },
      onError: (error) => notifyError('Не удалось удалить договор', error.message),
    });
  };

  const handleActivate = () => {
    if (!activating) return;
    activateContract.mutate(activating.id, {
      onSuccess: () => {
        notifySuccess('Договор активирован', activating.number);
        setActivating(null);
      },
      onError: (error) => notifyError('Не удалось активировать договор', error.message),
    });
  };

  const handleTerminate = () => {
    if (!terminating) return;
    terminateContract.mutate(terminating.id, {
      onSuccess: () => {
        notifySuccess('Договор расторгнут', terminating.number);
        setTerminating(null);
      },
      onError: (error) => notifyError('Не удалось расторгнуть договор', error.message),
    });
  };

  const hasActiveFilters = status !== null || search.trim() !== '';

  let content: ReactNode;
  if (contractsQuery.isLoading) {
    content = <SectionLoader />;
  } else if (contractsQuery.isError) {
    content = (
      <ErrorState
        message={contractsQuery.error.message}
        onRetry={() => void contractsQuery.refetch()}
      />
    );
  } else if ((contractsQuery.data?.items.length ?? 0) === 0) {
    content = <ContractsEmpty filtered={hasActiveFilters} onCreate={() => setCreateOpen(true)} />;
  } else if (visibleContracts.length === 0) {
    content = <ContractsEmpty filtered onCreate={() => setCreateOpen(true)} />;
  } else {
    content = (
      <>
        <ContractsTable
          contracts={visibleContracts}
          projectNames={projectNames}
          legalEntityNames={legalEntityNames}
          canEdit={canEditRecipient}
          onOpen={(contract) => navigateToContract(contract.id)}
          onEdit={(contract) => setEditing(contract)}
          onDelete={(contract) => setDeleting(contract)}
          onActivate={(contract) => setActivating(contract)}
          onTerminate={(contract) => setTerminating(contract)}
          onDownloadPdf={(contract) =>
            downloadPdf.mutate({ kind: 'contract', id: contract.id, number: contract.number, date: contract.signedAt })
          }
        />
        <div className={styles.tableFooter}>
          <DataPagination page={contractsQuery.data} onPageChange={paging.onPageChange} />
        </div>
      </>
    );
  }

  return (
    <div className={styles.page}>
      <PageHeader
        title="Договоры"
        subtitle="Договоры с контрагентами: сроки действия, суммы и статусы"
        actions={
          canEditRecipient ? (
            <Button view="action" onClick={() => setCreateOpen(true)} qa="contract-create-button">
              <Button.Icon>
                <Plus width={16} height={16} aria-hidden />
              </Button.Icon>
              Новый договор
            </Button>
          ) : undefined
        }
      />

      {!canEditRecipient ? (
        <Alert
          theme="info"
          title="Модули «Контрагенты» и «Контакты» отключены"
          message="Создание и редактирование договоров недоступно, пока выключены оба модуля. Существующие договоры можно просматривать."
          qa="contracts-recipient-disabled"
        />
      ) : null}

      <ContractsToolbar
        search={search}
        status={status}
        onSearchChange={setSearch}
        onStatusChange={setStatus}
      />

      <ContentCard className={styles.tableCard} ariaLabel="Список договоров">
        {content}
      </ContentCard>

      <ContractFormModal open={createOpen} contract={null} onClose={() => setCreateOpen(false)} />
      <ContractFormModal open={editing !== null} contract={editing} onClose={() => setEditing(null)} />

      <ConfirmDialog
        open={deleting !== null}
        title="Удалить договор?"
        message={`Договор ${deleting?.number ?? ''} будет удалён безвозвратно.`}
        confirmLabel="Удалить"
        danger
        loading={deleteContract.isPending}
        onConfirm={handleDelete}
        onClose={() => setDeleting(null)}
      />
      <ConfirmDialog
        open={activating !== null}
        title="Активировать договор?"
        message={`Договор ${activating?.number ?? ''} перейдёт в статус «Действует».`}
        confirmLabel="Активировать"
        loading={activateContract.isPending}
        onConfirm={handleActivate}
        onClose={() => setActivating(null)}
      />
      <ConfirmDialog
        open={terminating !== null}
        title="Расторгнуть договор?"
        message={`Договор ${terminating?.number ?? ''} будет помечен как расторгнутый.`}
        confirmLabel="Расторгнуть"
        danger
        loading={terminateContract.isPending}
        onConfirm={handleTerminate}
        onClose={() => setTerminating(null)}
      />
    </div>
  );
}
