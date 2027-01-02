/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

'use client';

import { useState } from 'react';
import type { ReactNode } from 'react';
import {
  Button,
  Card,
  DropdownMenu,
  Flex,
  Icon,
  Label,
  Text,
  Tooltip,
} from '@gravity-ui/uikit';
import type { DropdownMenuItem } from '@gravity-ui/uikit';
import { Copy, EllipsisVertical, Pencil, TrashBin } from '@gravity-ui/icons';
import type { Counterparty, CounterpartyRequisite } from '../../../entities/counterparty';
import {
  useCounterpartyRequisitesQuery,
  useDeleteCounterpartyRequisiteMutation,
  useUpdateCounterpartyRequisiteMutation,
} from '../api/counterparties-api';
import { useLegalEntityNameMap } from '../../legal-entity/api/legal-entity-api';
import { usePermission } from '../../../shared/lib/permissions';
import { PERMISSIONS } from '../../../shared/lib/permissions';
import { formatDateRu } from '../../../shared/lib/date';
import { asKopecks, formatKopecks } from '../../../shared/lib/money';
import { notifyError, notifySuccess } from '../../../shared/lib/toasts';
import { ConfirmDialog, ErrorState, SectionLoader } from '../../../shared/ui';
import { CounterpartyRequisiteFormModal } from './counterparty-requisite-form-modal';
import styles from './counterparty-sections.module.css';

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

function copyText(value: string, label: string) {
  void navigator.clipboard.writeText(value).then(
    () => notifySuccess('Скопировано', label),
    () => notifyError('Не удалось скопировать', label),
  );
}

function CopyValue({
  value,
  label,
  qa,
}: {
  value: string | null | undefined;
  label: string;
  qa?: string;
}) {
  if (!nonEmpty(value)) return <Text color="secondary">—</Text>;
  return (
    <span className={styles.copyValue}>
      <span>{value}</span>
      <Tooltip content={`Скопировать: ${label}`}>
        <Button
          view="flat"
          size="s"
          aria-label={`Скопировать: ${label}`}
          qa={qa}
          onClick={() => copyText(value, label)}
        >
          <Icon data={Copy} size={14} aria-hidden />
        </Button>
      </Tooltip>
    </span>
  );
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
  headerAction,
}: {
  title: string;
  fields: RequisitesField[];
  children?: ReactNode;
  headerAction?: ReactNode;
}) {
  const hasFields = fields.some((field) => isPresent(field.value));
  if (!hasFields && !children) return null;

  return (
    <section className={styles.requisitesSection}>
      <Flex alignItems="center" justifyContent="space-between" gap="2" wrap>
        <h3 className={styles.sectionSubtitle}>{title}</h3>
        {headerAction}
      </Flex>
      <FieldGrid fields={fields} />
      {children}
    </section>
  );
}

function RequisiteCard({
  requisite,
  canUpdate,
  canDelete,
  onEdit,
  onSetDefault,
  onDelete,
  settingDefault,
}: {
  requisite: CounterpartyRequisite;
  canUpdate: boolean;
  canDelete: boolean;
  onEdit: () => void;
  onSetDefault: () => void;
  onDelete: () => void;
  settingDefault: boolean;
}) {
  const menuItems: DropdownMenuItem[] = [];
  if (canUpdate) {
    menuItems.push({
      text: 'Изменить',
      iconStart: <Pencil width={16} height={16} aria-hidden />,
      action: onEdit,
    });
    if (!requisite.isDefault) {
      menuItems.push({
        text: 'Сделать по умолчанию',
        action: onSetDefault,
        disabled: settingDefault,
      });
    }
  }
  if (canDelete) {
    menuItems.push({
      text: 'Удалить',
      iconStart: <TrashBin width={16} height={16} aria-hidden />,
      action: onDelete,
      theme: 'danger',
    });
  }

  const summary = [
    `Банк: ${requisite.bankName ?? '—'}`,
    `БИК: ${requisite.bankBik ?? '—'}`,
    `Р/с: ${requisite.bankAccount ?? '—'}`,
    `К/с: ${requisite.bankCorrespondentAccount ?? '—'}`,
  ].join('\n');

  return (
    <div className={styles.bankCard} data-qa="counterparty-bank-account">
      <Flex alignItems="center" justifyContent="space-between" gap="2" wrap>
        <Flex alignItems="center" gap="2" wrap>
          <span className={styles.bankCardTitle}>{requisite.name || 'Банковские реквизиты'}</span>
          {requisite.isDefault ? (
            <Label size="xs" theme="success" qa="counterparty-requisite-default-badge">
              По умолчанию
            </Label>
          ) : null}
          {!requisite.bankName ||
          !requisite.bankBik ||
          !requisite.bankAccount ||
          !requisite.bankCorrespondentAccount ? (
            <Label size="xs" theme="warning">
              Заполнены не полностью
            </Label>
          ) : null}
        </Flex>
        <Flex alignItems="center" gap="1">
          <Tooltip content="Скопировать банковские реквизиты">
            <Button
              view="flat"
              size="s"
              aria-label="Скопировать банковские реквизиты"
              qa="counterparty-requisite-copy-all"
              onClick={() => copyText(summary, requisite.name || 'банковские реквизиты')}
            >
              <Icon data={Copy} size={16} aria-hidden />
            </Button>
          </Tooltip>
          {menuItems.length > 0 ? (
            <DropdownMenu
              aria-label={`Действия с реквизитами ${requisite.name}`}
              icon={<EllipsisVertical width={16} height={16} />}
              size="m"
              items={menuItems}
            />
          ) : null}
        </Flex>
      </Flex>
      <div className={styles.bankGrid}>
        <div className={styles.field}>
          <span className={styles.fieldLabel}>Банк</span>
          <span className={styles.fieldValue}>{requisite.bankName ?? '—'}</span>
        </div>
        <div className={styles.field}>
          <span className={styles.fieldLabel}>БИК</span>
          <span className={styles.fieldValue}>
            <CopyValue value={requisite.bankBik} label="БИК" />
          </span>
        </div>
        <div className={styles.field}>
          <span className={styles.fieldLabel}>Расчётный счёт</span>
          <span className={styles.fieldValue}>
            <CopyValue value={requisite.bankAccount} label="расчётный счёт" />
          </span>
        </div>
        <div className={styles.field}>
          <span className={styles.fieldLabel}>Корреспондентский счёт</span>
          <span className={styles.fieldValue}>
            <CopyValue value={requisite.bankCorrespondentAccount} label="корреспондентский счёт" />
          </span>
        </div>
      </div>
    </div>
  );
}

