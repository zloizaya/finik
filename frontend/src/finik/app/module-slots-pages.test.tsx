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

import type { ReactNode } from 'react';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { fireEvent, screen, waitFor } from '@testing-library/react';
import { renderWithProviders } from '../../test/render';
import { useAuthStore } from '../features/auth/model/auth-store';
import { asKopecks } from '../shared/lib/money';
import type { Counterparty } from '../entities/counterparty';
import type { Deal } from '../entities/deal';
import { FinikApp } from './app-root';
import { CounterpartyDetailPage } from '../pages/counterparties/counterparty-detail-page';
import { DealDetailPage } from '../pages/deals/deal-detail-page';
import { SettingsPage } from '../pages/settings/settings-page';

const mocks = vi.hoisted(() => ({
  authApiMe: vi.fn(),
  probeAllSections: vi.fn(),
  useCounterpartyQuery: vi.fn(),
  useCounterpartyTransactionsQuery: vi.fn(),
  useEnrichCounterpartyMutation: vi.fn(),
  useCreateDealCommentMutation: vi.fn(),
  useDealCustomFieldsQuery: vi.fn(),
  useDealFeedQuery: vi.fn(),
  useDealHistoryQuery: vi.fn(),
  useDealItemsQuery: vi.fn(),
  useDealPaymentsQuery: vi.fn(),
  useDealPipelinesQuery: vi.fn(),
  useDealQuery: vi.fn(),
  useDealTagsQuery: vi.fn(),
  useDealTypesQuery: vi.fn(),
  useDeleteDealMutation: vi.fn(),
  useDownloadDealDocxMutation: vi.fn(),
  useUpdateDealMutation: vi.fn(),
  useReplaceDealItemsMutation: vi.fn(),
  useCurrencyCodesQuery: vi.fn(),
  useContactQuery: vi.fn(),
  useMeQuery: vi.fn(),
  useDownloadPdfMutation: vi.fn(),
  useCreateInvoiceFromDealMutation: vi.fn(),
  useInvoicesQuery: vi.fn(),
  useCustomFieldsQuery: vi.fn(),
}));

vi.mock('./module-exports.generated', () => ({
  MODULE_EXPORTS: {
    wazzup: {
      WazzupSettingsTab: ({
        onDirtyChange,
      }: {
        onDirtyChange?: (dirty: boolean) => void;
      }) => (
        <div data-qa="slot-wazzup-settings">
          <button
            type="button"
            data-qa="slot-wazzup-dirty"
            onClick={() => onDirtyChange?.(true)}
          >
            dirty
          </button>
        </div>
      ),
    },
    uis: {
      UisSettingsTab: () => <div data-qa="slot-uis-settings" />,
      UisCallButton: () => <div data-qa="slot-uis-call-button" />,
      UisCallLogList: () => <div data-qa="slot-uis-call-log-list" />,
      UisDealCallSummary: () => <div data-qa="slot-uis-deal-call-summary" />,
      UisCounterpartyCallsTab: () => <div data-qa="slot-uis-counterparty-calls" />,
    },
    crm: {
      CrmSettingsTab: () => <div data-qa="slot-crm-settings" />,
      CounterpartyCrmEventsTab: ({ counterpartyId }: { counterpartyId?: number }) => (
        <div data-qa="slot-crm-counterparty-events" data-counterparty-id={counterpartyId} />
      ),
    },
    salebot: {
      SalebotSettingsTab: () => <div data-qa="slot-salebot-settings" />,
      SalebotCounterpartyTab: ({ counterpartyId }: { counterpartyId?: number }) => (
        <div data-qa="slot-salebot-counterparty" data-counterparty-id={counterpartyId} />
      ),
      SalebotClientsPage: () => <div data-qa="slot-salebot-clients-page" />,
    },
    bizon365: {
      Bizon365SettingsTab: () => <div data-qa="slot-bizon365-settings" />,
      Bizon365CounterpartyTab: ({ counterpartyId }: { counterpartyId?: number }) => (
        <div data-qa="slot-bizon365-counterparty" data-counterparty-id={counterpartyId} />
      ),
      Bizon365WebinarsPage: () => <div data-qa="slot-bizon365-webinars-page" />,
    },
    imbox: {
      ImboxPage: () => <div data-qa="slot-imbox-page" />,
      ImboxDealSummary: ({ dealId }: { dealId?: number }) => (
        <div data-qa="slot-imbox-deal-summary" data-deal-id={dealId} />
      ),
      ImboxRecentConversations: ({
        contactId,
        counterpartyId,
        dealId,
        title,
        limit,
      }: {
        contactId?: number;
        counterpartyId?: number;
        dealId?: number;
        title?: string;
        limit?: number;
      }) => (
        <div
          data-qa="slot-imbox-recent"
          data-contact-id={contactId}
          data-counterparty-id={counterpartyId}
          data-deal-id={dealId}
          data-title={title}
          data-limit={limit}
        />
      ),
    },
    'crm-automation': {
      CrmAutomationPage: () => <div data-qa="slot-crm-automation-page" />,
      CrmAutomationRuleEditorPage: () => <div data-qa="slot-crm-automation-rule-editor" />,
    },
  },
}));

