import { useState, type FormEvent } from 'react';
import { Button, Label, Text } from '@gravity-ui/uikit';
import {
  useCreateEmployeeDocumentMutation,
  useDeleteEmployeeDocumentMutation,
  useEmployeeDocumentKindsQuery,
  useEmployeeDocumentsQuery,
  useUpdateEmployeeDocumentMutation,
  type EmployeeDocument,
} from '../api/employee-documents-api';
import { useUploadAttachmentMutation } from '../../attachments/api/attachments-api';
import { formatDateRu } from '../../../shared/lib/date';
import { PERMISSIONS, usePermission } from '../../../shared/lib/permissions';
import { notifyError, notifySuccess } from '../../../shared/lib/toasts';
import { ConfirmDialog } from '../../../shared/ui/app-dialog';
import styles from './employee-documents-panel.module.css';

const EXPIRING_DAYS = 30;

function expiringSoon(doc: EmployeeDocument): boolean {
  if (!doc.expiresAt) return false;
  const today = new Date();
  today.setHours(0, 0, 0, 0);
  const diff = Math.ceil((new Date(`${doc.expiresAt}T00:00:00`).getTime() - today.getTime()) / 86400000);
  return diff <= EXPIRING_DAYS;
}

export function EmployeeDocumentsPanel({ employeeId }: { employeeId: number }) {
  const documentsQuery = useEmployeeDocumentsQuery(employeeId);
  const kindsQuery = useEmployeeDocumentKindsQuery();
  const createMutation = useCreateEmployeeDocumentMutation(employeeId);
  const updateMutation = useUpdateEmployeeDocumentMutation(employeeId);
  const deleteMutation = useDeleteEmployeeDocumentMutation(employeeId);
  const uploadMutation = useUploadAttachmentMutation();
  const canCreate = usePermission(PERMISSIONS.employeeDocumentCreate);
  const canUpdate = usePermission(PERMISSIONS.employeeDocumentUpdate);
  const canDelete = usePermission(PERMISSIONS.employeeDocumentDelete);

  const [kindId, setKindId] = useState('');
  const [number, setNumber] = useState('');
  const [series, setSeries] = useState('');
  const [issuedAt, setIssuedAt] = useState('');
  const [issuedBy, setIssuedBy] = useState('');
  const [expiresAt, setExpiresAt] = useState('');
  const [comment, setComment] = useState('');
  const [file, setFile] = useState<File | null>(null);
  const [saving, setSaving] = useState(false);
  const [deleteDocId, setDeleteDocId] = useState<number | null>(null);

  const kinds = (kindsQuery.data ?? []).filter((kind) => kind.isActive);
  const selectedKind = kinds.find((kind) => String(kind.id) === kindId);
  const documents = documentsQuery.data ?? [];

  async function handleSubmit(event: FormEvent): Promise<void> {
    event.preventDefault();
    if (!kindId || !number.trim()) return;
    setSaving(true);
    try {
      const created = await createMutation.mutateAsync({
        kindId: Number(kindId),
        number: number.trim(),
        series: series.trim() || null,
        issuedAt: issuedAt || null,
        issuedBy: issuedBy.trim() || null,
        expiresAt: expiresAt || null,
        comment: comment.trim() || null,
      });
      if (file) {
        const attachment = await uploadMutation.mutateAsync({
          entityType: 'employee',
          entityId: employeeId,
          file,
          meta: { documentId: created.id },
        });
        await updateMutation.mutateAsync({ docId: created.id, payload: { fileAttachmentId: Number(attachment.id) } });
      }
      setNumber(''); setSeries(''); setIssuedAt(''); setIssuedBy(''); setExpiresAt(''); setComment(''); setFile(null);
      notifySuccess('Документ добавлен');
    } catch (error) {
      notifyError('Не удалось сохранить документ', error instanceof Error ? error.message : undefined);
    } finally {
      setSaving(false);
    }
  }

  return (
    <div className={styles.panel} data-qa="employee-documents-panel">
      {canCreate ? (
        <form className={styles.form} onSubmit={(event) => void handleSubmit(event)} aria-label="Добавить документ">
          <select aria-label="Вид документа" value={kindId} onChange={(e) => setKindId(e.target.value)} required>
            <option value="">Вид документа</option>
            {kinds.map((kind) => <option key={kind.id} value={kind.id}>{kind.name}</option>)}
          </select>
          <input aria-label="Серия" placeholder="Серия" value={series} onChange={(e) => setSeries(e.target.value)} />
          <input aria-label="Номер" placeholder="Номер" value={number} onChange={(e) => setNumber(e.target.value)} required />
          <input aria-label="Дата выдачи" type="date" value={issuedAt} onChange={(e) => setIssuedAt(e.target.value)} />
          <input aria-label="Кем выдан" placeholder="Кем выдан" value={issuedBy} onChange={(e) => setIssuedBy(e.target.value)} />
          <label className={styles.dateLabel}>Действует до
            <input aria-label="Действует до" type="date" value={expiresAt} onChange={(e) => setExpiresAt(e.target.value)} required={selectedKind?.requiresExpiry === true} />
          </label>
          <input aria-label="Комментарий" placeholder="Комментарий" value={comment} onChange={(e) => setComment(e.target.value)} />
          <input aria-label="Файл документа" type="file" onChange={(e) => setFile(e.target.files?.[0] ?? null)} />
          <Button type="submit" view="action" loading={saving} disabled={saving}>Добавить</Button>
        </form>
      ) : null}

      {documentsQuery.isLoading ? (
        <Text color="secondary">Загрузка документов…</Text>
      ) : documentsQuery.isError ? (
        <Text color="danger">Не удалось загрузить документы.</Text>
      ) : documents.length === 0 ? (
        <Text color="secondary">Документов пока нет</Text>
      ) : (
        <div className={styles.tableWrap}>
          <table className={styles.table}>
            <thead>
              <tr><th>Вид</th><th>Серия / номер</th><th>Выдан</th><th>Действует до</th><th>Статус</th><th /></tr>
            </thead>
            <tbody>
              {documents.map((doc) => (
                <tr key={doc.id}>
                  <td>{doc.kindName ?? `#${doc.kindId}`}</td>
                  <td>{[doc.series, doc.number].filter(Boolean).join(' ')}</td>
                  <td>{doc.issuedAt ? formatDateRu(doc.issuedAt) : '—'}</td>
                  <td>
                    {doc.expiresAt ? formatDateRu(doc.expiresAt) : '—'}
                    {doc.status === 'active' && expiringSoon(doc) ? <Label theme="warning" size="xs" className={styles.badge}>скоро истекает</Label> : null}
                  </td>
                  <td><Label theme={doc.status === 'active' ? 'success' : 'unknown'} size="xs">{doc.status === 'active' ? 'Действует' : 'Архив'}</Label></td>
                  <td className={styles.actions}>
                    {canUpdate ? (
                      <Button size="s" view="outlined" onClick={() => updateMutation.mutate({ docId: doc.id, payload: { status: doc.status === 'active' ? 'archived' : 'active' } })}>
                        {doc.status === 'active' ? 'В архив' : 'Вернуть'}
                      </Button>
                    ) : null}
                    {canDelete ? (
                      <Button size="s" view="outlined-danger" onClick={() => setDeleteDocId(doc.id)}>Удалить</Button>
                    ) : null}
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}
      <ConfirmDialog
        open={deleteDocId !== null}
        title="Удалить документ?"
        message="Документ будет удалён без возможности восстановления."
        confirmLabel="Удалить"
        danger
        loading={deleteMutation.isPending}
        onConfirm={() => {
          if (deleteDocId !== null) deleteMutation.mutate(deleteDocId);
          setDeleteDocId(null);
        }}
        onClose={() => setDeleteDocId(null)}
        qa="employee-document-delete-dialog"
      />
    </div>
  );
}
