/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { Button, DropdownMenu, Table, Text } from '@gravity-ui/uikit';
import type { DropdownMenuItem, TableColumnConfig } from '@gravity-ui/uikit';
import { EllipsisVertical, FileArrowDown, Pencil, TrashBin } from '@gravity-ui/icons';
import type { Contract } from '../../../entities/contract';
import { isInteractiveRowClick } from '../../../shared/lib/table';
import { formatDateRu } from '../../../shared/lib/date';
import { LegalEntityName } from '../../../shared/ui';
import { useModuleEnabled } from '../../modules/ui/module-gate';
import {
  ContractAmount,
  ContractExpiry,
  ContractStatusLabel,
  MutedDash,
} from './contract-display';
import styles from './contracts.module.css';

interface RowActionsProps {
  contract: Contract;
  canEdit: boolean;
  onEdit: (contract: Contract) => void;
  onDelete: (contract: Contract) => void;
  onActivate: (contract: Contract) => void;
  onTerminate: (contract: Contract) => void;
  onDownloadPdf: (contract: Contract) => void;
}

function RowActions({
  contract,
  canEdit,
  onEdit,
  onDelete,
  onActivate,
  onTerminate,
  onDownloadPdf,
}: RowActionsProps) {
  const items: DropdownMenuItem[] = [];

  if (contract.status !== 'active') {
    items.push({ text: 'Активировать', action: () => onActivate(contract) });
  }
  if (contract.status === 'active') {
    items.push({ text: 'Расторгнуть', action: () => onTerminate(contract) });
  }
  items.push({
    text: 'Скачать PDF',
    iconStart: <FileArrowDown width={16} height={16} aria-hidden />,
    action: () => onDownloadPdf(contract),
  });
  if (canEdit) {
    items.push({
      text: 'Изменить',
      iconStart: <Pencil width={16} height={16} aria-hidden />,
      action: () => onEdit(contract),
    });
  }
  items.push({
    text: 'Удалить',
    iconStart: <TrashBin width={16} height={16} aria-hidden />,
    theme: 'danger',
    action: () => onDelete(contract),
  });

  return (
    <DropdownMenu
      aria-label={`Действия с договором ${contract.number}`}
      items={items}
      switcher={
        <Button view="flat" size="s" qa={`contract-actions-${contract.id}`}>
          <Button.Icon>
            <EllipsisVertical width={16} height={16} aria-hidden />
          </Button.Icon>
        </Button>
      }
    />
  );
}

interface ContractsTableProps {
  contracts: Contract[];
  projectNames: Map<number, string>;
  legalEntityNames: Map<number, string>;
  canEdit?: boolean;
  onEdit: (contract: Contract) => void;
  onDelete: (contract: Contract) => void;
  onActivate: (contract: Contract) => void;
  onTerminate: (contract: Contract) => void;
  onDownloadPdf: (contract: Contract) => void;
  onOpen: (contract: Contract) => void;
}

export function ContractsTable({
  contracts,
  projectNames,
  legalEntityNames,
  canEdit = true,
  onEdit,
  onDelete,
  onActivate,
  onTerminate,
  onDownloadPdf,
  onOpen,
}: ContractsTableProps) {
  const projectEnabled = useModuleEnabled('project');
  const projectColumn: TableColumnConfig<Contract> = {
    id: 'project',
    name: 'Проект',
    className: styles.hideMedium,
    template: (contract) => {
      if (contract.projectId === null) return <MutedDash />;
      const name = projectNames.get(contract.projectId);
      return name ?? <Text color="secondary">#{contract.projectId}</Text>;
    },
  };

  const columns: TableColumnConfig<Contract>[] = [
    {
      id: 'number',
      name: 'Номер',
      template: (contract) => <span className={styles.number}>{contract.number}</span>,
    },
    {
      id: 'recipient',
      name: 'Получатель',
      template: (contract) =>
        contract.counterpartyName ?? contract.contactName ?? <MutedDash />,
    },
    ...(projectEnabled ? [projectColumn] : []),
    {
      id: 'subject',
      name: 'Предмет',
      className: styles.subject,
      template: (contract) => contract.subject,
    },
    {
      id: 'validFrom',
      name: 'Действует с',
      template: (contract) => formatDateRu(contract.validFrom),
    },
    {
      id: 'validTo',
      name: 'По',
      template: (contract) => <ContractExpiry validTo={contract.validTo} />,
    },
    {
      id: 'legalEntity',
      name: 'Юрлицо',
      className: styles.hideMedium,
      template: (contract) => (
        <LegalEntityName
          legalEntityId={contract.legalEntityId}
          name={
            contract.legalEntityId === null
              ? null
              : legalEntityNames.get(contract.legalEntityId)
          }
        />
      ),
    },
    {
      id: 'amount',
      name: 'Сумма',
      align: 'end',
      template: (contract) => <ContractAmount amount={contract.amount} />,
    },
    {
      id: 'status',
      name: 'Статус',
      template: (contract) => (
        <ContractStatusLabel status={contract.status} qa={`contract-status-${contract.id}`} />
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
          canEdit={canEdit}
          onEdit={onEdit}
          onDelete={onDelete}
          onActivate={onActivate}
          onTerminate={onTerminate}
          onDownloadPdf={onDownloadPdf}
        />
      ),
    },
  ];

  return (
    <Table
      columns={columns}
      data={contracts}
      className={styles.table}
      onRowClick={(contract, _index, event) => {
        if (!isInteractiveRowClick(event)) onOpen(contract);
      }}
      getRowId={(contract) => String(contract.id)}
      width="max"
      qa="contracts-table"
    />
  );
}
