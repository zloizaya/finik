'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useEffect, useMemo, useRef, useState } from 'react';
import { Button, Label, Loader, Radio, Select, Text, Tooltip } from '@gravity-ui/uikit';
import { Dialog } from '@/finik/shared/ui/app-dialog';
import { CreditCard } from '@gravity-ui/icons';
import { formatKopecks, minorUnitsToInput, parseRublesInput } from '../../../shared/lib/money';
import { errorToMessage } from '../../../shared/lib/form';
import { today } from '../../../shared/lib/date';
import { notifyError, notifySuccess } from '../../../shared/lib/toasts';
import { ConfirmDialog, MoneyInput } from '../../../shared/ui';
import type { Contact } from '../../../entities/contact';
import type { Deal } from '../../../entities/deal';
import type { Invoice } from '../../../entities/invoice';
import {
  hasPaymentLink,
  PAYMENT_SYSTEM_CAPABILITY_LABELS,
  type PaymentSystem,
} from '../../../entities/payment-system';
import {
  useCreateInvoiceMutation,
  usePaymentSystemsQuery,
  useRegisterPaymentMutation,
  useSendInvoiceMutation,
} from '../../invoices/api/invoices-api';
import { useWalletsQuery } from '../../wallets/api/wallet-api';
import { autoInvoiceContactId } from './deal-payment-invoice';
import styles from './deal-payment-dialog.module.css';

type PendingAction = 'pay' | 'link';
type PaymentMethod = 'manual' | number;

