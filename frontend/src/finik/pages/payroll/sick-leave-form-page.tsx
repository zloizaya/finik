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

import { useEffect, useMemo, useRef, useState } from 'react';
import { Button, Select, TextInput } from '@gravity-ui/uikit';
import { DatePicker } from '@gravity-ui/date-components';
import { ArrowLeft, ChevronDown, CircleExclamation } from '@gravity-ui/icons';
import {
  currentSickLeaveEditId,
  hashSearchParams,
  navigate,
  navigateToSickLeaves,
} from '../../app/router';
import { ApiError } from '../../shared/api/http-client';
import { UI_DATE_FORMAT, formatDateRu, fromApiDate, toApiDate } from '../../shared/lib/date';
import { errorToMessage } from '../../shared/lib/form';
import { PERMISSIONS, usePermission } from '../../shared/lib/permissions';
import { notifyError, notifySuccess } from '../../shared/lib/toasts';
import { ConfirmDialog, ErrorState, MoneyInput } from '../../shared/ui';
import {
  useCreateSickLeaveMutation,
  usePayrollSickLeaveQuery,
  usePreviewSickLeaveMutation,
  useUpdateSickLeaveMutation,
} from '../../features/payroll/api/payroll-api';
import type {
  SickLeave,
  SickLeaveCause,
  SickLeavePreview,
} from '../../entities/payroll';
import {
  experienceMonthsHint,
  formHasManualData,
  initialSickLeaveForm,
  maskCertificateNumber,
  sickLeaveCauseOptions,
  validateSickLeaveForm,
  type SickLeaveField,
  type SickLeaveFormState,
} from '../../features/payroll/lib/sick-leave-form';
import { SickLeaveEmployeeSelect } from '../../features/payroll/ui/sick-leave-employee-select';
import {
  SickLeaveResultSkeleton,
  SickLeaveResultView,
  sickLeaveResultFromPreview,
  sickLeaveResultFromSickLeave,
  type SickLeaveResultData,
} from '../../features/payroll/ui/sick-leave-result';
import {
  PayrollBadge,
  PayrollDisabledHint,
  PayrollEmptyState,
  PayrollField,
  PayrollNotice,
} from '../../features/payroll/ui/payroll-ui';
import styles from './sick-leave-form-page.module.css';

const FIELD_IDS: Record<SickLeaveField, string> = {
  employeeId: 'sick-leave-employee',
  certificateNumber: 'sick-leave-certificate',
  cause: 'sick-leave-cause',
  issueDate: 'sick-leave-issue-date',
  startDate: 'sick-leave-start-date',
  endDate: 'sick-leave-end-date',
  manualYear1: 'sick-leave-manual-year1',
  manualYear2: 'sick-leave-manual-year2',
  experienceOverride: 'sick-leave-experience-override',
};

const STATUS_TONE: Record<string, 'info' | 'success' | 'neutral'> = {
  draft: 'info',
  approved: 'success',
  cancelled: 'neutral',
};

const CAUSE_OPTIONS = sickLeaveCauseOptions();

function errorMessage(error: unknown): string {
  if (error instanceof ApiError) {
    return error.message || 'Не удалось выполнить операцию. Повторите попытку.';
  }
  const message = errorToMessage(error);
  return message && message !== 'Неизвестная ошибка'
    ? message
    : 'Не удалось выполнить операцию. Повторите попытку.';
}

function initialEmployeeIdFromHash(): number | null {
  if (typeof window === 'undefined') return null;
  const raw = hashSearchParams(window.location.hash).get('employeeId');
  if (!raw || !/^\d+$/.test(raw)) return null;
  const parsed = Number(raw);
  return Number.isSafeInteger(parsed) && parsed > 0 ? parsed : null;
}

function scrollToSection(id: string): void {
  const element = document.getElementById(id);
  if (!element) return;
  const reduceMotion =
    typeof window !== 'undefined' &&
    typeof window.matchMedia === 'function' &&
    window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  element.scrollIntoView({ behavior: reduceMotion ? 'auto' : 'smooth', block: 'start' });
}

function Breadcrumbs({ current, onNavigate }: { current: string; onNavigate: (target: 'list' | 'payroll') => void }) {
  return (
    <nav className={styles.breadcrumbs} aria-label="Хлебные крошки">
      <button type="button" className={styles.crumb} onClick={() => onNavigate('payroll')}>
        Зарплата
      </button>
      <span className={styles.crumbSep} aria-hidden>
        →
      </span>
      <button type="button" className={styles.crumb} onClick={() => onNavigate('list')}>
        Больничные
      </button>
      <span className={styles.crumbSep} aria-hidden>
        →
      </span>
      <span className={styles.crumbCurrent} aria-current="page">
        {current}
      </span>
    </nav>
  );
}

