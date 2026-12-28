'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useId, useMemo, useState } from 'react';
import {
  Alert,
  Button,
  Checkbox,
  Icon,
  NumberInput,
  Select,
  Text,
  TextArea,
  TextInput,
} from '@gravity-ui/uikit';
import { DatePicker } from '@gravity-ui/date-components';
import { dateTime, isValid as isDateTimeValid } from '@gravity-ui/date-utils';
import type { DateTime } from '@gravity-ui/date-utils';
import { Xmark } from '@gravity-ui/icons';
import { AppDrawer as Drawer } from '@/finik/shared/ui/app-dialog';
import { ConfirmDialog } from '@/finik/shared/ui';
import type { TaxProfile, TaxProfilePayload } from '../../../entities/tax-profile';
import { useLegalEntitiesQuery } from '../../legal-entity/api/legal-entity-api';
import { useCreateTaxProfileMutation, useUpdateTaxProfileMutation } from '../api/tax-api';
import { TAX_REGIME_LABELS } from './tax-labels';
import { notifyError, notifySuccess } from '../../../shared/lib/toasts';
import { toApiDate } from '../../../shared/lib/date';
import { errorToMessage } from '../../../shared/lib/form';
import styles from './tax-profile-form-drawer.module.css';

const REGIME_OPTIONS = Object.entries(TAX_REGIME_LABELS).map(([value, content]) => ({ value, content }));

function parseIsoDate(value: string | null): DateTime | null {
  if (!value) return null;
  const parsed = dateTime({ input: value.slice(0, 10), format: 'YYYY-MM-DD' });
  return isDateTimeValid(parsed) ? parsed : null;
}

function formatIsoDate(value: DateTime | null): string | null {
  return value && isDateTimeValid(value) ? toApiDate(value) : null;
}

export interface TaxProfileFormDrawerProps {
  open: boolean;
  profile: TaxProfile | null;
  onClose: () => void;
  onSaved?: (profile: TaxProfile, created: boolean) => void;
}

