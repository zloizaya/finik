import { useState, type FormEvent } from 'react';
import { Button, Label, Text } from '@gravity-ui/uikit';
import {
  useCreateCertificationMutation, useCreateConsentMutation, useCreateContactMutation,
  useCreateEducationMutation, useDeleteCertificationMutation, useDeleteContactMutation,
  useDeleteEducationMutation, useEmployeeCertificationsQuery, useEmployeeConsentsQuery,
  useEmployeeContactsQuery, useEmployeeEducationQuery, useEmployeeMilitaryQuery,
  useRevokeConsentMutation, useSaveMilitaryMutation,
} from '../api/employee-profile-api';
import { formatDateRu } from '../../../shared/lib/date';
import { PERMISSIONS, usePermission } from '../../../shared/lib/permissions';
import { notifyError, notifySuccess } from '../../../shared/lib/toasts';

const LEVEL_LABEL: Record<string, string> = { secondary: 'Среднее', vocational: 'Среднее профессиональное', higher: 'Высшее', postgraduate: 'Послевузовское' };
const CONSENT_LABEL: Record<string, string> = { personal_data: 'Персональные данные', medical: 'Медицинский осмотр', military: 'Воинский учёт' };

export function EmployeeProfilePanel({ employeeId }: { employeeId: number }) {
  const education = useEmployeeEducationQuery(employeeId);
  const certs = useEmployeeCertificationsQuery(employeeId);
  const military = useEmployeeMilitaryQuery(employeeId);
  const consents = useEmployeeConsentsQuery(employeeId);
  const contacts = useEmployeeContactsQuery(employeeId);

  const canEducation = usePermission(PERMISSIONS.employeeEducationCreate);
  const canCert = usePermission(PERMISSIONS.employeeCertificationCreate);
  const canMilitary = usePermission(PERMISSIONS.employeeMilitaryCreate);
  const canConsent = usePermission(PERMISSIONS.employeeConsentCreate);
  const canContact = usePermission(PERMISSIONS.employeeContactCreate);

  const createEducation = useCreateEducationMutation(employeeId);
  const deleteEducation = useDeleteEducationMutation(employeeId);
  const createCert = useCreateCertificationMutation(employeeId);
  const deleteCert = useDeleteCertificationMutation(employeeId);
  const saveMilitary = useSaveMilitaryMutation(employeeId);
  const createConsent = useCreateConsentMutation(employeeId);
  const revokeConsent = useRevokeConsentMutation(employeeId);
  const createContact = useCreateContactMutation(employeeId);
  const deleteContact = useDeleteContactMutation(employeeId);

  const [edu, setEdu] = useState({ level: 'higher', institution: '', graduationYear: String(new Date().getFullYear()) });
  const [cert, setCert] = useState({ name: '', issuer: '', issuedAt: new Date().toISOString().slice(0, 10) });
  const [mil, setMil] = useState({ rank: '', category: '', vus: '', registrationType: 'general' });
  const [consentType, setConsentType] = useState('personal_data');
  const [contact, setContact] = useState({ type: 'emergency', name: '', phone: '' });

  const fail = () => notifyError('Не удалось сохранить данные');
  const done = () => notifySuccess('Сохранено');

  const addEdu = (e: FormEvent) => { e.preventDefault(); createEducation.mutateAsync({ ...edu, graduationYear: Number(edu.graduationYear) }).then(done).catch(fail); };
  const addCert = (e: FormEvent) => { e.preventDefault(); createCert.mutateAsync(cert).then(done).catch(fail); };
  const addMil = (e: FormEvent) => { e.preventDefault(); saveMilitary.mutateAsync({ ...mil, category: mil.category || null, vus: mil.vus || null }).then(done).catch(fail); };
  const addConsent = (e: FormEvent) => { e.preventDefault(); createConsent.mutateAsync({ type: consentType, signedAt: new Date().toISOString().slice(0, 10) }).then(done).catch(fail); };
  const addContact = (e: FormEvent) => { e.preventDefault(); createContact.mutateAsync(contact).then(done).catch(fail); };

  return (
    <div data-qa="employee-profile-panel">
      <section data-qa="employee-education-section">
        <h3>Образование</h3>
        {education.data?.map((item) => (
          <div key={item.id}><Text>{LEVEL_LABEL[item.level] ?? item.level} · {item.institution}, {item.graduationYear}</Text>
            {canEducation && <Button size="s" view="flat-danger" onClick={() => deleteEducation.mutate(item.id)}>Удалить</Button>}</div>
        ))}
        {canEducation && <form onSubmit={addEdu}>
          <select value={edu.level} onChange={(e) => setEdu({ ...edu, level: e.target.value })}>{Object.entries(LEVEL_LABEL).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</select>
          <input placeholder="Учебное заведение" value={edu.institution} onChange={(e) => setEdu({ ...edu, institution: e.target.value })} required />
          <input placeholder="Год окончания" value={edu.graduationYear} onChange={(e) => setEdu({ ...edu, graduationYear: e.target.value })} required />
          <Button type="submit" size="s">Добавить</Button>
        </form>}
      </section>
      <section data-qa="employee-certifications-section">
        <h3>Сертификаты</h3>
        {certs.data?.map((item) => (
          <div key={item.id}><Text>{item.name} · {item.issuer} · до {item.expiresAt ? formatDateRu(item.expiresAt) : '—'}</Text>
            {item.expiresAt && new Date(item.expiresAt) <= new Date(Date.now() + 30 * 86400000) && <Label theme="warning">истекает</Label>}
            {canCert && <Button size="s" view="flat-danger" onClick={() => deleteCert.mutate(item.id)}>Удалить</Button>}</div>
        ))}
        {canCert && <form onSubmit={addCert}>
          <input placeholder="Название" value={cert.name} onChange={(e) => setCert({ ...cert, name: e.target.value })} required />
          <input placeholder="Кем выдан" value={cert.issuer} onChange={(e) => setCert({ ...cert, issuer: e.target.value })} required />
          <input type="date" value={cert.issuedAt} onChange={(e) => setCert({ ...cert, issuedAt: e.target.value })} required />
          <Button type="submit" size="s">Добавить</Button>
        </form>}
      </section>
      <section data-qa="employee-military-section">
        <h3>Воинский учёт</h3>
        {military.data && <Text>{military.data.rank ?? '—'} · {military.data.category ?? '—'} · {military.data.registrationType ?? '—'}</Text>}
        {canMilitary && <form onSubmit={addMil}>
          <input placeholder="Звание" value={mil.rank} onChange={(e) => setMil({ ...mil, rank: e.target.value })} />
          <input placeholder="Категория" value={mil.category} onChange={(e) => setMil({ ...mil, category: e.target.value })} />
          <input placeholder="ВУС" value={mil.vus} onChange={(e) => setMil({ ...mil, vus: e.target.value })} />
          <select value={mil.registrationType} onChange={(e) => setMil({ ...mil, registrationType: e.target.value })}><option value="general">Общий</option><option value="special">Специальный</option></select>
          <Button type="submit" size="s">Сохранить</Button>
        </form>}
      </section>
      <section data-qa="employee-consents-section">
        <h3>Согласия</h3>
        {consents.data?.map((item) => (
          <div key={item.id}><Text>{CONSENT_LABEL[item.type] ?? item.type} · {formatDateRu(item.signedAt)} {item.revokedAt ? '· отозвано' : ''}</Text>
            {canConsent && !item.revokedAt && <Button size="s" view="outlined" onClick={() => revokeConsent.mutate(item.id)}>Отозвать</Button>}</div>
        ))}
        {canConsent && <form onSubmit={addConsent}>
          <select value={consentType} onChange={(e) => setConsentType(e.target.value)}>{Object.entries(CONSENT_LABEL).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</select>
          <Button type="submit" size="s">Добавить</Button>
        </form>}
      </section>
      <section data-qa="employee-contacts-section">
        <h3>Контакты</h3>
        {contacts.data?.map((item) => (
          <div key={item.id}><Text>{item.name} ({item.relation ?? item.type}) · {item.phone} {item.email ?? ''}</Text>
            {canContact && <Button size="s" view="flat-danger" onClick={() => deleteContact.mutate(item.id)}>Удалить</Button>}</div>
        ))}
        {canContact && <form onSubmit={addContact}>
          <input placeholder="Имя" value={contact.name} onChange={(e) => setContact({ ...contact, name: e.target.value })} required />
          <input placeholder="+7XXXXXXXXXX" value={contact.phone} onChange={(e) => setContact({ ...contact, phone: e.target.value })} required />
          <Button type="submit" size="s">Добавить</Button>
        </form>}
      </section>
    </div>
  );
}
