'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useMemo, useState } from 'react';
import {
  Accordion,
  Button,
  Card,
  Icon,
  Label,
  Link,
  Progress,
  Select,
  Switch,
  Text,
  Tooltip,
} from '@gravity-ui/uikit';
import { ChevronDown, ChevronRight, Pencil, Sliders, PersonPlus } from '@gravity-ui/icons';
import type { Contact } from '../../../entities/contact';
import type { CurrencyCode } from '../../../entities/currency';
import type { Deal } from '../../../entities/deal';
import type { DealCustomField } from '../../../entities/deal-custom-field';
import type { DealPaymentSummary as DealPaymentSummaryData } from '../../../entities/deal-payment';
import { formatDateRu, today } from '../../../shared/lib/date';
import { errorToMessage } from '../../../shared/lib/form';
import { Dialog } from '../../../shared/ui/app-dialog';
import { useUsersQuery } from '../../auth/api/auth-api';
import { ModuleSlot } from '../../../app/module-slot';
import { isDealCustomFieldApiValueEmpty } from '../lib/deal-custom-fields';
import type { CustomReferenceData } from '../../custom-fields/lib/use-custom-reference-data';
import type { User } from '../../../entities/user';
import { DealCustomFieldsCard } from './deal-custom-fields-card';
import { DealPaymentSummary } from './deal-payment-summary';
import { formatDealAmount } from './deal-money';
import styles from './deal-detail.module.css';

function formatIsoDateTime(value: string): string {
  if (!value) return '—';
  const date = value.slice(0, 10);
  const time = value.length > 11 ? value.slice(11, 16) : '';
  return time ? `${formatDateRu(date)} ${time}` : formatDateRu(date);
}

function userName(user: User): string {
  const name = [user.lastName, user.firstName, user.middleName]
    .filter((part): part is string => typeof part === 'string' && part.trim() !== '')
    .join(' ')
    .trim();
  return name === '' ? user.email : name;
}

function SidebarField({
  label,
  children,
  qa,
}: {
  label: string;
  children: React.ReactNode;
  qa?: string;
}) {
  return (
    <div className={styles.sidebarField} data-qa={qa}>
      <dt className={styles.sidebarLabel}>{label}</dt>
      <dd className={styles.sidebarValue}>{children}</dd>
    </div>
  );
}

function ResponsiblePicker({
  currentId,
  onAssign,
  onCancel,
}: {
  currentId: number | null;
  onAssign: (userId: number) => Promise<void>;
  onCancel: () => void;
}) {
  const usersQuery = useUsersQuery(true);
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState<string | null>(null);

  const options = useMemo(
    () =>
      (usersQuery.data ?? []).map((user) => ({
        value: user.userId,
        content: userName(user),
      })),
    [usersQuery.data],
  );

  const assign = async (values: string[]) => {
    const raw = values[0];
    const id = Number(raw);
    if (!raw || !Number.isInteger(id) || id <= 0) return;
    setSaving(true);
    setError(null);
    try {
      await onAssign(id);
      onCancel();
    } catch (caught) {
      setError(errorToMessage(caught));
    } finally {
      setSaving(false);
    }
  };

  return (
    <div className={styles.responsiblePicker} data-qa="deal-responsible-picker">
      <Select
        value={currentId === null ? [] : [String(currentId)]}
        options={options}
        onUpdate={(values) => void assign(values)}
        loading={usersQuery.isLoading || saving}
        disabled={saving || usersQuery.isError}
        placeholder={usersQuery.isError ? 'Не удалось загрузить пользователей' : 'Выберите ответственного'}
        width="max"
        aria-label="Ответственный"
        errorMessage={error ?? undefined}
        validationState={error ? 'invalid' : undefined}
        qa="deal-responsible-select"
      />
      <Button view="flat" size="s" onClick={onCancel} disabled={saving} qa="deal-responsible-cancel">
        Отмена
      </Button>
    </div>
  );
}

export interface DealSidebarProps {
  deal: Deal;
  canManage: boolean;
  canPickUsers: boolean;
  counterpartyEnabled: boolean;
  contactEnabled: boolean;
  contractEnabled: boolean;
  projectEnabled: boolean;
  invoiceEnabled: boolean;
  uisEnabled: boolean;
  imboxEnabled: boolean;
  paymentSummary: DealPaymentSummaryData | null;
  paymentsLoading: boolean;
  currencyCodes: CurrencyCode[] | undefined;
  contact: Contact | null;
  contactLoading: boolean;
  customCardFields: DealCustomField[];
  customReferenceData: CustomReferenceData;
  hasUnpaidInvoice: boolean;
  showAcceptPaymentPrimary: boolean;
  onAcceptPayment: () => void;
  onAssignResponsible: (userId: number) => Promise<void>;
  onToggleAutomation: (paused: boolean) => Promise<void>;
  onOpenEdit: () => void;
}

