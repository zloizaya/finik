import { useState, type FormEvent } from 'react';
import { Button, Label, Text } from '@gravity-ui/uikit';
import {
  useActivateContractMutation,
  useContractAmendmentsQuery,
  useCreateAmendmentMutation,
  useCreateContractMutation,
  useCreateHrOrderMutation,
  useDeleteAmendmentMutation,
  useDeleteContractMutation,
  useDeleteHrOrderMutation,
  useEmployeeContractsQuery,
  useEmployeeHistoryQuery,
  useHrOrdersQuery,
  useSignHrOrderMutation,
  useTerminateContractMutation,
  useUpdateContractMutation,
  type ContractType,
  type HrOrder,
  type HrOrderType,
} from '../api/employee-hr-api';
import { API_BASE } from '../../../shared/config/env';
import { formatDateRu } from '../../../shared/lib/date';
import { asKopecks, formatKopecks, parseRublesInput } from '../../../shared/lib/money';
import { PERMISSIONS, usePermission } from '../../../shared/lib/permissions';
import { notifyError, notifySuccess } from '../../../shared/lib/toasts';
import styles from './employee-hr-panel.module.css';

const ORDER_TYPES: HrOrderType[] = ['hire', 'transfer', 'promotion', 'termination', 'vacation'];
const ORDER_TYPE_LABEL: Record<HrOrderType, string> = {
  hire: 'Приём', transfer: 'Перевод', promotion: 'Повышение', termination: 'Увольнение', vacation: 'Отпуск',
};

