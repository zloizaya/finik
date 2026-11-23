'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useMemo, useRef, useState } from 'react';
import { Button, Dialog, Label, Loader, Radio, Text, Tooltip } from '@gravity-ui/uikit';
import { CreditCard, Receipt } from '@gravity-ui/icons';
import { formatKopecks, minorUnitsToInput, parseRublesInput } from '../../../shared/lib/money';
import { errorToMessage } from '../../../shared/lib/form';
import { today } from '../../../shared/lib/date';
import { notifyError, notifySuccess } from '../../../shared/lib/toasts';
import { ConfirmDialog, EmptyState, MoneyInput } from '../../../shared/ui';
import type { Contact } from '../../../entities/contact';
import type { Invoice } from '../../../entities/invoice';
import {
  hasPaymentLink,
  PAYMENT_SYSTEM_CAPABILITY_LABELS,
  type PaymentSystem,
} from '../../../entities/payment-system';
import {
  usePaymentSystemsQuery,
  useRegisterPaymentMutation,
  useSendInvoiceMutation,
} from '../../invoices/api/invoices-api';
import styles from './deal-payment-dialog.module.css';

type PendingAction = 'pay' | 'link';

interface DealPaymentDialogProps {
  open: boolean;
  invoice: Invoice | null;
  contact: Contact | null;
  counterparty: { name: string; email: string | null } | null;
  onClose: () => void;
  /** Данные сделки/счёта изменились — перечитать ленту. */
  onChanged: () => void;
}

/** Получатель ссылки: контакт сделки, иначе контрагент; email — с фолбэком. */
function resolveRecipient(
  contact: Contact | null,
  counterparty: { name: string; email: string | null } | null,
): { name: string | null; email: string | null } {
  const contactEmail = contact?.email?.trim() || null;
  const counterpartyEmail = counterparty?.email?.trim() || null;

  return {
    name: contact?.fullName ?? counterparty?.name ?? null,
    email: contactEmail ?? counterpartyEmail,
  };
}

/**
 * Диалог приёма оплаты по счёту сделки: сумма, подключённая платёжная система,
 * ручное проведение платежа и отправка ссылки получателю.
 */
