/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useMutation, useQueryClient } from '@tanstack/react-query';
import { apiRequest } from '../../../shared/api/http-client';
import { qk } from '../../../shared/api/query-keys';
import type { Counterparty } from '../../../entities/counterparty';

/** PATCH /counterparties/{id}: редактируемые реквизиты. */
export interface UpdateCounterpartyPayload {
  name?: string;
  inn?: string | null;
  kpp?: string | null;
  ogrn?: string | null;
  accountNumber?: string | null;
  bankName?: string | null;
  bik?: string | null;
  correspondentAccount?: string | null;
  /** Привязка к юрлицу; null снимает привязку. */
  legalEntityId?: number | null;
  /** Ответственный пользователь; null снимает назначение. */
  responsibleUserId?: number | null;
  /** Доступность карточки всем пользователям. */
  isAvailableForAll?: boolean;
}

/** PATCH /counterparties/{id}: обновляет карточку и список. */
export function useUpdateCounterpartyMutation(id: number) {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (payload: UpdateCounterpartyPayload) =>
      apiRequest<Counterparty>(`/counterparties/${id}`, { method: 'PATCH', body: payload }),
    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: qk.counterparty(id) });
      void queryClient.invalidateQueries({ queryKey: ['counterparties'] });
    },
  });
}

/**
 * DELETE /counterparties/{id}: soft delete на бэкенде — запись остаётся,
 * но пропадает из справочника. Используется и для «В архив».
 */
export function useDeleteCounterpartyMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (id: number) =>
      apiRequest<{ deleted?: boolean }>(`/counterparties/${id}`, { method: 'DELETE' }),
    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: ['counterparties'] });
    },
  });
}
