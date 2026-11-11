/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useQueries } from '@tanstack/react-query';
import { CircleDollar, CreditCard, Wallet } from '@gravity-ui/icons';
import { Card, Flex, Icon, Text } from '@gravity-ui/uikit';
import type { CurrencyRatesResult } from '../../../entities/currency-rate';
import { walletBalanceFromApi } from '../../../entities/wallet';
import { apiRequest } from '../../../shared/api/http-client';
import { MAX_PER_PAGE, withPagination } from '../../../shared/api/pagination';
import { qk } from '../../../shared/api/query-keys';
import { asKopecks, formatKopecks } from '../../../shared/lib/money';
import { useBaseCurrency } from '../../currency/ui/base-amount';
import { useWalletsQuery } from '../api/wallet-api';
import { formatAccountCount } from './wallet-format';
import styles from './wallets-summary.module.css';

const today = new Date().toISOString().slice(0, 10);

export function WalletsSummary() {
  const baseCurrency = useBaseCurrency();
  const walletsQuery = useWalletsQuery({ page: 1, perPage: MAX_PER_PAGE });
  const wallets = walletsQuery.data?.items ?? [];

  const balanceQueries = useQueries({
    queries: wallets.map((wallet) => ({
      queryKey: qk.walletBalance(wallet.id),
      queryFn: async () => {
        const raw = await apiRequest<{ balance: number }>(`/wallets/${wallet.id}/balance`);
        return walletBalanceFromApi(raw);
      },
    })),
  });

  const totalsByCurrency = new Map<string, number>();
  wallets.forEach((wallet, index) => {
    const balance = balanceQueries[index]?.data?.balance ?? 0;
    totalsByCurrency.set(wallet.currency, (totalsByCurrency.get(wallet.currency) ?? 0) + balance);
  });

  const currencies = [...totalsByCurrency.keys()].sort();
  const foreignCurrencies = currencies.filter((currency) => currency !== baseCurrency);

  const conversionQueries = useQueries({
    queries: foreignCurrencies.map((currency) => ({
      queryKey: qk.currencyConversion(currency, baseCurrency, today),
      queryFn: () =>
        apiRequest<CurrencyRatesResult>('/currency/rates', {
          params: withPagination({ from: currency, to: baseCurrency, date: today }, 1, 1),
        }),
      staleTime: 60_000,
    })),
  });

  const isLoading =
    walletsQuery.isLoading ||
    balanceQueries.some((query) => query.isLoading) ||
    conversionQueries.some((query) => query.isLoading);
  const hasError =
    walletsQuery.isError ||
    balanceQueries.some((query) => query.isError) ||
    conversionQueries.some((query) => query.isError);

  let total = totalsByCurrency.get(baseCurrency) ?? 0;
  const missingCurrencies: string[] = [];
  foreignCurrencies.forEach((currency, index) => {
    const rate = conversionQueries[index]?.data?.conversion?.rate ?? null;
    if (rate === null) {
      missingCurrencies.push(currency);
      return;
    }
    total += Math.round(((totalsByCurrency.get(currency) ?? 0) * rate) / 100);
  });

  const totalLabel = isLoading ? '…' : hasError ? '—' : formatKopecks(asKopecks(total), baseCurrency);
  const activeCount = wallets.filter((wallet) => wallet.isActive).length;
  const activeLabel = isLoading ? '…' : hasError ? '—' : formatAccountCount(activeCount);
  const currencyLabel = isLoading ? '…' : hasError ? '—' : currencies.length > 0 ? currencies.join(', ') : '—';

  return (
    <Flex qa="wallets-summary" gap="4" wrap className={styles.grid}>
      <Card view="outlined" className={styles.card}>
        <Flex direction="column" gap="2">
          <Flex alignItems="center" gap="2">
            <Icon data={Wallet} size={18} className={styles.totalIcon} />
            <Text variant="caption-1" color="secondary">
              Общий баланс
            </Text>
          </Flex>
          <Text variant="header-2" qa="wallet-summary-total" className={styles.value}>
            {totalLabel}
          </Text>
          {!isLoading && !hasError && foreignCurrencies.length > 0 ? (
            <Text variant="caption-2" color="secondary">
              {missingCurrencies.length === 0
                ? '*включая валютные по курсу*'
                : `*без учёта ${missingCurrencies.join(', ')} — курс не найден*`}
            </Text>
          ) : null}
        </Flex>
      </Card>

      <Card view="outlined" className={styles.card}>
        <Flex direction="column" gap="2">
          <Flex alignItems="center" gap="2">
            <Icon data={CreditCard} size={18} className={styles.activeIcon} />
            <Text variant="caption-1" color="secondary">
              Активные счета
            </Text>
          </Flex>
          <Text variant="header-2" qa="wallet-summary-active" className={styles.value}>
            {activeLabel}
          </Text>
        </Flex>
      </Card>

      <Card view="outlined" className={styles.card}>
        <Flex direction="column" gap="2">
          <Flex alignItems="center" gap="2">
            <Icon data={CircleDollar} size={18} className={styles.currencyIcon} />
            <Text variant="caption-1" color="secondary">
              Валюта
            </Text>
          </Flex>
          <Text variant="header-2" qa="wallet-summary-currencies" className={styles.value}>
            {currencyLabel}
          </Text>
        </Flex>
      </Card>
    </Flex>
  );
}
