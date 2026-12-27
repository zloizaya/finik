import { useMemo, useState, type ReactNode } from 'react';
import { Button, Checkbox, Label, Select, Text, TextArea, TextInput } from '@gravity-ui/uikit';
import { Pencil, Plus, TrashBin } from '@gravity-ui/icons';
import { DatePicker } from '@gravity-ui/date-components';
import type { DateTime } from '@gravity-ui/date-utils';
import { AppDialog, ConfirmDialog } from '@/finik/shared/ui/app-dialog';
import { ErrorState, SectionLoader } from '../../../shared/ui';
import { fromApiDate, toApiDate } from '../../../shared/lib/date';
import { PERMISSIONS, usePermission } from '../../../shared/lib/permissions';
import { notifyError, notifySuccess } from '../../../shared/lib/toasts';
import {
  useCreateCertificationMutation,
  useCreateConsentMutation,
  useCreateContactMutation,
  useCreateEducationMutation,
  useDeleteCertificationMutation,
  useDeleteContactMutation,
  useDeleteEducationMutation,
  useEmployeeCertificationsQuery,
  useEmployeeConsentsQuery,
  useEmployeeContactsQuery,
  useEmployeeEducationQuery,
  useEmployeeMilitaryQuery,
  useRevokeConsentMutation,
  useSaveMilitaryMutation,
  useUpdateContactMutation,
  type CertificationItem,
  type ConsentItem,
  type ContactItem,
  type EducationItem,
  type MilitaryItem,
} from '../api/employee-profile-api';
import styles from './employee-profile-panel.module.css';

const LEVEL_LABEL: Record<string, string> = {
  secondary: 'Среднее',
  vocational: 'Среднее профессиональное',
  higher: 'Высшее',
  postgraduate: 'Послевузовское',
};
const CONSENT_LABEL: Record<string, string> = {
  personal_data: 'Персональные данные',
  medical: 'Медицинский осмотр',
  military: 'Воинский учёт',
};
const CONTACT_TYPE_LABEL: Record<string, string> = {
  emergency: 'Экстренный',
  family: 'Семейный',
};
const REGISTRATION_LABEL: Record<string, string> = {
  general: 'Общий',
  special: 'Специальный',
};

const LEVEL_OPTIONS = Object.entries(LEVEL_LABEL).map(([value, content]) => ({ value, content }));
const CONSENT_OPTIONS = Object.entries(CONSENT_LABEL).map(([value, content]) => ({ value, content }));
const CONTACT_OPTIONS = Object.entries(CONTACT_TYPE_LABEL).map(([value, content]) => ({ value, content }));
const REGISTRATION_OPTIONS = Object.entries(REGISTRATION_LABEL).map(([value, content]) => ({ value, content }));

function today(): string {
  return new Date().toISOString().slice(0, 10);
}

function currentYear(): number {
  return new Date().getFullYear();
}

function normalizePhone(value: string): string {
  const digits = value.replace(/\D/g, '');
  if (digits === '') return '';
  const normalized = digits.startsWith('8') ? `7${digits.slice(1)}` : digits.startsWith('7') ? digits : `7${digits}`;
  const rest = normalized.slice(1, 11);
  if (rest.length === 0) return '+7';
  if (rest.length <= 3) return `+7 (${rest}`;
  if (rest.length <= 6) return `+7 (${rest.slice(0, 3)}) ${rest.slice(3)}`;
  if (rest.length <= 8) return `+7 (${rest.slice(0, 3)}) ${rest.slice(3, 6)}-${rest.slice(6)}`;
  return `+7 (${rest.slice(0, 3)}) ${rest.slice(3, 6)}-${rest.slice(6, 8)}-${rest.slice(8, 10)}`;
}

function phoneDigits(value: string): string {
  return value.replace(/\D/g, '');
}

function isValidPhone(value: string): boolean {
  const digits = phoneDigits(value);
  return digits.length === 11 && digits.startsWith('7');
}

function isValidEmail(value: string): boolean {
  return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(value);
}

function errorText(error: unknown): string | undefined {
  if (error instanceof Error) return error.message;
  return undefined;
}

function dateValue(value: string): DateTime | null {
  return value ? fromApiDate(value) : null;
}

function Field({
  label,
  htmlFor,
  helper,
  error,
  required,
  children,
}: {
  label: string;
  htmlFor?: string;
  helper?: string;
  error?: string;
  required?: boolean;
  children: ReactNode;
}) {
  return (
    <div className={styles.field}>
      <label className={styles.fieldLabel} htmlFor={htmlFor}>
        {label}
        {required ? <span className={styles.requiredMark}> *</span> : null}
      </label>
      {children}
      {error ? (
        <Text className={styles.fieldError} role="alert">{error}</Text>
      ) : helper ? (
        <Text className={styles.fieldHelper}>{helper}</Text>
      ) : null}
    </div>
  );
}