export function EmploymentContractsPanel({ employeeId }: { employeeId: number }) {
  const contractsQuery = useEmployeeContractsQuery(employeeId);
  const ordersQuery = useHrOrdersQuery(employeeId);
  const createMutation = useCreateContractMutation(employeeId);
  const updateMutation = useUpdateContractMutation(employeeId);
  const deleteMutation = useDeleteContractMutation(employeeId);
  const activateMutation = useActivateContractMutation(employeeId);
  const terminateMutation = useTerminateContractMutation(employeeId);
  const canManage = usePermission(PERMISSIONS.employeeContractManage);
  const [number, setNumber] = useState('');
  const [type, setType] = useState<ContractType>('main');
  const [startDate, setStartDate] = useState('');
  const [position, setPosition] = useState('');
  const [salary, setSalary] = useState('');
  const [activeContractId, setActiveContractId] = useState<number | null>(null);
  const [terminationOrderId, setTerminationOrderId] = useState('');
  const [terminationDate, setTerminationDate] = useState('');
  const [terminationReason, setTerminationReason] = useState('');

  const contracts = contractsQuery.data ?? [];
  const orders = ordersQuery.data ?? [];

  async function handleCreate(event: FormEvent): Promise<void> {
    event.preventDefault();
    const salaryKopecks = parseRublesInput(salary);
    if (salaryKopecks === null || !number.trim() || !startDate || !position.trim()) return;
    try {
      await createMutation.mutateAsync({ number: number.trim(), type, startDate, position: position.trim(), salaryKopecks, status: 'draft' });
      setNumber(''); setStartDate(''); setPosition(''); setSalary('');
      notifySuccess('Договор создан');
    } catch (error) {
      notifyError('Не удалось создать договор', error instanceof Error ? error.message : undefined);
    }
  }

  return (
    <div className={styles.panel} data-qa="employee-contracts-panel">
      {canManage ? (
        <form className={styles.form} onSubmit={(event) => void handleCreate(event)} aria-label="Новый договор">
          <input aria-label="Номер договора" placeholder="Номер" value={number} onChange={(e) => setNumber(e.target.value)} required />
          <select aria-label="Тип договора" value={type} onChange={(e) => setType(e.target.value as ContractType)}>
            <option value="main">Основной</option><option value="part_time">Совместительство</option><option value="contractor">Подряд</option>
          </select>
          <input aria-label="Дата начала" type="date" value={startDate} onChange={(e) => setStartDate(e.target.value)} required />
          <input aria-label="Должность" placeholder="Должность" value={position} onChange={(e) => setPosition(e.target.value)} required />
          <input aria-label="Оклад (на руки)" placeholder="Оклад на руки, ₽" inputMode="decimal" value={salary} onChange={(e) => setSalary(e.target.value)} required />
          <Button type="submit" view="action" loading={createMutation.isPending}>Добавить договор</Button>
        </form>
      ) : null}
      {contractsQuery.isLoading ? <Text color="secondary">Загрузка договоров…</Text> : null}
      {contracts.length === 0 && !contractsQuery.isLoading ? <Text color="secondary">Договоров пока нет</Text> : null}
      {contracts.map((contract) => (
        <div key={contract.id} className={styles.item} data-qa={`employee-contract-${contract.id}`}>
          <div className={styles.itemHead}>
            <strong>{contract.number} · {contract.typeLabel} · {contract.position}</strong>
            <Label theme={contract.status === 'active' ? 'success' : contract.status === 'terminated' ? 'danger' : 'unknown'} size="xs">
              {contract.statusLabel}
            </Label>
          </div>
          <Text color="secondary">
            с {formatDateRu(contract.startDate)}{contract.endDate ? ` по ${formatDateRu(contract.endDate)}` : ''} · {formatKopecks(asKopecks(contract.salaryKopecks))}
            {contract.terminationDate ? ` · уволен ${formatDateRu(contract.terminationDate)}` : ''}
          </Text>
          {canManage ? (
            <div className={styles.actions}>
              {contract.status === 'draft' ? (
                <>
                  <Button size="s" view="action" onClick={() => activateMutation.mutate(contract.id)}>Активировать</Button>
                  <Button size="s" view="outlined" onClick={() => updateMutation.mutate({ contractId: contract.id, payload: { number: contract.number } })}>Обновить</Button>
                  <Button size="s" view="outlined-danger" onClick={() => deleteMutation.mutate(contract.id)}>Удалить</Button>
                </>
              ) : null}
              {contract.status === 'active' ? (
                <Button size="s" view="outlined-danger" onClick={() => { setActiveContractId(contract.id); setTerminationDate(''); setTerminationReason(''); }}>Расторгнуть</Button>
              ) : null}
              <Button size="s" view="flat" onClick={() => setActiveContractId(contract.id)}>Допсоглашения</Button>
            </div>
          ) : null}
          {activeContractId === contract.id ? (
            <div className={styles.subPanel}>
              {contract.status === 'active' && canManage ? (
                <form className={styles.inlineForm} onSubmit={(event) => {
                  event.preventDefault();
                  if (!terminationDate || !terminationReason.trim() || !terminationOrderId) return;
                  terminateMutation.mutate({ contractId: contract.id, terminationDate, terminationReason: terminationReason.trim(), orderId: Number(terminationOrderId) }, {
                    onSuccess: () => { notifySuccess('Договор расторгнут'); setActiveContractId(null); },
                    onError: (error) => notifyError('Не удалось расторгнуть договор', error instanceof Error ? error.message : undefined),
                  });
                }}>
                  <select aria-label="Приказ об увольнении" value={terminationOrderId} onChange={(e) => setTerminationOrderId(e.target.value)} required>
                    <option value="">Приказ об увольнении</option>
                    {orders.filter((order) => order.type === 'termination' && order.status !== 'cancelled').map((order) => (
                      <option key={order.id} value={order.id}>{order.number} от {formatDateRu(order.date)}</option>
                    ))}
                  </select>
                  <input aria-label="Дата расторжения" type="date" value={terminationDate} onChange={(e) => setTerminationDate(e.target.value)} required />
                  <input aria-label="Причина расторжения" placeholder="Причина" value={terminationReason} onChange={(e) => setTerminationReason(e.target.value)} required />
                  <Button size="s" view="outlined-danger" type="submit">Расторгнуть по приказу</Button>
                </form>
              ) : null}
              <ContractAmendments employeeId={employeeId} contractId={contract.id} canManage={canManage} />
            </div>
          ) : null}
        </div>
      ))}
    </div>
  );
}

