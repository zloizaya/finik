/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { ReactNode } from 'react';
import { Icon, PlaceholderContainer } from '@gravity-ui/uikit';
import { CircleInfo } from '@gravity-ui/icons';
import type { IconData } from '@gravity-ui/uikit';

/** Нейтральное пустое состояние без warning-иконки: информирует и предлагает действие. */
export function DealEmptyState({
  title,
  description,
  action,
  icon = CircleInfo,
  qa = 'deal-empty-state',
}: {
  title: string;
  description?: string;
  action?: ReactNode;
  /** Нейтральная иконка-подсказка (по умолчанию info). */
  icon?: IconData;
  qa?: string;
}) {
  return (
    <PlaceholderContainer
      image={<Icon data={icon} size={40} aria-hidden />}
      title={title}
      description={description}
      actions={action}
      size="m"
      maxWidth={460}
      align="center"
      qa={qa}
    />
  );
}