function DateField({
  label,
  value,
  onChange,
  error,
  helper,
  required,
  qa,
}: {
  label: string;
  value: string;
  onChange: (value: string) => void;
  error?: string;
  helper?: string;
  required?: boolean;
  qa?: string;
}) {
  return (
    <Field label={label} helper={helper} error={error} required={required}>
      <div data-qa={qa}>
        <DatePicker
          value={dateValue(value)}
          onUpdate={(next: DateTime | null) => onChange(next ? toApiDate(next) : '')}
          format="DD.MM.YYYY"
        />
      </div>
    </Field>
  );
}

function SectionCard({
  id,
  qa,
  title,
  description,
  count,
  addLabel,
  onAdd,
  canAdd,
  loading,
  isError,
  errorMessage,
  onRetry,
  empty,
  children,
}: {
  id: string;
  qa: string;
  title: string;
  description: string;
  count: number;
  addLabel: string;
  onAdd: () => void;
  canAdd: boolean;
  loading: boolean;
  isError: boolean;
  errorMessage?: string;
  onRetry: () => void;
  empty: boolean;
  children: ReactNode;
}) {
  return (
    <section id={id} className={styles.sectionCard} data-qa={qa} aria-labelledby={`${id}-title`}>
      <div className={styles.sectionHeader}>
        <div className={styles.sectionHeading}>
          <div className={styles.sectionTitleRow}>
            <h3 id={`${id}-title`} className={styles.sectionTitle}>{title}</h3>
            {!loading && !isError ? <Label size="xs" theme="normal">{count}</Label> : null}
          </div>
          <Text className={styles.sectionDescription}>{description}</Text>
        </div>
        {canAdd ? (
          <Button view="action" size="s" onClick={onAdd} qa={`${qa}-add`}>
            <Button.Icon><Plus width={16} height={16} aria-hidden /></Button.Icon>
            {addLabel}
          </Button>
        ) : null}
      </div>
      {loading ? (
        <SectionLoader label={`Загрузка: ${title.toLowerCase()}`} />
      ) : isError ? (
        <ErrorState message={errorMessage ?? 'Не удалось загрузить данные'} onRetry={onRetry} />
      ) : empty ? (
        <div className={styles.emptyState}>
          <Text color="secondary">{description}</Text>
          {canAdd ? (
            <Button view="outlined" size="s" onClick={onAdd}>{addLabel}</Button>
          ) : null}
        </div>
      ) : (
        <div className={styles.sectionBody}>{children}</div>
      )}
    </section>
  );
}

function DeleteAction({ label, onClick, qa }: { label: string; onClick: () => void; qa?: string }) {
  return (
    <Button view="flat-danger" size="s" onClick={onClick} aria-label={label} title={label} qa={qa}>
      <TrashBin width={16} height={16} aria-hidden />
    </Button>
  );
}

/** Обёртка offcanvas-формы с подтверждением закрытия при несохранённых изменениях. */
function FormDrawer({
  open,
  title,
  subtitle,
  qa,
  loading,
  dirty,
  onClose,
  onSubmit,
  submitLabel = 'Сохранить',
  children,
}: {
  open: boolean;
  title: string;
  subtitle?: string;
  qa: string;
  loading: boolean;
  dirty: boolean;
  onClose: () => void;
  onSubmit: () => void;
  submitLabel?: string;
  children: ReactNode;
}) {
  const [confirmClose, setConfirmClose] = useState(false);
  const requestClose = () => {
    if (dirty) setConfirmClose(true);
    else onClose();
  };
  return (
    <>
      <AppDialog
        open={open}
        onClose={requestClose}
        title={title}
        subtitle={subtitle}
        variant="offcanvas"
        placement="right"
        width={480}
        qa={qa}
        footer={
          <div className={styles.drawerFooter}>
            <Button view="outlined" onClick={requestClose} disabled={loading}>Отмена</Button>
            <Button view="action" onClick={onSubmit} loading={loading} qa={`${qa}-submit`}>
              {submitLabel}
            </Button>
          </div>
        }
      >
        <div className={styles.formStack}>{children}</div>
      </AppDialog>
      <ConfirmDialog
        open={confirmClose}
        title="Закрыть без сохранения?"
        message="Введённые данные не будут сохранены."
        confirmLabel="Закрыть"
        cancelLabel="Продолжить"
        danger
        onConfirm={() => {
          setConfirmClose(false);
          onClose();
        }}
        onClose={() => setConfirmClose(false)}
      />
    </>
  );
}