function SickLeaveAccessDenied({ mode }: { mode: 'create' | 'edit' }) {
  return (
    <div className={styles.page} data-qa="sick-leave-form-page">
      <SickLeaveStaticHeader
        current={mode === 'create' ? 'Новый' : 'Редактирование'}
        title={mode === 'create' ? 'Новый больничный' : 'Больничный лист'}
        onBack={() => navigateToSickLeaves()}
      />
      <div className={styles.deniedCard} data-qa="sick-leave-forbidden">
        <PayrollEmptyState
          title="Недостаточно прав"
          description={
            mode === 'create'
              ? 'У вас нет права создавать больничные листы. Создание доступно пользователям с правом «Создание больничных» — обратитесь к администратору.'
              : 'У вас нет права изменять больничные листы. Изменение доступно пользователям с правом «Изменение больничных» — обратитесь к администратору.'
          }
          action={
            <Button
              view="outlined"
              onClick={() => navigateToSickLeaves()}
              qa="sick-leave-forbidden-back"
            >
              К больничным
            </Button>
          }
          qa="sick-leave-forbidden-state"
        />
      </div>
    </div>
  );
}

function SickLeaveStaticHeader({
  current,
  title,
  subtitle,
  onBack,
  backDisabled,
}: {
  current: string;
  title: string;
  subtitle?: string;
  onBack: () => void;
  backDisabled?: boolean;
}) {
  return (
    <header className={styles.header} data-qa="sick-leave-page-header">
      <div className={styles.headerMain}>
        <Breadcrumbs current={current} onNavigate={() => onBack()} />
        <h1 className={styles.title}>{title}</h1>
        {subtitle ? <p className={styles.subtitle}>{subtitle}</p> : null}
      </div>
      <div className={styles.headerActions}>
        <Button
          view="flat"
          onClick={onBack}
          disabled={backDisabled}
          qa="sick-leave-back"
          aria-label="Назад"
        >
          <Button.Icon>
            <ArrowLeft width={16} height={16} aria-hidden />
          </Button.Icon>
          Назад
        </Button>
      </div>
    </header>
  );
}

function SickLeavePageSkeleton() {
  return (
    <div className={styles.page} data-qa="sick-leave-form-page">
      <SickLeaveStaticHeader
        current="Загрузка"
        title="Больничный лист"
        onBack={() => navigateToSickLeaves()}
      />
      <div
        className={styles.skeletonPage}
        role="status"
        aria-busy="true"
        aria-label="Загрузка больничного листа"
        data-qa="sick-leave-form-skeleton"
      >
        <div className={styles.skeletonMain} aria-hidden>
          <div className={styles.skeletonBlock}>
            <span className={styles.skeletonLineShort} />
            <span className={styles.skeletonLine} />
            <span className={styles.skeletonLine} />
            <span className={styles.skeletonLineShort} />
          </div>
          <div className={styles.skeletonBlock}>
            <span className={styles.skeletonLineShort} />
            <span className={styles.skeletonLine} />
          </div>
        </div>
        <div className={styles.skeletonSide} aria-hidden>
          <span className={styles.skeletonLineShort} />
          <span className={styles.skeletonLine} />
          <span className={styles.skeletonLine} />
        </div>
        <span className={styles.srOnly}>Загрузка больничного листа</span>
      </div>
    </div>
  );
}

/** Создание больничного (`#/payroll/sick-leaves/new`). */
export function SickLeaveCreatePage() {
  const canRead = usePermission(PERMISSIONS.payrollSickLeaveRead);
  const canCreate = usePermission(PERMISSIONS.payrollSickLeaveCreate);
  const initialEmployeeId = useMemo(() => initialEmployeeIdFromHash(), []);

  if (!canRead || !canCreate) {
    return <SickLeaveAccessDenied mode="create" />;
  }

  return <SickLeaveFormPage mode="create" initialEmployeeId={initialEmployeeId} />;
}

