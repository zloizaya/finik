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

import { formatKopecks } from '../../../shared/lib/money';
import type { BudgetTrafficLight, TrafficLightLevel } from '../../../entities/payment-request';
import styles from './traffic-light-badge.module.css';

export const TRAFFIC_LIGHT_LABELS: Record<TrafficLightLevel, string> = {
  green: 'Зелёный',
  yellow: 'Жёлтый',
  red: 'Красный',
};

/**
 * Кружок «бюджетного светофора»: цвет по уровню, подпись рядом,
 * детали — в нативном tooltip. `null` (нет бюджета) рендерит «—».
 */
export function TrafficLightBadge({
  trafficLight,
}: {
  trafficLight: BudgetTrafficLight | null;
}) {
  if (trafficLight === null) {
    return <span className={styles.none}>—</span>;
  }

  const title = [
    `Лимит: ${formatKopecks(trafficLight.budgetAmount)}`,
    `Потрачено: ${formatKopecks(trafficLight.spent)}`,
    `В резерве (заявки): ${formatKopecks(trafficLight.committed)}`,
    `Доступно сейчас: ${formatKopecks(trafficLight.available)}`,
    `После заявки: ${formatKopecks(trafficLight.availableAfter)}`,
  ].join('\n');

  return (
    <span className={styles.badge} title={title}>
      <span className={`${styles.dot} ${styles[trafficLight.level]}`} />
      {TRAFFIC_LIGHT_LABELS[trafficLight.level]}
    </span>
  );
}