function EducationDrawer({
  open,
  onClose,
  employeeId,
}: {
  open: boolean;
  onClose: () => void;
  employeeId: number;
}) {
  const mutation = useCreateEducationMutation(employeeId);
  const [level, setLevel] = useState('higher');
  const [institution, setInstitution] = useState('');
  const [faculty, setFaculty] = useState('');
  const [specialty, setSpecialty] = useState('');
  const [graduationYear, setGraduationYear] = useState(String(currentYear()));
  const [documentNumber, setDocumentNumber] = useState('');
  const [errors, setErrors] = useState<Record<string, string>>({});
  const dirty = institution !== '' || faculty !== '' || specialty !== '' || documentNumber !== '' || graduationYear !== String(currentYear());

  const submit = async () => {
    const next: Record<string, string> = {};
    if (institution.trim() === '') next.institution = 'Укажите учебное заведение';
    const year = Number(graduationYear);
    if (!Number.isInteger(year) || year < 1950 || year > currentYear() + 5) {
      next.graduationYear = `Укажите год от 1950 до ${currentYear() + 5}`;
    }
    setErrors(next);
    if (Object.keys(next).length > 0) return;
    try {
      await mutation.mutateAsync({
        level,
        institution: institution.trim(),
        faculty: faculty.trim() || null,
        specialty: specialty.trim() || null,
        graduationYear: year,
        documentNumber: documentNumber.trim() || null,
      });
      notifySuccess('Образование добавлено');
      onClose();
    } catch (error) {
      notifyError('Не удалось добавить образование', errorText(error));
    }
  };

  return (
    <FormDrawer open={open} onClose={onClose} title="Добавить образование" qa="employee-education-drawer" loading={mutation.isPending} dirty={dirty} onSubmit={() => void submit()}>
      <Field label="Уровень образования" required>
        <Select width="max" value={[level]} options={LEVEL_OPTIONS} onUpdate={(values) => setLevel(values[0] ?? 'higher')} qa="employee-education-level" />
      </Field>
      <Field label="Учебное заведение" required error={errors.institution}>
        <TextInput value={institution} onUpdate={setInstitution} errorMessage={errors.institution} validationState={errors.institution ? 'invalid' : undefined} qa="employee-education-institution" />
      </Field>
      <div className={styles.formGrid2}>
        <Field label="Факультет">
          <TextInput value={faculty} onUpdate={setFaculty} qa="employee-education-faculty" />
        </Field>
        <Field label="Специальность">
          <TextInput value={specialty} onUpdate={setSpecialty} qa="employee-education-specialty" />
        </Field>
      </div>
      <div className={styles.formGrid2}>
        <Field label="Год окончания" required error={errors.graduationYear} helper="Например, 2024">
          <TextInput value={graduationYear} onUpdate={setGraduationYear} errorMessage={errors.graduationYear} validationState={errors.graduationYear ? 'invalid' : undefined} qa="employee-education-year" />
        </Field>
        <Field label="Номер документа">
          <TextInput value={documentNumber} onUpdate={setDocumentNumber} qa="employee-education-document" />
        </Field>
      </div>
    </FormDrawer>
  );
}

