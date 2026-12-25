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

import { useEffect, useMemo } from 'react';
import { useForm } from 'react-hook-form';
import { standardSchemaResolver } from '@hookform/resolvers/standard-schema';
import { z } from 'zod';
import { Button, Checkbox, Select, TextInput } from '@gravity-ui/uikit';
import { Dialog } from '@/finik/shared/ui/app-dialog';
import { Plus, TrashBin } from '@gravity-ui/icons';
import { ApiError } from '../../../shared/api/http-client';
import { applyServerErrors, errorToMessage } from '../../../shared/lib/form';
import { parseRublesInput } from '../../../shared/lib/money';
import { notifyError, notifySuccess } from '../../../shared/lib/toasts';
import type {
  CreateNotificationRulePayload,
  NotificationChannel,
  NotificationConditionValue,
  NotificationEvent,
  NotificationRule,
} from '../../../entities/notification';
import {
  useCreateNotificationRuleMutation,
  useUpdateNotificationRuleMutation,
} from '../api/notifications-api';
import styles from './notification-rule-form-modal.module.css';

const EVENT_LABEL: Record<NotificationEvent, string> = {
  'budget.threshold': 'Бюджет: превышен порог расхода',
  'invoice.overdue': 'Счёт: просрочен',
  'balance.low': 'Кошелёк: низкий остаток',
  'scheduled.due': 'Плановый платёж: просрочен',
  'contract.expiring': 'Договор: скоро истекает',
  'employee.document_expiring': 'Сотрудник: истекает документ',
  'employee.contract_expiring': 'Сотрудник: истекает договор',
  'employee.probation_ending': 'Сотрудник: конец испытательного срока',
  'employee.birthday': 'Сотрудник: день рождения',
};

/** Подстановки, доступные в шаблоне темы (`{key}` из контекста события). */
const EVENT_PLACEHOLDERS: Record<NotificationEvent, string[]> = {
  'budget.threshold': ['budgetName', 'budgetId', 'categoryId', 'percent', 'thresholdPercent', 'limit', 'spent'],
  'invoice.overdue': [
    'invoiceNumber',
    'invoiceId',
    'kind',
    'status',
    'dueAt',
    'amount',
    'outstanding',
    'currency',
    'counterpartyName',
  ],
  'balance.low': ['walletName', 'walletId', 'balance', 'currency'],
  'scheduled.due': ['description', 'paymentId', 'direction', 'amount', 'outstanding', 'dueAt', 'currency'],
  'contract.expiring': ['contractNumber', 'contractId', 'subject', 'validTo', 'daysLeft', 'amount', 'currency'],
  'employee.document_expiring': ['employeeName', 'employeeId', 'date', 'title', 'documentNumber', 'kindName'],
  'employee.contract_expiring': ['employeeName', 'employeeId', 'date', 'title', 'contractNumber', 'contractTypeLabel'],
  'employee.probation_ending': ['employeeName', 'employeeId', 'date', 'title'],
  'employee.birthday': ['employeeName', 'employeeId', 'date', 'title', 'age'],
};

/** Порог, который уместен для события (числом, а не точным совпадением). */
type ThresholdKind = 'percentAtLeast' | 'balanceBelow' | 'daysLeftBelow';

const EVENT_THRESHOLD: Partial<Record<NotificationEvent, { key: ThresholdKind; label: string; hint: string }>> = {
  'budget.threshold': {
    key: 'percentAtLeast',
    label: 'Порог расхода, %',
    hint: 'уведомлять, когда израсходовано не меньше указанного процента лимита',
  },
  'balance.low': {
    key: 'balanceBelow',
    label: 'Порог остатка',
    hint: 'уведомлять, когда остаток кошелька ниже указанной суммы',
  },
  'contract.expiring': {
    key: 'daysLeftBelow',
    label: 'Дней до окончания',
    hint: 'уведомлять, когда до даты окончания договора меньше указанного числа дней',
  },
};

const CHANNEL_LABEL: Record<NotificationChannel, string> = {
  in_app: 'В приложении (in_app)',
  email: 'Email',
  telegram: 'Telegram',
  webhook: 'Webhook',
};

const CHANNEL_HINT: Record<NotificationChannel, string> = {
  in_app: 'Без адресатов: уведомление увидят все пользователи',
  email: 'Список адресов через запятую',
  telegram: 'Список chat id через запятую',
  webhook: 'Список URL через запятую',
};

/** Служебные пороги: в форме они отдельные поля, а не «точные» условия. */
const EVENT_THRESHOLD_KEYS = ['percentAtLeast', 'balanceBelow', 'daysLeftBelow'] as const;