vi.mock('./app-shell', () => ({
  AppShell: ({ children }: { children: ReactNode }) => <div>{children}</div>,
}));

vi.mock('../shared/lib/rbac', () => ({
  probeAllSections: mocks.probeAllSections,
}));

vi.mock('../features/pdf/ui/pdf-template-dialog', () => ({
  PdfTemplateDialog: () => null,
}));

vi.mock('../features/modules/ui/module-gate', () => ({
  useModuleEnabled: () => true,
}));

vi.mock('../features/deals/api/deals-api', () => ({
  useCreateDealCommentMutation: mocks.useCreateDealCommentMutation,
  useDealFeedQuery: mocks.useDealFeedQuery,
  useDealHistoryQuery: mocks.useDealHistoryQuery,
  useDealItemsQuery: mocks.useDealItemsQuery,
  useDealPaymentsQuery: mocks.useDealPaymentsQuery,
  useDealPipelinesQuery: mocks.useDealPipelinesQuery,
  useDealQuery: mocks.useDealQuery,
  useDealTagsQuery: mocks.useDealTagsQuery,
  useDealTypesQuery: mocks.useDealTypesQuery,
  useDeleteDealMutation: mocks.useDeleteDealMutation,
  useDownloadDealDocxMutation: mocks.useDownloadDealDocxMutation,
  useUpdateDealMutation: mocks.useUpdateDealMutation,
  useReplaceDealItemsMutation: mocks.useReplaceDealItemsMutation,
}));

vi.mock('../features/deals/api/deal-custom-fields-api', () => ({
  useDealCustomFieldsQuery: mocks.useDealCustomFieldsQuery,
}));

vi.mock('../features/deals/lib/use-deal-custom-reference-data', () => ({
  useDealCustomReferenceData: () => ({}),
}));

vi.mock('../features/currency/api/currencies-api', () => ({
  useCurrencyCodesQuery: mocks.useCurrencyCodesQuery,
}));

vi.mock('../features/contacts/api/contacts-api', () => ({
  useContactQuery: mocks.useContactQuery,
}));

vi.mock('../features/auth/api/auth-api', () => ({
  useMeQuery: mocks.useMeQuery,
  useUsersQuery: () => queryResult([]),
  authApi: {
    me: mocks.authApiMe,
  },
}));

vi.mock('../features/pdf/api/pdf-api', () => ({
  useDownloadPdfMutation: mocks.useDownloadPdfMutation,
}));

vi.mock('../features/invoices/api/invoices-api', () => ({
  useCreateInvoiceFromDealMutation: mocks.useCreateInvoiceFromDealMutation,
  useInvoicesQuery: mocks.useInvoicesQuery,
}));

vi.mock('../features/tasks/api/tasks-api', () => ({
  invalidateTaskLists: vi.fn(),
}));