export function TaxProfileFormDrawer({ open, profile, onClose, onSaved }: TaxProfileFormDrawerProps) {
  const titleId = useId();
  const isEdit = profile !== null;
  const createMutation = useCreateTaxProfileMutation();
  const updateMutation = useUpdateTaxProfileMutation();
  const legalEntitiesQuery = useLegalEntitiesQuery(
    { search: '', status: null, page: 1, perPage: 200 },
    { enabled: open },
  );
  const [name, setName] = useState(profile?.name ?? '');
  const [regime, setRegime] = useState(profile?.regime ?? 'usn_income');
  const [rate, setRate] = useState<number | null>(profile?.rate ?? 6);
  const [region, setRegion] = useState(profile?.region ?? '');
  const [legalEntityId, setLegalEntityId] = useState(profile?.legalEntityId ? String(profile.legalEntityId) : 'none');
  const [periodStart, setPeriodStart] = useState<DateTime | null>(parseIsoDate(profile?.periodStart ?? null));
  const [periodEnd, setPeriodEnd] = useState<DateTime | null>(parseIsoDate(profile?.periodEnd ?? null));
  const [isActive, setIsActive] = useState(profile?.isActive ?? true);
  const [note, setNote] = useState(profile?.note ?? '');
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [formError, setFormError] = useState<string | null>(null);
  const [confirmOpen, setConfirmOpen] = useState(false);
  const [pendingPayload, setPendingPayload] = useState<TaxProfilePayload | null>(null);

  const legalEntityOptions = useMemo(
    () => [
      { value: 'none', content: 'Глобальный профиль (все юрлица)' },
      ...(legalEntitiesQuery.data?.items ?? []).map((entity) => ({
        value: String(entity.id),
        content: entity.name,
      })),
    ],
    [legalEntitiesQuery.data?.items],
  );

  const pending = createMutation.isPending || updateMutation.isPending;
  const isArchived = profile?.archivedAt != null;

  const validate = (): { payload: TaxProfilePayload } | null => {
    const nextErrors: Record<string, string> = {};
    const trimmedName = name.trim();
    if (trimmedName === '') nextErrors.name = 'Укажите название профиля';
    if (trimmedName.length > 255) nextErrors.name = 'Не больше 255 символов';
    if (rate === null || !Number.isFinite(rate)) nextErrors.rate = 'Укажите ставку налога';
    else if (!Number.isInteger(rate)) nextErrors.rate = 'Ставка должна быть целым числом';
    else if (rate < 0 || rate > 100) nextErrors.rate = 'Ставка должна быть от 0 до 100';
    if (periodStart && periodEnd && periodStart.valueOf() > periodEnd.valueOf()) {
      nextErrors.period = 'Дата начала не может быть позже даты окончания';
    }
    if (region.trim().length > 20) nextErrors.region = 'Не больше 20 символов';
    if (note.trim().length > 5000) nextErrors.note = 'Не больше 5000 символов';
    setErrors(nextErrors);
    if (Object.keys(nextErrors).length > 0) {
      setFormError('Проверьте заполнение полей формы.');
      return null;
    }
    const payload: TaxProfilePayload = {
      name: trimmedName,
      regime,
      rate: rate as number,
      region: region.trim() === '' ? null : region.trim(),
      legalEntityId: legalEntityId === 'none' ? null : Number(legalEntityId),
      isActive: isArchived ? false : isActive,
      periodStart: formatIsoDate(periodStart),
      periodEnd: formatIsoDate(periodEnd),
      note: note.trim() === '' ? null : note.trim(),
    };
    return { payload };
  };

  const criticalChanged = (payload: TaxProfilePayload): boolean => {
    if (!profile) return false;
    return (
      profile.regime !== payload.regime ||
      profile.rate !== payload.rate ||
      (profile.periodStart ?? null) !== (payload.periodStart ?? null) ||
      (profile.periodEnd ?? null) !== (payload.periodEnd ?? null)
    );
  };

  const save = async (payload: TaxProfilePayload) => {
    setFormError(null);
    try {
      const saved = isEdit && profile
        ? await updateMutation.mutateAsync({ id: profile.id, payload })
        : await createMutation.mutateAsync(payload);
      notifySuccess(isEdit ? 'Профиль сохранён' : 'Профиль создан', saved.name ?? saved.regime);
      onSaved?.(saved, !isEdit);
      onClose();
    } catch (error) {
      const message = errorToMessage(error);
      setFormError(message);
      notifyError('Не удалось сохранить профиль', message);
    }
  };

  const submit = () => {
    const result = validate();
    if (!result) return;
    if (isEdit && criticalChanged(result.payload)) {
      setPendingPayload(result.payload);
      setConfirmOpen(true);
      return;
    }
    void save(result.payload);
  };

  return (
    <>
      <Drawer
        open={open}
        onOpenChange={(nextOpen) => {
          if (!nextOpen && !pending) onClose();
        }}
        placement="right"
        size={560}
        contentOverflow="visible"
        contentClassName={styles.drawerPanel}
        className={styles.drawerRoot}
        aria-labelledby={titleId}
        qa="tax-profile-drawer"
      >
        <div className={styles.inner}>
          <header className={styles.header}>
            <div className={styles.titleWrap}>
              <Text id={titleId} as="h2" variant="subheader-2">
                {isEdit ? 'Редактировать налоговый профиль' : 'Новый налоговый профиль'}
              </Text>
              <Text color="secondary" variant="caption-1">
                Режим и ставка используются при расчёте налогов и формировании календаря.
              </Text>
            </div>
            <Button
              view="flat"
              size="m"
              aria-label="Закрыть форму профиля"
              disabled={pending}
              onClick={onClose}
              qa="tax-profile-close"
            >
              <Icon data={Xmark} size={16} />
            </Button>
          </header>

          <form
            className={styles.form}
            noValidate
            onSubmit={(event) => {
              event.preventDefault();
              submit();
            }}
          >
            <div className={styles.body}>
              {isEdit && profile ? (
                <Alert
                  theme="warning"
                  view="filled"
                  message="Изменение режима, ставки или периода может потребовать пересчёта правил и налоговых обязательств. Уже сформированные обязательства автоматически не удаляются."
                />
              ) : null}
              {isArchived ? (
                <Alert
                  theme="info"
                  view="filled"
                  message="Профиль находится в архиве. Восстановите его в списке, чтобы снова активировать или генерировать правила."
                />
              ) : null}
              {formError ? (
                <Alert theme="danger" view="filled" message={formError} qa="tax-profile-form-error" />
              ) : null}

              <TextInput
                label="Название"
                placeholder="Например, УСН основная"
                value={name}
                onUpdate={(value) => {
                  setName(value);
                  if (errors.name) setErrors((prev) => ({ ...prev, name: '' }));
                }}
                validationState={errors.name ? 'invalid' : undefined}
                errorMessage={errors.name}
                qa="tax-profile-name"
                autoFocus
              />

              <div className={styles.grid}>
                <Select
                  label="Налоговый режим"
                  width="max"
                  value={[regime]}
                  options={REGIME_OPTIONS}
                  onUpdate={(values) => setRegime(values[0] ?? 'usn_income')}
                  qa="tax-profile-regime"
                />
                <NumberInput
                  label="Ставка налога, %"
                  value={rate}
                  onUpdate={(value) => {
                    setRate(value);
                    if (errors.rate) setErrors((prev) => ({ ...prev, rate: '' }));
                  }}
                  min={0}
                  max={100}
                  step={1}
                  allowDecimal={false}
                  validationState={errors.rate ? 'invalid' : undefined}
                  errorMessage={errors.rate}
                  qa="tax-profile-rate"
                />
              </div>
              <Text color="secondary" variant="caption-1">
                0% допустим для операций, не облагаемых НДС. Отдельная ставка НДС задаётся в «Настройки → Системные».
              </Text>

              <Select
                label="Юрлицо / организация"
                width="max"
                filterable
                value={[legalEntityId]}
                options={legalEntityOptions}
                onUpdate={(values) => setLegalEntityId(values[0] ?? 'none')}
                qa="tax-profile-legal-entity"
              />

              <TextInput
                label="Регион"
                placeholder="Необязательно, например 77"
                value={region}
                onUpdate={setRegion}
                validationState={errors.region ? 'invalid' : undefined}
                errorMessage={errors.region}
                qa="tax-profile-region"
              />

              <div className={styles.grid}>
                <div className={styles.dateField}>
                  <Text variant="caption-1" color="secondary">Период действия: с</Text>
                  <span data-qa="tax-profile-period-start">
                    <DatePicker
                      format="DD.MM.YYYY"
                      value={periodStart}
                      onUpdate={(value) => {
                        setPeriodStart(value);
                        if (errors.period) setErrors((prev) => ({ ...prev, period: '' }));
                      }}
                    />
                  </span>
                </div>
                <div className={styles.dateField}>
                  <Text variant="caption-1" color="secondary">по</Text>
                  <span data-qa="tax-profile-period-end">
                    <DatePicker
                      format="DD.MM.YYYY"
                      value={periodEnd}
                      onUpdate={(value) => {
                        setPeriodEnd(value);
                        if (errors.period) setErrors((prev) => ({ ...prev, period: '' }));
                      }}
                    />
                  </span>
                </div>
              </div>
              {errors.period ? (
                <Text color="danger" variant="caption-1" role="alert">{errors.period}</Text>
              ) : null}

              <div className={styles.dateField}>
                <Text variant="caption-1" color="secondary">Примечание</Text>
                <TextArea
                  placeholder="Необязательное пояснение к профилю"
                  minRows={3}
                  value={note}
                  onUpdate={setNote}
                  validationState={errors.note ? 'invalid' : undefined}
                  errorMessage={errors.note}
                  aria-label="Примечание к профилю"
                  qa="tax-profile-note"
                />
              </div>

              <Checkbox
                checked={isActive && !isArchived}
                disabled={isArchived}
                onUpdate={setIsActive}
                content="Профиль активен"
                qa="tax-profile-active"
              />
            </div>

            <footer className={styles.footer}>
              <Button view="outlined" size="m" disabled={pending} onClick={onClose} qa="tax-profile-cancel">
                Отмена
              </Button>
              <Button view="action" size="m" type="submit" loading={pending} qa="tax-profile-submit">
                {isEdit ? 'Сохранить' : 'Создать'}
              </Button>
            </footer>
          </form>
        </div>
      </Drawer>

      <ConfirmDialog
        open={confirmOpen}
        title="Сохранить изменения профиля?"
        message="Режим, ставка или период профиля изменятся. Правила и уже сформированные обязательства не удаляются, но могут потребовать пересчёта."
        confirmLabel="Сохранить"
        loading={pending}
        onConfirm={() => {
          setConfirmOpen(false);
          if (pendingPayload) void save(pendingPayload);
        }}
        onClose={() => {
          setConfirmOpen(false);
          setPendingPayload(null);
        }}
        qa="tax-profile-save-confirm"
      />
    </>
  );
}