export function DealSidebarContent({
  deal,
  canManage,
  canPickUsers,
  counterpartyEnabled,
  contactEnabled,
  contractEnabled,
  projectEnabled,
  invoiceEnabled,
  uisEnabled,
  imboxEnabled,
  paymentSummary,
  paymentsLoading,
  currencyCodes,
  contact,
  contactLoading,
  customCardFields,
  customReferenceData,
  hasUnpaidInvoice,
  showAcceptPaymentPrimary,
  onAcceptPayment,
  onAssignResponsible,
  onToggleAutomation,
  onOpenEdit,
}: DealSidebarProps) {
  const [assigning, setAssigning] = useState(false);
  const [callsOpen, setCallsOpen] = useState(false);
  const [paused, setPaused] = useState(deal.automationPaused);
  const [automationSaving, setAutomationSaving] = useState(false);

  const isOpen = deal.status === 'open';
  const showFinanceSummary = invoiceEnabled;
  const filledCustomFields = useMemo(
    () =>
      customCardFields.filter(
        (field) => !isDealCustomFieldApiValueEmpty(field, deal.customFields[field.code]),
      ).length,
    [customCardFields, deal.customFields],
  );

  const showAcceptPrimary =
    isOpen && invoiceEnabled && canManage && hasUnpaidInvoice && showAcceptPaymentPrimary;
  const showAcceptDisabled =
    isOpen && invoiceEnabled && !canManage && hasUnpaidInvoice;

  const toggleAutomation = async (checked: boolean) => {
    if (!canManage || automationSaving) return;
    const previous = paused;
    setPaused(checked);
    setAutomationSaving(true);
    try {
      await onToggleAutomation(checked);
    } catch {
      setPaused(previous);
    } finally {
      setAutomationSaving(false);
    }
  };

  const automationTooltip = !canManage
    ? 'Недостаточно прав для изменения автоматизации'
    : 'Не переводить сделку автоматически по правилам CRM';

  const dueOverdue =
    isOpen && deal.dueDate !== null && deal.dueDate !== '' && deal.dueDate < today();

  const contactLabel = contact?.fullName
    ?? (contactLoading ? 'Загрузка…' : `Контакт #${deal.contactId ?? ''}`);

  return (
    <div className={styles.sidebarSections}>
      <section className={styles.sidebarSection} aria-labelledby="deal-finance-title" data-qa="deal-finance-block">
        <h2 id="deal-finance-title" className={styles.sidebarSectionTitle}>
          Финансы
        </h2>
        {showFinanceSummary ? (
          <DealPaymentSummary
            summary={paymentSummary}
            currencyCodes={currencyCodes}
            fallbackTotal={deal.amount}
            fallbackCurrency={deal.currency}
            loading={paymentsLoading}
            compact
            qa="deal-payments-summary-sidebar"
          />
        ) : (
          <div className={styles.financeAmountRow}>
            <span className={styles.sidebarLabel}>Сумма</span>
            <span className={styles.financeAmount}>
              {formatDealAmount(deal.amount, deal.currency, currencyCodes)}
            </span>
          </div>
        )}
        {showAcceptPrimary ? (
          <Button
            view="action"
            size="l"
            width="max"
            onClick={onAcceptPayment}
            qa="deal-accept-payment"
          >
            Принять оплату
          </Button>
        ) : null}
        {showAcceptDisabled ? (
          <Tooltip content="Недостаточно прав для приёма оплаты" disablePortal>
            <span className={styles.disabledWrap} tabIndex={0}>
              <Button view="outlined" size="l" width="max" disabled qa="deal-accept-payment-disabled">
                Принять оплату
              </Button>
            </span>
          </Tooltip>
        ) : null}
      </section>

      {uisEnabled || imboxEnabled ? (
        <section className={styles.sidebarSection} aria-labelledby="deal-contact-title" data-qa="deal-sidebar-contact">
          <div className={styles.sidebarSectionHead}>
            <h2 id="deal-contact-title" className={styles.sidebarSectionTitle}>
              Контакт
            </h2>
            {uisEnabled ? (
              <ModuleSlot
                module="uis"
                exportName="UisCallButton"
                props={{
                  toNumber: deal.counterparty?.phone,
                  dealId: deal.id,
                  counterpartyId: deal.counterpartyId,
                  view: 'outlined-action',
                  size: 's',
                  qa: 'deal-uis-call',
                }}
              />
            ) : null}
          </div>
          {uisEnabled ? (
            <ModuleSlot
              module="uis"
              exportName="UisDealCallSummary"
              props={{
                dealId: deal.id,
                counterpartyId: deal.counterpartyId,
                onOpenJournal: () => setCallsOpen(true),
              }}
              fallback={
                <div className={styles.contactSummaryRow} data-qa="deal-calls-summary-fallback">
                  <Text variant="body-2" color="secondary">
                    Звонков нет
                  </Text>
                </div>
              }
            />
          ) : null}
          {imboxEnabled ? (
            <ModuleSlot
              module="imbox"
              exportName="ImboxDealSummary"
              props={{ dealId: deal.id }}
              fallback={
                <div className={styles.contactSummaryRow} data-qa="deal-dialogs-summary-fallback">
                  <Text variant="body-2" color="secondary">
                    Диалогов нет
                  </Text>
                </div>
              }
            />
          ) : null}
        </section>
      ) : null}

      <section className={styles.sidebarSection} aria-labelledby="deal-requisites-title" data-qa="deal-key-requisites">
        <h2 id="deal-requisites-title" className={styles.sidebarSectionTitle}>
          Ключевые реквизиты
        </h2>
        <dl className={styles.sidebarFields}>
          <SidebarField label="Контрагент" qa="deal-field-counterparty">
            {deal.counterparty ? (
              counterpartyEnabled ? (
                <Link href={`#/counterparties/${deal.counterparty.id}`}>
                  {deal.counterparty.name}
                </Link>
              ) : (
                deal.counterparty.name
              )
            ) : (
              <Text color="secondary">—</Text>
            )}
          </SidebarField>
          <SidebarField label="Договор" qa="deal-field-contract">
            {deal.contract ? (
              contractEnabled ? (
                <Link href={`#/contracts/${deal.contract.id}`}>№ {deal.contract.number}</Link>
              ) : (
                `№ ${deal.contract.number}`
              )
            ) : (
              <Text color="secondary">—</Text>
            )}
          </SidebarField>
          <SidebarField label="Ответственный" qa="deal-field-responsible">
            {deal.responsible ? (
              <span>{deal.responsible.name}</span>
            ) : (
              <>
                <Text color="secondary">Не назначен</Text>
                {canManage ? (
                  <>
                    <Tooltip
                      content="Нет доступа к списку пользователей"
                      disablePortal
                      disabled={canPickUsers}
                    >
                      <span className={styles.inlineAction}>
                        <Button
                          view="flat"
                          size="s"
                          disabled={!canPickUsers}
                          onClick={() => setAssigning(true)}
                          qa="deal-responsible-assign"
                        >
                          <PersonPlus width={14} height={14} aria-hidden />
                          Назначить
                        </Button>
                      </span>
                    </Tooltip>
                    {assigning && canPickUsers ? (
                      <ResponsiblePicker
                        currentId={deal.responsibleId}
                        onAssign={onAssignResponsible}
                        onCancel={() => setAssigning(false)}
                      />
                    ) : null}
                  </>
                ) : null}
              </>
            )}
          </SidebarField>
          <SidebarField label="Срок" qa="deal-field-due-date">
            <span className={dueOverdue ? styles.overdueText : undefined}>
              {deal.dueDate ? formatDateRu(deal.dueDate) : '—'}
            </span>
          </SidebarField>
          <SidebarField label="Воронка" qa="deal-field-pipeline">
            {deal.pipeline?.name ?? '—'}
          </SidebarField>
        </dl>

        <Accordion className={styles.sidebarAccordion} size="m" view="top-bottom">
          <Accordion.Item value="all-requisites">
            <Accordion.Summary>
              {(props) => (
                <button
                  type="button"
                  id={props.id}
                  onClick={props.onClick}
                  onKeyDown={props.onKeyDown}
                  disabled={props.disabled}
                  aria-expanded={props.expanded}
                  aria-controls={props.ariaControls}
                  className={styles.accordionSummary}
                  data-qa="deal-all-requisites-summary"
                >
                  <span>Все реквизиты</span>
                  <Icon
                    data={props.expanded ? ChevronDown : ChevronRight}
                    size={14}
                    className={styles.accordionChevron}
                    aria-hidden
                  />
                </button>
              )}
            </Accordion.Summary>
            <dl className={styles.sidebarFields} data-qa="deal-all-requisites">
              <SidebarField label="Тип" qa="deal-field-type">
                {deal.type?.name ?? '—'}
              </SidebarField>
              <SidebarField label="Контакт" qa="deal-field-contact">
                {deal.contactId !== null ? (
                  contactEnabled ? (
                    <Link href={`#/contacts/${deal.contactId}`} className={styles.contactStack}>
                      <span>{contactLabel}</span>
                      {contact?.position ? (
                        <span className={styles.sidebarValueCaption}>{contact.position}</span>
                      ) : null}
                    </Link>
                  ) : (
                    contactLabel
                  )
                ) : (
                  <Text color="secondary">—</Text>
                )}
              </SidebarField>
              {projectEnabled || deal.project ? (
                <SidebarField label="Проект" qa="deal-field-project">
                  {deal.project ? (
                    projectEnabled ? (
                      <Link href={`#/projects/${deal.project.id}`}>{deal.project.name}</Link>
                    ) : (
                      deal.project.name
                    )
                  ) : (
                    <Text color="secondary">—</Text>
                  )}
                </SidebarField>
              ) : null}
              <SidebarField label="Создана" qa="deal-field-created-at">
                <span className={styles.captionValue}>{formatIsoDateTime(deal.createdAt)}</span>
              </SidebarField>
              <SidebarField label="Закрыта" qa="deal-field-closed-at">
                <span className={styles.captionValue}>
                  {deal.closedAt ? formatIsoDateTime(deal.closedAt) : '—'}
                </span>
              </SidebarField>
              <SidebarField label="Теги" qa="deal-field-tags">
                {deal.tags.length > 0 ? (
                  <span className={styles.tagsRow}>
                    {deal.tags.map((tag) => (
                      <Label key={tag.id ?? tag.name} size="xs">
                        {tag.name}
                      </Label>
                    ))}
                  </span>
                ) : (
                  <Text color="secondary">—</Text>
                )}
              </SidebarField>
            </dl>
          </Accordion.Item>
        </Accordion>
      </section>

      {customCardFields.length > 0 ? (
        <section className={styles.sidebarSection} aria-labelledby="deal-additional-title">
          <Accordion className={styles.sidebarAccordion} size="m" view="top-bottom">
            <Accordion.Item value="additional">
              <Accordion.Summary>
                {(props) => (
                  <button
                    type="button"
                    id={props.id}
                    onClick={props.onClick}
                    onKeyDown={props.onKeyDown}
                    disabled={props.disabled}
                    aria-expanded={props.expanded}
                    aria-controls={props.ariaControls}
                    className={styles.accordionSummary}
                    data-qa="deal-additional-summary"
                  >
                    <span id="deal-additional-title">Дополнительно</span>
                    <span className={styles.accordionCount}>
                      {filledCustomFields} из {customCardFields.length} заполнено
                    </span>
                    <Icon
                      data={props.expanded ? ChevronDown : ChevronRight}
                      size={14}
                      className={styles.accordionChevron}
                      aria-hidden
                    />
                  </button>
                )}
              </Accordion.Summary>
              <div className={styles.additionalBody} data-qa="deal-additional-fields">
                {filledCustomFields > 0 || customCardFields.some((field) => field.isRequired) ? (
                  <DealCustomFieldsCard
                    fields={customCardFields}
                    values={deal.customFields}
                    referenceData={customReferenceData}
                    currency={deal.currency}
                    hideTitle
                  />
                ) : (
                  <Text variant="body-2" color="secondary">
                    Поля не заполнены
                  </Text>
                )}
                <Tooltip
                  content="Только просмотр: недостаточно прав"
                  disablePortal
                  disabled={canManage}
                >
                  <span className={styles.disabledWrap} tabIndex={canManage ? undefined : 0}>
                    <Button
                      view="flat"
                      size="s"
                      onClick={onOpenEdit}
                      disabled={!canManage}
                      qa="deal-custom-fields-edit"
                    >
                      <Pencil width={14} height={14} aria-hidden />
                      Редактировать поля
                    </Button>
                  </span>
                </Tooltip>
              </div>
            </Accordion.Item>
          </Accordion>
        </section>
      ) : null}

      <section className={styles.sidebarSection} data-qa="deal-automation-section">
        <div className={styles.automationRow}>
          <div className={styles.automationText}>
            <span className={styles.automationLabel}>Пауза автоматизации</span>
            <span className={styles.sidebarHint}>Не переводить сделку автоматически</span>
          </div>
          <Tooltip content={automationTooltip} disablePortal>
            <span className={styles.switchWrap} tabIndex={0}>
              <Switch
                size="s"
                checked={paused}
                loading={automationSaving}
                disabled={!canManage || automationSaving}
                onUpdate={(checked) => void toggleAutomation(checked)}
                controlProps={{ 'aria-label': 'Пауза автоматизации' }}
                qa="deal-automation-paused"
              />
            </span>
          </Tooltip>
        </div>
      </section>

      {uisEnabled ? (
        <Dialog
          open={callsOpen}
          onClose={() => setCallsOpen(false)}
          size="l"
          qa="deal-calls-journal-dialog"
        >
          <Dialog.Header caption="Журнал звонков" />
          <Dialog.Body>
            <ModuleSlot
              module="uis"
              exportName="UisCallLogList"
              props={{ dealId: deal.id, title: 'Звонки по сделке', table: true }}
            />
          </Dialog.Body>
        </Dialog>
      ) : null}
    </div>
  );
}