vi.mock('../features/deals/ui/deal-progress-steps', () => ({
  DealProgressSteps: () => <div data-qa="deal-progress-steps" />,
}));
vi.mock('../features/deals/ui/deal-document-modal', () => ({ DealDocumentModal: () => null }));
vi.mock('../features/deals/ui/deal-form-modal', () => ({ DealFormModal: () => null }));
vi.mock('../features/deals/ui/deal-history-tab', () => ({ DealHistoryTab: () => null }));
vi.mock('../features/deals/ui/deal-items-tab', () => ({ DealItemsTab: () => null }));
vi.mock('../features/deals/ui/deal-payment-dialog', () => ({ DealPaymentDialog: () => null }));
vi.mock('../features/deals/ui/deal-payment-summary', () => ({ DealPaymentSummary: () => null }));
vi.mock('../features/deals/ui/deal-custom-fields-card', () => ({ DealCustomFieldsCard: () => null }));
vi.mock('../features/tasks/ui/task-type-badge', () => ({ TaskTypeBadge: () => null }));
vi.mock('../features/tasks/ui/task-type-select', () => ({ TaskTypeSelect: () => null }));
vi.mock('../features/invoices/ui/invoice-form-modal', () => ({ InvoiceFormModal: () => null }));
vi.mock('../features/invoices/ui/invoice-payment-modal', () => ({ InvoicePaymentModal: () => null }));

vi.mock('../features/counterparties/api/counterparties-api', () => ({
  useCounterpartyQuery: mocks.useCounterpartyQuery,
  useCounterpartyTransactionsQuery: mocks.useCounterpartyTransactionsQuery,
  useEnrichCounterpartyMutation: mocks.useEnrichCounterpartyMutation,
  reconciliationStatementUrl: () => '#/reconciliation',
}));

vi.mock('../features/contracts/api/contracts-api', () => ({
  useContractsQuery: () => ({
    data: { items: [], total: 0, page: 1, perPage: 20, pages: 0 },
    isLoading: false,
    isFetching: false,
    isError: false,
    error: null,
    refetch: vi.fn(),
  }),
}));

vi.mock('../features/custom-fields/api/custom-fields-api', () => ({
  useCustomFieldsQuery: mocks.useCustomFieldsQuery,
}));

vi.mock('../features/custom-fields/lib/use-custom-reference-data', () => ({
  useCustomReferenceData: () => ({}),
}));

vi.mock('../features/custom-fields/ui/custom-fields-card', () => ({
  CustomFieldsCard: () => null,
}));

vi.mock('../features/counterparties/ui', () => ({
  CounterpartyContacts: () => null,
  CounterpartyEditDialog: () => null,
  CounterpartyProfitability: () => null,
  CounterpartyRequisites: () => <div data-qa="counterparty-requisites" />,
  useDeleteCounterpartyMutation: () => ({ mutate: vi.fn(), mutateAsync: vi.fn(), isPending: false }),
}));

vi.mock('../features/audit/ui/audit-history-tab', () => ({ AuditHistoryTab: () => null }));
vi.mock('../features/attachments/ui/attachments-panel', () => ({
  RoleAwareAttachmentsPanel: () => null,
}));
const COUNTERPARTY: Counterparty = {
  id: 7,
  name: 'ООО «Клиент»',
  inn: null,
  kpp: null,
  ogrn: null,
  accountNumber: null,
  bankName: null,
  bik: null,
  correspondentAccount: null,
  externalId: null,
  syncedAt: null,
  legalEntityId: null,
  responsibleUserId: null,
  responsibleUserName: null,
  isAvailableForAll: true,
  dadataSyncedAt: null,
  status: 'active',
  okved: null,
  legalAddress: null,
  actualAddress: null,
  directorName: null,
  mergedIntoId: null,
  customFields: {},
};

const DEAL: Deal = {
  id: 42,
  externalId: null,
  title: 'Сделка с UIS',
  description: null,
  amount: asKopecks(100_000),
  currency: 'RUB',
  pipelineId: 1,
  stageId: 1,
  typeId: null,
  counterpartyId: COUNTERPARTY.id,
  responsibleId: null,
  projectId: null,
  contractId: null,
  contactId: null,
  legalEntityId: null,
  status: 'open',
  closedAt: null,
  automationPaused: false,
  dueDate: null,
  createdAt: '2026-01-01T00:00:00+00:00',
  updatedAt: null,
  deletedAt: null,
  pipeline: null,
  stage: null,
  type: null,
  tags: [],
  counterparty: {
    id: COUNTERPARTY.id,
    name: COUNTERPARTY.name,
    phone: '+7 999 000-00-00',
    email: null,
  },
  responsible: null,
  project: null,
  contract: null,
  customFields: {},
};

