import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { fireEvent, screen, waitFor, within } from '@testing-library/react';
import { renderWithProviders } from '../../../../test/render';
import type { Document } from '../../../entities/document';
import type { Invoice } from '../../../entities/invoice';
import type { VatInvoice } from '../../../entities/vat-invoice';
import { PERMISSIONS } from '../../../shared/lib/permissions';
import { useAuthStore } from '../../auth/model/auth-store';
import { InvoiceDocumentsTab } from './invoice-documents-tab';

const mocks = vi.hoisted(() => ({
  docs: {
    items: [] as Document[],
    isLoading: false,
    error: null as Error | null,
    refetch: vi.fn(),
  },
  vat: {
    items: [] as VatInvoice[],
    isLoading: false,
    error: null as Error | null,
    refetch: vi.fn(),
  },
  generate: vi.fn(),
  download: vi.fn(),
  pdfData: undefined as { result: 'downloaded' | 'template-required' | 'cancelled' } | undefined,
  navigateToDocument: vi.fn(),
}));

vi.mock('../../documents/api/documents-api', () => ({
  useDocumentsQuery: () => ({
    data: mocks.docs.error
      ? undefined
      : {
          items: mocks.docs.items,
          total: mocks.docs.items.length,
          page: 1,
          perPage: 200,
        },
    isLoading: mocks.docs.isLoading,
    error: mocks.docs.error,
    refetch: mocks.docs.refetch,
  }),
  useGenerateDocumentMutation: () => ({
    mutateAsync: mocks.generate,
    isPending: false,
  }),
}));

vi.mock('../api/vat-invoices-api', () => ({
  useVatInvoicesQuery: () => ({
    data: mocks.vat.error
      ? undefined
      : {
          items: mocks.vat.items,
          total: mocks.vat.items.length,
          page: 1,
          perPage: 200,
        },
    isLoading: mocks.vat.isLoading,
    error: mocks.vat.error,
    refetch: mocks.vat.refetch,
  }),
}));

vi.mock('../../pdf/api/pdf-api', () => ({
  useDownloadPdfMutation: () => ({
    mutate: mocks.download,
    mutateAsync: mocks.download,
    data: mocks.pdfData,
    isPending: false,
    variables: undefined,
  }),
}));

vi.mock('../../attachments/ui/attachments-panel', () => ({
  RoleAwareAttachmentsPanel: () => <div data-qa="attachments-panel" />,
}));

vi.mock('./create-vat-invoice-dialog', () => ({
  CreateVatInvoiceDialog: ({ open }: { open: boolean }) =>
    open ? <div data-qa="invoice-vat-create-dialog" /> : null,
}));

vi.mock('../../../shared/ui/app-dialog', () => ({
  AppDialog: ({
    open,
    qa,
    title,
    children,
  }: {
    open: boolean;
    qa?: string;
    title?: React.ReactNode;
    children?: React.ReactNode;
  }) =>
    open ? (
      <div data-qa={qa}>
        <span>{title}</span>
        {children}
      </div>
    ) : null,
  ConfirmDialog: ({
    open,
    qa,
    title,
    confirmLabel,
    cancelLabel,
    onConfirm,
    onClose,
  }: {
    open: boolean;
    qa?: string;
    title: string;
    confirmLabel?: string;
    cancelLabel?: string;
    onConfirm: () => void;
    onClose: () => void;
  }) =>
    open ? (
      <div data-qa={qa}>
        <span>{title}</span>
        <button type="button" onClick={onClose}>
          {cancelLabel ?? 'Отмена'}
        </button>
        <button type="button" onClick={onConfirm}>
          {confirmLabel ?? 'Подтвердить'}
        </button>
      </div>
    ) : null,
}));

vi.mock('../../../shared/lib/toasts', () => ({
  notifyError: vi.fn(),
  notifySuccessLink: vi.fn(),
  notifySuccess: vi.fn(),
}));

vi.mock('../../../app/router', () => ({
  navigateToDocument: mocks.navigateToDocument,
  navigateToContract: vi.fn(),
}));

const invoice = {
  id: 1,
  number: 'СЧ-2026-0001',
  counterpartyId: 1,
  counterpartyName: 'ООО Ромашка',
  contactId: null,
  contactName: null,
  contractId: null,
  kind: 'receivable',
  status: 'sent',
  issuedAt: '2026-03-01',
  dueAt: null,
  amount: 100000,
  paidAmount: 0,
  outstanding: 100000,
  currency: 'RUB',
  description: null,
  projectId: null,
  legalEntityId: null,
  createdAt: '2026-03-01T00:00:00Z',
  updatedAt: null,
} as unknown as Invoice;

