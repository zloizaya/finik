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

import { useMemo, useState } from 'react';
import { useQueryClient } from '@tanstack/react-query';
import { Button, Icon, Label, Text } from '@gravity-ui/uikit';
import { ArrowRight, Briefcase, Plus } from '@gravity-ui/icons';
import {
  useDealPipelinesQuery,
  useDealTagsQuery,
  useDealTypesQuery,
  useDealsQuery,
} from '@/finik/features/deals/api/deals-api';
import { DealFormModal } from '@/finik/features/deals/ui/deal-form-modal';
import { useCurrencyCodesQuery } from '@/finik/features/currency/api/currencies-api';
import { useAuthStore } from '@/finik/features/auth/model/auth-store';
import { useModuleEnabled } from '@/finik/features/modules/ui/module-gate';
import { navigateToDeal, navigateToDeals } from '@/finik/app/router';
import {
  DEAL_STATUS_LABELS,
  DEAL_STATUS_THEMES,
  type Deal,
} from '@/finik/entities/deal';
import type { ImboxConversation } from '@/finik/entities/imbox';
import { qk } from '@/finik/shared/api/query-keys';
import { formatDateRu } from '@/finik/shared/lib/date';
import { formatKopecks } from '@/finik/shared/lib/money';
import { errorToMessage } from '@/finik/shared/lib/form';
import { hasRole } from '@/finik/shared/lib/permissions';
import { notifyError } from '@/finik/shared/lib/toasts';
import { ConfirmDialog, SectionLoader } from '@/finik/shared/ui';
import { useImboxLinkMutation } from '../api/imbox-api';
import styles from './imbox-deals-panel.module.css';

const DEALS_PAGE_SIZE = 50;

function dealDate(deal: Deal): string {
  return formatDateRu((deal.dueDate ?? deal.createdAt).slice(0, 10));
}

function ImboxDealCreateModal({
  conversation,
  onClose,
  onCreated,
}: {
  conversation: ImboxConversation;
  onClose: () => void;
  onCreated: (deal: Deal) => void;
}) {
  const pipelinesQuery = useDealPipelinesQuery();
  const typesQuery = useDealTypesQuery();
  const tagsQuery = useDealTagsQuery();
  const currencyCodesQuery = useCurrencyCodesQuery();
  const loading =
    pipelinesQuery.isLoading ||
    typesQuery.isLoading ||
    tagsQuery.isLoading ||
    currencyCodesQuery.isLoading;

  if (loading) {
    return null;
  }

  return (
    <DealFormModal
      open
      deal={null}
      pipelines={pipelinesQuery.data ?? []}
      types={typesQuery.data ?? []}
      tags={tagsQuery.data ?? []}
      currencyCodes={currencyCodesQuery.data}
      initialContactId={conversation.contactId}
      initialCounterpartyId={conversation.counterpartyId}
      onClose={onClose}
      onCreated={onCreated}
    />
  );
}

