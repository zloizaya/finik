/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

'use client';

import type { ReactNode } from 'react';
import { Card, Label, Text } from '@gravity-ui/uikit';
import type { Counterparty } from '../../../entities/counterparty';
import { useLegalEntityNameMap } from '../../legal-entity/api/legal-entity-api';
import { formatDateRu } from '../../../shared/lib/date';
import { asKopecks, formatKopecks } from '../../../shared/lib/money';
import styles from './counterparty-sections.module.css';

/**
 * API отдаёт больше полей, чем объявлено в `entities/counterparty`.
 * Расширяем тип локально, чтобы не менять сущность и контракты API.
 */
type CounterpartyExtended = Counterparty & {
  email?: string | null;
  phone?: string | null;
  notes?: string | null;
  isCustomer?: boolean;
  isSupplier?: boolean;
  creditLimit?: number | null;
  paymentTermDays?: number | null;
};

const STATUS_META: Record<
  Counterparty['status'],
  { label: string; theme: 'success' | 'warning' | 'danger' }
> = {
  active: { label: 'Активен', theme: 'success' },
  liquidating: { label: 'Ликвидируется', theme: 'warning' },
  liquidated: { label: 'Ликвидирован', theme: 'danger' },
  bankrupt: { label: 'Банкрот', theme: 'danger' },
};

interface RequisitesField {
  label: string;
  value: ReactNode;
  wide?: boolean;
}

function isPresent(value: ReactNode): boolean {
  if (value === null || value === undefined || value === '' || value === '—') return false;
  return true;
}

function nonEmpty(value: string | null | undefined): value is string {
  return typeof value === 'string' && value.trim() !== '';
}

function FieldGrid({ fields }: { fields: RequisitesField[] }) {
  const visible = fields.filter((field) => isPresent(field.value));
  if (visible.length === 0) return null;

  return (
    <div className={styles.grid}>
      {visible.map((field) => (
        <div
          key={field.label}
          className={field.wide ? `${styles.field} ${styles.gridWide}` : styles.field}
        >
          <span className={styles.fieldLabel}>{field.label}</span>
          <span className={styles.fieldValue}>{field.value}</span>
        </div>
      ))}
    </div>
  );
}

function RequisitesSection({
  title,
  fields,
  children,
}: {
  title: string;
  fields: RequisitesField[];
  children?: ReactNode;
}) {
  const hasFields = fields.some((field) => isPresent(field.value));
  if (!hasFields && !children) return null;

  return (
    <section className={styles.requisitesSection}>
      <h3 className={styles.sectionSubtitle}>{title}</h3>
      <FieldGrid fields={fields} />
      {children}
    </section>
  );
}

interface BankAccount {
  accountNumber: string | null;
  bankName: string | null;
  bik: string | null;
  correspondentAccount: string | null;
}

/**
 * Список банковских реквизитов. Сейчас API отдаёт один комплект реквизитов
 * на контрагента, но блок рассчитан на несколько счетов: достаточно добавить
 * записи в массив, разметка и стили уже готовы.
 */
function bankAccountsOf(counterparty: Counterparty): BankAccount[] {
  return [
    {
      accountNumber: counterparty.accountNumber,
      bankName: counterparty.bankName,
      bik: counterparty.bik,
      correspondentAccount: counterparty.correspondentAccount,
    },
  ].filter((account) =>
    [account.accountNumber, account.bankName, account.bik, account.correspondentAccount].some(
      (value) => nonEmpty(value),
    ),
  );
}

