'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useState } from 'react';
import { Button, Label, Table, Text } from '@gravity-ui/uikit';
import type { TableColumnConfig } from '@gravity-ui/uikit';
import { Pencil, Plus, TrashBin } from '@gravity-ui/icons';
import type { Currency } from '@/finik/entities/currency';
import { ApiError } from '@/finik/shared/api/http-client';
import { errorToMessage } from '@/finik/shared/lib/form';
import { notifyConflict, notifyError, notifySuccess } from '@/finik/shared/lib/toasts';
import { ConfirmDialog, ContentCard, EmptyState, ErrorState, SectionLoader } from '@/finik/shared/ui';
import { useCurrenciesQuery, useDeleteCurrencyMutation } from '@/finik/features/currency/api/currencies-api';
import { CurrencyFormModal } from './currency-form-modal';
import styles from '@/finik/shared/ui/crm-dictionaries.module.css';

/** Вкладка «Валюты»: справочник, scale (minorUnits), активность, 409 при использовании. */
export function CrmCurrenciesTab() {
  const query = useCurrenciesQuery();
  const deleteMutation = useDeleteCurrencyMutation();
  const [modal, setModal] = useState<{ open: boolean; currency: Currency | null }>({ open: false, currency: null });
  const [deleting, setDeleting] = useState<Currency | null>(null);

  const columns: TableColumnConfig<Currency>[] = [
    {
      id: 'code',
      name: 'Код',
      width: 90,
      template: (currency) => <span className={styles.currencyBadge}>{currency.code}</span>,
    },
    { id: 'name', name: 'Название', template: (currency) => currency.name },
    { id: 'symbol', name: 'Символ', template: (currency) => currency.symbol ?? '—' },
    { id: 'minorUnits', name: 'Знаков', align: 'end', template: (currency) => currency.minorUnits },
    { id: 'usage', name: 'Использований', align: 'end', template: (currency) => currency.usageCount },
    {
      id: 'active',
      name: 'Активность',
      template: (currency) => (
        <Label size="xs" theme={currency.isActive ? 'success' : 'normal'}>
          {currency.isActive ? 'активная' : 'выключена'}
        </Label>
      ),
    },
    {
      id: 'actions',
      name: '',
      align: 'end',
      template: (currency) => (
        <div className={styles.rowActions}>
          <Button view="flat" size="s" onClick={() => setModal({ open: true, currency })} aria-label="Изменить валюту">
            <Pencil width={16} height={16} />
          </Button>
          <Button
            view="flat-danger"
            size="s"
            onClick={() => setDeleting(currency)}
            aria-label="Удалить валюту"
            qa={`crm-currency-delete-${currency.code}`}
          >
            <TrashBin width={16} height={16} />
          </Button>
        </div>
      ),
    },
  ];

  if (query.isLoading) return <SectionLoader />;
  if (query.isError) {
    return <ErrorState message={errorToMessage(query.error)} onRetry={() => void query.refetch()} />;
  }

  const currencies = query.data ?? [];

  const confirmDelete = async () => {
    if (!deleting) return;
    try {
      await deleteMutation.mutateAsync(deleting.code);
      notifySuccess('Валюта удалена', deleting.code);
      setDeleting(null);
    } catch (error) {
      if (error instanceof ApiError && error.status === 409) notifyConflict(error.message);
      else notifyError('Не удалось удалить валюту', errorToMessage(error));
    }
  };

  return (
    <div className={styles.page}>
      <ContentCard className={styles.section}>
        <div className={styles.sectionHeader}>
          <div>
            <Text className={styles.sectionTitle}>Справочник валют</Text>
            <div className={styles.hint}>
              `minorUnits` задаёт число знаков после запятой: JPY — 0, RUB/USD — 2, KWD — 3. Код валюты неизменяем.
            </div>
          </div>
          <Button view="action" onClick={() => setModal({ open: true, currency: null })} qa="crm-currency-create">
            <Plus width={16} height={16} />
            Новая валюта
          </Button>
        </div>
        {currencies.length === 0 ? (
          <EmptyState title="Валют пока нет" />
        ) : (
          <Table width="max" data={currencies} columns={columns} getRowId={(currency) => currency.code} qa="crm-currencies-table" />
        )}
      </ContentCard>

      <CurrencyFormModal
        open={modal.open}
        currency={modal.currency}
        onClose={() => setModal({ open: false, currency: null })}
      />
      <ConfirmDialog
        open={deleting !== null}
        title="Удалить валюту?"
        message={<>Валюта {deleting?.code ?? ''} будет удалена. Используемую валюту удалить нельзя.</>}
        confirmLabel="Удалить"
        danger
        loading={deleteMutation.isPending}
        onConfirm={() => void confirmDelete()}
        onClose={() => setDeleting(null)}
      />
    </div>
  );
}