export function ImboxDealsPanel({
  conversation,
  canLink,
}: {
  conversation: ImboxConversation;
  canLink: boolean;
}) {
  const dealEnabled = useModuleEnabled('deal');
  const roles = useAuthStore((state) => state.roles);
  const permissions = useAuthStore((state) => state.permissions);
  const canCreateDeal =
    dealEnabled && (hasRole({ roles }, 'admin') || permissions.includes('deal/create'));
  const [createOpen, setCreateOpen] = useState(false);
  const [confirmOpen, setConfirmOpen] = useState(false);
  const queryClient = useQueryClient();
  const linkMutation = useImboxLinkMutation(conversation.id);

  const contactId = conversation.contactId;
  const counterpartyId = conversation.counterpartyId;

  const contactDealsQuery = useDealsQuery(
    { page: 1, perPage: DEALS_PAGE_SIZE, contactId },
    { enabled: dealEnabled && contactId !== null },
  );
  const counterpartyDealsQuery = useDealsQuery(
    { page: 1, perPage: DEALS_PAGE_SIZE, counterpartyId },
    { enabled: dealEnabled && counterpartyId !== null },
  );

  const deals = useMemo(() => {
    const merged = new Map<number, Deal>();
    for (const deal of [
      ...(contactDealsQuery.data?.items ?? []),
      ...(counterpartyDealsQuery.data?.items ?? []),
    ]) {
      merged.set(deal.id, deal);
    }

    return [...merged.values()].sort((left, right) => {
      const leftDate = left.updatedAt ?? left.createdAt;
      const rightDate = right.updatedAt ?? right.createdAt;

      return rightDate.localeCompare(leftDate) || right.id - left.id;
    });
  }, [contactDealsQuery.data, counterpartyDealsQuery.data]);

  if (!dealEnabled) {
    return null;
  }

  const isLoading = contactDealsQuery.isLoading || counterpartyDealsQuery.isLoading;
  const isError = contactDealsQuery.isError || counterpartyDealsQuery.isError;
  const hasClient = contactId !== null || counterpartyId !== null;

  const handleCreated = (deal: Deal): void => {
    void queryClient.invalidateQueries({ queryKey: qk.deals });
    void queryClient.invalidateQueries({ queryKey: qk.dealPipelines });

    if (conversation.dealId === null && canLink) {
      linkMutation.mutate(
        { entityType: 'deal', entityId: deal.id },
        {
          onError: (error) => {
            notifyError('Не удалось привязать сделку к диалогу', errorToMessage(error));
          },
        },
      );
    }
  };

  return (
    <>
      <div className={styles.root}>
        {canCreateDeal ? (
          <Button
            view="outlined"
            size="s"
            className={styles.createButton}
            onClick={() => setConfirmOpen(true)}
            disabled={createOpen || confirmOpen}
            qa="imbox-deal-create"
          >
            <Icon data={Plus} size={14} aria-hidden="true" />
            Создать сделку
          </Button>
        ) : null}

        {isLoading ? (
          <SectionLoader />
        ) : isError ? (
          <Text color="danger" variant="caption-1">
            Не удалось загрузить сделки
          </Text>
        ) : deals.length === 0 ? (
          <div className={styles.empty} data-qa="imbox-deals-empty">
            <Icon data={Briefcase} size={20} aria-hidden="true" />
            <Text color="complementary" variant="caption-1">
              {hasClient ? 'Сделок нет' : 'У диалога не указан контакт или компания'}
            </Text>
          </div>
        ) : (
          <ul className={styles.list} data-qa="imbox-deals-list">
            {deals.map((deal) => (
              <li key={deal.id} className={styles.item} data-qa="imbox-deal">
                <button
                  type="button"
                  className={styles.itemButton}
                  onClick={() => navigateToDeal(deal.id)}
                >
                  <span className={styles.itemTop}>
                    <span className={styles.itemTitle}>{deal.title}</span>
                    <span className={styles.itemAmount}>{formatKopecks(deal.amount)}</span>
                  </span>
                  <span className={styles.itemBottom}>
                    <Label size="xs" theme={DEAL_STATUS_THEMES[deal.status]}>
                      {DEAL_STATUS_LABELS[deal.status]}
                    </Label>
                    <Text color="complementary" variant="caption-2">
                      {dealDate(deal)}
                    </Text>
                  </span>
                </button>
              </li>
            ))}
          </ul>
        )}

        {deals.length > 0 ? (
          <Button
            view="flat"
            size="s"
            className={styles.allDealsButton}
            onClick={() => navigateToDeals()}
            qa="imbox-deals-all"
          >
            Все сделки
            <Icon data={ArrowRight} size={14} aria-hidden="true" />
          </Button>
        ) : null}
      </div>

      <ConfirmDialog
        open={confirmOpen}
        title="Создать сделку?"
        message="Будет открыта форма создания сделки для клиента диалога с предзаполненными контактом и компанией."
        confirmLabel="Создать"
        loading={false}
        onConfirm={() => {
          setConfirmOpen(false);
          setCreateOpen(true);
        }}
        onClose={() => setConfirmOpen(false)}
      />

      {createOpen && canCreateDeal ? (
        <ImboxDealCreateModal
          conversation={conversation}
          onClose={() => setCreateOpen(false)}
          onCreated={handleCreated}
        />
      ) : null}
    </>
  );
}
