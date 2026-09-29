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

import { Button, Text } from '@gravity-ui/uikit';
import { formatKopecks } from '../lib/money';
import { formatDateRu } from '../lib/date';
import { navigate } from '../../app/router';
import type { ReportWarning } from '../../entities/report';
import styles from './report-warnings.module.css';

/** Русское склонение: 1 позиция / 2 позиции / 5 позиций. */
function itemsLabel(count: number): string {
  const mod100 = Math.abs(count) % 100;
  const mod10 = mod100 % 10;

  if (mod100 >= 11 && mod100 <= 14) return `${count} позиций`;
  if (mod10 === 1) return `${count} позиция`;
  if (mod10 >= 2 && mod10 <= 4) return `${count} позиции`;

  return `${count} позиций`;
}

/**
 * Предупреждения отчёта: суммы, которые не удалось пересчитать в базовую
 * валюту (нет курса на нужную дату). Отчёт при этом построен по доступным
 * курсам, поэтому цифры занижены — предупреждение объясняет, почему.
 */
export function ReportWarnings({ warnings, qa }: { warnings: ReportWarning[]; qa?: string }) {
  if (warnings.length === 0) return null;

  const truncated = warnings.some((w) => w.truncated);

  return (
    <div className={styles.root} data-qa={qa ?? 'report-warnings'}>
      <Text variant="body-2" className={styles.text}>
        Часть сумм не вошла в расчёт: нет курса в базе. Отчёт построен по доступным курсам.
        {truncated ? ' Показаны не все пропуски.' : ''}
      </Text>
      <ul className={styles.list}>
        {warnings.map((w) => (
          <li key={`${w.currency}-${w.baseCurrency}-${w.date}`} data-qa="report-warning-item">
            <Text variant="body-2">
              {w.currency} → {w.baseCurrency} на {formatDateRu(w.date)}: не пересчитано{' '}
              {itemsLabel(w.itemsCount)} на {formatKopecks(w.amount, w.currency)}
            </Text>
          </li>
        ))}
      </ul>
      <Button view="outlined-info" size="s" onClick={() => navigate('settings')} qa="report-warnings-fix">
        Добавить курс
      </Button>
    </div>
  );
}