function CertificationDrawer({
  open,
  onClose,
  employeeId,
}: {
  open: boolean;
  onClose: () => void;
  employeeId: number;
}) {
  const mutation = useCreateCertificationMutation(employeeId);
  const [name, setName] = useState('');
  const [issuer, setIssuer] = useState('');
  const [issuedAt, setIssuedAt] = useState(today());
  const [expiresAt, setExpiresAt] = useState('');
  const [number, setNumber] = useState('');
  const [errors, setErrors] = useState<Record<string, string>>({});
  const dirty = name !== '' || issuer !== '' || expiresAt !== '' || number !== '' || issuedAt !== today();

  const submit = async () => {
    const next: Record<string, string> = {};
    if (name.trim() === '') next.name = 'Укажите название сертификата';
    if (issuer.trim() === '') next.issuer = 'Укажите, кем выдан';
    if (!issuedAt) next.issuedAt = 'Укажите дату выдачи';
    if (expiresAt && issuedAt && expiresAt < issuedAt) next.expiresAt = 'Дата окончания не может быть раньше даты выдачи';
    setErrors(next);
    if (Object.keys(next).length > 0) return;
    try {
      await mutation.mutateAsync({
        name: name.trim(),
        issuer: issuer.trim(),
        issuedAt,
        expiresAt: expiresAt || null,
        number: number.trim() || null,
      });
      notifySuccess('Сертификат добавлен');
      onClose();
    } catch (error) {
      notifyError('Не удалось добавить сертификат', errorText(error));
    }
  };

  return (
    <FormDrawer open={open} onClose={onClose} title="Добавить сертификат" qa="employee-certification-drawer" loading={mutation.isPending} dirty={dirty} onSubmit={() => void submit()}>
      <Field label="Название" required error={errors.name}>
        <TextInput value={name} onUpdate={setName} errorMessage={errors.name} validationState={errors.name ? 'invalid' : undefined} qa="employee-certification-name" />
      </Field>
      <Field label="Кем выдан" required error={errors.issuer}>
        <TextInput value={issuer} onUpdate={setIssuer} errorMessage={errors.issuer} validationState={errors.issuer ? 'invalid' : undefined} qa="employee-certification-issuer" />
      </Field>
      <div className={styles.formGrid2}>
        <DateField label="Дата выдачи" value={issuedAt} onChange={setIssuedAt} required error={errors.issuedAt} qa="employee-certification-issued" />
        <DateField label="Действует до" value={expiresAt} onChange={setExpiresAt} helper="Необязательно" error={errors.expiresAt} qa="employee-certification-expires" />
      </div>
      <Field label="Номер сертификата">
        <TextInput value={number} onUpdate={setNumber} qa="employee-certification-number" />
      </Field>
    </FormDrawer>
  );
}

function MilitaryDrawer({
  open,
  onClose,
  employeeId,
  military,
}: {
  open: boolean;
  onClose: () => void;
  employeeId: number;
  military: MilitaryItem | null;
}) {
  const mutation = useSaveMilitaryMutation(employeeId);
  const [rank, setRank] = useState(military?.rank ?? '');
  const [category, setCategory] = useState(military?.category ?? '');
  const [vus, setVus] = useState(military?.vus ?? '');
  const [registrationType, setRegistrationType] = useState(military?.registrationType ?? 'general');
  const [commissionDate, setCommissionDate] = useState(military?.commissionDate ?? '');
  const [unfitReason, setUnfitReason] = useState(military?.unfitReason ?? '');
  const initial = JSON.stringify({ rank: military?.rank ?? '', category: military?.category ?? '', vus: military?.vus ?? '', registrationType: military?.registrationType ?? 'general', commissionDate: military?.commissionDate ?? '', unfitReason: military?.unfitReason ?? '' });
  const dirty = JSON.stringify({ rank, category, vus, registrationType, commissionDate, unfitReason }) !== initial;

  const submit = async () => {
    try {
      await mutation.mutateAsync({
        rank: rank.trim() || null,
        category: category.trim() || null,
        vus: vus.trim() || null,
        registrationType,
        commissionDate: commissionDate || null,
        unfitReason: unfitReason.trim() || null,
      });
      notifySuccess('Воинский учёт сохранён');
      onClose();
    } catch (error) {
      notifyError('Не удалось сохранить воинский учёт', errorText(error));
    }
  };

  return (
    <FormDrawer open={open} onClose={onClose} title="Воинский учёт" qa="employee-military-drawer" loading={mutation.isPending} dirty={dirty} onSubmit={() => void submit()}>
      <div className={styles.formGrid2}>
        <Field label="Звание">
          <TextInput value={rank} onUpdate={setRank} qa="employee-military-rank" />
        </Field>
        <Field label="Категория" helper="Например, 1, 2 или В">
          <TextInput value={category} onUpdate={setCategory} qa="employee-military-category" />
        </Field>
      </div>
      <div className={styles.formGrid2}>
        <Field label="ВУС" helper="Военно-учётная специальность">
          <TextInput value={vus} onUpdate={setVus} qa="employee-military-vus" />
        </Field>
        <Field label="Вид воинского учёта">
          <Select width="max" value={[registrationType]} options={REGISTRATION_OPTIONS} onUpdate={(values) => setRegistrationType(values[0] ?? 'general')} qa="employee-military-registration" />
        </Field>
      </div>
      <DateField label="Дата постановки на учёт" value={commissionDate} onChange={setCommissionDate} qa="employee-military-commission-date" />
      <Field label="Причина снятия с учёта">
        <TextArea value={unfitReason} onUpdate={setUnfitReason} rows={3} qa="employee-military-unfit-reason" />
      </Field>
    </FormDrawer>
  );
}

