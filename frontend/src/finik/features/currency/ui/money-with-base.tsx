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

import { asKopecks, formatKopecks } from '../../../shared/lib/money';
import { useBaseAmount } from './base-amount';
import styles from './money-with-base.module.css';

export interface MoneyWithBaseProps {
  /** Сумма в валюте операции, минорные единицы. */
  amount: number | null;
  /** Валюта операции (валюта кошелька). */
  currency: string | null;
  /** Дата операции, YYYY-MM-DD — по ней подбирается курс. */
  date: string | null;
  qa?: string;
}

/**
 * Подпись под полем суммы: пересчитывает сумму операции в базовую валюту
 * по курсу на дату операции. Для кошельков в базовой валюте ничего не
 * показывает; если курс не найден — предупреждение вместо молчаливого нуля.
 */
export function MoneyWithBase({ amount, currency, date, qa }: MoneyWithBaseProps) {
  const base = useBaseAmount(amount, currency, date);

  if (!base || base.sameCurrency) return null;

  if (!base.hasRate) {
    return (
      <span className={styles.warning} data-qa={qa}>
        Курс {base.currency}/{base.baseCurrency} на дату операции не найден
      </span>
    );
  }

  return (
    <span className={styles.baseAmount} data-qa={qa}>
      ≈ {formatKopecks(asKopecks(base.amount), base.baseCurrency)}
    </span>
  );
}