const makeDocument = (overrides: Partial<Document> & Pick<Document, 'id' | 'kind'>): Document =>
  ({
    number: `DOC-${overrides.id}`,
    kindLabel: '',
    status: 'draft',
    statusLabel: 'Черновик',
    issuedAt: '2026-03-02',
    counterpartyId: 1,
    counterpartyName: 'ООО Ромашка',
    contractId: null,
    invoiceId: 1,
    projectId: null,
    legalEntityId: null,
    legalEntityRequisiteId: null,
    amount: 100000,
    currency: 'RUB',
    title: 'Документ по счёту',
    description: null,
    extra: null,
    signatures: [],
    sourceEntityType: 'invoice',
    sourceEntityId: 1,
    createdAt: '2026-03-02T00:00:00Z',
    updatedAt: null,
    deletedAt: null,
    archivedAt: null,
    archiveReason: null,
    ...overrides,
  }) as Document;

const makeVatInvoice = (overrides: Partial<VatInvoice> = {}): VatInvoice =>
  ({
    id: 5,
    number: 'СФ-2026-0005',
    kind: 'sale',
    status: 'issued',
    issuedAt: '2026-03-06',
    counterpartyId: 1,
    counterpartyName: 'ООО Ромашка',
    contactId: null,
    contactName: null,
    contractId: null,
    invoiceId: 1,
    netAmount: 90000,
    vatAmount: 18000,
    grossAmount: 108000,
    vatRate: 20,
    createdAt: '2026-03-06T00:00:00Z',
    updatedAt: null,
    ...overrides,
  }) as VatInvoice;

const allPermissions = [
  PERMISSIONS.invoicePdf,
  PERMISSIONS.invoiceActPdf,
  PERMISSIONS.documentIndex,
  PERMISSIONS.documentView,
  PERMISSIONS.documentPdf,
  PERMISSIONS.documentGenerate,
  PERMISSIONS.vatInvoiceIndex,
  PERMISSIONS.vatInvoiceCreate,
  PERMISSIONS.vatInvoicePdf,
];

const openMenu = (qa: string) => {
  fireEvent.click(document.querySelector(`[data-qa="${qa}"]`) as HTMLElement);
};

const byQa = (qa: string) => document.querySelector(`[data-qa="${qa}"]`) as HTMLElement;