function ConsentDrawer({
  open,
  onClose,
  employeeId,
}: {
  open: boolean;
  onClose: () => void;
  employeeId: number;
}) {
  const mutation = useCreateConsentMutation(employeeId);
  const [type, setType] = useState('personal_data');
  const [signedAt, setSignedAt] = useState(today());
  const [expiresAt, setExpiresAt] = useState('');
  const [errors, setErrors] = useState<Record<string, string>>({});
  const dirty = type !== 'personal_data' || signedAt !== today() || expiresAt !== '';

  const submit = async () => {
    const next: Record<string, string> = {};
    if (!signedAt) next.signedAt = 'Укажите дату подписания';
    if (expiresAt && signedAt && expiresAt < signedAt) next.expiresAt = 'Дата окончания не может быть раньше даты подписания';
    setErrors(next);
    if (Object.keys(next).length > 0) return;
    try {
      await mutation.mutateAsync({ type, signedAt, expiresAt: expiresAt || null });
      notifySuccess('Согласие добавлено');
      onClose();
    } catch (error) {
      notifyError('Не удалось добавить согласие', errorText(error));
    }
  };

  return (
    <FormDrawer open={open} onClose={onClose} title="Добавить согласие" qa="employee-consent-drawer" loading={mutation.isPending} dirty={dirty} onSubmit={() => void submit()}>
      <Field label="Тип согласия" required>
        <Select width="max" value={[type]} options={CONSENT_OPTIONS} onUpdate={(values) => setType(values[0] ?? 'personal_data')} qa="employee-consent-type" />
      </Field>
      <div className={styles.formGrid2}>
        <DateField label="Дата подписания" value={signedAt} onChange={setSignedAt} required error={errors.signedAt} qa="employee-consent-signed" />
        <DateField label="Действует до" value={expiresAt} onChange={setExpiresAt} helper="Необязательно" error={errors.expiresAt} qa="employee-consent-expires" />
      </div>
    </FormDrawer>
  );
}

function ContactDrawer({
  open,
  onClose,
  employeeId,
}: {
  open: boolean;
  onClose: () => void;
  employeeId: number;
}) {
  const mutation = useCreateContactMutation(employeeId);
  const [type, setType] = useState('emergency');
  const [name, setName] = useState('');
  const [relation, setRelation] = useState('');
  const [phone, setPhone] = useState('');
  const [email, setEmail] = useState('');
  const [isPrimary, setIsPrimary] = useState(false);
  const [errors, setErrors] = useState<Record<string, string>>({});
  const dirty = name !== '' || relation !== '' || phone !== '' || email !== '' || isPrimary || type !== 'emergency';

  const submit = async () => {
    const next: Record<string, string> = {};
    if (name.trim() === '') next.name = 'Укажите имя контакта';
    if (!isValidPhone(phone)) next.phone = 'Введите телефон в формате +7XXXXXXXXXX';
    if (email.trim() !== '' && !isValidEmail(email.trim())) next.email = 'Введите корректный email';
    setErrors(next);
    if (Object.keys(next).length > 0) return;
    try {
      await mutation.mutateAsync({
        type,
        name: name.trim(),
        relation: relation.trim() || null,
        phone: `+${phoneDigits(phone)}`,
        email: email.trim() || null,
        isPrimary,
      });
      notifySuccess('Контакт добавлен');
      onClose();
    } catch (error) {
      notifyError('Не удалось добавить контакт', errorText(error));
    }
  };

  return (
    <FormDrawer open={open} onClose={onClose} title="Добавить контакт" qa="employee-contact-drawer" loading={mutation.isPending} dirty={dirty} onSubmit={() => void submit()}>
      <div className={styles.formGrid2}>
        <Field label="Тип контакта" required>
          <Select width="max" value={[type]} options={CONTACT_OPTIONS} onUpdate={(values) => setType(values[0] ?? 'emergency')} qa="employee-contact-type" />
        </Field>
        <Field label="Кем приходится">
          <TextInput value={relation} onUpdate={setRelation} qa="employee-contact-relation" />
        </Field>
      </div>
      <Field label="Имя" required error={errors.name}>
        <TextInput value={name} onUpdate={setName} errorMessage={errors.name} validationState={errors.name ? 'invalid' : undefined} qa="employee-contact-name" />
      </Field>
      <Field label="Телефон" required helper="Формат: +7XXXXXXXXXX" error={errors.phone}>
        <TextInput
          value={phone}
          onUpdate={(value) => setPhone(normalizePhone(value))}
          errorMessage={errors.phone}
          validationState={errors.phone ? 'invalid' : undefined}
          qa="employee-contact-phone"
        />
      </Field>
      <Field label="Email" error={errors.email}>
        <TextInput value={email} onUpdate={setEmail} errorMessage={errors.email} validationState={errors.email ? 'invalid' : undefined} qa="employee-contact-email" />
      </Field>
      <Checkbox checked={isPrimary} onUpdate={setIsPrimary} content="Основной контакт" qa="employee-contact-primary" />
    </FormDrawer>
  );
}