/** Строка «ключ → значение» для точных условий отбора. */
interface ConditionRow {
  key: string;
  value: string;
}

const schema = z.object({
  name: z.string().min(1, 'Укажите название').max(128, 'Не больше 128 символов'),
  event: z.enum([
    'budget.threshold',
    'invoice.overdue',
    'balance.low',
    'scheduled.due',
    'contract.expiring',
    'employee.document_expiring',
    'employee.contract_expiring',
    'employee.probation_ending',
    'employee.birthday',
  ]),
  channel: z.enum(['in_app', 'email', 'telegram', 'webhook']),
  threshold: z.string(),
  throttleHours: z.string(),
  recipients: z.string().max(2000, 'Не больше 2000 символов'),
  subject: z.string().max(255, 'Не больше 255 символов'),
  isActive: z.boolean(),
  conditions: z.array(z.object({ key: z.string(), value: z.string() })),
});

type RuleFormValues = z.infer<typeof schema>;

const EMPTY_VALUES: RuleFormValues = {
  name: '',
  event: 'budget.threshold',
  channel: 'in_app',
  threshold: '',
  throttleHours: '24',
  recipients: '',
  subject: '',
  isActive: true,
  conditions: [],
};

function thresholdValue(conditions: Record<string, NotificationConditionValue>, key: ThresholdKind): string {
  const value = conditions[key];
  if (typeof value !== 'number') return '';
  return key === 'balanceBelow' ? (value / 100).toFixed(2).replace('.', ',') : String(value);
}

/** Точные условия — всё, кроме служебных порогов и троттлинга. */
function exactRows(conditions: Record<string, NotificationConditionValue>): ConditionRow[] {
  return Object.entries(conditions)
    .filter(([key]) => key !== 'throttleHours' && !(EVENT_THRESHOLD_KEYS as readonly string[]).includes(key))
    .map(([key, value]) => ({ key, value: value === null ? '' : String(value) }));
}

function fromRule(rule: NotificationRule): RuleFormValues {
  const threshold = EVENT_THRESHOLD[rule.event];
  return {
    name: rule.name,
    event: rule.event,
    channel: rule.channel,
    threshold: threshold ? thresholdValue(rule.conditions, threshold.key) : '',
    throttleHours:
      typeof rule.conditions.throttleHours === 'number' ? String(rule.conditions.throttleHours) : '24',
    recipients: rule.recipients.join(', '),
    subject: rule.subject ?? '',
    isActive: rule.isActive,
    conditions: exactRows(rule.conditions),
  };
}

/** Разбор значения ячейки условия: `true`/`false` → bool, цифра → число, иначе строка. */
function parseConditionValue(raw: string): NotificationConditionValue {
  const value = raw.trim();
  if (value === '') return '';
  if (value === 'true') return true;
  if (value === 'false') return false;
  if (/^-?\d+$/.test(value)) return Number(value);
  return value;
}

