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

import { Button, Label, Select, Text } from '@gravity-ui/uikit';
import { Dialog } from '@/finik/shared/ui/app-dialog';
import { useState, type ReactNode } from 'react';
import { formatKopecks } from '../../../shared/lib/money';
import { formatDateRu } from '../../../shared/lib/date';
import { useModuleEnabled } from '../../modules/ui/module-gate';
import { TRAFFIC_LIGHT_LABELS } from './traffic-light-badge';
import { notifySuccess, notifyError } from '../../../shared/lib/toasts';
import type {
  PaymentRequestDetail,
  PaymentRequestApproval,
  PaymentSubmission,
  PaymentSubmissionChannel,
} from '../../../entities/payment-request';
import {
  PAYMENT_REQUEST_STATUS_THEMES,
  PAYMENT_SUBMISSION_STATUS_LABELS,
  PAYMENT_SUBMISSION_STATUS_THEMES,
  PAYMENT_SUBMISSION_CHANNEL_LABELS,
} from '../../../entities/payment-request';
import {
  useBankStatusQuery,
  useBankSubmitMutation,
  useBankUnsubmitMutation,
  useDownloadPaymentExportMutation,
} from '../api/payment-request-api';
import styles from './payment-request-detail-modal.module.css';

function hasValue(value: ReactNode): boolean {
  return value !== null && value !== undefined && value !== '' && value !== '—';
}

/** API может отдавать дату как `Y-m-d H:i:s` или как ISO-строку с `T` и таймзоной. */
function formatDateTime(value: string | null): string | null {
  if (value === null || value === '') return null;

  const [datePart, timePart = ''] = value.replace('T', ' ').split(' ');
  const formattedDate = formatDateRu(datePart);
  const formattedTime = timePart.slice(0, 5);

  return formattedTime ? `${formattedDate} ${formattedTime}` : formattedDate;
}

function Field({ label, value }: { label: string; value: ReactNode }) {
  if (!hasValue(value)) return null;

  return (
    <div className={styles.field}>
      <Text variant="caption-2" color="secondary" className={styles.fieldLabel}>
        {label}
      </Text>
      <Text variant="body-2" className={styles.fieldValue}>
        {value}
      </Text>
    </div>
  );
}

function Section({
  title,
  children,
  qa,
}: {
  title: string;
  children: ReactNode;
  qa?: string;
}) {
  return (
    <section className={styles.section} data-qa={qa}>
      <Text variant="subheader-2" as="h2" className={styles.sectionTitle}>
        {title}
      </Text>
      {children}
    </section>
  );
}

const APPROVAL_STATUS_THEMES: Record<
  PaymentRequestApproval['status'],
  'warning' | 'success' | 'danger'
> = {
  pending: 'warning',
  approved: 'success',
  rejected: 'danger',
};

const APPROVAL_STATUS_LABELS: Record<PaymentRequestApproval['status'], string> = {
  pending: 'Ожидает',
  approved: 'Согласовано',
  rejected: 'Отклонено',
};

const TRAFFIC_LIGHT_THEMES = {
  green: 'success',
  yellow: 'warning',
  red: 'danger',
} as const;

function ApproverName({ approval }: { approval: PaymentRequestApproval }) {
  if (approval.approverName !== null) {
    return `${approval.approverName}${approval.approverEmail ? ` (${approval.approverEmail})` : ''}`;
  }
  return approval.approverEmail ?? `Пользователь ${approval.approverId}`;
}

/** Терминальные статусы: активной передачи нет, можно отправить снова. */
const FINAL_STATUSES: ReadonlyArray<PaymentSubmission['status']> = [
  'executed',
  'rejected',
  'failed',
];

/** Активные и отзываемые: из них можно отозвать передачу. */
const WITHDRAWABLE_ACTIVE: ReadonlyArray<PaymentSubmission['status']> = [
  'pending_signature',
  'sent',
];

const CHANNEL_OPTIONS = (
  Object.entries(PAYMENT_SUBMISSION_CHANNEL_LABELS) as Array<[PaymentSubmissionChannel, string]>
).map(([value, content]) => ({ value, content }));

/**
 * Секция «Передача в банк»: статус последней передачи, выбор канала и
 * действия (отправить / отозвать / скачать выгрузку 1С).
 */
