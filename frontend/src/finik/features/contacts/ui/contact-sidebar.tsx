/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useMemo } from 'react';
import { Card, Flex, Icon, Label, Text } from '@gravity-ui/uikit';
import { ArrowRight, Envelope, Handset, OfficeBadge, Person } from '@gravity-ui/icons';
import type { Contact } from '../../../entities/contact';
import { formatPhone } from '../../../entities/contact';
import { isCustomFieldVisible, type CustomField } from '../../../entities/custom-field';
import type { User } from '../../../entities/user';
import { formatDateRu, formatDateTimeRu } from '../../../shared/lib/date';
import { navigateToCounterparty } from '../../../app/router';
import { useMeQuery, useUsersQuery } from '../../auth/api/auth-api';
import { useAuthStore } from '../../auth/model/auth-store';
import { useModuleEnabled } from '../../modules/ui/module-gate';
import { useCustomFieldsQuery } from '../../custom-fields/api/custom-fields-api';
import { useCustomReferenceData } from '../../custom-fields/lib/use-custom-reference-data';
import { CustomFieldsCard } from '../../custom-fields/ui/custom-fields-card';
import styles from './contacts.module.css';

const EMPTY = (
  <Text color="secondary">
    Не указано
  </Text>
);

function userDisplayName(user: User): string {
  const name = [user.lastName, user.firstName, user.middleName]
    .filter((part): part is string => Boolean(part && part.trim() !== ''))
    .join(' ')
    .trim();
  return name !== '' ? name : user.email;
}

function tagTheme(tag: string): 'warning' | 'danger' | 'unknown' {
  const normalized = tag.trim().toLowerCase();
  if (normalized.includes('vip') || normalized.includes('вип')) return 'warning';
  if (normalized.includes('горяч')) return 'danger';
  return 'unknown';
}

function InfoItem({
  label,
  icon,
  value,
  qa,
}: {
  label: string;
  icon?: React.ReactNode;
  value: React.ReactNode;
  qa?: string;
}) {
  return (
    <div className={styles.infoItem}>
      <span className={styles.infoLabel}>{label}</span>
      <span className={styles.infoValue} data-qa={qa}>
        {icon ? <span className={styles.infoIcon}>{icon}</span> : null}
        <span className={styles.infoContent}>{value}</span>
      </span>
    </div>
  );
}

/** Боковая карточка контакта: связь с контрагентом, реквизиты, юрлицо и теги. */
export function ContactSidebar({ contact }: { contact: Contact }) {
  const counterpartyId = contact.counterpartyId;
  const counterpartyEnabled = useModuleEnabled('counterparty');
  const contactEnabled = useModuleEnabled('contact');
  const phone = formatPhone(contact.phone);

  const customFieldsQuery = useCustomFieldsQuery('contact', { enabled: contactEnabled });
  const customCardFields = useMemo<CustomField[]>(
    () =>
      (customFieldsQuery.data ?? []).filter((field) => isCustomFieldVisible(field, 'card')),
    [customFieldsQuery.data],
  );
  const customReferenceData = useCustomReferenceData(
    customCardFields,
    contact.customFields,
  );

  const canReadUsers = useAuthStore((state) => state.grants.users === true);
  const users = useUsersQuery(canReadUsers);
  const me = useMeQuery(true);

  const responsibleName = useMemo(() => {
    if (contact.responsibleName) return contact.responsibleName;
    const responsibleId = contact.responsibleId;
    if (responsibleId === null) return null;
    const found = (users.data ?? []).find((user) => Number(user.userId) === responsibleId);
    if (found) return userDisplayName(found);
    if (me.data && Number(me.data.userId) === responsibleId) return userDisplayName(me.data);
    return `Пользователь #${responsibleId}`;
  }, [contact.responsibleName, contact.responsibleId, users.data, me.data]);

  return (
    <Card view="outlined" className={styles.card} qa="contact-sidebar">
      <h2 className={styles.cardTitle}>Связи и служебная информация</h2>
      <div className={`${styles.infoGrid} ${styles.infoGridStack}`}>
        <InfoItem
          label="Контрагент"
          icon={<Icon data={OfficeBadge} size={14} />}
          value={
            counterpartyId !== null && contact.counterpartyName ? (
              counterpartyEnabled ? (
                <button
                  type="button"
                  className={styles.sidebarLink}
                  onClick={() => navigateToCounterparty(counterpartyId)}
                  data-qa="contact-sidebar-counterparty"
                >
                  {contact.counterpartyName}
                  <ArrowRight width={14} height={14} aria-hidden />
                </button>
              ) : (
                contact.counterpartyName
              )
            ) : (
              <Text color="secondary">Самостоятельный клиент</Text>
            )
          }
        />
        <InfoItem label="Должность" value={contact.position ?? EMPTY} />
        <InfoItem
          label="Телефон"
          icon={<Icon data={Handset} size={14} />}
          value={phone ?? EMPTY}
        />
        <InfoItem
          label="Email"
          icon={<Icon data={Envelope} size={14} />}
          value={contact.email ?? EMPTY}
        />
        <InfoItem
          label="Ответственный пользователь"
          icon={<Icon data={Person} size={14} />}
          value={
            contact.isAvailableForAll ? (
              <Label size="xs" theme="info">
                Доступен для всех
              </Label>
            ) : (
              responsibleName ?? <Text color="secondary">Не назначен</Text>
            )
          }
          qa="contact-responsible-user"
        />
        <InfoItem label="Создан" value={formatDateRu(contact.createdAt.slice(0, 10))} />
        <InfoItem
          label="Обновлён"
          value={
            contact.updatedAt
              ? formatDateTimeRu(contact.updatedAt.slice(0, 16).replace('T', ' '))
              : '—'
          }
        />
        {contact.tags.length > 0 ? (
          <InfoItem
            label="Теги"
            value={
              <Flex gap={1} wrap="wrap">
                {contact.tags.map((tag) => (
                  <Label key={tag} size="xs" theme={tagTheme(tag)}>
                    {tag}
                  </Label>
                ))}
              </Flex>
            }
          />
        ) : null}
      </div>
      {customCardFields.length > 0 ? (
        <CustomFieldsCard
          entityType="contact"
          fields={customCardFields}
          values={contact.customFields ?? {}}
          referenceData={customReferenceData}
          currency="RUB"
        />
      ) : null}
      {contact.notes ? <p className={styles.notes}>{contact.notes}</p> : null}
    </Card>
  );
}