export function NotificationRuleFormModal({
  open,
  mode,
  rule,
  onClose,
}: {
  open: boolean;
  mode: 'create' | 'edit';
  rule: NotificationRule | null;
  onClose: () => void;
}) {
  const isEdit = mode === 'edit';
  const createMutation = useCreateNotificationRuleMutation();
  const updateMutation = useUpdateNotificationRuleMutation();

  const form = useForm<RuleFormValues>({
    resolver: standardSchemaResolver(schema),
    defaultValues: EMPTY_VALUES,
  });

  useEffect(() => {
    if (open) {
      form.reset(isEdit && rule ? fromRule(rule) : EMPTY_VALUES);
    }
  }, [open, isEdit, rule, form]);

  // eslint-disable-next-line react-hooks/incompatible-library -- RHF watch() drives controlled Gravity inputs; useWatch migration is tracked separately.
  const event = form.watch('event');
  const channel = form.watch('channel');
  const thresholdMeta = EVENT_THRESHOLD[event];
  const conditions = form.watch('conditions');

  const eventOptions = useMemo(
    () =>
      (Object.keys(EVENT_LABEL) as NotificationEvent[]).map((value) => ({
        value,
        content: EVENT_LABEL[value],
      })),
    [],
  );

  const channelOptions = useMemo(
    () =>
      (Object.keys(CHANNEL_LABEL) as NotificationChannel[]).map((value) => ({
        value,
        content: CHANNEL_LABEL[value],
      })),
    [],
  );

  const submit = form.handleSubmit(async (values) => {
    const payload = buildPayload(values, thresholdMeta?.key);
    if ('error' in payload) {
      form.setError(payload.error.field, { type: 'manual', message: payload.error.message });
      return;
    }

    const options = {
      onSuccess: () => {
        notifySuccess(isEdit ? 'Правило сохранено' : 'Правило создано', payload.name);
        onClose();
      },
      onError: (error: unknown) => {
        if (error instanceof ApiError) {
          applyServerErrors(error, form.setError);
        }
        notifyError(isEdit ? 'Не удалось сохранить правило' : 'Не удалось создать правило', errorToMessage(error));
      },
    };

    if (isEdit && rule) {
      updateMutation.mutate({ id: rule.id, payload: payload.body }, options);
    } else {
      createMutation.mutate(payload.body, options);
    }
  });

  const submitting = createMutation.isPending || updateMutation.isPending;

  return (
    <Dialog open={open} onClose={onClose} qa="notification-rule-modal">
      <Dialog.Header caption={isEdit ? 'Изменить правило' : 'Новое правило уведомлений'} />
      <Dialog.Body>
        <form className={styles.form}>
          <TextInput
            label="Название"
            placeholder="Например: Контроль бюджета «Реклама»"
            value={form.watch('name')}
            onUpdate={(value) => form.setValue('name', value, { shouldValidate: true })}
            validationState={form.formState.errors.name ? 'invalid' : undefined}
            errorMessage={form.formState.errors.name?.message}
            qa="notification-rule-name-input"
          />
          <div className={styles.row}>
            <div className={styles.field}>
              <Select
                label="Событие"
                options={eventOptions}
                value={[event]}
                onUpdate={(value) =>
                  form.setValue('event', (value[0] ?? 'budget.threshold') as NotificationEvent, {
                    shouldValidate: true,
                  })
                }
                qa="notification-rule-event-select"
              />
            </div>
            <div className={styles.field}>
              <Select
                label="Канал"
                options={channelOptions}
                value={[channel]}
                onUpdate={(value) =>
                  form.setValue('channel', (value[0] ?? 'in_app') as NotificationChannel, {
                    shouldValidate: true,
                  })
                }
                qa="notification-rule-channel-select"
              />
            </div>
          </div>
          {thresholdMeta ? (
            <TextInput
              label={thresholdMeta.label}
              placeholder={thresholdMeta.hint}
              value={form.watch('threshold')}
              onUpdate={(value) => form.setValue('threshold', value, { shouldValidate: true })}
              validationState={form.formState.errors.threshold ? 'invalid' : undefined}
              errorMessage={form.formState.errors.threshold?.message}
              controlProps={
                thresholdMeta.key === 'balanceBelow'
                  ? { inputMode: 'decimal' }
                  : { inputMode: 'numeric' }
              }
              qa="notification-rule-threshold-input"
            />
          ) : null}
          <TextInput
            label="Повтор не чаще чем раз в (часов)"
            placeholder="24 — троттлинг по умолчанию, 0 — без ограничения"
            value={form.watch('throttleHours')}
            onUpdate={(value) => form.setValue('throttleHours', value, { shouldValidate: true })}
            validationState={form.formState.errors.throttleHours ? 'invalid' : undefined}
            errorMessage={form.formState.errors.throttleHours?.message}
            controlProps={{ inputMode: 'numeric' }}
            qa="notification-rule-throttle-input"
          />
          <TextInput
            label="Тема уведомления"
            placeholder={
              EVENT_PLACEHOLDERS[event].length > 0
                ? `Подстановки: ${EVENT_PLACEHOLDERS[event].map((key) => `{${key}}`).join(', ')}`
                : 'Без подстановок'
            }
            value={form.watch('subject')}
            onUpdate={(value) => form.setValue('subject', value, { shouldValidate: true })}
            validationState={form.formState.errors.subject ? 'invalid' : undefined}
            errorMessage={form.formState.errors.subject?.message}
            qa="notification-rule-subject-input"
          />
          {channel === 'in_app' ? (
            <p className={styles.hint}>{CHANNEL_HINT.in_app}</p>
          ) : (
            <TextInput
              label="Получатели"
              placeholder={CHANNEL_HINT[channel]}
              value={form.watch('recipients')}
              onUpdate={(value) => form.setValue('recipients', value, { shouldValidate: true })}
              validationState={form.formState.errors.recipients ? 'invalid' : undefined}
              errorMessage={form.formState.errors.recipients?.message}
              qa="notification-rule-recipients-input"
            />
          )}

          <div className={styles.conditions}>
            <div className={styles.conditionsHeader}>
              <span className={styles.conditionsTitle}>Дополнительные условия отбора</span>
              <Button
                size="s"
                view="outlined"
                onClick={() =>
                  form.setValue('conditions', [...conditions, { key: '', value: '' }], {
                    shouldValidate: true,
                  })
                }
                qa="notification-rule-add-condition"
              >
                <Plus width={16} height={16} aria-hidden />
                Добавить
              </Button>
            </div>
            {conditions.length === 0 ? (
              <p className={styles.hint}>
                Без дополнительных условий правило срабатывает на любое событие выбранного типа.
              </p>
            ) : (
              conditions.map((row, index) => (
                <div className={styles.conditionRow} key={index}>
                  <TextInput
                    placeholder="budgetId"
                    value={row.key}
                    onUpdate={(value) => {
                      const next = [...conditions];
                      next[index] = { ...next[index], key: value };
                      form.setValue('conditions', next, { shouldValidate: true });
                    }}
                    qa={`notification-rule-condition-key-${index}`}
                  />
                  <TextInput
                    placeholder="значение"
                    value={row.value}
                    onUpdate={(value) => {
                      const next = [...conditions];
                      next[index] = { ...next[index], value };
                      form.setValue('conditions', next, { shouldValidate: true });
                    }}
                    qa={`notification-rule-condition-value-${index}`}
                  />
                  <Button
                    view="flat"
                    size="s"
                    aria-label="Удалить условие"
                    onClick={() =>
                      form.setValue(
                        'conditions',
                        conditions.filter((_, i) => i !== index),
                        { shouldValidate: true },
                      )
                    }
                    qa={`notification-rule-remove-condition-${index}`}
                  >
                    <TrashBin width={16} height={16} aria-hidden />
                  </Button>
                </div>
              ))
            )}
          </div>

          <Checkbox
            checked={form.watch('isActive')}
            onUpdate={(value) => form.setValue('isActive', value)}
            content="Правило активно"
            qa="notification-rule-active-checkbox"
          />
        </form>
      </Dialog.Body>
      <Dialog.Footer
        onClickButtonApply={() => void submit()}
        onClickButtonCancel={onClose}
        textButtonApply={isEdit ? 'Сохранить' : 'Создать'}
        textButtonCancel="Отмена"
        loading={submitting}
        propsButtonApply={{ view: 'action' }}
      />
    </Dialog>
  );
}