function BankSubmissionSection({ requestId }: { requestId: number }) {
  const [channel, setChannel] = useState<PaymentSubmissionChannel>('file_1c');
  const statusQuery = useBankStatusQuery(requestId);
  const submitMutation = useBankSubmitMutation();
  const unsubmitMutation = useBankUnsubmitMutation();
  const downloadMutation = useDownloadPaymentExportMutation();
  const submission = statusQuery.data ?? null;

  // Активной передачи нет: ещё не отправлялась или последняя терминальная.
  const canSubmit = submission === null || FINAL_STATUSES.includes(submission.status);
  // Отзыв только из активных «отзываемых» статусов (pending_signature/sent).
  const canUnsubmit = submission !== null && WITHDRAWABLE_ACTIVE.includes(submission.status);

  const handleSubmit = () => {
    submitMutation.mutate(
      { id: requestId, channel },
      {
        onSuccess: () => {
          notifySuccess('Заявка передана в банк', PAYMENT_SUBMISSION_CHANNEL_LABELS[channel]);
        },
        onError: (error) => {
          notifyError('Не удалось передать заявку в банк', error.message);
        },
      },
    );
  };

  const handleUnsubmit = () => {
    unsubmitMutation.mutate(requestId, {
      onSuccess: () => {
        notifySuccess('Передача в банк отозвана');
      },
      onError: (error) => {
        notifyError('Не удалось отозвать передачу', error.message);
      },
    });
  };

  return (
    <Section title="Передача в банк" qa="payment-bank-section">
      {statusQuery.isLoading ? (
        <Text variant="body-2" color="secondary">
          Загрузка статуса…
        </Text>
      ) : submission === null ? (
        <Text variant="body-2" color="secondary">
          Заявка ещё не передавалась в банк.
        </Text>
      ) : (
        <div className={styles.fieldGrid}>
          <Field
            label="Статус"
            value={
              <Label
                size="xs"
                theme={PAYMENT_SUBMISSION_STATUS_THEMES[submission.status]}
                qa="payment-bank-status"
              >
                {PAYMENT_SUBMISSION_STATUS_LABELS[submission.status]}
              </Label>
            }
          />
          <Field
            label="Канал"
            value={
              PAYMENT_SUBMISSION_CHANNEL_LABELS[submission.channel] ?? submission.channel
            }
          />
          <Field label="Внешний id" value={submission.externalId} />
          <Field label="Сообщение" value={submission.message} />
          <Field
            label="Создана"
            value={submission.createdAt === null ? null : formatDateTime(submission.createdAt)}
          />
          <Field
            label="Обновлена"
            value={
              submission.updatedAt === null ? null : formatDateTime(submission.updatedAt)
            }
          />
        </div>
      )}

      <div className={styles.bankActions}>
        <Select
          label="Канал"
          width={260}
          value={[channel]}
          options={CHANNEL_OPTIONS}
          onUpdate={(value) => {
            const next = (value[0] ?? 'file_1c') as PaymentSubmissionChannel;
            setChannel(next);
          }}
          qa="payment-bank-channel-select"
        />
        <Button
          view="action"
          disabled={!canSubmit || submitMutation.isPending}
          loading={submitMutation.isPending}
          onClick={handleSubmit}
          qa="payment-bank-submit"
        >
          Отправить в банк
        </Button>
        {canUnsubmit ? (
          <Button
            view="outlined-danger"
            disabled={unsubmitMutation.isPending}
            loading={unsubmitMutation.isPending}
            onClick={handleUnsubmit}
            qa="payment-bank-unsubmit"
          >
            Отозвать
          </Button>
        ) : null}
        {submission !== null && submission.exportId !== null ? (
          <Button
            view="flat"
            loading={downloadMutation.isPending}
            onClick={() => downloadMutation.mutate(submission.exportId as number)}
            qa="payment-bank-export-download"
          >
            Скачать выгрузку 1С
          </Button>
        ) : null}
      </div>
    </Section>
  );
}

/**
 * Детальная карточка заявки: сумма и статус в шапке, реквизиты по смысловым
 * блокам, «бюджетный светофор», передача в банк и шаги согласования.
 */