function queryResult(data: unknown) {
  return {
    data,
    isLoading: false,
    isFetching: false,
    isError: false,
    error: null,
    refetch: vi.fn(),
  };
}

function emptyPageQuery() {
  return queryResult({ items: [], total: 0, page: 1, perPage: 20, pages: 0 });
}

function mutation() {
  return { mutate: vi.fn(), mutateAsync: vi.fn(), isPending: false };
}

describe('module slots on core pages', () => {
  beforeEach(() => {
    window.localStorage.clear();
    useAuthStore.setState({
      sessionActive: true,
      userId: null,
      roles: ['admin'],
      permissions: [],
      checking: false,
      sessionError: null,
      modules: {
        bizon365: true,
        crm: true,
        'crm-automation': true,
        imbox: true,
        salebot: true,
        uis: true,
        wazzup: true,
      },
      grants: {
        ...useAuthStore.getState().grants,
        settings: true,
        salebot: true,
        bizon365: true,
        imbox: true,
        'crm-automation': true,
      },
    });

    mocks.authApiMe.mockResolvedValue({
      userId: '1',
      email: 'admin@finik.local',
      firstName: null,
      lastName: null,
      middleName: null,
      phone: null,
      roles: ['admin'],
      permissions: [],
      modules: {
        bizon365: true,
        crm: true,
        'crm-automation': true,
        imbox: true,
        salebot: true,
        uis: true,
        wazzup: true,
      },
    });
    mocks.probeAllSections.mockImplementation(async () => {
      const store = useAuthStore.getState();
      for (const section of ['settings', 'salebot', 'bizon365', 'imbox', 'crm-automation'] as const) {
        store.setGrant(section, true);
      }
    });
    mocks.useCounterpartyQuery.mockReturnValue(queryResult(COUNTERPARTY));
    mocks.useCounterpartyTransactionsQuery.mockReturnValue(queryResult([]));
    mocks.useEnrichCounterpartyMutation.mockReturnValue(mutation());
    mocks.useCreateDealCommentMutation.mockReturnValue(mutation());
    mocks.useDealCustomFieldsQuery.mockReturnValue(queryResult([]));
    mocks.useDealFeedQuery.mockReturnValue(queryResult(undefined));
    mocks.useDealHistoryQuery.mockReturnValue(queryResult([]));
    mocks.useDealItemsQuery.mockReturnValue(queryResult([]));
    mocks.useDealPaymentsQuery.mockReturnValue(queryResult(undefined));
    mocks.useDealPipelinesQuery.mockReturnValue(queryResult([]));
    mocks.useDealQuery.mockReturnValue(queryResult(DEAL));
    mocks.useDealTagsQuery.mockReturnValue(queryResult([]));
    mocks.useDealTypesQuery.mockReturnValue(queryResult([]));
    mocks.useDeleteDealMutation.mockReturnValue(mutation());
    mocks.useDownloadDealDocxMutation.mockReturnValue(mutation());
    mocks.useUpdateDealMutation.mockReturnValue(mutation());
    mocks.useReplaceDealItemsMutation.mockReturnValue(mutation());
    mocks.useCurrencyCodesQuery.mockReturnValue(queryResult(['RUB']));
    mocks.useContactQuery.mockReturnValue(queryResult(null));
    mocks.useMeQuery.mockReturnValue(queryResult({ roles: ['admin'], userId: '1' }));
    mocks.useDownloadPdfMutation.mockReturnValue(mutation());
    mocks.useCreateInvoiceFromDealMutation.mockReturnValue(mutation());
    mocks.useInvoicesQuery.mockReturnValue(emptyPageQuery());
    mocks.useCustomFieldsQuery.mockReturnValue(queryResult([]));
  });

  it('renders the UIS settings slot on the settings page', () => {
    window.history.replaceState(null, '', '#/settings?tab=uis');

    renderWithProviders(<SettingsPage initialTab="uis" />);

    expect(document.querySelector('[data-qa="slot-uis-settings"]')).not.toBeNull();
  });

  it('renders the UIS call slots in the deal sidebar', () => {
    window.history.replaceState(null, '', '#/deals/42');

    renderWithProviders(<DealDetailPage />);

    expect(document.querySelector('[data-qa="slot-uis-call-button"]')).not.toBeNull();
    expect(document.querySelector('[data-qa="slot-uis-deal-call-summary"]')).not.toBeNull();
  });

  it('renders the UIS calls tab on the counterparty page', () => {
    window.history.replaceState(null, '', '#/counterparties/7');

    renderWithProviders(<CounterpartyDetailPage />);
    fireEvent.click(screen.getByText('Звонки'));

    expect(document.querySelector('[data-qa="slot-uis-counterparty-calls"]')).not.toBeNull();
  });

  it('renders Wazzup settings slot and confirms leaving with unsaved key', () => {
    window.history.replaceState(null, '', '#/settings?tab=wazzup');

    renderWithProviders(<SettingsPage initialTab="wazzup" />);

    expect(document.querySelector('[data-qa="slot-wazzup-settings"]')).not.toBeNull();
    fireEvent.click(document.querySelector('[data-qa="slot-wazzup-dirty"]') as HTMLElement);
    fireEvent.click(screen.getByText('UIS Телефония'));
    expect(document.querySelector('[data-qa="wazzup-unsaved-confirm"]')).not.toBeNull();

    fireEvent.click(screen.getByRole('button', { name: 'Остаться' }));
    expect(document.querySelector('[data-qa="slot-wazzup-settings"]')).not.toBeNull();

    fireEvent.click(screen.getByText('UIS Телефония'));
    fireEvent.click(screen.getByRole('button', { name: 'Выйти без сохранения' }));
    expect(document.querySelector('[data-qa="slot-uis-settings"]')).not.toBeNull();
    expect(window.localStorage.getItem('finik.settings.tab')).toBe('uis');
  });

  it('renders the CRM settings slot on the settings page', () => {
    window.history.replaceState(null, '', '#/settings?tab=crm');

    renderWithProviders(<SettingsPage initialTab="crm" />);

    expect(document.querySelector('[data-qa="slot-crm-settings"]')).not.toBeNull();
  });

  it('renders the CRM events slot with the counterparty id', () => {
    window.history.replaceState(null, '', '#/counterparties/7');

    renderWithProviders(<CounterpartyDetailPage />);
    fireEvent.click(screen.getByText('Сделки из CRM'));

    const slot = document.querySelector('[data-qa="slot-crm-counterparty-events"]');
    expect(slot).not.toBeNull();
    expect(slot?.getAttribute('data-counterparty-id')).toBe('7');
  });

  it('renders the Salebot settings slot on the settings page', () => {
    window.history.replaceState(null, '', '#/settings?tab=salebot');

    renderWithProviders(<SettingsPage initialTab="salebot" />);

    expect(document.querySelector('[data-qa="slot-salebot-settings"]')).not.toBeNull();
  });

  it('renders the Bizon365 settings slot on the settings page', () => {
    window.history.replaceState(null, '', '#/settings?tab=bizon365');

    renderWithProviders(<SettingsPage initialTab="bizon365" />);

    expect(document.querySelector('[data-qa="slot-bizon365-settings"]')).not.toBeNull();
  });

  it('renders the Salebot counterparty slot with the counterparty id', () => {
    window.history.replaceState(null, '', '#/counterparties/7');

    renderWithProviders(<CounterpartyDetailPage />);
    fireEvent.click(screen.getByText('Salebot'));

    const slot = document.querySelector('[data-qa="slot-salebot-counterparty"]');
    expect(slot).not.toBeNull();
    expect(slot?.getAttribute('data-counterparty-id')).toBe('7');
  });

  it('renders the Bizon365 counterparty slot with the counterparty id', () => {
    window.history.replaceState(null, '', '#/counterparties/7');

    renderWithProviders(<CounterpartyDetailPage />);
    fireEvent.click(screen.getByText('Bizon365'));

    const slot = document.querySelector('[data-qa="slot-bizon365-counterparty"]');
    expect(slot).not.toBeNull();
    expect(slot?.getAttribute('data-counterparty-id')).toBe('7');
  });

  it('renders the Salebot clients page slot on its route', async () => {
    window.history.replaceState(null, '', '#/salebot/clients');

    renderWithProviders(<FinikApp />);

    await waitFor(() => {
      expect(document.querySelector('[data-qa="slot-salebot-clients-page"]')).not.toBeNull();
    });
  });

  it('renders the Bizon365 webinars page slot on its route', async () => {
    window.history.replaceState(null, '', '#/bizon365/webinars');

    renderWithProviders(<FinikApp />);

    await waitFor(() => {
      expect(document.querySelector('[data-qa="slot-bizon365-webinars-page"]')).not.toBeNull();
    });
  });

  it('renders the Imbox page slot on its route', async () => {
    window.history.replaceState(null, '', '#/imbox');

    renderWithProviders(<FinikApp />);

    await waitFor(() => {
      expect(document.querySelector('[data-qa="slot-imbox-page"]')).not.toBeNull();
    });
  });

  it('renders the Imbox recent conversations slot with the counterparty id', () => {
    window.history.replaceState(null, '', '#/counterparties/7');

    renderWithProviders(<CounterpartyDetailPage />);
    fireEvent.click(screen.getByText('Диалоги'));

    const slot = document.querySelector('[data-qa="slot-imbox-recent"]');
    expect(slot).not.toBeNull();
    expect(slot?.getAttribute('data-counterparty-id')).toBe('7');
    expect(slot?.getAttribute('data-title')).toBe('Диалоги');
    expect(slot?.getAttribute('data-limit')).toBe('10');
  });

  it('renders the Imbox deal summary slot with the deal id', () => {
    window.history.replaceState(null, '', '#/deals/42');

    renderWithProviders(<DealDetailPage />);

    const slot = document.querySelector('[data-qa="slot-imbox-deal-summary"]');
    expect(slot).not.toBeNull();
    expect(slot?.getAttribute('data-deal-id')).toBe('42');
  });

  it('renders the CRM automation page slot on its route', async () => {
    window.history.replaceState(null, '', '#/crm/automation');

    renderWithProviders(<FinikApp />);

    await waitFor(() => {
      expect(document.querySelector('[data-qa="slot-crm-automation-page"]')).not.toBeNull();
    });
  });

  it('renders the CRM automation rule editor slot on the new rule route', async () => {
    window.history.replaceState(null, '', '#/crm/automation/rules/new');

    renderWithProviders(<FinikApp />);

    await waitFor(() => {
      expect(
        document.querySelector('[data-qa="slot-crm-automation-rule-editor"]'),
      ).not.toBeNull();
    });
  });

  it('renders the CRM automation rule editor slot on the existing rule route', async () => {
    window.history.replaceState(null, '', '#/crm/automation/rules/12');

    renderWithProviders(<FinikApp />);

    await waitFor(() => {
      expect(
        document.querySelector('[data-qa="slot-crm-automation-rule-editor"]'),
      ).not.toBeNull();
    });
  });

  it('restores roles after a transient /auth/me failure during deploy', async () => {
    window.history.replaceState(null, '', '#/forbidden');
    useAuthStore.setState({
      sessionActive: true,
      userId: null,
      roles: [],
      permissions: [],
      checking: true,
      sessionError: null,
      grants: { ...useAuthStore.getState().grants },
    });
    mocks.authApiMe
      .mockReset()
      .mockRejectedValueOnce(new Error('proxy restarting'))
      .mockResolvedValue({
        userId: '1',
        email: 'admin@finik.local',
        firstName: null,
        lastName: null,
        middleName: null,
        phone: null,
        roles: ['admin'],
        permissions: ['setting/index'],
        modules: {},
      });

    renderWithProviders(<FinikApp />);

    await waitFor(() => {
      expect(useAuthStore.getState().roles).toEqual(['admin']);
    }, { timeout: 3000 });
    expect(useAuthStore.getState().sessionError).toBeNull();
    expect(useAuthStore.getState().permissions).toContain('setting/index');
  });
});
