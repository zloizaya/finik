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

'use client';

import { useMemo, useState } from 'react';
import { Button, DropdownMenu, Label, Select, Table, Text, TextInput } from '@gravity-ui/uikit';
import type { TableColumnConfig } from '@gravity-ui/uikit';
import { DatePicker } from '@gravity-ui/date-components';
import { ArrowRotateLeft, CloudArrowUpIn, Pencil, Plus, TrashBin } from '@gravity-ui/icons';
import { ContentCard, DataPagination, EmptyState, ErrorState, FilterBar, SectionLoader } from '../../../shared/ui';
import { ConfirmDialog } from '../../../shared/ui/confirm-dialog';
import { usePageState } from '../../../shared/lib/use-pagination';
import { asKopecks, formatKopecks } from '../../../shared/lib/money';
import { formatDateRu, fromApiDate, toApiDate, today } from '../../../shared/lib/date';
import { errorToMessage } from '../../../shared/lib/form';
import { notifyError, notifySuccess, notifyWarning } from '../../../shared/lib/toasts';
import type { CurrencyRate, CurrencyRateFilters, CurrencyRateSource } from '../../../entities/currency-rate';
import {
  useCurrencyRatesQuery,
  useDeleteCurrencyRateMutation,
  useImportCbrRatesMutation,
} from '../api/currency-api';
import { CurrencyRateFormModal } from './currency-rate-form-modal';
import styles from './currency-rates-tab.module.css';

const CURRENCY_CODE_LENGTH = 3;

const SOURCE_LABEL: Record<string, string> = {
  cbr: 'ЦБ РФ',
  manual: 'вручную',
};

function isValidCode(value: string | null): boolean {
  return value === null || /^[A-Z]{3}$/.test(value);
}

/** Курс в минорных единицах базовой валюты → «92,50 ₽ за 1 USD». */
function formatRate(rate: CurrencyRate): string {
  return `${formatKopecks(asKopecks(rate.rate), rate.baseCurrency)} за 1 ${rate.currency}`;
}

