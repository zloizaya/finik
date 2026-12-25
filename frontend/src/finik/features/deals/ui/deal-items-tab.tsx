'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useState } from 'react';
import { Button, Label, Select, Table, Text, TextInput } from '@gravity-ui/uikit';
import type { TableColumnConfig } from '@gravity-ui/uikit';
import { Plus, TrashBin } from '@gravity-ui/icons';
import type { DealItem } from '../../../entities/deal';
import { useModuleEnabled } from '../../modules/ui/module-gate';
import { useAllProductsQuery } from '../../inventory/api/inventory-api';
import { asKopecks, type Kopecks } from '../../../shared/lib/money';
import { formatDealAmount } from './deal-money';
import styles from './deal-detail.module.css';
import {
  useCreateDealItemMutation,
  useDealItemsQuery,
  useDeleteDealItemMutation,
  useUpdateDealItemMutation,
} from '../api/deals-api';
import { errorToMessage } from '../../../shared/lib/form';
import { notifyError, notifySuccess } from '../../../shared/lib/toasts';

interface Props {
  dealId: number;
  currency: string;
  dealAmount: Kopecks;
  canManage: boolean;
}

export function DealItemsTab({ dealId, currency, dealAmount, canManage }: Props) {
  const itemsQuery = useDealItemsQuery(dealId);
  const createMutation = useCreateDealItemMutation(dealId);
  const updateMutation = useUpdateDealItemMutation(dealId);
  const deleteMutation = useDeleteDealItemMutation(dealId);
  const inventoryEnabled = useModuleEnabled('inventory');
  const productsQuery = useAllProductsQuery({ isActive: true }, inventoryEnabled);
  const [productId, setProductId] = useState('');
  const [name, setName] = useState('');
  const [quantity, setQuantity] = useState('1');
  const [price, setPrice] = useState('');
  const [unit, setUnit] = useState('шт');
  const [vatRate, setVatRate] = useState('');
  const items = itemsQuery.data ?? [];
  const total = asKopecks(items.reduce((sum, item) => sum + item.amount, 0));

  const addItem = async () => {
    if (name.trim() === '' || price.trim() === '') {
      notifyError('Заполните название и цену');
      return;
    }

    try {
      await createMutation.mutateAsync({
        name: name.trim(),
        quantity: quantity.trim() || '1',
        price: asKopecks(Math.round(Number(price) * 100)),
        vatRate: vatRate.trim() === '' ? null : Number(vatRate),
        productId: productId === '' ? null : Number(productId),
        unit: unit.trim() === '' ? 'шт' : unit.trim(),
      });
      setProductId('');
      setName('');
      setQuantity('1');
      setPrice('');
      setUnit('шт');
      setVatRate('');
      notifySuccess('Позиция добавлена');
    } catch (error) {
      notifyError('Не удалось добавить позицию', errorToMessage(error));
    }
  };

  const columns: TableColumnConfig<DealItem>[] = [
    { id: 'name', name: 'Наименование', template: (item) => item.name },
    { id: 'quantity', name: 'Кол-во', align: 'end', template: (item) => `${item.quantity} ${item.unit}` },
    {
      id: 'price',
      name: 'Цена',
      align: 'end',
      template: (item) => formatDealAmount(item.price, currency, undefined),
    },
    {
      id: 'vat',
      name: 'НДС',
      align: 'end',
      template: (item) =>
        item.vatRate === null ? '—' : `${item.vatRate}% / ${formatDealAmount(item.vatAmount, currency, undefined)}`,
    },
    {
      id: 'amount',
      name: 'Сумма',
      align: 'end',
      template: (item) => formatDealAmount(item.amount, currency, undefined),
    },
  ];

  if (canManage) {
    columns.push({
      id: 'actions',
      name: '',
      template: (item) => (
        <div className={styles.inlineActions}>
          <Button
            view="flat"
            size="s"
            onClick={() => {
              void updateMutation
                .mutateAsync({ itemId: item.id, payload: { quantity: String(Number(item.quantity) + 1) } })
                .catch((error: unknown) => notifyError('Не удалось изменить позицию', errorToMessage(error)));
            }}
            qa={`deal-item-plus-${item.id}`}
          >
            +1
          </Button>
          <Button
            view="flat-danger"
            size="s"
            onClick={() => {
              void deleteMutation
                .mutateAsync(item.id)
                .catch((error: unknown) => notifyError('Не удалось удалить позицию', errorToMessage(error)));
            }}
            qa={`deal-item-delete-${item.id}`}
          >
            <TrashBin width={14} height={14} />
          </Button>
        </div>
      ),
    });
  }

  return (
    <div data-qa="deal-items-tab">
      {canManage ? (
        <div className={styles.inlineActions} style={{ marginBottom: 12, flexWrap: 'wrap' }}>
          {inventoryEnabled ? (
            <Select
              value={productId === '' ? [] : [productId]}
              onUpdate={(values) => {
                const value = values[0] ?? '';
                setProductId(value);
                const product = productsQuery.data?.find((candidate) => String(candidate.id) === value);
                if (product) {
                  setName(product.name);
                  setPrice(String(product.salePrice / 100));
                  setUnit(product.unit || product.uom || 'шт');
                  setVatRate(
                    product.vatEnabled === false || product.vatRate === null
                      ? ''
                      : String(product.vatRate),
                  );
                }
              }}
              placeholder="Товар из справочника"
              options={(productsQuery.data ?? []).map((product) => ({
                value: String(product.id),
                content: `${product.sku} · ${product.name}`,
              }))}
              width={260}
              qa="deal-item-product"
            />
          ) : null}
          <TextInput
            value={name}
            onUpdate={setName}
            placeholder="Наименование"
            qa="deal-item-name"
            style={{ minWidth: 220 }}
          />
          <TextInput value={quantity} onUpdate={setQuantity} placeholder="Кол-во" qa="deal-item-quantity" />
          <TextInput value={price} onUpdate={setPrice} placeholder="Цена, ₽" qa="deal-item-price" />
          <TextInput value={unit} onUpdate={setUnit} placeholder="Ед." qa="deal-item-unit" style={{ width: 80 }} />
          <TextInput value={vatRate} onUpdate={setVatRate} placeholder="НДС, %" qa="deal-item-vat" />
          <Button view="action" onClick={() => void addItem()} loading={createMutation.isPending} qa="deal-item-add">
            <Plus width={16} height={16} />
            Добавить
          </Button>
        </div>
      ) : null}

      {items.length === 0 ? (
        <Text variant="body-1" color="secondary">
          Позиций пока нет. Добавьте товар или услугу.
        </Text>
      ) : (
        <>
          <Table
            width="max"
            data={items}
            columns={columns}
            getRowId={(item) => String(item.id)}
            qa="deal-items-table"
          />
          <div style={{ display: 'flex', justifyContent: 'flex-end', gap: 12, marginTop: 12 }}>
            <Text variant="subheader-2">Итого: {formatDealAmount(total, currency, undefined)}</Text>
            {total !== dealAmount ? (
              <Label theme="warning" size="xs">
                Сумма сделки: {formatDealAmount(dealAmount, currency, undefined)}
              </Label>
            ) : null}
          </div>
        </>
      )}
    </div>
  );
}
