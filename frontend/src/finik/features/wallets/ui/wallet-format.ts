/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

const WALLET_FORMS = ['кошелёк', 'кошелька', 'кошельков'] as const;
const ACCOUNT_FORMS = ['счёт', 'счёта', 'счетов'] as const;

function pluralizeRu(count: number, forms: readonly [string, string, string]): string {
  const abs = Math.abs(count) % 100;
  const last = abs % 10;
  if (abs > 10 && abs < 20) return forms[2];
  if (last === 1) return forms[0];
  if (last >= 2 && last <= 4) return forms[1];
  return forms[2];
}

export function formatWalletCount(count: number): string {
  return `${count} ${pluralizeRu(count, WALLET_FORMS)}`;
}

export function formatAccountCount(count: number): string {
  return `${count} ${pluralizeRu(count, ACCOUNT_FORMS)}`;
}