/** Вкладка «Валюты» на странице настроек: курсы валют и импорт с ЦБ РФ. */
export function CurrencyRatesTab() {
  const [from, setFrom] = useState('');
  const [to, setTo] = useState('');
  const [date, setDate] = useState('');
  const [source, setSource] = useState<string>('all');

  const [editing, setEditing] = useState<CurrencyRate | null>(null);
  const [creating, setCreating] = useState(false);
  const [deleting, setDeleting] = useState<CurrencyRate | null>(null);

  const paging = usePageState();

  const filters: CurrencyRateFilters = useMemo(
    () => ({
      from: isValidCode(from) && from.length === CURRENCY_CODE_LENGTH ? from : null,
      to: isValidCode(to) && to.length === CURRENCY_CODE_LENGTH ? to : null,
      date: date || null,
      source: source === 'all' ? null : (source as CurrencyRateSource),
    }),
    [from, to, date, source],
  );

  const ratesQuery = useCurrencyRatesQuery(filters, paging.params);
  const deleteMutation = useDeleteCurrencyRateMutation();
  const importMutation = useImportCbrRatesMutation();

  const handleImport = async () => {
    try {
      const result = await importMutation.mutateAsync(date || undefined);
      if (result.imported > 0) {
        notifySuccess(
          'Курсы загружены',
          `${result.date}: импортировано ${result.imported}, пропущено ${result.skipped}`,
        );
      } else {
        notifyWarning(
          'Курсы не загружены',
          `За ${result.date} не импортировано ни одного курса (пропущено ${result.skipped}). Проверьте, что базовая валюта ${result.baseCurrency} есть и активна в справочнике валют.`,
        );
      }
    } catch (error) {
      notifyError('Не удалось загрузить курсы', errorToMessage(error));
    }
  };

  const handleDelete = async (rate: CurrencyRate) => {
    setDeleting(null);
    try {
      await deleteMutation.mutateAsync(rate.id);
      notifySuccess('Курс удалён', `${rate.currency}/${rate.baseCurrency} на ${formatDateRu(rate.rateDate)}`);
    } catch (error) {
      notifyError('Не удалось удалить курс', errorToMessage(error));
    }
  };

  const columns: TableColumnConfig<CurrencyRate>[] = [
    {
      id: 'pair',
      name: 'Пара',
      template: (rate) => (
        <Text variant="body-2" qa={`currency-rate-pair-${rate.id}`}>
          {rate.currency}/{rate.baseCurrency}
        </Text>
      ),
    },
    {
      id: 'rate',
      name: 'Курс',
      template: (rate) => <span>{formatRate(rate)}</span>,
    },
    {
      id: 'rateDate',
      name: 'Дата',
      template: (rate) => (
        <Text variant="body-2" color="secondary">
          {formatDateRu(rate.rateDate)}
        </Text>
      ),
    },
    {
      id: 'source',
      name: 'Источник',
      template: (rate) => (
        <Label theme={rate.source === 'cbr' ? 'info' : 'normal'} size="xs">
          {SOURCE_LABEL[rate.source] ?? rate.source}
        </Label>
      ),
    },
    {
      id: 'actions',
      name: '',
      align: 'end',
      sticky: 'end',
      template: (rate) => (
        <DropdownMenu
          aria-label={`Действия с курсом ${rate.currency}/${rate.baseCurrency}`}
          items={[
            {
              action: () => setEditing(rate),
              text: 'Изменить',
              iconStart: <Pencil width={16} height={16} />,
              qa: `currency-rate-edit-${rate.id}`,
            },
            {
              action: () => setDeleting(rate),
              text: 'Удалить',
              iconStart: <TrashBin width={16} height={16} />,
              qa: `currency-rate-delete-${rate.id}`,
            },
          ]}
        />
      ),
    },
  ];

  const conversion = ratesQuery.data?.conversion;
  const showConversion = Boolean(filters.from && filters.to);

  let content: React.ReactNode;
  if (ratesQuery.isLoading) {
    content = <SectionLoader />;
  } else if (ratesQuery.isError) {
    content = (
      <ErrorState message={ratesQuery.error.message} onRetry={() => void ratesQuery.refetch()} />
    );
  } else if (!ratesQuery.data || ratesQuery.data.items.length === 0) {
    content = (
      <EmptyState
        title="Курсы не найдены"
        description="Загрузите курсы с ЦБ РФ или добавьте курс вручную — без курсов отчёты не смогут пересчитать суммы в базовую валюту."
      />
    );
  } else {
    content = (
      <Table
        columns={columns}
        data={ratesQuery.data.items}
        qa="currency-rates-table"
        width="max"
      />
    );
  }

  return (
    <div className={styles.page}>
      <div className={styles.toolbar}>
        <FilterBar>
          <div className={styles.filterField}>
            <TextInput
              label="Валюта"
              placeholder="USD"
              value={from}
              controlProps={{ maxLength: CURRENCY_CODE_LENGTH }}
              onUpdate={(value) => {
                setFrom(value.toUpperCase());
                paging.reset();
              }}
              validationState={isValidCode(from) ? undefined : 'invalid'}
              errorMessage="Три буквы кода валюты"
              qa="currency-rate-filter-from"
            />
          </div>
          <div className={styles.filterField}>
            <TextInput
              label="Базовая"
              placeholder="RUB"
              value={to}
              controlProps={{ maxLength: CURRENCY_CODE_LENGTH }}
              onUpdate={(value) => {
                setTo(value.toUpperCase());
                paging.reset();
              }}
              validationState={isValidCode(to) ? undefined : 'invalid'}
              errorMessage="Три буквы кода валюты"
              qa="currency-rate-filter-to"
            />
          </div>
          <div className={styles.filterField} data-qa="currency-rate-filter-date">
            <DatePicker
              label="Дата курса"
              value={fromApiDate(date)}
              onUpdate={(value) => {
                setDate(value ? toApiDate(value) : '');
                paging.reset();
              }}
            />
          </div>
          <div className={styles.filterField}>
            <Select
              label="Источник"
              width="max"
              value={[source]}
              options={[
                { value: 'all', content: 'Любой' },
                { value: 'cbr', content: 'ЦБ РФ' },
                { value: 'manual', content: 'Вручную' },
              ]}
              onUpdate={(value) => {
                setSource(value[0] ?? 'all');
                paging.reset();
              }}
              qa="currency-rate-filter-source"
            />
          </div>
          <Button
            view="flat"
            onClick={() => {
              setFrom('');
              setTo('');
              setDate('');
              setSource('all');
              paging.reset();
            }}
            qa="currency-rate-filters-reset"
          >
            <ArrowRotateLeft width={16} height={16} />
            Сбросить
          </Button>
        </FilterBar>

        <div className={styles.actions}>
          <Button
            view="action"
            onClick={() => setCreating(true)}
            qa="currency-rate-create"
          >
            <Plus width={16} height={16} />
            Добавить курс
          </Button>
          <Button
            view="outlined"
            loading={importMutation.isPending}
            onClick={() => void handleImport()}
            qa="currency-rate-import"
          >
            <CloudArrowUpIn width={16} height={16} />
            Загрузить с ЦБ
          </Button>
        </div>
      </div>

      {showConversion && (
        <div className={styles.conversion} data-qa="currency-rate-conversion">
          {conversion && conversion.rate !== null ? (
            <span>
              1 {conversion.from} = {formatKopecks(asKopecks(conversion.rate), conversion.to)} на{' '}
              {date ? formatDateRu(date) : 'последнюю дату'}
            </span>
          ) : (
            <span>
              Курс {filters.from}/{filters.to} на выбранную дату не найден
            </span>
          )}
        </div>
      )}

      <ContentCard className={styles.tableCard} ariaLabel="Таблица курсов валют">
        {content}
      </ContentCard>

      <DataPagination page={ratesQuery.data} onPageChange={paging.onPageChange} />

      <CurrencyRateFormModal
        rate={editing}
        open={creating || editing !== null}
        defaultDate={date || today()}
        onClose={() => {
          setCreating(false);
          setEditing(null);
        }}
      />

      <ConfirmDialog
        open={deleting !== null}
        title="Удалить курс?"
        message={
          <>
            Курс {deleting?.currency}/{deleting?.baseCurrency} на{' '}
            {deleting ? formatDateRu(deleting.rateDate) : ''} будет удалён. Отчёты за эту дату
            не смогут пересчитать суммы по этой паре.
          </>
        }
        confirmLabel="Удалить"
        danger
        loading={deleteMutation.isPending}
        onConfirm={() => {
          if (deleting) void handleDelete(deleting);
        }}
        onClose={() => setDeleting(null)}
      />
    </div>
  );
}