/** Редактирование больничного (`#/payroll/sick-leaves/{id}/edit`). */
export function SickLeaveEditPage() {
  const [, setTick] = useState(0);

  useEffect(() => {
    const onHashChange = () => setTick((value) => value + 1);
    window.addEventListener('hashchange', onHashChange);
    return () => window.removeEventListener('hashchange', onHashChange);
  }, []);

  const id = currentSickLeaveEditId();
  const canRead = usePermission(PERMISSIONS.payrollSickLeaveRead);
  const canUpdate = usePermission(PERMISSIONS.payrollSickLeaveUpdate);
  const canLoad = canRead && canUpdate && id !== null;
  const query = usePayrollSickLeaveQuery(canLoad ? id : null, canLoad);

  if (!canRead || !canUpdate) {
    return <SickLeaveAccessDenied mode="edit" />;
  }

  if (id === null) {
    return (
      <div className={styles.page} data-qa="sick-leave-form-page">
        <SickLeaveStaticHeader
          current="Редактирование"
          title="Больничный лист"
          onBack={() => navigateToSickLeaves()}
        />
        <div className={styles.deniedCard}>
          <ErrorState
            message="Больничный лист не найден в адресе. Откройте список больничных и выберите нужную запись."
            onRetry={() => navigateToSickLeaves()}
          />
        </div>
      </div>
    );
  }

  if (query.isLoading) {
    return <SickLeavePageSkeleton />;
  }

  if (query.isError || !query.data) {
    return (
      <div className={styles.page} data-qa="sick-leave-form-page">
        <SickLeaveStaticHeader
          current={`№${id}`}
          title="Больничный лист"
          onBack={() => navigateToSickLeaves()}
        />
        <div className={styles.deniedCard}>
          <ErrorState
            message="Не удалось загрузить больничный лист. Проверьте соединение и повторите попытку."
            onRetry={() => void query.refetch()}
          />
        </div>
      </div>
    );
  }

  return <SickLeaveFormPage key={`edit-${query.data.id}`} mode="edit" sickLeave={query.data} />;
}