export function DealPaymentDialog({
  open,
  invoice,
  contact,
  counterparty,
  onClose,
  onChanged,
}: DealPaymentDialogProps) {
  const systemsQuery = usePaymentSystemsQuery({ enabled: open && invoice !== null });
  const registerMutation = useRegisterPaymentMutation();
  const sendMutation = useSendInvoiceMutation();
  const formRef = useRef<HTMLFormElement | null>(null);

  const systems = useMemo(() => systemsQuery.data ?? [], [systemsQuery.data]);
  const recipient = useMemo(() => resolveRecipient(contact, counterparty), [contact, counterparty]);

  const defaultAmount = invoice ? minorUnitsToInput(invoice.outstanding, 2) : '';

  const [amount, setAmount] = useState(defaultAmount);
  const [selectedSystemId, setSelectedSystemId] = useState<number | null>(null);
  const [amountTouched, setAmountTouched] = useState(false);
  const [confirmOpen, setConfirmOpen] = useState(false);
  const [pendingAction, setPendingAction] = useState<PendingAction | null>(null);

  const defaultSystem = useMemo(() => {
    const active = systems.filter((system) => system.isActive);

    return active.find(hasPaymentLink) ?? active[0] ?? null;
  }, [systems]);

  const selectedSystem =
    selectedSystemId === null
      ? defaultSystem
      : systems.find((system) => system.id === selectedSystemId) ?? null;

  const amountKopecks = parseRublesInput(amount);
  const amountError =
    amountKopecks === null || amountKopecks <= 0
      ? 'Укажите сумму больше нуля'
      : invoice !== null && amountKopecks > invoice.outstanding
        ? 'Сумма превышает остаток по счёту'
        : null;
  const showAmountError = amountTouched && amountError !== null;

  const systemError =
    systems.length > 0 && selectedSystem === null ? 'Выберите платёжную систему' : null;
  const recipientError =
    systems.length > 0 && recipient.email === null ? 'Не найден email получателя' : null;

  const selectedSupportsLink = selectedSystem !== null && hasPaymentLink(selectedSystem);
  const isPending = pendingAction !== null;
  const amountValid =
    amountKopecks !== null &&
    amountKopecks > 0 &&
    invoice !== null &&
    amountKopecks <= invoice.outstanding;
  const canPay = !isPending && amountValid && selectedSystem !== null && selectedSystem.isActive;
  const canSendLink =
    !isPending &&
    amountValid &&
    invoice !== null &&
    selectedSystem !== null &&
    selectedSystem.isActive &&
    selectedSupportsLink &&
    recipient.email !== null;

  const amountDirty = invoice === null ? false : amountKopecks !== invoice.outstanding;
  const systemDirty = selectedSystemId !== null && selectedSystemId !== defaultSystem?.id;
  const isDirty = amountDirty || systemDirty;

  const linkDisabledReason = (() => {
    if (invoice === null) return 'Нет счёта к оплате';
    if (systemsQuery.isLoading) return 'Загрузка платёжных систем…';
    if (systemsQuery.isError) return 'Не удалось загрузить платёжные системы';
    if (amountError !== null) return amountError;
    if (systems.length === 0) return 'Нет подключённых платёжных систем';
    if (selectedSystem === null) return 'Выберите платёжную систему';
    if (!selectedSystem.isActive) return 'Подключение отключено в настройках';
    if (!selectedSupportsLink) return 'Система не поддерживает платёжные ссылки';
    if (recipient.email === null) return 'Не найден email получателя';
    return null;
  })();

  const closeWithoutSaving = () => {
    setConfirmOpen(false);
    onClose();
  };

  const requestClose = () => {
    if (isPending) return;
    if (isDirty) {
      setConfirmOpen(true);
      return;
    }
    closeWithoutSaving();
  };

  const handleCancel = () => {
    if (isPending) return;
    setAmount(defaultAmount);
    setSelectedSystemId(null);
    setAmountTouched(false);
    closeWithoutSaving();
  };

  const handlePay = async () => {
    if (amountError !== null) setAmountTouched(true);
    if (!invoice || !selectedSystem || amountKopecks === null || !canPay) return;

    setPendingAction('pay');
    try {
      await registerMutation.mutateAsync({
        id: invoice.id,
        payload: {
          amount: amountKopecks,
          walletId: selectedSystem.walletId,
          date: today(),
          method: 'manual',
        },
      });
      notifySuccess('Оплата принята', formatKopecks(amountKopecks, invoice.currency));
      onChanged();
      closeWithoutSaving();
    } catch (error) {
      notifyError('Не удалось провести оплату. Повторите попытку', errorToMessage(error));
    } finally {
      setPendingAction(null);
    }
  };

  const handleSendLink = async () => {
    if (!invoice || !selectedSystem || recipient.email === null || !canSendLink) return;

    // У контакта/контрагента пока нет отдельного канала-мессенджера,
    // поэтому ссылка уходит на подтверждённый email получателя.
    setPendingAction('link');
    try {
      await sendMutation.mutateAsync({
        id: invoice.id,
        recipient: recipient.email,
        channel: 'email',
      });
      notifySuccess('Ссылка отправлена на email', recipient.email);
      onChanged();
    } catch (error) {
      notifyError('Не удалось отправить ссылку. Повторите попытку', errorToMessage(error));
    } finally {
      setPendingAction(null);
    }
  };

  return (
    <>
      <Dialog
        open={open}
        onClose={requestClose}
        qa="deal-payment-dialog"
        size="l"
        contentOverflow="auto"
      >
        <Dialog.Header caption="Принять оплату" />
        <Dialog.Body>
          {invoice ? (
            <div className={styles.summary}>
              <Text variant="body-2" color="secondary">
                Счёт №{invoice.number}
              </Text>
              <Text variant="body-2" color="secondary">
                Остаток к оплате:{' '}
                <span className={styles.summaryAmount}>
                  {formatKopecks(invoice.outstanding, invoice.currency)}
                </span>
              </Text>
            </div>
          ) : null}

          {invoice === null ? (
            <div className={styles.emptyState}>
              <EmptyState
                icon={<Receipt width={40} height={40} aria-hidden />}
                title="Нет счёта к оплате"
                description="Создайте счёт во вкладке «Счета» и повторите попытку."
              />
            </div>
          ) : (
            <form
              ref={formRef}
              className={styles.form}
            onSubmit={(event) => {
              event.preventDefault();
              void handlePay();
            }}
            noValidate
            aria-label="Принять оплату по счёту"
          >
            <div className={styles.amountField}>
              <label className={styles.label} htmlFor="deal-payment-amount">
                Сумма к оплате
              </label>
              <MoneyInput
                id="deal-payment-amount"
                aria-label="Сумма к оплате"
                value={amount}
                onUpdate={(value) => {
                  setAmountTouched(true);
                  setAmount(value);
                }}
                onBlur={() => setAmountTouched(true)}
                formatThousands
                align="end"
                currency={invoice?.currency ?? 'RUB'}
                autoFocus
                validationState={showAmountError ? 'invalid' : undefined}
                errorMessage={showAmountError ? amountError ?? undefined : undefined}
                qa="deal-payment-amount"
              />
            </div>

            <fieldset className={styles.systemsFieldset}>
              <legend className={styles.label}>Платёжная система</legend>

              {systemsQuery.isLoading ? (
                <div className={styles.systemsLoading}>
                  <Loader size="s" />
                  <Text variant="body-2" color="secondary">
                    Загрузка платёжных систем…
                  </Text>
                </div>
              ) : systemsQuery.isError ? (
                <div className={styles.inlineError} role="alert">
                  Не удалось загрузить платёжные системы
                </div>
              ) : systems.length === 0 ? (
                <div className={styles.emptyState}>
                  <EmptyState
                    icon={<CreditCard width={40} height={40} aria-hidden />}
                    title="Нет подключённых платёжных систем"
                    description="Добавьте банковское подключение, чтобы принимать оплату по счёту."
                    action={
                      <Button view="outlined" href="#/settings?tab=bank" qa="deal-payment-settings-link">
                        Настроить
                      </Button>
                    }
                  />
                </div>
              ) : (
                <div
                  className={[styles.systemsList, systemError ? styles.systemsListInvalid : '']
                    .filter(Boolean)
                    .join(' ')}
                  role="radiogroup"
                  aria-label="Платёжная система"
                  aria-invalid={systemError !== null}
                  aria-describedby={systemError ? 'deal-payment-system-error' : undefined}
                >
                  {systems.map((system: PaymentSystem) => {
                    const checked = selectedSystem?.id === system.id;
                    const disabled = !system.isActive;

                    return (
                      <div
                        key={system.id}
                        className={[
                          styles.systemCard,
                          checked ? styles.systemCardSelected : '',
                          disabled ? styles.systemCardDisabled : '',
                        ]
                          .filter(Boolean)
                          .join(' ')}
                      >
                        <Radio
                          value={String(system.id)}
                          checked={checked}
                          onUpdate={() => setSelectedSystemId(system.id)}
                          disabled={disabled}
                          size="l"
                          className={styles.systemRadio}
                          qa={`deal-payment-system-${system.id}`}
                          content={
                            <span className={styles.systemContent}>
                              <span className={styles.systemIcon} aria-hidden>
                                <CreditCard width={20} height={20} />
                              </span>
                              <span className={styles.systemInfo}>
                                <span className={styles.systemName}>{system.name}</span>
                                <span className={styles.systemMeta}>
                                  {system.providerName} · •••• {system.accountLast4} ·{' '}
                                  {system.walletName}
                                </span>
                                <span className={styles.systemCapabilities}>
                                  {system.capabilities.map((capability) => (
                                    <Label key={capability} size="xs" theme="normal">
                                      {PAYMENT_SYSTEM_CAPABILITY_LABELS[capability]}
                                    </Label>
                                  ))}
                                </span>
                                {disabled ? (
                                  <span className={styles.systemUnavailable}>
                                    Подключение отключено в настройках
                                  </span>
                                ) : null}
                              </span>
                            </span>
                          }
                        />
                      </div>
                    );
                  })}
                </div>
              )}

              {systemError ? (
                <div className={styles.inlineError} id="deal-payment-system-error" role="alert">
                  {systemError}
                </div>
              ) : null}
              {recipientError ? (
                <div className={styles.inlineError} role="alert">
                  {recipientError}
                </div>
              ) : null}
            </fieldset>
            </form>
          )}
        </Dialog.Body>
        <Dialog.Footer className={styles.footer}>
          <div className={styles.footerActions}>
            <Button
              view="normal"
              size="l"
              onClick={handleCancel}
              disabled={isPending}
              qa="deal-payment-cancel"
            >
              Отмена
            </Button>
            <Tooltip content={linkDisabledReason ?? ''} disabled={linkDisabledReason === null}>
              <span className={styles.tooltipAnchor}>
                <Button
                  view="outlined"
                  size="l"
                  onClick={() => void handleSendLink()}
                  loading={pendingAction === 'link'}
                  disabled={!canSendLink}
                  qa="deal-payment-send-link"
                >
                  Отправить ссылку
                </Button>
              </span>
            </Tooltip>
            <Button
              view="action"
              size="l"
              onClick={() => formRef.current?.requestSubmit()}
              loading={pendingAction === 'pay'}
              disabled={!canPay}
              qa="deal-payment-submit"
            >
              Оплатить
            </Button>
          </div>
        </Dialog.Footer>
      </Dialog>

      <ConfirmDialog
        open={confirmOpen}
        title="Закрыть окно?"
        message="Введённые данные не сохранятся."
        confirmLabel="Закрыть"
        cancelLabel="Остаться"
        onConfirm={closeWithoutSaving}
        onClose={() => setConfirmOpen(false)}
      />
    </>
  );
}