export function PaymentRequestDetailModal({
  open,
  detail,
  onClose,
}: {
  open: boolean;
  detail: PaymentRequestDetail | null;
  onClose: () => void;
}) {
  const projectEnabled = useModuleEnabled('project');
  const counterpartyEnabled = useModuleEnabled('counterparty');
  const budgetEnabled = useModuleEnabled('budget');
  const paymentExecutionEnabled = useModuleEnabled('payment-execution');
  if (detail === null) return null;

  const relationFields = [
    ...(projectEnabled ? [{ label: 'Проект', value: detail.projectName }] : []),
    ...(budgetEnabled
      ? [{ label: 'Бюджет', value: detail.budgetId === null ? null : `#${detail.budgetId}` }]
      : []),
    ...(counterpartyEnabled ? [{ label: 'Контрагент', value: detail.counterpartyName }] : []),
    { label: 'Кошелёк', value: detail.walletName },
    { label: 'Категория', value: detail.categoryName },
  ].filter((field) => hasValue(field.value));

  const serviceFields = [
    { label: 'Создана', value: formatDateTime(detail.createdAt) },
    {
      label: 'Обновлена',
      value: detail.updatedAt === null ? null : formatDateTime(detail.updatedAt),
    },
    {
      label: 'Решение',
      value: detail.decidedAt === null ? null : formatDateTime(detail.decidedAt),
    },
    {
      label: 'Оплачена',
      value: detail.paidAt === null ? null : formatDateTime(detail.paidAt),
    },
  ].filter((field) => hasValue(field.value));

  return (
    <Dialog
      open={open}
      onClose={onClose}
      maxWidth="m"
      contentOverflow="auto"
      className={styles.dialog}
      qa="payment-request-detail-dialog"
    >
      <Dialog.Header
        caption={
          <div className={styles.header}>
            <div className={styles.headerTop}>
              <Text variant="header-2" className={styles.headerTitle}>
                Заявка {detail.number}
              </Text>
              <Label size="m" theme={PAYMENT_REQUEST_STATUS_THEMES[detail.status]}>
                {detail.statusLabel}
              </Label>
            </div>
            <Text variant="header-1" className={styles.amount}>
              {formatKopecks(detail.amount, detail.currency)}
            </Text>
          </div>
        }
      />

      <Dialog.Body>
        <div className={styles.content}>
          <Section title="Основное">
            <div className={styles.fieldGrid}>
              <Field label="Дата платежа" value={formatDateRu(detail.dueDate)} />
              <Field
                label="Светофор"
                value={
                  detail.trafficLight === null ? null : (
                    <Label size="s" theme={TRAFFIC_LIGHT_THEMES[detail.trafficLight.level]}>
                      {TRAFFIC_LIGHT_LABELS[detail.trafficLight.level]}
                    </Label>
                  )
                }
              />
            </div>
          </Section>

          {detail.description !== null && detail.description.trim() !== '' ? (
            <Section title="Описание">
              <Text variant="body-2" className={styles.description}>
                {detail.description}
              </Text>
            </Section>
          ) : null}

          {relationFields.length > 0 ? (
            <Section title="Связи">
              <div className={styles.fieldGrid}>
                {relationFields.map((field) => (
                  <Field key={field.label} label={field.label} value={field.value} />
                ))}
              </div>
            </Section>
          ) : null}

          {serviceFields.length > 0 ? (
            <Section title="Служебное">
              <div className={styles.fieldGrid}>
                {serviceFields.map((field) => (
                  <Field key={field.label} label={field.label} value={field.value} />
                ))}
              </div>
            </Section>
          ) : null}

          {(detail.status === 'approved' || detail.status === 'paid') && paymentExecutionEnabled ? (
            <BankSubmissionSection requestId={detail.id} />
          ) : null}

          <Section title="Согласование">
            {detail.approvals.length === 0 ? (
              <Text variant="body-2" color="secondary">
                Шаги согласования не заданы.
              </Text>
            ) : (
              <div className={styles.approvals}>
                {detail.approvals.map((approval, index) => (
                  <div key={approval.id} className={styles.approval}>
                    <div className={styles.approvalHeader}>
                      <Text variant="caption-1" color="secondary">
                        Шаг {approval.order} · {approval.mode === 'all' ? 'все' : 'любой'}
                      </Text>
                      <Label
                        size="xs"
                        theme={APPROVAL_STATUS_THEMES[approval.status]}
                        qa={`payment-request-approval-${index}`}
                      >
                        {APPROVAL_STATUS_LABELS[approval.status]}
                      </Label>
                    </div>
                    <Text variant="body-2" className={styles.approver}>
                      <ApproverName approval={approval} />
                    </Text>
                    {approval.comment !== null ? (
                      <Text variant="body-2" className={styles.comment}>
                        {approval.comment}
                      </Text>
                    ) : null}
                    {approval.decidedAt !== null ? (
                      <Text variant="caption-2" color="secondary">
                        {formatDateTime(approval.decidedAt)} · {approval.decidedVia}
                      </Text>
                    ) : null}
                    {approval.approvalUrl ? (
                      <div
                        className={styles.approvalUrl}
                        data-qa="payment-request-approval-url"
                      >
                        <Text variant="caption-2" color="secondary">
                          Ссылка для согласования
                        </Text>
                        <code className={styles.approvalUrlValue}>{approval.approvalUrl}</code>
                        <Button
                          view="flat"
                          size="s"
                          qa="payment-request-approval-url-copy"
                          onClick={() => {
                            const url = approval.approvalUrl;
                            if (url) {
                              void navigator.clipboard.writeText(url).then(() => {
                                notifySuccess('Ссылка скопирована');
                              });
                            }
                          }}
                        >
                          Копировать
                        </Button>
                      </div>
                    ) : null}
                  </div>
                ))}
              </div>
            )}
          </Section>
        </div>
      </Dialog.Body>

      <Dialog.Footer
        onClickButtonCancel={onClose}
        textButtonCancel="Закрыть"
        propsButtonCancel={{ view: 'flat' }}
      />
    </Dialog>
  );
}