function SickLeaveFormPage({
  mode,
  sickLeave = null,
  initialEmployeeId,
}: {
  mode: 'create' | 'edit';
  sickLeave?: SickLeave | null;
  initialEmployeeId?: number | null;
}) {
  const isEdit = mode === 'edit' && sickLeave !== null;
  const readOnly = isEdit && sickLeave.status !== 'draft';
  const canCalculate = usePermission(PERMISSIONS.payrollSickLeaveCalculate);
  const previewMutation = usePreviewSickLeaveMutation();
  const createMutation = useCreateSickLeaveMutation();
  const updateMutation = useUpdateSickLeaveMutation();

  const initialForm = useMemo(
    () => initialSickLeaveForm(sickLeave, initialEmployeeId),
    [initialEmployeeId, sickLeave],
  );
  const [form, setForm] = useState<SickLeaveFormState>(() => initialForm);
  const [touched, setTouched] = useState<Partial<Record<SickLeaveField, boolean>>>({});
  const [attempted, setAttempted] = useState(false);
  const [manualOpen, setManualOpen] = useState(() => formHasManualData(initialForm));
  const [dirty, setDirty] = useState(false);
  const [confirmLeaveOpen, setConfirmLeaveOpen] = useState(false);
  const [leaveTarget, setLeaveTarget] = useState<'list' | 'payroll'>('list');
  const browserBackArmedRef = useRef(false);
  const browserBackPoppedRef = useRef(false);
  const leavingRef = useRef(false);
  const [saveError, setSaveError] = useState<string | null>(null);
  const [previewError, setPreviewError] = useState<string | null>(null);
  const [result, setResult] = useState<SickLeaveResultData | null>(() =>
    isEdit && sickLeave ? sickLeaveResultFromSickLeave(sickLeave) : null,
  );
  const [resultSignature, setResultSignature] = useState<string | null>(() =>
    isEdit && sickLeave ? JSON.stringify(initialForm) : null,
  );

  const saving = createMutation.isPending || updateMutation.isPending;
  const previewing = previewMutation.isPending;
  const busy = saving || previewing;
  const savingOrReadOnly = saving || readOnly;

  const validation = useMemo(() => validateSickLeaveForm(form), [form]);
  const referenceYears = validation.referenceYears;
  const currentSignature = JSON.stringify(form);
  const stale = result !== null && resultSignature !== null && resultSignature !== currentSignature;

  useEffect(() => {
    if (!dirty || saving) return;
    const handler = (event: BeforeUnloadEvent) => {
      event.preventDefault();
      event.returnValue = '';
    };
    window.addEventListener('beforeunload', handler);
    return () => window.removeEventListener('beforeunload', handler);
  }, [dirty, saving]);

  // Защита от кнопки «Назад» браузера в hash-SPA: при первом изменении
  // добавляем дублирующую запись истории с тем же URL, чтобы popstate не увёл
  // с формы без подтверждения.
  useEffect(() => {
    if (!dirty || saving || readOnly) return;
    if (!browserBackArmedRef.current && typeof window !== 'undefined') {
      window.history.pushState(
        { ...(window.history.state ?? {}), __sickLeaveDirtyGuard: true },
        '',
        window.location.href,
      );
      browserBackArmedRef.current = true;
    }
    const expectedHash = window.location.hash;
    const handlePopState = () => {
      if (leavingRef.current) return;
      browserBackPoppedRef.current = true;
      if (window.location.hash !== expectedHash) {
        window.history.pushState(
          { ...(window.history.state ?? {}), __sickLeaveDirtyGuard: true },
          '',
          expectedHash,
        );
      }
      setLeaveTarget('list');
      setConfirmLeaveOpen(true);
    };
    window.addEventListener('popstate', handlePopState);
    return () => window.removeEventListener('popstate', handlePopState);
  }, [dirty, readOnly, saving]);

  const visibleIssues = attempted
    ? validation.summary
    : validation.summary.filter((issue) => touched[issue.field] === true);

  const fieldError = (field: SickLeaveField): string | null => {
    if (readOnly) return null;
    if (!attempted && touched[field] !== true) return null;
    return validation.errors[field] ?? null;
  };

  const updateField = <K extends SickLeaveField>(field: K, value: SickLeaveFormState[K]): void => {
    if (savingOrReadOnly) return;
    setForm((current) => ({ ...current, [field]: value }));
    setTouched((current) => (current[field] ? current : { ...current, [field]: true }));
    setDirty(true);
    setSaveError(null);
    setPreviewError(null);
  };

  const navigateAway = (target: 'list' | 'payroll'): void => {
    leavingRef.current = true;
    if (target === 'payroll') {
      navigate('payroll');
    } else {
      navigateToSickLeaves();
    }
  };

  const requestLeave = (target: 'list' | 'payroll' = 'list'): void => {
    if (saving) return;
    if (dirty) {
      setLeaveTarget(target);
      setConfirmLeaveOpen(true);
      return;
    }
    navigateAway(target);
  };

  const confirmLeave = (): void => {
    setConfirmLeaveOpen(false);
    browserBackPoppedRef.current = false;
    setDirty(false);
    navigateAway(leaveTarget);
  };

  const closeConfirmLeave = (): void => {
    setConfirmLeaveOpen(false);
    if (browserBackPoppedRef.current && dirty && !saving && !readOnly) {
      browserBackPoppedRef.current = false;
      window.history.pushState(
        { ...(window.history.state ?? {}), __sickLeaveDirtyGuard: true },
        '',
        window.location.href,
      );
    }
  };

  const previewDisabled = readOnly || !canCalculate || !validation.valid || busy;
  let previewDisabledReason = '';
  if (readOnly) {
    previewDisabledReason = 'Больничный в этом статусе доступен только для просмотра';
  } else if (!canCalculate) {
    previewDisabledReason = 'Недостаточно прав для предварительного расчёта';
  } else if (!validation.valid) {
    previewDisabledReason = 'Сначала исправьте ошибки в форме — заполните обязательные поля';
  } else if (previewing) {
    previewDisabledReason = 'Расчёт уже выполняется';
  } else if (saving) {
    previewDisabledReason = 'Дождитесь сохранения больничного';
  }

  const saveDisabled = readOnly || saving || previewing;
  let saveDisabledReason = '';
  if (readOnly) {
    saveDisabledReason = 'Больничный в этом статусе нельзя изменить';
  } else if (previewing) {
    saveDisabledReason = 'Дождитесь окончания предварительного расчёта';
  } else if (saving) {
    saveDisabledReason = 'Сохранение уже выполняется';
  }

  const handlePreview = async (): Promise<void> => {
    setAttempted(true);
    setPreviewError(null);
    const built = validateSickLeaveForm(form);
    if (!built.valid || !built.payload) {
      if (
        built.errors.manualYear1 ||
        built.errors.manualYear2 ||
        built.errors.experienceOverride
      ) {
        setManualOpen(true);
      }
      return;
    }
    const requestSignature = JSON.stringify(form);
    try {
      const preview = await previewMutation.mutateAsync(built.payload);
      setResult(sickLeaveResultFromPreview(preview as SickLeavePreview));
      setResultSignature(requestSignature);
    } catch (error) {
      setPreviewError(errorMessage(error));
    }
  };

  const handleSave = async (): Promise<void> => {
    setAttempted(true);
    setSaveError(null);
    const built = validateSickLeaveForm(form);
    if (!built.valid || !built.payload) {
      if (
        built.errors.manualYear1 ||
        built.errors.manualYear2 ||
        built.errors.experienceOverride
      ) {
        setManualOpen(true);
      }
      return;
    }
    try {
      if (isEdit && sickLeave) {
        await updateMutation.mutateAsync({ id: sickLeave.id, payload: built.payload });
        notifySuccess('Больничный сохранён и пересчитан', built.payload.certificateNumber ?? undefined);
      } else {
        await createMutation.mutateAsync(built.payload);
        notifySuccess('Черновик больничного создан', built.payload.certificateNumber ?? undefined);
      }
      setDirty(false);
      navigateAway('list');
    } catch (error) {
      const message = errorMessage(error);
      setSaveError(message);
      notifyError(isEdit ? 'Не удалось сохранить больничный' : 'Не удалось создать больничный', message);
    }
  };

  const certificateNumber = sickLeave?.certificateNumber ?? form.certificateNumber;
  const breadcrumbCurrent = isEdit ? `№${certificateNumber}` : 'Новый';
  const pageTitle = isEdit ? `Больничный лист №${certificateNumber}` : 'Новый больничный';
  const subtitle = isEdit && sickLeave
    ? `${sickLeave.employeeName} · ${formatDateRu(sickLeave.startDate)} — ${formatDateRu(sickLeave.endDate)}`
    : 'Заполните документ, рассчитайте пособие предварительно и сохраните черновик.';

  const employeeError = fieldError('employeeId');
  const certificateError = fieldError('certificateNumber');
  const causeError = fieldError('cause');
  const issueError = fieldError('issueDate');
  const startError = fieldError('startDate');
  const endError = fieldError('endDate');
  const manualYear1Error = fieldError('manualYear1');
  const manualYear2Error = fieldError('manualYear2');
  const experienceError = fieldError('experienceOverride');

  return (
    <div className={styles.page} data-qa="sick-leave-form-page">
      <header className={styles.header} data-qa="sick-leave-page-header">
        <div className={styles.headerMain}>
          <Breadcrumbs current={breadcrumbCurrent} onNavigate={(target) => requestLeave(target)} />
          <h1 className={styles.title}>{pageTitle}</h1>
          <p className={styles.subtitle}>{subtitle}</p>
        </div>
        <div className={styles.headerActions}>
          <Button
            view="flat"
            onClick={() => requestLeave('list')}
            disabled={saving}
            qa="sick-leave-back"
            aria-label="Назад"
          >
            <Button.Icon>
              <ArrowLeft width={16} height={16} aria-hidden />
            </Button.Icon>
            Назад
          </Button>
        </div>
      </header>

      <form
        className={styles.form}
        onSubmit={(event) => {
          event.preventDefault();
          void handleSave();
        }}
        noValidate
        aria-label={pageTitle}
        aria-busy={busy}
      >
        <div className={styles.layout}>
          <div className={styles.mainColumn}>
            <nav className={styles.anchorNav} aria-label="Разделы формы больничного">
              <button
                type="button"
                className={styles.anchorButton}
                onClick={() => scrollToSection('sick-leave-section-document')}
              >
                Сотрудник и документ
              </button>
              <button
                type="button"
                className={styles.anchorButton}
                onClick={() => scrollToSection('sick-leave-section-manual')}
              >
                Ручные данные
              </button>
              <button
                type="button"
                className={styles.anchorButton}
                onClick={() => scrollToSection('sick-leave-section-calc')}
              >
                Расчёт
              </button>
            </nav>

            {readOnly && sickLeave ? (
              <PayrollNotice tone="info" title="Только просмотр" role="status" qa="sick-leave-readonly-banner">
                Больничный лист в статусе «{sickLeave.statusLabel}» доступен только для просмотра.
                Редактирование и сохранение недоступны.
              </PayrollNotice>
            ) : null}

            {saveError ? (
              <PayrollNotice tone="danger" role="alert" qa="sick-leave-save-error">
                {saveError}
              </PayrollNotice>
            ) : null}

            {visibleIssues.length > 0 ? (
              <div
                className={styles.errorSummary}
                role="alert"
                aria-labelledby="sick-leave-error-summary-title"
                data-qa="sick-leave-error-summary"
              >
                <div className={styles.errorSummaryTitle} id="sick-leave-error-summary-title">
                  <CircleExclamation width={18} height={18} aria-hidden />
                  <span>Проверьте заполнение формы</span>
                </div>
                <ul className={styles.errorSummaryList}>
                  {visibleIssues.map((issue) => (
                    <li key={issue.field}>
                      <button
                        type="button"
                        className={styles.errorSummaryLink}
                        onClick={() => {
                          if (
                            (issue.field === 'manualYear1' ||
                              issue.field === 'manualYear2' ||
                              issue.field === 'experienceOverride') &&
                            !manualOpen
                          ) {
                            setManualOpen(true);
                          }
                          window.setTimeout(() => {
                            document.getElementById(FIELD_IDS[issue.field])?.focus();
                          }, 0);
                        }}
                      >
                        {issue.message}
                      </button>
                    </li>
                  ))}
                </ul>
              </div>
            ) : null}

            <section
              id="sick-leave-section-document"
              className={styles.sectionCard}
              aria-labelledby="sick-leave-document-title"
            >
              <div className={styles.sectionHeader}>
                <h2 id="sick-leave-document-title" className={styles.sectionTitle}>
                  Сотрудник и документ
                </h2>
                {isEdit && sickLeave ? (
                  <PayrollBadge tone={STATUS_TONE[sickLeave.status] ?? 'neutral'}>
                    {sickLeave.statusLabel}
                  </PayrollBadge>
                ) : null}
              </div>

              <PayrollField label="Сотрудник" htmlFor={FIELD_IDS.employeeId} required>
                <SickLeaveEmployeeSelect
                  id={FIELD_IDS.employeeId}
                  value={form.employeeId}
                  selectedLabel={sickLeave?.employeeName}
                  onChange={(value) => updateField('employeeId', value)}
                  disabled={savingOrReadOnly}
                  error={employeeError}
                  qa="sick-leave-employee"
                />
              </PayrollField>

              <div className={styles.formGrid}>
                <PayrollField
                  label="Номер больничного"
                  htmlFor={FIELD_IDS.certificateNumber}
                  required
                  error={certificateError}
                  hint="Формат: 12 цифр или номер бланка, например ЭЛН-000123"
                >
                  <TextInput
                    id={FIELD_IDS.certificateNumber}
                    value={form.certificateNumber}
                    onUpdate={(value) => updateField('certificateNumber', maskCertificateNumber(value))}
                    disabled={savingOrReadOnly}
                    validationState={certificateError ? 'invalid' : undefined}
                    controlProps={{
                      autoComplete: 'off',
                      'aria-invalid': certificateError ? true : undefined,
                      'aria-describedby': certificateError
                        ? `${FIELD_IDS.certificateNumber}-error`
                        : `${FIELD_IDS.certificateNumber}-hint`,
                    }}
                    qa="sick-leave-certificate"
                  />
                </PayrollField>

                <PayrollField label="Причина" htmlFor={FIELD_IDS.cause} required error={causeError}>
                  <Select
                    id={FIELD_IDS.cause}
                    width="max"
                    value={[form.cause]}
                    options={CAUSE_OPTIONS}
                    onUpdate={(value) =>
                      updateField(
                        'cause',
                        (value[0] ?? 'general_illness') as SickLeaveCause,
                      )
                    }
                    disabled={savingOrReadOnly}
                    validationState={causeError ? 'invalid' : undefined}
                    aria-describedby={causeError ? `${FIELD_IDS.cause}-error` : undefined}
                    qa="sick-leave-cause"
                  />
                </PayrollField>
              </div>

              <div className={styles.formGrid3}>
                <PayrollField
                  label="Дата выдачи"
                  htmlFor={FIELD_IDS.issueDate}
                  required
                  hint="Не позднее даты начала больничного"
                >
                  <div className={styles.dateControl} data-qa="sick-leave-issue-date">
                    <DatePicker
                      id={FIELD_IDS.issueDate}
                      format={UI_DATE_FORMAT}
                      value={fromApiDate(form.issueDate)}
                      onUpdate={(value) => {
                        if (value) updateField('issueDate', toApiDate(value));
                      }}
                      disabled={savingOrReadOnly}
                      validationState={issueError ? 'invalid' : undefined}
                      errorMessage={issueError ?? undefined}
                      errorPlacement="outside"
                    />
                  </div>
                </PayrollField>

                <PayrollField label="Начало больничного" htmlFor={FIELD_IDS.startDate} required>
                  <div className={styles.dateControl} data-qa="sick-leave-start-date">
                    <DatePicker
                      id={FIELD_IDS.startDate}
                      format={UI_DATE_FORMAT}
                      value={fromApiDate(form.startDate)}
                      onUpdate={(value) => {
                        if (value) updateField('startDate', toApiDate(value));
                      }}
                      disabled={savingOrReadOnly}
                      validationState={startError ? 'invalid' : undefined}
                      errorMessage={startError ?? undefined}
                      errorPlacement="outside"
                    />
                  </div>
                </PayrollField>

                <PayrollField label="Окончание больничного" htmlFor={FIELD_IDS.endDate} required>
                  <div className={styles.dateControl} data-qa="sick-leave-end-date">
                    <DatePicker
                      id={FIELD_IDS.endDate}
                      format={UI_DATE_FORMAT}
                      value={fromApiDate(form.endDate)}
                      onUpdate={(value) => {
                        if (value) updateField('endDate', toApiDate(value));
                      }}
                      disabled={savingOrReadOnly}
                      validationState={endError ? 'invalid' : undefined}
                      errorMessage={endError ?? undefined}
                      errorPlacement="outside"
                    />
                  </div>
                </PayrollField>
              </div>
            </section>

            <section
              id="sick-leave-section-manual"
              className={styles.sectionCard}
              aria-labelledby="sick-leave-manual-title"
            >
              <div className={styles.collapsibleHeader}>
                <h2 id="sick-leave-manual-title" className={styles.sectionTitle}>
                  <button
                    type="button"
                    className={styles.collapseButton}
                    aria-expanded={manualOpen}
                    aria-controls="sick-leave-manual-fields"
                    onClick={() => setManualOpen((open) => !open)}
                    data-qa="sick-leave-manual-toggle"
                  >
                    <span>Ручные данные (необязательно)</span>
                    <ChevronDown
                      width={18}
                      height={18}
                      aria-hidden
                      className={manualOpen ? styles.chevronOpen : styles.chevron}
                    />
                  </button>
                </h2>
                {formHasManualData(form) ? <PayrollBadge tone="info">заполнено</PayrollBadge> : null}
              </div>

              {manualOpen ? (
                <div id="sick-leave-manual-fields" className={styles.manualBody}>
                  <PayrollNotice tone="info">
                    Ручной доход указывайте только если в начислениях за расчётный год нет заработка
                    (например, у предыдущего работодателя). Он полностью заменяет автоматическую
                    сумму за этот год. Ручной страховой стаж заменяет стаж из профиля сотрудника.
                    Расчётные годы определены по дате начала больничного: {referenceYears.year1} и{' '}
                    {referenceYears.year2}.
                  </PayrollNotice>

                  <div className={styles.formGrid}>
                    <PayrollField
                      label={`Доход за ${referenceYears.year1} год`}
                      htmlFor={FIELD_IDS.manualYear1}
                      error={manualYear1Error}
                      hint={
                        form.manualYear1.trim() !== ''
                          ? `Ручные данные заменяют автосумму за ${referenceYears.year1} год`
                          : `Авто: доход из начислений за ${referenceYears.year1} год`
                      }
                    >
                      <MoneyInput
                        id={FIELD_IDS.manualYear1}
                        value={form.manualYear1}
                        onUpdate={(value) => updateField('manualYear1', value)}
                        formatThousands
                        align="end"
                        disabled={savingOrReadOnly}
                        validationState={manualYear1Error ? 'invalid' : undefined}
                        controlProps={{
                          'aria-invalid': manualYear1Error ? true : undefined,
                          'aria-describedby': manualYear1Error
                            ? `${FIELD_IDS.manualYear1}-error`
                            : `${FIELD_IDS.manualYear1}-hint`,
                        }}
                        qa="sick-leave-manual-year1"
                      />
                    </PayrollField>

                    <PayrollField
                      label={`Доход за ${referenceYears.year2} год`}
                      htmlFor={FIELD_IDS.manualYear2}
                      error={manualYear2Error}
                      hint={
                        form.manualYear2.trim() !== ''
                          ? `Ручные данные заменяют автосумму за ${referenceYears.year2} год`
                          : `Авто: доход из начислений за ${referenceYears.year2} год`
                      }
                    >
                      <MoneyInput
                        id={FIELD_IDS.manualYear2}
                        value={form.manualYear2}
                        onUpdate={(value) => updateField('manualYear2', value)}
                        formatThousands
                        align="end"
                        disabled={savingOrReadOnly}
                        validationState={manualYear2Error ? 'invalid' : undefined}
                        controlProps={{
                          'aria-invalid': manualYear2Error ? true : undefined,
                          'aria-describedby': manualYear2Error
                            ? `${FIELD_IDS.manualYear2}-error`
                            : `${FIELD_IDS.manualYear2}-hint`,
                        }}
                        qa="sick-leave-manual-year2"
                      />
                    </PayrollField>
                  </div>

                  <PayrollField
                    label="Страховой стаж, месяцев (ручной)"
                    htmlFor={FIELD_IDS.experienceOverride}
                    error={experienceError}
                    hint={experienceMonthsHint(form.experienceOverride)}
                  >
                    <TextInput
                      id={FIELD_IDS.experienceOverride}
                      value={form.experienceOverride}
                      onUpdate={(value) => updateField('experienceOverride', value)}
                      disabled={savingOrReadOnly}
                      validationState={experienceError ? 'invalid' : undefined}
                      controlProps={{
                        inputMode: 'numeric',
                        autoComplete: 'off',
                        'aria-invalid': experienceError ? true : undefined,
                        'aria-describedby': experienceError
                          ? `${FIELD_IDS.experienceOverride}-error`
                          : `${FIELD_IDS.experienceOverride}-hint`,
                      }}
                      qa="sick-leave-experience-override"
                    />
                  </PayrollField>
                  <span className={styles.hint}>
                    Если ручные поля пусты, используются начисления за расчётные годы и страховой
                    стаж из профиля сотрудника.
                  </span>
                </div>
              ) : null}
            </section>

            <section
              id="sick-leave-section-calc"
              className={styles.sectionCard}
              aria-labelledby="sick-leave-calc-title"
            >
              <h2 id="sick-leave-calc-title" className={styles.sectionTitle}>
                Расчёт
              </h2>
              <p className={styles.sectionHint}>
                Предварительный расчёт ничего не сохраняет: проверьте суммы, затем сохраните черновик.
                Для расчёта нужны сотрудник, номер, причина, даты и действующая политика ФОТ.
              </p>
              <div className={styles.calcActions}>
                <PayrollDisabledHint disabled={previewDisabled} reason={previewDisabledReason}>
                  <Button
                    view="outlined"
                    onClick={() => void handlePreview()}
                    loading={previewing}
                    disabled={previewDisabled}
                    qa="sick-leave-preview-button"
                  >
                    Рассчитать предварительно
                  </Button>
                </PayrollDisabledHint>
                <span className={styles.calcHint}>
                  Результат появится в блоке «Сводка расчёта».
                </span>
              </div>

              {previewing ? (
                <div
                  className={styles.progress}
                  role="status"
                  aria-live="polite"
                  data-qa="sick-leave-preview-loading"
                >
                  <span className={styles.progressLabel}>Рассчитываем больничный…</span>
                  <div
                    className={styles.progressTrack}
                    role="progressbar"
                    aria-label="Расчёт больничного"
                    aria-valuetext="Расчёт выполняется"
                  >
                    <span className={styles.progressBar} />
                  </div>
                </div>
              ) : null}

              {previewError ? (
                <PayrollNotice tone="danger" role="alert" qa="sick-leave-preview-error">
                  <div className={styles.previewError}>
                    <span>{previewError}</span>
                    <Button
                      view="outlined"
                      size="s"
                      onClick={() => void handlePreview()}
                      disabled={!validation.valid || previewing || readOnly}
                      qa="sick-leave-preview-retry"
                    >
                      Повторить
                    </Button>
                  </div>
                </PayrollNotice>
              ) : null}
            </section>
          </div>

          <aside
            className={styles.sidebar}
            aria-labelledby="sick-leave-summary-title"
            data-qa="sick-leave-sidebar"
          >
            <div className={styles.sidebarInner}>
              <div className={styles.sidebarHeader}>
                <h2 id="sick-leave-summary-title" className={styles.sidebarTitle}>
                  Сводка расчёта
                </h2>
                {isEdit && sickLeave ? (
                  <PayrollBadge tone={STATUS_TONE[sickLeave.status] ?? 'neutral'}>
                    {sickLeave.statusLabel}
                  </PayrollBadge>
                ) : (
                  <PayrollBadge tone="info">Предварительно</PayrollBadge>
                )}
              </div>
              {previewing && result === null ? (
                <SickLeaveResultSkeleton />
              ) : result ? (
                <>
                  {previewing ? (
                    <div className={styles.updating} role="status">
                      Обновляем расчёт…
                    </div>
                  ) : null}
                  <SickLeaveResultView result={result} stale={stale} />
                </>
              ) : (
                <PayrollEmptyState
                  title="Расчёт ещё не выполнен"
                  description="Укажите сотрудника, номер, даты и причину, затем нажмите «Рассчитать предварительно». Нужны данные для расчёта среднего заработка за два года, МРОТ-минимума, процента по стажу и распределения дней между работодателем и СФР."
                  qa="sick-leave-preview-empty"
                />
              )}
            </div>
          </aside>
        </div>

        <div
          className={styles.actionBar}
          role="group"
          aria-label="Действия с больничным"
          data-qa="sick-leave-action-bar"
        >
          <div className={styles.actionBarLeft}>
            {dirty && !readOnly ? (
              <PayrollBadge tone="warning">Есть несохранённые изменения</PayrollBadge>
            ) : (
              <span className={styles.actionBarHint}>
                {readOnly ? 'Режим только чтения' : 'Поля со звёздочкой обязательны'}
              </span>
            )}
          </div>
          <div className={styles.actionBarActions}>
            <Button
              view="outlined"
              onClick={() => requestLeave('list')}
              disabled={saving}
              qa="sick-leave-cancel"
            >
              Отмена
            </Button>
            <PayrollDisabledHint disabled={saveDisabled} reason={saveDisabledReason}>
              <Button
                view="action"
                type="submit"
                loading={saving}
                disabled={saveDisabled}
                qa="sick-leave-submit"
              >
                Сохранить
              </Button>
            </PayrollDisabledHint>
          </div>
        </div>
      </form>

      <ConfirmDialog
        open={confirmLeaveOpen}
        title="Выйти без сохранения?"
        message="Изменения в больничном не сохранены. Если выйти сейчас, они будут потеряны."
        confirmLabel="Выйти без сохранения"
        cancelLabel="Остаться"
        loading={false}
        onConfirm={confirmLeave}
        onClose={closeConfirmLeave}
      />
    </div>
  );
}