type BuildResult =
  | { name: string; body: CreateNotificationRulePayload }
  | { error: { field: 'threshold' | 'throttleHours' | 'recipients'; message: string } };

/** Собирает тело запроса из формы: условия + порог + троттлинг + получатели. */
function buildPayload(values: RuleFormValues, thresholdKey?: ThresholdKind): BuildResult {
  const conditions: Record<string, NotificationConditionValue> = {};
  for (const row of values.conditions) {
    const key = row.key.trim();
    if (key === '') continue;
    conditions[key] = parseConditionValue(row.value);
  }

  if (thresholdKey) {
    const raw = values.threshold.trim();
    if (raw !== '') {
      if (thresholdKey === 'balanceBelow') {
        const kopecks = parseRublesInput(raw);
        if (kopecks === null) {
          return { error: { field: 'threshold', message: 'Введите корректную сумму в рублях' } };
        }
        conditions[thresholdKey] = kopecks;
      } else {
        const value = Number(raw.replace(',', '.'));
        if (!Number.isInteger(value) || value < 0) {
          return { error: { field: 'threshold', message: 'Значение — целое число ≥ 0' } };
        }
        conditions[thresholdKey] = value;
      }
    }
  }

  const throttleRaw = values.throttleHours.trim();
  if (throttleRaw !== '') {
    const throttle = Number(throttleRaw);
    if (!Number.isInteger(throttle) || throttle < 0) {
      return { error: { field: 'throttleHours', message: 'Интервал — целое число ≥ 0' } };
    }
    conditions.throttleHours = throttle;
  }

  const body: CreateNotificationRulePayload = {
    name: values.name.trim(),
    event: values.event,
    channel: values.channel,
    conditions,
    isActive: values.isActive,
  };

  if (values.channel === 'in_app') {
    // у in_app адресатов нет — правило адресуется всем пользователям
    body.recipients = [];
  } else {
    const recipients = values.recipients
      .split(/[\n,;]/)
      .map((item) => item.trim())
      .filter((item) => item !== '');
    if (recipients.length === 0) {
      return { error: { field: 'recipients', message: 'Укажите хотя бы одного получателя' } };
    }
    body.recipients = recipients;
  }

  const subject = values.subject.trim();
  body.subject = subject === '' ? null : subject;

  return { name: body.name, body };
}