describe('InvoiceDocumentsTab', () => {
  beforeEach(() => {
    vi.clearAllMocks();
    mocks.docs.items = [];
    mocks.docs.isLoading = false;
    mocks.docs.error = null;
    mocks.vat.items = [];
    mocks.vat.isLoading = false;
    mocks.vat.error = null;
    mocks.pdfData = undefined;
    mocks.generate.mockResolvedValue({ id: 99, number: 'DOC-99' });
    mocks.download.mockResolvedValue({ result: 'downloaded', filename: 'doc.pdf' });
    useAuthStore.setState({
      roles: [],
      permissions: allPermissions,
      modules: { document: true, contract: true, vat: true },
    });
  });

  afterEach(() => {
    useAuthStore.setState({ roles: [], permissions: [], modules: {} });
  });

  it('renders unified documents table without removed blocks and keeps template link', () => {
    mocks.docs.items = [
      makeDocument({ id: 10, kind: 'upd', number: 'UPD-1', kindLabel: 'УПД', status: 'signed', statusLabel: 'Подписан' }),
    ];
    mocks.vat.items = [makeVatInvoice()];

    renderWithProviders(<InvoiceDocumentsTab invoice={invoice} />);

    expect(screen.queryByText('Печатные формы')).toBeNull();
    expect(screen.queryByRole('heading', { name: 'Счета-фактуры' })).toBeNull();
    expect(document.querySelector('[data-qa="invoice-doc-invoice-pdf"]')).toBeNull();
    expect(document.querySelector('[data-qa="invoice-doc-act-pdf"]')).toBeNull();
    expect(document.querySelector('[data-qa="invoice-vat-create-button"]')).toBeNull();

    expect(byQa('invoice-documents-table')).not.toBeNull();
    expect(byQa('invoice-document-row-10').textContent).toContain('UPD-1');
    expect(byQa('invoice-document-row-10').textContent).toContain('УПД');
    expect(byQa('invoice-vat-row-5').textContent).toContain('СФ-2026-0005');
    expect(byQa('invoice-vat-row-5').textContent).toContain('Счёт-фактура');
    expect(byQa('invoice-vat-row-5').textContent).toContain('Выставлен');

    const templatesLink = byQa('invoice-documents-templates-link');
    expect(templatesLink.getAttribute('href')).toBe('#/settings?tab=templates');
    expect(byQa('attachments-panel')).not.toBeNull();
  });

  it('shows menu items from empty state and generates invoice via existing endpoint', async () => {
    renderWithProviders(<InvoiceDocumentsTab invoice={invoice} />);

    expect(byQa('invoice-documents-empty')).not.toBeNull();
    expect(byQa('invoice-documents-empty').textContent).toContain('счёт');
    expect(document.querySelector('[data-qa="invoice-doc-generate-menu"]')).toBeNull();

    fireEvent.click(byQa('invoice-documents-empty-generate'));

    expect(await screen.findByText('Сформировать счёт')).toBeTruthy();
    expect(byQa('invoice-doc-generate-invoice')).not.toBeNull();
    expect(byQa('invoice-doc-generate-act')).not.toBeNull();
    expect(byQa('invoice-doc-generate-upd')).not.toBeNull();
    expect(byQa('invoice-doc-generate-contract')).not.toBeNull();
    expect(byQa('invoice-doc-generate-vat-invoice')).not.toBeNull();
    expect(screen.getByText('Создать счёт-фактуру')).toBeTruthy();

    fireEvent.click(byQa('invoice-doc-generate-invoice'));

    await waitFor(() => {
      expect(mocks.generate).toHaveBeenCalledWith({
        kind: 'invoice',
        sourceEntityType: 'invoice',
        sourceEntityId: 1,
      });
    });
  });

  it('asks confirmation before regenerating an existing document kind', async () => {
    mocks.docs.items = [makeDocument({ id: 10, kind: 'invoice', number: 'DOC-1', kindLabel: 'Счёт' })];

    renderWithProviders(<InvoiceDocumentsTab invoice={invoice} />);
    openMenu('invoice-doc-generate-menu');

    expect(await screen.findByText('Сформировать заново счёт')).toBeTruthy();
    fireEvent.click(byQa('invoice-doc-generate-invoice'));

    const dialog = byQa('invoice-document-regenerate-dialog');
    expect(dialog).not.toBeNull();
    expect(mocks.generate).not.toHaveBeenCalled();

    fireEvent.click(within(dialog).getByRole('button', { name: 'Сформировать заново' }));

    await waitFor(() => {
      expect(mocks.generate).toHaveBeenCalledWith({
        kind: 'invoice',
        sourceEntityType: 'invoice',
        sourceEntityId: 1,
      });
    });
  });

  it('opens VAT creation from menu, shows VAT details and routes PDF actions', async () => {
    mocks.docs.items = [
      makeDocument({ id: 10, kind: 'invoice', number: 'DOC-INV', kindLabel: 'Счёт' }),
      makeDocument({ id: 11, kind: 'act', number: 'DOC-ACT', kindLabel: 'Акт' }),
      makeDocument({ id: 12, kind: 'upd', number: 'DOC-UPD', kindLabel: 'УПД' }),
    ];
    mocks.vat.items = [makeVatInvoice()];

    renderWithProviders(<InvoiceDocumentsTab invoice={invoice} />);

    openMenu('invoice-doc-generate-menu');
    fireEvent.click(byQa('invoice-doc-generate-vat-invoice'));
    expect(byQa('invoice-vat-create-dialog')).not.toBeNull();

    fireEvent.click(byQa('invoice-vat-open-5'));
    expect(byQa('invoice-vat-details-dialog')).not.toBeNull();

    fireEvent.click(byQa('invoice-doc-pdf-10'));
    await waitFor(() => {
      expect(mocks.download).toHaveBeenCalledWith(
        expect.objectContaining({ kind: 'document', id: 10 }),
      );
    });

    fireEvent.click(byQa('invoice-doc-pdf-11'));
    await waitFor(() => {
      expect(mocks.download).toHaveBeenCalledWith(
        expect.objectContaining({ kind: 'document', id: 11 }),
      );
    });

    fireEvent.click(byQa('invoice-doc-pdf-12'));
    await waitFor(() => {
      expect(mocks.download).toHaveBeenCalledWith(
        expect.objectContaining({ kind: 'document', id: 12 }),
      );
    });

    fireEvent.click(byQa('invoice-vat-pdf-5'));
    await waitFor(() => {
      expect(mocks.download).toHaveBeenCalledWith(
        expect.objectContaining({ kind: 'vat-invoice', id: 5 }),
      );
    });
  });

  it('shows template-required banner, errors with retry and respects disabled modules', () => {
    mocks.pdfData = { result: 'template-required' };
    renderWithProviders(<InvoiceDocumentsTab invoice={invoice} />);

    const banner = document.querySelector('[data-qa="invoice-template-required"]');
    expect(banner).not.toBeNull();
    expect(banner?.textContent).toContain('Для печати не выбран шаблон документа.');

    mocks.docs.error = new Error('Документы временно недоступны');
    mocks.vat.isLoading = false;
    const { unmount } = renderWithProviders(<InvoiceDocumentsTab invoice={invoice} />);
    expect(byQa('invoice-documents-error').textContent).toContain('Документы временно недоступны');
    fireEvent.click(screen.getAllByRole('button', { name: 'Повторить' })[0]);
    expect(mocks.docs.refetch).toHaveBeenCalled();
    unmount();

    useAuthStore.setState({
      roles: [],
      permissions: allPermissions,
      modules: { document: false, contract: true, vat: false },
    });
    mocks.docs.error = null;
    mocks.vat.items = [];
    renderWithProviders(<InvoiceDocumentsTab invoice={invoice} />);

    expect(byQa('invoice-documents-tab').textContent).toContain('Модуль документов отключён.');
    expect(document.querySelector('[data-qa="invoice-vat-row-5"]')).toBeNull();
  });
  it('shows synced linked document dates and passes them to PDF downloads', async () => {
    mocks.docs.items = [
      makeDocument({
        id: 10,
        kind: 'act',
        kindLabel: 'Акт',
        number: 'ACT-10',
        issuedAt: '2027-01-01',
      }),
      makeDocument({
        id: 11,
        kind: 'upd',
        kindLabel: 'УПД',
        number: 'UPD-11',
        issuedAt: '2027-01-01',
      }),
      makeDocument({
        id: 12,
        kind: 'invoice',
        kindLabel: 'Счёт',
        number: 'INV-136',
        issuedAt: '2026-12-31',
      }),
    ];

    renderWithProviders(
      <InvoiceDocumentsTab invoice={{ ...invoice, number: '136', issuedAt: '2027-01-01' }} />,
    );

    const actRow = byQa('invoice-document-row-10');
    const updRow = byQa('invoice-document-row-11');
    const invoiceDocRow = byQa('invoice-document-row-12');
    expect(actRow.querySelector('td[data-label="Дата"]')?.textContent).toBe('01.01.2027');
    expect(updRow.querySelector('td[data-label="Дата"]')?.textContent).toBe('01.01.2027');
    expect(invoiceDocRow.querySelector('td[data-label="Дата"]')?.textContent).toBe('31.12.2026');
    expect(invoiceDocRow.querySelector('span')?.textContent).toBe('136');

    fireEvent.click(byQa('invoice-doc-pdf-10'));
    await waitFor(() => {
      expect(mocks.download).toHaveBeenCalledWith(
        expect.objectContaining({
          kind: 'document',
          id: 10,
          number: 'ACT-10',
          date: '2027-01-01',
          name: 'Акт',
        }),
      );
    });

    fireEvent.click(byQa('invoice-doc-pdf-11'));
    await waitFor(() => {
      expect(mocks.download).toHaveBeenCalledWith(
        expect.objectContaining({
          kind: 'document',
          id: 11,
          number: 'UPD-11',
          date: '2027-01-01',
        }),
      );
    });

    fireEvent.click(byQa('invoice-doc-pdf-12'));
    await waitFor(() => {
      expect(mocks.download).toHaveBeenCalledWith(
        expect.objectContaining({
          kind: 'document',
          id: 12,
          number: '136',
          date: '2026-12-31',
          name: 'Счет',
        }),
      );
    });
  });

  it('shows invoice number instead of document registry number for invoice kind and keeps other kinds', () => {
    mocks.docs.items = [
      makeDocument({
        id: 10,
        kind: 'invoice',
        kindLabel: 'Счёт',
        number: 'DOC-136',
        title: 'Документ по счёту 100',
      }),
      makeDocument({
        id: 11,
        kind: 'act',
        kindLabel: 'Акт',
        number: 'ACT-11',
        title: 'Документ по счёту 132',
      }),
    ];

    renderWithProviders(<InvoiceDocumentsTab invoice={{ ...invoice, number: '132' }} />);

    const invoiceRow = byQa('invoice-document-row-10');
    expect(invoiceRow.querySelector('span')?.textContent).toBe('132');
    expect(invoiceRow.textContent).not.toContain('DOC-136');
    expect(invoiceRow.textContent).toContain('Документ по счёту 132');
    expect(invoiceRow.textContent).not.toContain('Документ по счёту 100');
    expect(byQa('invoice-document-row-11').querySelector('span')?.textContent).toBe('ACT-11');
  });

});