/** Блок «Реквизиты»: все заполненные реквизиты контрагента как юрлица. */
export function CounterpartyRequisites({ counterparty }: { counterparty: Counterparty }) {
  const extended = counterparty as CounterpartyExtended;
  const legalEntityNames = useLegalEntityNameMap(
    counterparty.legalEntityId === null ? [] : [counterparty.legalEntityId],
  );
  const status = STATUS_META[counterparty.status];
  const syncedAt = counterparty.dadataSyncedAt ?? counterparty.syncedAt;
  const bankAccounts = bankAccountsOf(counterparty);

  const legalEntityName =
    counterparty.legalEntityId === null
      ? null
      : (legalEntityNames.get(counterparty.legalEntityId) ?? `Юрлицо #${counterparty.legalEntityId}`);

  const roles = [
    extended.isCustomer ? 'Покупатель' : null,
    extended.isSupplier ? 'Поставщик' : null,
  ]
    .filter((role): role is string => role !== null)
    .join(', ');

  const creditLimit =
    typeof extended.creditLimit === 'number' && extended.creditLimit > 0
      ? formatKopecks(asKopecks(extended.creditLimit))
      : null;

  const paymentTermDays =
    typeof extended.paymentTermDays === 'number' && extended.paymentTermDays > 0
      ? `${extended.paymentTermDays} дн.`
      : null;

  const hasAnyRequisite =
    [
      counterparty.inn,
      counterparty.kpp,
      counterparty.ogrn,
      counterparty.okved,
      counterparty.legalAddress,
      counterparty.actualAddress,
      counterparty.directorName,
      extended.email,
      extended.phone,
      extended.notes,
    ].some((value) => nonEmpty(value)) ||
    bankAccounts.length > 0 ||
    legalEntityName !== null ||
    roles !== '' ||
    creditLimit !== null ||
    paymentTermDays !== null;

  return (
    <Card view="outlined" className={styles.sectionCard} qa="counterparty-requisites">
      <div className={styles.sectionHeader}>
        <h2 className={styles.sectionTitle}>Реквизиты</h2>
        {syncedAt ? (
          <Text variant="caption-1" color="secondary">
            Обновлено {formatDateRu(syncedAt.slice(0, 10))}
          </Text>
        ) : null}
      </div>

      {!hasAnyRequisite ? (
        <Text color="secondary">Реквизиты не заполнены</Text>
      ) : (
        <>
          <RequisitesSection
            title="Идентификация"
            fields={[
              { label: 'ИНН', value: counterparty.inn },
              { label: 'КПП', value: counterparty.kpp },
              { label: 'ОГРН', value: counterparty.ogrn },
              { label: 'ОКВЭД', value: counterparty.okved },
              {
                label: 'Статус',
                value: (
                  <Label size="s" theme={status.theme}>
                    {status.label}
                  </Label>
                ),
              },
              { label: 'Внешний ID', value: counterparty.externalId },
            ]}
          />

          <RequisitesSection
            title="Адреса"
            fields={[
              { label: 'Юридический адрес', value: counterparty.legalAddress, wide: true },
              { label: 'Почтовый (фактический) адрес', value: counterparty.actualAddress, wide: true },
            ]}
          />

          <RequisitesSection
            title="Руководитель и контакты"
            fields={[
              { label: 'Руководитель', value: counterparty.directorName },
              { label: 'Телефон', value: extended.phone },
              { label: 'Email', value: extended.email },
              { label: 'Заметки', value: extended.notes, wide: true },
            ]}
          />

          <RequisitesSection
            title="Условия работы"
            fields={[
              { label: 'Ответственное юрлицо', value: legalEntityName },
              {
                label: 'Ответственный пользователь',
                value: counterparty.responsibleUserName ?? 'Не назначен',
              },
              {
                label: 'Доступен для всех',
                value: counterparty.isAvailableForAll ? (
                  <Label size="xs" theme="info">
                    Доступен для всех
                  </Label>
                ) : (
                  'Только для ответственного'
                ),
              },
              { label: 'Роли', value: roles },
              { label: 'Кредитный лимит', value: creditLimit },
              { label: 'Срок оплаты', value: paymentTermDays },
            ]}
          />

          <RequisitesSection title="Банковские реквизиты" fields={[]}>
            {bankAccounts.length === 0 ? (
              <Text color="secondary">Банковские реквизиты не указаны</Text>
            ) : (
              <div className={styles.bankList} data-qa="counterparty-bank-accounts">
                {bankAccounts.map((account, index) => (
                  <div
                    key={`${account.accountNumber ?? 'account'}-${index}`}
                    className={styles.bankCard}
                    data-qa="counterparty-bank-account"
                  >
                    <span className={styles.bankCardTitle}>
                      {account.bankName ?? 'Банк не указан'}
                    </span>
                    <div className={styles.bankGrid}>
                      {nonEmpty(account.accountNumber) ? (
                        <div className={styles.field}>
                          <span className={styles.fieldLabel}>Расчётный счёт</span>
                          <span className={styles.fieldValue}>{account.accountNumber}</span>
                        </div>
                      ) : null}
                      {nonEmpty(account.bik) ? (
                        <div className={styles.field}>
                          <span className={styles.fieldLabel}>БИК</span>
                          <span className={styles.fieldValue}>{account.bik}</span>
                        </div>
                      ) : null}
                      {nonEmpty(account.correspondentAccount) ? (
                        <div className={styles.field}>
                          <span className={styles.fieldLabel}>Корр. счёт</span>
                          <span className={styles.fieldValue}>{account.correspondentAccount}</span>
                        </div>
                      ) : null}
                    </div>
                  </div>
                ))}
              </div>
            )}
          </RequisitesSection>
        </>
      )}
    </Card>
  );
}
