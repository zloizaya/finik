import { useState, type FormEvent } from 'react';
import { Button, Text } from '@gravity-ui/uikit';
import {
  useCreateStaffPositionMutation,
  useCreateStaffUnitMutation,
  useDeleteStaffPositionMutation,
  useDeleteStaffUnitMutation,
  useReleaseStaffUnitMutation,
  useStaffPositionsQuery,
  useStaffUnitsQuery,
  useStaffingCoverageQuery,
} from '../../features/employee/api/staffing-api';
import { formatDateRu } from '../../shared/lib/date';
import { asKopecks, formatKopecks, parseRublesInput } from '../../shared/lib/money';
import { PERMISSIONS, usePermission } from '../../shared/lib/permissions';
import { notifyError, notifySuccess } from '../../shared/lib/toasts';

export function StaffingPage() {
  const positions = useStaffPositionsQuery();
  const units = useStaffUnitsQuery();
  const coverage = useStaffingCoverageQuery();
  const canCreate = usePermission(PERMISSIONS.staffPositionCreate);
  const canCreateUnit = usePermission(PERMISSIONS.staffUnitCreate);
  const canDeletePosition = usePermission(PERMISSIONS.staffPositionDelete);
  const canRelease = usePermission(PERMISSIONS.staffUnitRelease);
  const createPosition = useCreateStaffPositionMutation();
  const deletePosition = useDeleteStaffPositionMutation();
  const createUnit = useCreateStaffUnitMutation();
  const deleteUnit = useDeleteStaffUnitMutation();
  const releaseUnit = useReleaseStaffUnitMutation();

  const [name, setName] = useState('');
  const [code, setCode] = useState('');
  const [salary, setSalary] = useState('');
  const [unitPositionId, setUnitPositionId] = useState('');
  const [unitEmployeeId, setUnitEmployeeId] = useState('');
  const [unitStart, setUnitStart] = useState(() => new Date().toISOString().slice(0, 10));

  const submitPosition = (e: FormEvent) => {
    e.preventDefault();
    const salaryKopecks = Number(parseRublesInput(salary) ?? 0);
    createPosition.mutateAsync({ name, code, salaryMinKopecks: salaryKopecks, salaryMaxKopecks: salaryKopecks })
      .then(() => { setName(''); setCode(''); setSalary(''); notifySuccess('Должность создана'); })
      .catch(() => notifyError('Не удалось создать должность'));
  };

  const submitUnit = (e: FormEvent) => {
    e.preventDefault();
    createUnit.mutateAsync({
      positionId: Number(unitPositionId),
      employeeId: unitEmployeeId ? Number(unitEmployeeId) : null,
      startDate: unitStart,
      salaryKopecks: Number(parseRublesInput(salary || '0') ?? 0),
    })
      .then(() => { setUnitPositionId(''); setUnitEmployeeId(''); notifySuccess('Единица добавлена'); })
      .catch(() => notifyError('Не удалось добавить единицу'));
  };

  return (
    <div data-qa="staffing-page">
      <h1>Штатное расписание</h1>
      <section>
        <h2>Покрытие</h2>
        {coverage.isLoading && <Text>Загрузка…</Text>}
        {coverage.data && (
          <table>
            <thead><tr><th>Должность</th><th>Подразделение</th><th>Единиц</th><th>Занято</th><th>Вакантно</th><th>Ставка занята</th></tr></thead>
            <tbody>
              {coverage.data.positions.map((row) => (
                <tr key={row.positionId} data-qa={`staffing-coverage-${row.positionId}`}>
                  <td>{row.name}</td><td>{row.departmentName ?? '—'}</td><td>{row.units}</td>
                  <td>{row.occupied}</td><td>{row.vacant}</td><td>{row.occupiedRate}</td>
                </tr>
              ))}
            </tbody>
          </table>
        )}
      </section>
      <section>
        <h2>Должности</h2>
        {positions.data?.map((p) => (
          <div key={p.id} data-qa={`staff-position-${p.id}`}>
            <Text>{p.name} ({p.code}) · {p.statusLabel} · {p.rate}</Text>
            {canDeletePosition && <Button view="flat-danger" size="s" onClick={() => deletePosition.mutate(p.id)}>Удалить</Button>}
          </div>
        ))}
        {canCreate && (
          <form onSubmit={submitPosition} data-qa="staff-position-form">
            <input placeholder="Название" value={name} onChange={(e) => setName(e.target.value)} required />
            <input placeholder="Код" value={code} onChange={(e) => setCode(e.target.value)} required />
            <input placeholder="Оклад, ₽" value={salary} onChange={(e) => setSalary(e.target.value)} required />
            <Button type="submit" view="action" size="s">Добавить должность</Button>
          </form>
        )}
      </section>
      <section>
        <h2>Штатные единицы</h2>
        {units.data?.map((u) => (
          <div key={u.id} data-qa={`staff-unit-${u.id}`}>
            <Text>{u.positionName} · {u.employeeName ?? 'вакансия'} · {u.rate} · {formatKopecks(asKopecks(u.salaryKopecks))} · с {formatDateRu(u.startDate)}</Text>
            {!u.employeeId && canCreateUnit && <Button size="s" view="outlined" onClick={() => deleteUnit.mutate(u.id)}>Удалить</Button>}
            {u.employeeId && u.isActive && canRelease && (
              <Button size="s" view="outlined" onClick={() => releaseUnit.mutate({ id: u.id })}>Освободить</Button>
            )}
          </div>
        ))}
        {canCreateUnit && (
          <form onSubmit={submitUnit} data-qa="staff-unit-form">
            <select value={unitPositionId} onChange={(e) => setUnitPositionId(e.target.value)} required>
              <option value="">Должность</option>
              {positions.data?.filter((p) => p.status === 'active').map((p) => <option key={p.id} value={p.id}>{p.name}</option>)}
            </select>
            <input placeholder="ID сотрудника" value={unitEmployeeId} onChange={(e) => setUnitEmployeeId(e.target.value)} />
            <input type="date" value={unitStart} onChange={(e) => setUnitStart(e.target.value)} required />
            <Button type="submit" view="action" size="s">Добавить единицу</Button>
          </form>
        )}
      </section>
    </div>
  );
}