type DeleteTarget =
  | { kind: 'education'; id: number; title: string }
  | { kind: 'certification'; id: number; title: string }
  | { kind: 'consent'; id: number; title: string }
  | { kind: 'contact'; id: number; title: string };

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
  const canContactUpdate = usePermission(PERMISSIONS.employeeContactUpdate);
  const canContactDelete = usePermission(PERMISSIONS.employeeContactDelete) || canContact;

  const deleteEducation = useDeleteEducationMutation(employeeId);
  const deleteCert = useDeleteCertificationMutation(employeeId);
  const revokeConsent = useRevokeConsentMutation(employeeId);
  const deleteContact = useDeleteContactMutation(employeeId);
  const updateContact = useUpdateContactMutation(employeeId);

  const [drawer, setDrawer] = useState<'education' | 'certification' | 'military' | 'consent' | 'contact' | null>(null);
  const [deleteTarget, setDeleteTarget] = useState<DeleteTarget | null>(null);
  const [pendingAction, setPendingAction] = useState<number | null>(null);

  const educationItems = education.data ?? [];
  const certItems = certs.data ?? [];
  const consentItems = consents.data ?? [];
  const contactItems = contacts.data ?? [];

  const confirmDelete = async () => {
    if (!deleteTarget) return;
    setPendingAction(deleteTarget.id);
    try {
      if (deleteTarget.kind === 'education') await deleteEducation.mutateAsync(deleteTarget.id);
      if (deleteTarget.kind === 'certification') await deleteCert.mutateAsync(deleteTarget.id);
      if (deleteTarget.kind === 'consent') await revokeConsent.mutateAsync(deleteTarget.id);
      if (deleteTarget.kind === 'contact') await deleteContact.mutateAsync(deleteTarget.id);
      notifySuccess(deleteTarget.kind === 'consent' ? 'Согласие отозвано' : 'Запись удалена');
      setDeleteTarget(null);
    } catch (error) {
      notifyError('Не удалось выполнить действие', errorText(error));
    } finally {
      setPendingAction(null);
    }
  };

  const setPrimary = async (contact: ContactItem) => {
    setPendingAction(contact.id);
    try {
      await updateContact.mutateAsync({ id: contact.id, body: { isPrimary: true } });
      notifySuccess('Основной контакт изменён', contact.name);
    } catch (error) {
      notifyError('Не удалось изменить основной контакт', errorText(error));
    } finally {
      setPendingAction(null);
    }
  };

  const expiringSoon = useMemo(
    () => new Date(Date.now() + 30 * 86400000),
    [],
  );

  return (
    <div className={styles.panel} data-qa="employee-profile-panel">
      <div className={styles.sectionsGrid}>
        <SectionCard
          id="employee-education"
          qa="employee-education-section"
          title="Образование"
          description="Учебные заведения, уровень образования и документы."
          count={educationItems.length}
          addLabel="Добавить образование"
          onAdd={() => setDrawer('education')}
          canAdd={canEducation}
          loading={education.isLoading}
          isError={education.isError}
          errorMessage={errorText(education.error)}
          onRetry={() => void education.refetch()}
          empty={educationItems.length === 0}
        >
          <div className={styles.recordList}>
            {educationItems.map((item: EducationItem) => (
              <div key={item.id} className={styles.recordRow}>
                <div className={styles.recordMain}>
                  <div className={styles.recordTitle}>
                    <Text variant="subheader-2" as="span">{item.institution}</Text>
                    <Label size="xs" theme="info">{LEVEL_LABEL[item.level] ?? item.level}</Label>
                  </div>
                  <Text color="secondary">
                    {[item.faculty, item.specialty].filter(Boolean).join(' · ') || 'Факультет и специальность не указаны'}
                    {' · '}год окончания: {item.graduationYear}
                    {item.documentNumber ? ` · документ: ${item.documentNumber}` : ''}
                  </Text>
                </div>
                {canEducation ? (
                  <DeleteAction
                    label={`Удалить образование: ${item.institution}`}
                    onClick={() => setDeleteTarget({ kind: 'education', id: item.id, title: item.institution })}
                    qa={`employee-education-delete-${item.id}`}
                  />
                ) : null}
              </div>
            ))}
          </div>
        </SectionCard>

        <SectionCard
          id="employee-certifications"
          qa="employee-certifications-section"
          title="Сертификаты"
          description="Сертификаты, даты выдачи и срок действия."
          count={certItems.length}
          addLabel="Добавить сертификат"
          onAdd={() => setDrawer('certification')}
          canAdd={canCert}
          loading={certs.isLoading}
          isError={certs.isError}
          errorMessage={errorText(certs.error)}
          onRetry={() => void certs.refetch()}
          empty={certItems.length === 0}
        >
          <div className={styles.recordList}>
            {certItems.map((item: CertificationItem) => {
              const expires = item.expiresAt ? new Date(item.expiresAt) : null;
              const expired = expires !== null && expires < new Date();
              const soon = expires !== null && !expired && expires <= expiringSoon;
              return (
                <div key={item.id} className={styles.recordRow}>
                  <div className={styles.recordMain}>
                    <div className={styles.recordTitle}>
                      <Text variant="subheader-2" as="span">{item.name}</Text>
                      {expired ? <Label size="xs" theme="danger">Истёк</Label> : soon ? <Label size="xs" theme="warning">Истекает</Label> : expires ? <Label size="xs" theme="success">Действует</Label> : null}
                    </div>
                    <Text color="secondary">
                      {item.issuer} · выдан {new Intl.DateTimeFormat('ru-RU').format(new Date(item.issuedAt))}
                      {item.expiresAt ? ` · до ${new Intl.DateTimeFormat('ru-RU').format(new Date(item.expiresAt))}` : ''}
                      {item.number ? ` · № ${item.number}` : ''}
                    </Text>
                  </div>
                  {canCert ? (
                    <DeleteAction
                      label={`Удалить сертификат: ${item.name}`}
                      onClick={() => setDeleteTarget({ kind: 'certification', id: item.id, title: item.name })}
                      qa={`employee-certification-delete-${item.id}`}
                    />
                  ) : null}
                </div>
              );
            })}
          </div>
        </SectionCard>

        <SectionCard
          id="employee-military"
          qa="employee-military-section"
          title="Воинский учёт"
          description="Звание, категория, ВУС и регистрация."
          count={military.data ? 1 : 0}
          addLabel={military.data ? 'Редактировать' : 'Заполнить'}
          onAdd={() => setDrawer('military')}
          canAdd={canMilitary}
          loading={military.isLoading}
          isError={military.isError}
          errorMessage={errorText(military.error)}
          onRetry={() => void military.refetch()}
          empty={!military.data}
        >
          {military.data ? (
            <div className={styles.militarySummary}>
              <div className={styles.recordTitle}>
                <Text variant="subheader-2" as="span">{military.data.rank || 'Звание не указано'}</Text>
                <Label size="xs" theme="info">{REGISTRATION_LABEL[military.data.registrationType ?? ''] ?? military.data.registrationType ?? 'Не указан'}</Label>
              </div>
              <div className={styles.metaGrid}>
                <div><Text className={styles.metaLabel}>Категория</Text><Text>{military.data.category || '—'}</Text></div>
                <div><Text className={styles.metaLabel}>ВУС</Text><Text>{military.data.vus || '—'}</Text></div>
                <div><Text className={styles.metaLabel}>Дата постановки</Text><Text>{military.data.commissionDate ? new Intl.DateTimeFormat('ru-RU').format(new Date(military.data.commissionDate)) : '—'}</Text></div>
              </div>
              {military.data.unfitReason ? <Text color="secondary">Причина снятия: {military.data.unfitReason}</Text> : null}
              {canMilitary ? (
                <div className={styles.inlineActions}>
                  <Button view="outlined" size="s" onClick={() => setDrawer('military')} qa="employee-military-edit">
                    <Button.Icon><Pencil width={16} height={16} aria-hidden /></Button.Icon>
                    Редактировать
                  </Button>
                </div>
              ) : null}
            </div>
          ) : null}
        </SectionCard>

        <SectionCard
          id="employee-consents"
          qa="employee-consents-section"
          title="Согласия"
          description="Согласия на обработку данных и медицинские осмотры."
          count={consentItems.length}
          addLabel="Добавить согласие"
          onAdd={() => setDrawer('consent')}
          canAdd={canConsent}
          loading={consents.isLoading}
          isError={consents.isError}
          errorMessage={errorText(consents.error)}
          onRetry={() => void consents.refetch()}
          empty={consentItems.length === 0}
        >
          <div className={styles.recordList}>
            {consentItems.map((item: ConsentItem) => (
              <div key={item.id} className={styles.recordRow}>
                <div className={styles.recordMain}>
                  <div className={styles.recordTitle}>
                    <Text variant="subheader-2" as="span">{CONSENT_LABEL[item.type] ?? item.type}</Text>
                    <Label size="xs" theme={item.revokedAt ? 'danger' : 'success'}>{item.revokedAt ? 'Отозвано' : 'Действует'}</Label>
                  </div>
                  <Text color="secondary">
                    Подписано {new Intl.DateTimeFormat('ru-RU').format(new Date(item.signedAt))}
                    {item.expiresAt ? ` · до ${new Intl.DateTimeFormat('ru-RU').format(new Date(item.expiresAt))}` : ''}
                    {item.revokedAt ? ` · отозвано ${new Intl.DateTimeFormat('ru-RU').format(new Date(item.revokedAt))}` : ''}
                  </Text>
                </div>
                {canConsent && !item.revokedAt ? (
                  <Button view="flat-danger" size="s" onClick={() => setDeleteTarget({ kind: 'consent', id: item.id, title: CONSENT_LABEL[item.type] ?? item.type })} qa={`employee-consent-revoke-${item.id}`}>
                    Отозвать
                  </Button>
                ) : null}
              </div>
            ))}
          </div>
        </SectionCard>

        <SectionCard
          id="employee-contacts"
          qa="employee-contacts-section"
          title="Контакты"
          description="Экстренные и семейные контакты сотрудника."
          count={contactItems.length}
          addLabel="Добавить контакт"
          onAdd={() => setDrawer('contact')}
          canAdd={canContact}
          loading={contacts.isLoading}
          isError={contacts.isError}
          errorMessage={errorText(contacts.error)}
          onRetry={() => void contacts.refetch()}
          empty={contactItems.length === 0}
        >
          <div className={styles.recordList}>
            {contactItems.map((item: ContactItem) => (
              <div key={item.id} className={styles.recordRow}>
                <div className={styles.recordMain}>
                  <div className={styles.recordTitle}>
                    <Text variant="subheader-2" as="span">{item.name}</Text>
                    {item.isPrimary ? <Label size="xs" theme="success">Основной</Label> : null}
                    <Label size="xs" theme="info">{CONTACT_TYPE_LABEL[item.type] ?? item.type}</Label>
                  </div>
                  <Text color="secondary">
                    {item.relation ? `${item.relation} · ` : ''}{item.phone}
                    {item.email ? ` · ${item.email}` : ''}
                  </Text>
                </div>
                <div className={styles.rowActions}>
                  {!item.isPrimary && canContactUpdate ? (
                    <Button view="flat" size="s" onClick={() => void setPrimary(item)} loading={pendingAction === item.id} qa={`employee-contact-primary-${item.id}`}>
                      Сделать основным
                    </Button>
                  ) : null}
                  {canContactDelete ? (
                    <DeleteAction
                      label={`Удалить контакт: ${item.name}`}
                      onClick={() => setDeleteTarget({ kind: 'contact', id: item.id, title: item.name })}
                      qa={`employee-contact-delete-${item.id}`}
                    />
                  ) : null}
                </div>
              </div>
            ))}
          </div>
        </SectionCard>
      </div>

      {drawer === 'education' ? <EducationDrawer open onClose={() => setDrawer(null)} employeeId={employeeId} /> : null}
      {drawer === 'certification' ? <CertificationDrawer open onClose={() => setDrawer(null)} employeeId={employeeId} /> : null}
      {drawer === 'military' ? <MilitaryDrawer open onClose={() => setDrawer(null)} employeeId={employeeId} military={military.data ?? null} /> : null}
      {drawer === 'consent' ? <ConsentDrawer open onClose={() => setDrawer(null)} employeeId={employeeId} /> : null}
      {drawer === 'contact' ? <ContactDrawer open onClose={() => setDrawer(null)} employeeId={employeeId} /> : null}

      <ConfirmDialog
        open={deleteTarget !== null}
        title={deleteTarget?.kind === 'consent' ? 'Отозвать согласие?' : 'Удалить запись?'}
        message={
          deleteTarget?.kind === 'consent'
            ? `Согласие «${deleteTarget?.title ?? ''}» будет отмечено как отозванное.`
            : `Запись «${deleteTarget?.title ?? ''}» будет удалена без возможности восстановления.`
        }
        confirmLabel={deleteTarget?.kind === 'consent' ? 'Отозвать' : 'Удалить'}
        danger
        loading={pendingAction !== null}
        onConfirm={() => void confirmDelete()}
        onClose={() => setDeleteTarget(null)}
        qa="employee-profile-delete-confirm"
      />
    </div>
  );
}