interface DealPaymentDialogProps {
  open: boolean;
  invoice: Invoice | null;
  deal: Deal | null;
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
 * Диалог приёма оплаты по сделке: сумма, метод оплаты, ручное проведение
 * и отправка ссылки получателю. Счёт не обязателен — при необходимости он
 * создаётся автоматически и привязывается к сделке.
 */
export function DealPaymentDialog({
  open,
  invoice,
  deal,
  contact,
  counterparty,
  onClose,
  onChanged,
}: DealPaymentDialogProps) {
  const systemsQuery = usePaymentSystemsQuery({ enabled: open });
  const walletsQuery = useWalletsQuery({ page: 1, perPage: 200 }, { enabled: open });
  const registerMutation = useRegisterPaymentMutation();
  const sendMutation = useSendInvoiceMutation();
  const createInvoiceMutation = useCreateInvoiceMutation();
  const formRef = useRef<HTMLFormElement | null>(null);
  const createdInvoiceRef = useRef<Invoice | null>(null);
  const prefilledDealIdRef = useRef<number | null>(null);
  const amountTouchedRef = useRef(false);

  const systems = useMemo(() => systemsQuery.data ?? [], [systemsQuery.data]);
  const linkSystems = useMemo(
    () => systems.filter((system) => system.isActive && hasPaymentLink(system)),
    [systems],
  );
  const wallets = useMemo(
    () => (walletsQuery.data?.items ?? []).filter((wallet) => wallet.isActive),
    [walletsQuery.data],
  );
  const recipient = useMemo(() => resolveRecipient(contact, counterparty), [contact, counterparty]);
  const currency = deal?.currency ?? invoice?.currency ?? 'RUB';

  const defaultAmount = useMemo(() => {
    if (deal) return minorUnitsToInput(deal.amount, 2);
    if (invoice) return minorUnitsToInput(invoice.outstanding, 2);
    return '';
  }, [deal, invoice]);

  const defaultWallet = useMemo(
    () => wallets.find((wallet) => wallet.currency === currency) ?? wallets[0] ?? null,
    [wallets, currency],
  );

  const [amount, setAmount] = useState(defaultAmount);
  const [preferredMethod, setMethod] = useState<PaymentMethod>('manual');
  const [walletId, setWalletId] = useState<number | null>(null);
  const [amountTouched, setAmountTouched] = useState(false);
  const [confirmOpen, setConfirmOpen] = useState(false);
  const [pendingAction, setPendingAction] = useState<PendingAction | null>(null);
  const [actionError, setActionError] = useState<string | null>(null);

  // Не перетираем сумму, которую пользователь уже начал менять.
  useEffect(() => {
    if (!open) return;
    const nextDealId = deal?.id ?? null;
    if (prefilledDealIdRef.current === nextDealId) return;
    prefilledDealIdRef.current = nextDealId;
    if (amountTouchedRef.current) return;
    setAmount(defaultAmount);
    setAmountTouched(false);
  }, [open, deal?.id, defaultAmount]);

  // Если выбранный способ оплаты пропал из доступных, возвращаемся к ручному.
  const method: PaymentMethod =
    typeof preferredMethod === 'number' &&
    !linkSystems.some((system) => system.id === preferredMethod)
      ? 'manual'
      : preferredMethod;

  // Кошелёк по умолчанию выбираем без состояния: это производное значение,
  // поэтому список кошельков может догрузиться позже без каскадного рендера.
  const effectiveManualWalletId =
    walletId !== null && wallets.some((wallet) => wallet.id === walletId)
      ? walletId
      : defaultWallet?.id ?? null;

  const selectedSystem =
    typeof method === 'number'
      ? linkSystems.find((system) => system.id === method) ?? null
      : null;
  const manualWallet =
    method === 'manual' && effectiveManualWalletId !== null
      ? wallets.find((wallet) => wallet.id === effectiveManualWalletId) ?? null
      : null;
  const effectiveWalletId =
    method === 'manual' ? manualWallet?.id ?? null : selectedSystem?.walletId ?? null;

  const amountKopecks = parseRublesInput(amount);
  const amountError =
    amountKopecks === null || amountKopecks <= 0
      ? 'Укажите сумму больше нуля'
      : invoice !== null && amountKopecks > invoice.outstanding
        ? 'Сумма превышает остаток по счёту'
        : null;
  const showAmountError = (amountTouched || amount !== defaultAmount) && amountError !== null;

  const walletError =
    method !== 'manual'
      ? null
      : walletsQuery.isError
        ? 'Не удалось загрузить кошельки'
        : walletsQuery.isLoading
          ? null
          : wallets.length === 0
            ? 'Нет активных кошельков'
            : manualWallet === null
              ? 'Выберите кошелёк'
              : null;

  const canCreateInvoice =
    invoice !== null ||
    (deal !== null && (deal.counterpartyId !== null || deal.contactId !== null));

  const isPending = pendingAction !== null;
  const amountValid = amountError === null;
  const canPay =
    !isPending &&
    amountValid &&
    canCreateInvoice &&
    effectiveWalletId !== null &&
    (method === 'manual' || selectedSystem !== null);
  const canSendLink =
    !isPending &&
    amountValid &&
    canCreateInvoice &&
    selectedSystem !== null &&
    recipient.email !== null;

  const defaultAmountKopecks = parseRublesInput(defaultAmount);
  const amountDirty = amountKopecks !== defaultAmountKopecks;
  const methodDirty = method !== 'manual';
  const walletDirty =
    method === 'manual' &&
    defaultWallet !== null &&
    effectiveManualWalletId !== null &&
    effectiveManualWalletId !== defaultWallet.id;
  const isDirty = amountDirty || methodDirty || walletDirty;

  const payDisabledReason = (() => {
    if (isPending) return 'Дождитесь завершения операции';
    if (amountError !== null) return amountError;
    if (!canCreateInvoice) return 'У сделки не указан контрагент или контакт';
    if (method === 'manual') {
      if (walletsQuery.isLoading) return 'Загрузка кошельков…';
      if (walletsQuery.isError) return 'Не удалось загрузить кошельки';
      if (wallets.length === 0) return 'Нет активных кошельков';
      if (manualWallet === null) return 'Выберите кошелёк';
      return null;
    }
    if (selectedSystem === null) return 'Выберите метод оплаты';
    return null;
  })();

  const linkDisabledReason = (() => {
    if (isPending) return 'Дождитесь завершения операции';
    if (amountError !== null) return amountError;
    if (!canCreateInvoice) return 'У сделки не указан контрагент или контакт';
    if (selectedSystem === null) return 'Выберите способ оплаты со ссылкой или QR';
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

  const resetForm = () => {
    setAmount(defaultAmount);
    setMethod('manual');
    setWalletId(null);
    setAmountTouched(false);
    amountTouchedRef.current = false;
    setActionError(null);
    createdInvoiceRef.current = null;
    prefilledDealIdRef.current = deal?.id ?? null;
  };

  const handleCancel = () => {
    if (isPending) return;
    resetForm();
    closeWithoutSaving();
  };

  /** Счёт для оплаты: существующий или автоматически созданный по сделке. */
  const ensureInvoice = async (): Promise<Invoice> => {
    if (invoice) return invoice;
    if (createdInvoiceRef.current) return createdInvoiceRef.current;
    if (!deal) throw new Error('Сделка не загружена');
    if (amountKopecks === null || amountKopecks <= 0) {
      throw new Error('Укажите сумму больше нуля');
    }

    const created = await createInvoiceMutation.mutateAsync({
      number: `СД-${deal.id}-${Date.now().toString(36).toUpperCase()}`,
      counterpartyId: deal.counterpartyId,
      // Контакт не должен блокировать оплату: передаём его только если он
      // действительно относится к контрагенту сделки (или контрагента нет).
      contactId: autoInvoiceContactId(deal, contact),
      contractId: deal.contractId,
      projectId: deal.projectId,
      kind: 'receivable',
      issuedAt: today(),
      dueAt: null,
      amount: amountKopecks,
      currency: deal.currency || 'RUB',
      description: `Оплата по сделке «${deal.title}»`.slice(0, 1000),
      dealId: deal.id,
    });
    createdInvoiceRef.current = created;
    onChanged();
    return created;
  };

  const handlePay = async () => {
    if (amountError !== null) {
      amountTouchedRef.current = true;
      setAmountTouched(true);
    }
    if (!canPay || amountKopecks === null || effectiveWalletId === null) return;

    setActionError(null);
    setPendingAction('pay');
    try {
      const target = await ensureInvoice();
      await registerMutation.mutateAsync({
        id: target.id,
        payload: {
          amount: amountKopecks,
          walletId: effectiveWalletId,
          date: today(),
          // Прямого эквайринга в API пока нет: выбранный провайдер даёт кошелёк,
          // а платёж регистрируется существующим ручным методом.
          method: 'manual',
          source: 'deal',
        },
      });
      notifySuccess('Оплата принята', formatKopecks(amountKopecks, currency));
      onChanged();
      closeWithoutSaving();
    } catch (error) {
      setActionError('Не удалось провести оплату. Повторите попытку');
      notifyError('Не удалось провести оплату. Повторите попытку', errorToMessage(error));
    } finally {
      setPendingAction(null);
    }
  };

  const handleSendLink = async () => {
    if (amountError !== null) {
      amountTouchedRef.current = true;
      setAmountTouched(true);
    }
    const email = recipient.email;
    if (!canSendLink || email === null || amountKopecks === null) return;

    setActionError(null);
    setPendingAction('link');
    try {
      const target = await ensureInvoice();
      await sendMutation.mutateAsync({
        id: target.id,
        recipient: email,
        channel: 'email',
      });
      notifySuccess('Ссылка отправлена на email', email);
      onChanged();
    } catch (error) {
      setActionError('Не удалось отправить ссылку. Повторите попытку');
      notifyError('Не удалось отправить ссылку. Повторите попытку', errorToMessage(error));
    } finally {
      setPendingAction(null);
    }
  };

  const invoiceSummary = invoice
    ? `Оплата будет привязана к сделке и счёту №${invoice.number}.`
    : 'Оплата будет привязана к сделке. Счёт создастся автоматически, если его ещё нет.';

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
          <div className={styles.summary}>
            {deal ? (
              <Text variant="body-2" color="secondary">
                Сделка «{deal.title}»
              </Text>
            ) : null}
            {deal ? (
              <Text variant="body-2" color="secondary">
                Сумма сделки:{' '}
                <span className={styles.summaryAmount}>
                  {formatKopecks(deal.amount, deal.currency)}
                </span>
              </Text>
            ) : invoice ? (
              <Text variant="body-2" color="secondary">
                Счёт №{invoice.number} · остаток{' '}
                <span className={styles.summaryAmount}>
                  {formatKopecks(invoice.outstanding, invoice.currency)}
                </span>
              </Text>
            ) : (
              <Text variant="body-2" color="secondary">
                Укажите сумму оплаты
              </Text>
            )}
            <Text variant="caption-2" color="secondary">
              {invoiceSummary}
            </Text>
          </div>

          <form
            ref={formRef}
            className={styles.form}
            onSubmit={(event) => {
              event.preventDefault();
              void handlePay();
            }}
            noValidate
            aria-label="Принять оплату по сделке"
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
                  amountTouchedRef.current = true;
                  setAmountTouched(true);
                  setActionError(null);
                  setAmount(value);
                }}
                onBlur={() => {
                  amountTouchedRef.current = true;
                  setAmountTouched(true);
                }}
                formatThousands
                align="end"
                currency={currency}
                autoFocus
                disabled={isPending}
                validationState={showAmountError ? 'invalid' : undefined}
                errorMessage={showAmountError ? amountError ?? undefined : undefined}
                qa="deal-payment-amount"
              />
            </div>

            <fieldset className={styles.methodsFieldset}>
              <legend className={styles.label}>Метод оплаты</legend>

              <div
                className={styles.systemsList}
                role="radiogroup"
                aria-label="Метод оплаты"
              >
                <div
                  className={[
                    styles.systemCard,
                    method === 'manual' ? styles.systemCardSelected : '',
                  ]
                    .filter(Boolean)
                    .join(' ')}
                >
                  <Radio
                    name="deal-payment-method"
                    value="manual"
                    checked={method === 'manual'}
                    onUpdate={() => {
                      setMethod('manual');
                      setActionError(null);
                    }}
                    disabled={isPending}
                    size="l"
                    className={styles.systemRadio}
                    qa="deal-payment-method-manual"
                    content={
                      <span className={styles.systemContent}>
                        <span className={styles.systemIcon} aria-hidden>
                          <CreditCard width={20} height={20} />
                        </span>
                        <span className={styles.systemInfo}>
                          <span className={styles.systemName}>Вручную</span>
                          <span className={styles.systemMeta}>
                            Зарегистрировать уже полученный платёж
                          </span>
                        </span>
                      </span>
                    }
                  />
                </div>

                {systemsQuery.isLoading ? (
                  <div className={styles.systemsLoading}>
                    <Loader size="s" />
                    <Text variant="body-2" color="secondary">
                      Загрузка платёжных систем…
                    </Text>
                  </div>
                ) : systemsQuery.isError ? (
                  <div className={styles.inlineError} role="alert">
                    Не удалось загрузить платёжные системы. Оплату можно провести вручную.
                  </div>
                ) : linkSystems.length === 0 ? (
                  <div className={styles.methodsEmpty}>
                    <Text variant="body-2" color="secondary">
                      Нет подключённых платёжных систем, которые умеют формировать ссылку или QR.
                    </Text>
                    <Text variant="caption-2" color="secondary">
                      Можно провести оплату вручную или добавить подключение в настройках.
                    </Text>
                    <Button
                      view="outlined"
                      href="#/settings?tab=bank"
                      qa="deal-payment-settings-link"
                    >
                      Настроить
                    </Button>
                  </div>
                ) : (
                  linkSystems.map((system: PaymentSystem) => {
                    const checked = method === system.id;

                    return (
                      <div
                        key={system.id}
                        className={[
                          styles.systemCard,
                          checked ? styles.systemCardSelected : '',
                        ]
                          .filter(Boolean)
                          .join(' ')}
                      >
                        <Radio
                          name="deal-payment-method"
                          value={String(system.id)}
                          checked={checked}
                          onUpdate={() => {
                            setMethod(system.id);
                            setActionError(null);
                          }}
                          disabled={isPending}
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
                              </span>
                            </span>
                          }
                        />
                      </div>
                    );
                  })
                )}
              </div>