function ContractAmendments({ employeeId, contractId, canManage }: { employeeId: number; contractId: number; canManage: boolean }) {
  const query = useContractAmendmentsQuery(employeeId, contractId);
  const createMutation = useCreateAmendmentMutation(employeeId, contractId);
  const deleteMutation = useDeleteAmendmentMutation(employeeId, contractId);
  const [number, setNumber] = useState('');
  const [date, setDate] = useState('');
  const [reason, setReason] = useState('');
  const items = query.data ?? [];

  return (
    <div className={styles.amendments}>
      <Text variant="subheader-2">Допсоглашения</Text>
      {items.length === 0 ? <Text color="secondary">Допсоглашений нет</Text> : null}
      {items.map((item) => (
        <div key={item.id} className={styles.row}>
          <span>{item.number} от {formatDateRu(item.date)}</span>
          {item.reason ? <span className={styles.muted}>{item.reason}</span> : null}
          {canManage ? <Button size="s" view="flat" onClick={() => deleteMutation.mutate(item.id)}>Удалить</Button> : null}
        </div>
      ))}
      {canManage ? (
        <form className={styles.inlineForm} onSubmit={(event) => {
          event.preventDefault();
          if (!number.trim() || !date) return;
          createMutation.mutate({ number: number.trim(), date, reason: reason.trim() || null, changes: { note: reason.trim() || 'Изменение условий' } }, {
            onSuccess: () => { setNumber(''); setDate(''); setReason(''); notifySuccess('Допсоглашение добавлено'); },
            onError: (error) => notifyError('Не удалось добавить допсоглашение', error instanceof Error ? error.message : undefined),
          });
        }}>
          <input aria-label="Номер допсоглашения" placeholder="Номер" value={number} onChange={(e) => setNumber(e.target.value)} />
          <input aria-label="Дата допсоглашения" type="date" value={date} onChange={(e) => setDate(e.target.value)} />
          <input aria-label="Основание" placeholder="Основание" value={reason} onChange={(e) => setReason(e.target.value)} />
          <Button size="s" type="submit">Добавить</Button>
        </form>
      ) : null}
    </div>
  );
}

