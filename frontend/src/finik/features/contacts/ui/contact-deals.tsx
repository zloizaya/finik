/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

'use client';

import { useMemo } from 'react';
import { Button, Card, Label, PlaceholderContainer, Text } from '@gravity-ui/uikit';
import { ArrowRight, Briefcase } from '@gravity-ui/icons';
import { DEAL_STATUS_LABELS, DEAL_STATUS_THEMES } from '../../../entities/deal';
import { formatDateRu } from '../../../shared/lib/date';
import { formatKopecks } from '../../../shared/lib/money';
import { navigateToDeal, navigateToDeals } from '../../../app/router';
import { SectionLoader } from '../../../shared/ui';
import { useDealsQuery } from '../../deals/api/deals-api';
import { useModuleEnabled } from '../../modules/ui/module-gate';
import styles from './contacts.module.css';

function dealDate(dueDate: string | null, createdAt: string): string {
  return formatDateRu((dueDate ?? createdAt).slice(0, 10));
}

/** Карточка «Сделки»: сделки, в которых участвует контакт. */
export function ContactDeals({ contactId }: { contactId: number }) {
  const dealEnabled = useModuleEnabled('deal');
  const dealsQuery = useDealsQuery({ page: 1, perPage: 200 }, { enabled: dealEnabled });

  const deals = useMemo(
    () => (dealsQuery.data?.items ?? []).filter((deal) => deal.contactId === contactId),
    [dealsQuery.data, contactId],
  );

  if (!dealEnabled) return null;

  return (
    <Card view="outlined" className={styles.card} qa="contact-deals">
      <h2 className={styles.cardTitleLarge}>Сделки</h2>
      {dealsQuery.isLoading ? (
        <SectionLoader />
      ) : dealsQuery.isError ? (
        <Text color="danger">Не удалось загрузить сделки</Text>
      ) : deals.length === 0 ? (
        <PlaceholderContainer
          image={<Briefcase width={40} height={40} aria-hidden />}
          title="Сделок нет"
          description="Контакт пока не участвует ни в одной сделке"
          size="m"
          maxWidth={420}
          align="center"
          qa="contact-deals-empty"
        />
      ) : (
        <>
          <ul className={styles.dealList} data-qa="contact-deals-list">
            {deals.map((deal) => (
              <li key={deal.id} className={styles.dealItem} data-qa="contact-deal">
                <button
                  type="button"
                  className={styles.dealButton}
                  onClick={() => navigateToDeal(deal.id)}
                >
                  <span className={styles.dealTop}>
                    <span className={styles.dealTitle}>{deal.title}</span>
                    <span className={styles.dealAmount}>{formatKopecks(deal.amount)}</span>
                  </span>
                  <span className={styles.dealBottom}>
                    <Label size="xs" theme={DEAL_STATUS_THEMES[deal.status]}>
                      {DEAL_STATUS_LABELS[deal.status]}
                    </Label>
                    <span className={styles.dealDate}>
                      {dealDate(deal.dueDate, deal.createdAt)}
                    </span>
                  </span>
                </button>
              </li>
            ))}
          </ul>
          <div className={styles.dealFooter}>
            <Button view="flat" size="s" onClick={() => navigateToDeals()}>
              Все сделки
              <Button.Icon>
                <ArrowRight width={14} height={14} aria-hidden />
              </Button.Icon>
            </Button>
          </div>
        </>
      )}
    </Card>
  );
}