              {method === 'manual' ? (
                <div className={styles.walletField}>
                  <Select
                    label="Кошелёк"
                    width="max"
                    placeholder="Выберите кошелёк"
                    value={
                      effectiveManualWalletId === null
                        ? []
                        : [String(effectiveManualWalletId)]
                    }
                    loading={walletsQuery.isLoading}
                    disabled={isPending}
                    errorMessage={walletError ?? undefined}
                    validationState={walletError ? 'invalid' : undefined}
                    onUpdate={(value) => {
                      const next = value[0];
                      setWalletId(next ? Number(next) : null);
                      setActionError(null);
                    }}
                    qa="deal-payment-wallet-select"
                  >
                    {wallets.map((wallet) => (
                      <Select.Option key={wallet.id} value={String(wallet.id)}>
                        {wallet.name} · {wallet.currency}
                      </Select.Option>
                    ))}
                  </Select>
                </div>
              ) : null}

              {recipient.email === null ? (
                <div className={styles.inlineError} role="alert">
                  Не найден email получателя
                </div>
              ) : (
                <Text variant="caption-2" color="secondary">
                  Ссылка на оплату уйдёт получателю: {recipient.name ?? '—'} · {recipient.email}
                </Text>
              )}

              {actionError ? (
                <div className={styles.inlineError} role="alert">
                  {actionError}
                </div>
              ) : null}
            </fieldset>
          </form>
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
            <Tooltip content={payDisabledReason ?? ''} disabled={payDisabledReason === null}>
              <span className={styles.tooltipAnchor}>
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
              </span>
            </Tooltip>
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