export function HrOrdersPanel({ employeeId }: { employeeId: number }) {
  const ordersQuery = useHrOrdersQuery(employeeId);
  const createMutation = useCreateHrOrderMutation(employeeId);
  const signMutation = useSignHrOrderMutation(employeeId);
  const deleteMutation = useDeleteHrOrderMutation(employeeId);
  const canManage = usePermission(PERMISSIONS.hrOrderManage);
  const [type, setType] = useState<HrOrderType>('hire');
  const [number, setNumber] = useState('');
  const [date, setDate] = useState('');
  const [newPosition, setNewPosition] = useState('');
  const [reason, setReason] = useState('');
  const [terminationDate, setTerminationDate] = useState('');
  const orders = ordersQuery.data ?? [];

  async function handleCreate(event: FormEvent): Promise<void> {
    event.preventDefault();
    if (!number.trim() || !date) return;
    const payload: Record<string, unknown> = {};
    if (newPosition.trim()) payload.newPosition = newPosition.trim();
    if (reason.trim()) payload.reason = reason.trim();
    if (terminationDate) payload.terminationDate = terminationDate;
    try {
      await createMutation.mutateAsync({ type, number: number.trim(), date, payload });
      setNumber(''); setDate(''); setNewPosition(''); setReason(''); setTerminationDate('');
      notifySuccess('Приказ создан');
    } catch (error) {
      notifyError('Не удалось создать приказ', error instanceof Error ? error.message : undefined);
    }
  }

  return (
    <div className={styles.panel} data-qa="employee-orders-panel">
      {canManage ? (
        <form className={styles.form} onSubmit={(event) => void handleCreate(event)} aria-label="Новый приказ">
          <select aria-label="Тип приказа" value={type} onChange={(e) => setType(e.target.value as HrOrderType)}>
            {ORDER_TYPES.map((item) => <option key={item} value={item}>{ORDER_TYPE_LABEL[item]}</option>)}
          </select>
          <input aria-label="Номер приказа" placeholder="Номер" value={number} onChange={(e) => setNumber(e.target.value)} required />
          <input aria-label="Дата приказа" type="date" value={date} onChange={(e) => setDate(e.target.value)} required />
          <input aria-label="Новая должность" placeholder="Новая должность" value={newPosition} onChange={(e) => setNewPosition(e.target.value)} />
          {type === 'termination' ? <input aria-label="Дата увольнения" type="date" value={terminationDate} onChange={(e) => setTerminationDate(e.target.value)} /> : null}
          <input aria-label="Основание" placeholder="Основание" value={reason} onChange={(e) => setReason(e.target.value)} />
          <Button type="submit" view="action" loading={createMutation.isPending}>Создать приказ</Button>
        </form>
      ) : null}
      {ordersQuery.isLoading ? <Text color="secondary">Загрузка приказов…</Text> : null}
      {orders.length === 0 && !ordersQuery.isLoading ? <Text color="secondary">Приказов пока нет</Text> : null}
      {orders.map((order: HrOrder) => (
        <div key={order.id} className={styles.item} data-qa={`employee-order-${order.id}`}>
          <div className={styles.itemHead}>
            <strong>{order.number} · {order.typeLabel} от {formatDateRu(order.date)}</strong>
            <Label theme={order.status === 'signed' ? 'success' : order.status === 'cancelled' ? 'danger' : 'unknown'} size="xs">{order.statusLabel}</Label>
          </div>
          {canManage && order.status === 'draft' ? (
            <div className={styles.actions}>
              <Button size="s" view="action" onClick={() => signMutation.mutate(order.id, { onSuccess: () => notifySuccess('Приказ подписан'), onError: (e) => notifyError('Не удалось подписать', e instanceof Error ? e.message : undefined) })}>Подписать</Button>
              <Button size="s" view="outlined-danger" onClick={() => deleteMutation.mutate(order.id)}>Удалить</Button>
            </div>
          ) : null}
          <div className={styles.actions}>
            <a className={styles.link} href={`${API_BASE}/hr-orders/${order.id}/pdf`} target="_blank" rel="noreferrer">PDF приказа</a>
          </div>
        </div>
      ))}
    </div>
  );
}

export function EmployeeHistoryPanel({ employeeId }: { employeeId: number }) {
  const query = useEmployeeHistoryQuery(employeeId);
  const items = query.data ?? [];
  return (
    <div className={styles.panel} data-qa="employee-history-panel">
      {query.isLoading ? <Text color="secondary">Загрузка истории…</Text> : null}
      {items.length === 0 && !query.isLoading ? <Text color="secondary">Событий пока нет</Text> : null}
      <ol className={styles.timeline}>
        {items.map((item) => (
          <li key={item.id} className={styles.timelineItem} data-qa={`employee-history-${item.id}`}>
            <div className={styles.itemHead}>
              <strong>{EVENT_LABELS[item.eventType] ?? item.eventType}</strong>
              <span className={styles.muted}>{formatDateRu(item.eventDate)}</span>
            </div>
            <Text color="secondary">{describeChange(item.fromValue, item.toValue)}</Text>
          </li>
        ))}
      </ol>
    </div>
  );
}

const EVENT_LABELS: Record<string, string> = {
  position_change: 'Смена должности',
  salary_change: 'Смена оклада',
  status_change: 'Смена статуса',
  contract_created: 'Создан договор',
  contract_activated: 'Договор активирован',
  contract_terminated: 'Договор расторгнут',
  contract_amended: 'Допсоглашение к договору',
  order_created: 'Создан приказ',
  order_signed: 'Приказ подписан',
};

function describeChange(from: Record<string, unknown> | null, to: Record<string, unknown> | null): string {
  if (!to) return '—';
  return Object.entries(to)
    .map(([key, value]) => `${key}: ${String(value)}${from && key in from ? ` (было ${String(from[key])})` : ''}`)
    .join(', ');
}
