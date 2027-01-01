/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { beforeEach, describe, expect, it, vi } from 'vitest';
import { fireEvent, waitFor } from '@testing-library/react';
import { renderWithProviders } from '../../../../test/render';
import { ApiError } from '../../../shared/api/http-client';
import type { DealPipeline } from '../../../entities/deal';
import { notifyError } from '../../../shared/lib/toasts';
import { DealFormModal } from './deal-form-modal';
import { useCreateDealMutation, useUpdateDealMutation } from '../api/deals-api';
import { useDealCustomFieldsQuery } from '../api/deal-custom-fields-api';

vi.mock('../api/deals-api', () => ({
  useCreateDealMutation: vi.fn(),
  useUpdateDealMutation: vi.fn(),
}));

vi.mock('../api/deal-custom-fields-api', () => ({
  useDealCustomFieldsQuery: vi.fn(),
}));

vi.mock('../lib/use-deal-custom-reference-data', () => ({
  useDealCustomReferenceData: () => ({}),
}));

vi.mock('../../auth/model/auth-store', () => ({
  useAuthStore: (selector: (state: { grants: { users: boolean } }) => unknown) =>
    selector({ grants: { users: false } }),
}));

vi.mock('../../legal-entity/model/legal-entity-scope-store', () => ({
  useLegalEntityScopeStore: (selector: (state: { legalEntityId: null }) => unknown) =>
    selector({ legalEntityId: null }),
}));

vi.mock('../../modules/ui/module-gate', () => ({
  useModuleEnabled: () => false,
}));

vi.mock('../../counterparties/api/counterparties-api', () => ({
  useCounterpartiesQuery: () => ({ data: { items: [] }, isLoading: false }),
}));

vi.mock('../../contacts/api/contacts-api', () => ({
  useContactsQuery: () => ({ data: { items: [] }, isLoading: false }),
}));

vi.mock('../../contracts/api/contracts-api', () => ({
  useContractsQuery: () => ({ data: { items: [] }, isLoading: false }),
}));

vi.mock('../../auth/api/auth-api', () => ({
  useUsersQuery: () => ({ data: [], isLoading: false }),
}));

vi.mock('../../inventory/api/inventory-api', () => ({
  useAllWarehousesQuery: () => ({ data: [], isLoading: false }),
}));

vi.mock('../../projects/ui/project-select', () => ({ ProjectSelect: () => null }));
vi.mock('../../legal-entity/ui/legal-entity-field', () => ({ LegalEntityField: () => null }));
vi.mock('./deal-tag-select', () => ({ DealTagSelect: () => null }));

vi.mock('../../../shared/lib/toasts', () => ({
  notifyError: vi.fn(),
  notifySuccess: vi.fn(),
}));

const mockCreateDeal = vi.mocked(useCreateDealMutation);
const mockUpdateDeal = vi.mocked(useUpdateDealMutation);
const mockCustomFields = vi.mocked(useDealCustomFieldsQuery);
const mockNotifyError = vi.mocked(notifyError);

const PIPELINE: DealPipeline = {
  id: 1,
  name: 'Продажи',
  isDefault: true,
  sortOrder: 0,
  autoWonStageId: null,
  autoLostStageId: null,
  dealsCount: 0,
  stages: [
    { id: 11, pipelineId: 1, name: 'Новый лид', sortOrder: 0, color: null, group: 'open' },
  ],
};

const CURRENCIES = [
  { code: 'RUB', name: 'Российский рубль', symbol: '₽', minorUnits: 2, isDefault: true },
];

function renderForm(onClose = vi.fn()) {
  const createMutateAsync = vi.fn();
  mockCreateDeal.mockReturnValue({
    mutateAsync: createMutateAsync,
    isPending: false,
  } as unknown as ReturnType<typeof useCreateDealMutation>);
  mockUpdateDeal.mockReturnValue({
    mutateAsync: vi.fn(),
    isPending: false,
  } as unknown as ReturnType<typeof useUpdateDealMutation>);
  mockCustomFields.mockReturnValue({
    data: [],
    isLoading: false,
    isError: false,
    error: null,
    refetch: vi.fn(),
  } as unknown as ReturnType<typeof useDealCustomFieldsQuery>);

  renderWithProviders(
    <DealFormModal
      open
      deal={null}
      pipelines={[PIPELINE]}
      types={[]}
      tags={[]}
      currencyCodes={CURRENCIES}
      onClose={onClose}
    />,
  );
  return { createMutateAsync, onClose };
}

function fillTitle(title: string) {
  const input = document.querySelector<HTMLInputElement>('[data-qa="deal-title-input"] input')
    ?? document.querySelector<HTMLInputElement>('[data-qa="deal-title-input"]');
  expect(input).not.toBeNull();
  fireEvent.change(input as HTMLInputElement, { target: { value: title } });
}

describe('DealFormModal server errors', () => {
  beforeEach(() => {
    vi.clearAllMocks();
  });

  it('shows a toast for a 422 without field errors instead of silently ignoring it', async () => {
    const { createMutateAsync, onClose } = renderForm();
    createMutateAsync.mockRejectedValue(
      new ApiError(422, 'Currency RUB does not exist or is inactive.', {}, {}),
    );

    fillTitle('Новая сделка');
    fireEvent.click(document.querySelector<HTMLElement>('[data-qa="deal-form-submit"]') as HTMLElement);

    await waitFor(() => expect(mockNotifyError).toHaveBeenCalledTimes(1));
    expect(mockNotifyError).toHaveBeenCalledWith(
      'Не удалось создать сделку',
      'Currency RUB does not exist or is inactive.',
    );
    expect(onClose).not.toHaveBeenCalled();
  });

  it('keeps inline field errors for a 422 with error_data and does not duplicate the toast', async () => {
    const { createMutateAsync } = renderForm();
    createMutateAsync.mockRejectedValue(
      new ApiError(422, 'Validation failed.', { title: ['Название уже занято'] }, {}),
    );

    fillTitle('Дубликат');
    fireEvent.click(document.querySelector<HTMLElement>('[data-qa="deal-form-submit"]') as HTMLElement);

    await waitFor(() => expect(createMutateAsync).toHaveBeenCalledTimes(1));
    await waitFor(() => expect(document.body.textContent).toContain('Название уже занято'));
    expect(mockNotifyError).not.toHaveBeenCalled();
  });
});