interface BankAccount {
  accountNumber: string | null;
  bankName: string | null;
  bik: string | null;
  correspondentAccount: string | null;
}

/** Fallback на legacy-поля для карточек, где ещё не перенесены реквизиты. */
function legacyBankAccountsOf(counterparty: Counterparty): BankAccount[] {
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

/** Блок «Реквизиты»: реквизиты, руководитель, контакты и банковские счета контрагента. */
export function CounterpartyRequisites({ counterparty }: { counterparty: Counterparty }) {
  const extended = counterparty as CounterpartyExtended;
  const legalEntityNames = useLegalEntityNameMap(
    counterparty.legalEntityId === null ? [] : [counterparty.legalEntityId],
  );
  const status = STATUS_META[counterparty.status];
  const syncedAt = counterparty.dadataSyncedAt ?? counterparty.syncedAt;

  const canCreate = usePermission(PERMISSIONS.counterpartyRequisiteCreate);
  const canUpdate = usePermission(PERMISSIONS.counterpartyRequisiteUpdate);
  const canDelete = usePermission(PERMISSIONS.counterpartyRequisiteDelete);

  const requisitesQuery = useCounterpartyRequisitesQuery(counterparty.id);
  const updateRequisite = useUpdateCounterpartyRequisiteMutation();
  const deleteRequisite = useDeleteCounterpartyRequisiteMutation();

  const [modalOpen, setModalOpen] = useState(false);
  const [editing, setEditing] = useState<CounterpartyRequisite | null>(null);
  const [deleting, setDeleting] = useState<CounterpartyRequisite | null>(null);
  const [settingDefaultId, setSettingDefaultId] = useState<number | null>(null);

  const requisites = requisitesQuery.data ?? [];
  const legacyAccounts = legacyBankAccountsOf(counterparty);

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
      counterparty.directorStatus,
      counterparty.directorBasis,
      extended.email,
      extended.phone,
      extended.notes,
    ].some((value) => nonEmpty(value)) ||
    requisites.length > 0 ||
    legacyAccounts.length > 0 ||
    legalEntityName !== null ||
    roles !== '' ||
    creditLimit !== null ||
    paymentTermDays !== null;

  const setDefault = (requisite: CounterpartyRequisite) => {
    setSettingDefaultId(requisite.id);
    updateRequisite.mutate(
      {
        counterpartyId: counterparty.id,
        requisiteId: requisite.id,
        payload: { isDefault: true },
      },
      {
        onSuccess: () => notifySuccess('Реквизит по умолчанию изменён', requisite.name),
        onError: (error) => notifyError('Не удалось изменить реквизит по умолчанию', error.message),
        onSettled: () => setSettingDefaultId(null),
      },
    );
  };

  const confirmDelete = () => {
    if (!deleting) return;
    deleteRequisite.mutate(
      { counterpartyId: counterparty.id, requisiteId: deleting.id },
      {
        onSuccess: () => {
          notifySuccess('Банковские реквизиты удалены', deleting.name);
          setDeleting(null);
        },
        onError: (error) => notifyError('Не удалось удалить реквизиты', error.message),
      },
    );
  };

  const addButton = canCreate ? (
    <Button
      view="outlined"
      size="s"
      onClick={() => {
        setEditing(null);
        setModalOpen(true);
      }}
      qa="counterparty-requisite-add"
    >
      Добавить реквизиты
    </Button>
  ) : null;

  let bankContent: ReactNode;
  if (requisitesQuery.isLoading) {
    bankContent = <SectionLoader />;
  } else if (requisitesQuery.isError) {
    bankContent = (
      <ErrorState
        message={requisitesQuery.error.message}
        onRetry={() => void requisitesQuery.refetch()}
      />
    );
  } else if (requisites.length === 0) {
    if (legacyAccounts.length > 0) {
      bankContent = (
        <div className={styles.bankList} data-qa="counterparty-bank-accounts">
          {legacyAccounts.map((account, index) => (
            <div
              key={`${account.accountNumber ?? 'account'}-${index}`}
              className={styles.bankCard}
              data-qa="counterparty-bank-account"
            >
              <span className={styles.bankCardTitle}>
                {account.bankName ?? 'Банк не указан'}
              </span>
              <div className={styles.bankGrid}>
                <div className={styles.field}>
                  <span className={styles.fieldLabel}>Расчётный счёт</span>
                  <span className={styles.fieldValue}>
                    <CopyValue value={account.accountNumber} label="расчётный счёт" />
                  </span>
                </div>
                <div className={styles.field}>
                  <span className={styles.fieldLabel}>БИК</span>
                  <span className={styles.fieldValue}>
                    <CopyValue value={account.bik} label="БИК" />
                  </span>
                </div>
                <div className={styles.field}>
                  <span className={styles.fieldLabel}>Корр. счёт</span>
                  <span className={styles.fieldValue}>
                    <CopyValue value={account.correspondentAccount} label="корреспондентский счёт" />
                  </span>
                </div>
              </div>
            </div>
          ))}
        </div>
      );
    } else {
      bankContent = (
        <div className={styles.requisitesEmpty} data-qa="counterparty-requisites-empty">
          <Text color="secondary">Банковские реквизиты не указаны</Text>
          {canCreate ? (
            <Button
              view="action"
              size="m"
              onClick={() => {
                setEditing(null);
                setModalOpen(true);
              }}
              qa="counterparty-requisite-add-empty"
            >
              Добавить реквизиты
            </Button>
          ) : null}
        </div>
      );
    }
  } else {
    bankContent = (
      <div className={styles.bankList} data-qa="counterparty-bank-accounts">
        {requisites.map((requisite) => (
          <RequisiteCard
            key={requisite.id}
            requisite={requisite}
            canUpdate={canUpdate}
            canDelete={canDelete}
            onEdit={() => {
              setEditing(requisite);
              setModalOpen(true);
            }}
            onSetDefault={() => setDefault(requisite)}
            onDelete={() => setDeleting(requisite)}
            settingDefault={settingDefaultId === requisite.id}
          />
        ))}
      </div>
    );
  }

  return (
    <>
      <Card view="outlined" className={styles.sectionCard} qa="counterparty-requisites">
        <div className={styles.sectionHeader}>
          <Flex alignItems="center" gap="2" wrap>
            <h2 className={styles.sectionTitle}>Реквизиты</h2>
            {requisites.length > 0 ? addButton : null}
          </Flex>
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
                { label: 'ИНН', value: <CopyValue value={counterparty.inn} label="ИНН" /> },
                { label: 'КПП', value: <CopyValue value={counterparty.kpp} label="КПП" /> },
                { label: 'ОГРН', value: <CopyValue value={counterparty.ogrn} label="ОГРН" /> },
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
                { label: 'Должность', value: counterparty.directorStatus },
                { label: 'Основание полномочий', value: counterparty.directorBasis, wide: true },
                {
                  label: 'Телефон',
                  value: nonEmpty(extended.phone) ? (
                    <a className={styles.link} href={`tel:${extended.phone}`}>
                      {extended.phone}
                    </a>
                  ) : null,
                },
                {
                  label: 'Email',
                  value: nonEmpty(extended.email) ? (
                    <a className={styles.link} href={`mailto:${extended.email}`}>
                      {extended.email}
                    </a>
                  ) : null,
                },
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

            <RequisitesSection title="Банковские реквизиты" fields={[]} headerAction={addButton}>
              {bankContent}
            </RequisitesSection>
          </>
        )}
      </Card>

      <CounterpartyRequisiteFormModal
        open={modalOpen}
        counterpartyId={counterparty.id}
        requisite={editing}
        hasRequisites={requisites.length > 0}
        onClose={() => {
          setModalOpen(false);
          setEditing(null);
        }}
      />

      <ConfirmDialog
        open={deleting !== null}
        title="Удалить банковские реквизиты?"
        message={
          deleting?.isDefault
            ? 'Это реквизит по умолчанию. Документы без явного выбора начнут использовать другой реквизит по умолчанию или legacy-данные.'
            : 'Реквизит будет удалён. Документы, где он выбран явно, перейдут на реквизит по умолчанию.'
        }
        confirmLabel="Удалить"
        danger
        loading={deleteRequisite.isPending}
        onConfirm={confirmDelete}
        onClose={() => setDeleting(null)}
      />
    </>
  );
}