export function DealSidebar(props: DealSidebarProps) {
  return (
    <aside className={styles.sideDesktop} data-qa="deal-sidebar">
      <Card view="outlined" type="container" className={styles.sidebar}>
        <DealSidebarContent {...props} />
      </Card>
    </aside>
  );
}

export interface DealMobileFinanceBarProps {
  deal: Deal;
  currencyCodes: CurrencyCode[] | undefined;
  paymentSummary: DealPaymentSummaryData | null;
  paymentsLoading: boolean;
  invoiceEnabled: boolean;
  canManage: boolean;
  hasUnpaidInvoice: boolean;
  showAcceptPaymentPrimary: boolean;
  onAcceptPayment: () => void;
  onOpenProperties: () => void;
}

export function DealMobileFinanceBar({
  deal,
  currencyCodes,
  paymentSummary,
  paymentsLoading,
  invoiceEnabled,
  canManage,
  hasUnpaidInvoice,
  showAcceptPaymentPrimary,
  onAcceptPayment,
  onOpenProperties,
}: DealMobileFinanceBarProps) {
  const total = paymentSummary?.total ?? deal.amount;
  const currency = paymentSummary?.currency ?? deal.currency;
  const paid = paymentSummary?.paid ?? null;
  const remaining = paymentSummary?.remaining ?? null;
  const progress = paymentSummary?.progressPercent ?? null;
  const isOpen = deal.status === 'open';
  const showPrimary =
    isOpen && invoiceEnabled && canManage && hasUnpaidInvoice && showAcceptPaymentPrimary;
  const showDisabled = isOpen && invoiceEnabled && !canManage && hasUnpaidInvoice;

  return (
    <section className={styles.mobileFinanceBar} aria-label="Финансы сделки" data-qa="deal-mobile-finance">
      <div className={styles.mobileFinanceMetrics}>
        <div className={styles.mobileFinanceMetric}>
          <span className={styles.sidebarLabel}>Сумма</span>
          <span className={styles.mobileFinanceValue}>
            {formatDealAmount(total, currency, currencyCodes)}
          </span>
        </div>
        {invoiceEnabled ? (
          <>
            <div className={styles.mobileFinanceMetric}>
              <span className={styles.sidebarLabel}>Оплачено</span>
              <span className={styles.mobileFinanceValue}>
                {paymentsLoading
                  ? '…'
                  : paid === null
                    ? '—'
                    : formatDealAmount(paid, currency, currencyCodes)}
              </span>
            </div>
            <div className={styles.mobileFinanceMetric}>
              <span className={styles.sidebarLabel}>Остаток</span>
              <span className={styles.mobileFinanceValue}>
                {paymentsLoading
                  ? '…'
                  : remaining === null
                    ? '—'
                    : formatDealAmount(remaining, currency, currencyCodes)}
              </span>
            </div>
          </>
        ) : null}
      </div>
      {invoiceEnabled && progress !== null ? (
        <Progress value={progress} size="xs" theme={progress >= 100 ? 'success' : 'default'} aria-hidden />
      ) : null}
      <div className={styles.mobileFinanceActions}>
        {showPrimary ? (
          <Button view="action" size="m" onClick={onAcceptPayment} qa="deal-accept-payment-mobile">
            Принять оплату
          </Button>
        ) : null}
        {showDisabled ? (
          <Tooltip content="Недостаточно прав для приёма оплаты" disablePortal>
            <span className={styles.disabledWrap} tabIndex={0}>
              <Button view="outlined" size="m" disabled qa="deal-accept-payment-mobile-disabled">
                Принять оплату
              </Button>
            </span>
          </Tooltip>
        ) : null}
        <Button view="outlined" size="m" onClick={onOpenProperties} qa="deal-properties-open">
          <Sliders width={16} height={16} aria-hidden />
          Свойства и финансы
        </Button>
      </div>
    </section>
  );
}
