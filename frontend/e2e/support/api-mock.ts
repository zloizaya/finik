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

import type { Page, Route } from '@playwright/test';
import type { Invoice } from '../../src/finik/entities/invoice';
import type { User } from '../../src/finik/entities/user';

/** Демо-роли и учётные записи (совпадают с `user:seed` на бэкенде). */
export type DemoRole = 'admin' | 'manager' | 'accountant';

export const DEMO_ACCOUNTS: Record<DemoRole, { email: string; password: string }> = {
  admin: { email: 'admin@finik.local', password: 'secret123' },
  manager: { email: 'manager@finik.local', password: 'mng123' },
  accountant: { email: 'accountant@finik.local', password: 'acc123' },
};

/** GET /users возвращает массив (не страницу), как и authApi.users(). */
const DEMO_USERS: User[] = [
  {
    userId: 'e2e-admin',
    email: DEMO_ACCOUNTS.admin.email,
    firstName: 'Алексей',
    lastName: 'Абрамов',
    middleName: '',
    phone: null,
    roles: ['admin'],
  },
  {
    userId: 'e2e-manager',
    email: DEMO_ACCOUNTS.manager.email,
    firstName: 'Борис',
    lastName: 'Борисов',
    middleName: '',
    phone: null,
    roles: ['manager'],
  },
  {
    userId: 'e2e-accountant',
    email: DEMO_ACCOUNTS.accountant.email,
    firstName: 'Виктор',
    lastName: 'Волков',
    middleName: '',
    phone: null,
    roles: ['accountant'],
  },
];

export interface MockWallet {
  id: number;
  name: string;
  currency: string;
  isActive: boolean;
}

export interface MockCategory {
  id: number;
  name: string;
  type: 'income' | 'expense';
  parentId: number | null;
  isActive: boolean;
}

/** E2E-фикстура счёта обязана совпадать с доменным DTO. */
export type MockInvoice = Invoice;

export interface MockTransaction {
  id: number;
  date: string;
  type: 'income' | 'expense';
  amount: number;
  walletId: number;
  walletName: string;
  categoryId: number | null;
  categoryName: string | null;
  description: string | null;
  categoryType?: 'income' | 'expense';
  counterpartyId?: number | null;
  counterpartyName?: string | null;
  vatRate?: number | null;
  transferGroupId?: number | null;
  projectId?: number | null;
  departmentId?: number | null;
  departmentName?: string | null;
  articleId?: number | null;
  articleName?: string | null;
  productId?: number | null;
  productName?: string | null;
  employeeId?: number | null;
  employeeName?: string | null;
}

export interface MockProduct {
  id: number;
  name: string;
  sku: string;
  unit: string;
  isActive: boolean;
  costPrice: number | null;
  salePrice: number | null;
  vatRate?: number | null;
}

export interface MockProject {
  id: number;
  name: string;
  code: string | null;
}

export interface MockPurchaseRequestItem {
  id: number;
  productId: number | null;
  productSku?: string | null;
  productName?: string | null;
  quantity: number;
  unit: string;
  estimatedUnitPrice: number;
  vatRate?: number | null;
  note?: string | null;
  procuredQuantity?: number;
}

export interface MockPurchaseRequest {
  id: number;
  number: string;
  status: 'new' | 'approved' | 'rejected' | 'in_procurement' | 'closed' | 'cancelled';
  priority?: 'low' | 'normal' | 'high' | 'urgent';
  requestedByUserId?: number;
  requestedByName?: string | null;
  justification?: string | null;
  currency?: string;
  totalAmount?: number;
  createdAt?: string;
  items?: MockPurchaseRequestItem[];
}

export interface MockPurchaseBatch {
  id: number;
  number: string;
  kind?: 'purchase' | 'rfq';
  status?: 'draft' | 'pdf_generated' | 'sent' | 'closed' | 'cancelled';
  warehouseId?: number | null;
  warehouseName?: string | null;
  desiredDate?: string | null;
  supplierId?: number | null;
  supplierName?: string | null;
  supplierEmail?: string | null;
  buyerId?: number | null;
  buyerName?: string | null;
  totalAmount?: number;
  currency?: string;
  notes?: string | null;
  pdfGeneratedAt?: string | null;
  sentAt?: string | null;
  createdAt?: string;
  items?: MockPurchaseRequestItem[];
}

export interface ApiMockOptions {
  wallets?: MockWallet[];
  categories?: MockCategory[];
  projects?: MockProject[];
  invoices?: MockInvoice[];
  transactions?: MockTransaction[];
  products?: MockProduct[];
  purchaseRequests?: MockPurchaseRequest[];
  purchaseBatches?: MockPurchaseBatch[];
  counterparties?: Array<{ id: number; name: string }>;
  contacts?: Array<{ id: number; fullName: string; counterpartyId?: number | null }>;
  /** Курс конвертации pair (USD->RUB на выбранную дату). */
  conversionRate?: number | null;
  /** Куда записываются URL запросов — удобно для ассертов в тестах. */
  requestLog?: string[];
  /** Состояние модулей, возвращаемое в GET /auth/me. */
  modules?: Record<string, boolean>;
}

/** Префиксы путей, на которые роль отвечает 403 (зеркало RbacService::DEFAULT_ROLES). */
const DENIED_PREFIXES: Record<DemoRole, string[]> = {
  admin: [],
  manager: [
    '/users',
    '/rbac/',
    '/settings',
    '/notification-rules',
    '/export',
    '/audit',
    '/currency',
    '/vat-invoice',
    '/1c/',
    '/tax/',
    '/payroll',
    '/employees',
    '/reports/income-statement',
    '/reports/cash-flow',
    '/reports/balance-sheet',
    '/reports/receivables',
    '/reports/payables',
    '/reports/aging',
    '/reports/vat',
    '/reports/payroll',
    '/reports/inventory-valuation',
  ],
  accountant: [
    '/imports',
    '/users',
    '/rbac/',
    '/settings',
    '/notification-rules',
    '/audit',
    '/wallets',
    '/categories',
    '/transactions',
    '/budgets',
    '/recurring-rules',
    '/products',
    '/warehouses',
    '/stock-movements',
    '/stock/',
    '/reports/payment-calendar',
  ],
};

function isDenied(pathname: string, role: DemoRole): boolean {
  // `/currency/codes` — read-only справочник для селектов, доступен manager/accountant.
  if (pathname === '/currency/codes') return false;
  return DENIED_PREFIXES[role].some((prefix) => pathname.startsWith(prefix));
}

/**
 * Права действий из `/auth/me` (подмножество RBAC-маршрутов, важное для UI).
 * admin не нуждается в списке: `hasPermission` даёт ему полный доступ.
 */
const ROLE_PERMISSIONS: Record<DemoRole, string[]> = {
  admin: [],
  manager: [
    'product/create',
    'purchase-request/create',
    'purchase-request/update',
    'purchase-request/delete',
    'purchase-request/approve',
    'purchase-request/reject',
    'purchase-request/cancel',
    'purchase-batch/create',
    'purchase-batch/pdf',
    'purchase-batch/email',
    'purchase-batch/mark-sent',
  ],
  accountant: [
    'purchase-request/approve',
    'purchase-request/reject',
  ],
};

function json(route: Route, status: number, body: unknown): Promise<void> {
  return route.fulfill({
    status,
    contentType: 'application/json',
    body: JSON.stringify(body),
  });
}

function ok(route: Route, data: unknown): Promise<void> {
  return json(route, 200, { status: 'success', data });
}

const LIST = (items: unknown[] = []) => ({ items, total: items.length, page: 1, perPage: 50, pages: 1 });

/** Числовые id демо-пользователей для фильтра `mine` и очереди согласования. */
const ROLE_USER_ID: Record<DemoRole, number> = {
  admin: 1,
  manager: 2,
  accountant: 3,
};

const REQUEST_STATUS_LABELS: Record<MockPurchaseRequest['status'], string> = {
  new: 'Новая',
  approved: 'Согласована',
  rejected: 'Отклонена',
  in_procurement: 'В закупке',
  closed: 'Закрыта',
  cancelled: 'Отменена',
};

const PRIORITY_LABELS: Record<NonNullable<MockPurchaseRequest['priority']>, string> = {
  low: 'Низкий',
  normal: 'Обычный',
  high: 'Высокий',
  urgent: 'Срочный',
};

const BATCH_STATUS_LABELS: Record<NonNullable<MockPurchaseBatch['status']>, string> = {
  draft: 'Черновик',
  pdf_generated: 'PDF сформирован',
  sent: 'Отправлена',
  closed: 'Закрыта',
  cancelled: 'Отменена',
};

const BATCH_KIND_LABELS: Record<NonNullable<MockPurchaseBatch['kind']>, string> = {
  purchase: 'Закупка',
  rfq: 'Запрос предложений',
};

function presentMockRequestItem(
  item: MockPurchaseRequestItem,
  products: MockProduct[],
): Record<string, unknown> {
  const product = item.productId === null
    ? undefined
    : products.find((candidate) => candidate.id === item.productId);
  const procuredQuantity = item.procuredQuantity ?? 0;
  const totalAmount = item.quantity * item.estimatedUnitPrice;

  return {
    id: item.id,
    purchaseRequestId: 0,
    productId: item.productId,
    productSku: item.productSku ?? product?.sku ?? null,
    productName: item.productName ?? product?.name ?? null,
    quantity: item.quantity,
    unit: item.unit ?? product?.unit ?? 'шт',
    estimatedUnitPrice: item.estimatedUnitPrice,
    vatRate: item.vatRate ?? product?.vatRate ?? null,
    totalAmount,
    note: item.note ?? null,
    procuredQuantity,
    remainingQuantity: Math.max(0, item.quantity - procuredQuantity),
    createdAt: '2026-01-01T00:00:00+00:00',
    updatedAt: null,
  };
}

function presentMockRequest(
  request: MockPurchaseRequest,
  products: MockProduct[],
): Record<string, unknown> {
  const priority = request.priority ?? 'normal';
  const items: Array<Record<string, unknown>> = (request.items ?? []).map((item) => {
    const presented = presentMockRequestItem(item, products);
    return { ...presented, purchaseRequestId: request.id };
  });
  const totalAmount = request.totalAmount
    ?? items.reduce((sum, item) => sum + Number(item['totalAmount']), 0);
  const approvalStatus =
    request.status === 'new'
      ? 'pending'
      : request.status === 'rejected'
        ? 'rejected'
        : request.status === 'cancelled'
          ? 'cancelled'
          : 'approved';

  return {
    id: request.id,
    number: request.number,
    status: request.status,
    statusLabel: REQUEST_STATUS_LABELS[request.status],
    priority,
    priorityLabel: PRIORITY_LABELS[priority],
    requestedByUserId: request.requestedByUserId ?? ROLE_USER_ID.manager,
    requestedByName: request.requestedByName ?? 'Борисов Борис',
    departmentId: null,
    departmentName: null,
    projectId: null,
    projectName: null,
    justification: request.justification ?? null,
    totalAmount,
    currency: request.currency ?? 'RUB',
    decidedByUserId: request.status === 'new' ? null : ROLE_USER_ID.admin,
    decidedByName: request.status === 'new' ? null : 'Абрамов Алексей',
    decidedAt: request.status === 'new' ? null : '2026-01-02T00:00:00+00:00',
    createdAt: request.createdAt ?? '2026-01-01T00:00:00+00:00',
    updatedAt: null,
    items,
    approvals: [
      {
        id: request.id * 10,
        purchaseRequestId: request.id,
        step: 1,
        status: approvalStatus,
        statusLabel:
          approvalStatus === 'pending'
            ? 'Ожидает решения'
            : approvalStatus === 'rejected'
              ? 'Отклонено'
              : approvalStatus === 'cancelled'
                ? 'Отменено'
                : 'Согласовано',
        decidedByUserId: approvalStatus === 'pending' ? null : ROLE_USER_ID.admin,
        decidedByName: approvalStatus === 'pending' ? null : 'Абрамов Алексей',
        comment: null,
        decidedAt: approvalStatus === 'pending' ? null : '2026-01-02T00:00:00+00:00',
        createdAt: '2026-01-01T00:00:00+00:00',
        updatedAt: null,
      },
    ],
    currentApprovalStep: request.status === 'new' ? 1 : null,
    approvalStepsTotal: 1,
  };
}

function presentMockBatch(
  batch: MockPurchaseBatch,
  products: MockProduct[],
): Record<string, unknown> {
  const kind = batch.kind ?? 'purchase';
  const status = batch.status ?? 'draft';
  const items = (batch.items ?? []).map((item) => {
    const presented = presentMockRequestItem(item, products);
    return {
      ...presented,
      id: item.id + 1000,
      purchaseBatchId: batch.id,
      purchaseRequestItemId: item.id,
      productId: item.productId,
      productSku: presented['productSku'],
      productName: presented['productName'],
      estimatedUnitPrice: item.estimatedUnitPrice,
      vatRate: item.vatRate ?? null,
      totalAmount: item.quantity * item.estimatedUnitPrice,
      note: item.note ?? null,
    };
  });
  const totalAmount = batch.totalAmount
    ?? items.reduce((sum, item) => sum + Number(item['totalAmount']), 0);

  return {
    id: batch.id,
    number: batch.number,
    kind,
    kindLabel: BATCH_KIND_LABELS[kind],
    status,
    statusLabel: BATCH_STATUS_LABELS[status],
    warehouseId: batch.warehouseId ?? null,
    warehouseName: batch.warehouseName ?? null,
    desiredDate: batch.desiredDate ?? null,
    supplierId: batch.supplierId ?? null,
    supplierName: batch.supplierName ?? null,
    supplierEmail: batch.supplierEmail ?? null,
    buyerId: batch.buyerId ?? ROLE_USER_ID.manager,
    buyerName: batch.buyerName ?? 'Борисов Борис',
    totalAmount,
    currency: batch.currency ?? 'RUB',
    notes: batch.notes ?? null,
    pdfGeneratedAt: batch.pdfGeneratedAt ?? null,
    sentAt: batch.sentAt ?? null,
    createdAt: batch.createdAt ?? '2026-01-03T00:00:00+00:00',
    updatedAt: null,
    items,
    requests: [],
  };
}

/** Правдоподобные ответы отчётов — дашборд читает агрегатные поля, а не items. */
const REPORT_DATA: Record<string, unknown> = {
  '/reports/income-statement': {
    income: 0,
    expense: 0,
    profit: 0,
    ebitda: 0,
    ebitdaMarginPercent: null,
    amortization: 0,
    taxes: 0,
    methodology: {
      amortizationIncluded: true,
      taxesIncluded: true,
      taxesBasis: 'cash',
      interestsIncluded: false,
    },
    incomeByCategory: [],
    expenseByCategory: [],
    warnings: [],
  },
  '/reports/balance-sheet': {
    assets: 0,
    liabilities: 0,
    equity: 0,
    baseCurrency: 'RUB',
    wallets: [],
    exchangeDifference: 0,
    warnings: [],
  },
  '/reports/cash-flow': { operating: 0, investing: 0, financing: 0, netChange: 0, warnings: [] },
  '/reports/receivables': { total: 0, byCounterparty: [], warnings: [] },
  '/reports/payables': { total: 0, byCounterparty: [], warnings: [] },
  '/reports/aging': { total: 0, buckets: {}, byCounterparty: [], warnings: [] },
  '/reports/anomalies': {
    items: [],
    frequency: [],
    summary: { checkedTransactions: 0, anomalies: 0, frequencyAnomalies: 0 },
  },
};

const apiPath = (url: URL): string => url.pathname.replace(/^\/finik-api/, '');

/**
 * Мокает `/finik-api/*` для роли: auth, права секций, справочники и дефолтные
 * list-ответы. Никаких реальных сетевых вызовов к бэкенду не происходит.
 */
export async function installApiMock(page: Page, role: DemoRole, options: ApiMockOptions = {}): Promise<void> {
  const {
    wallets = [],
    categories = [],
    projects = [],
    invoices = [],
    transactions = [],
    products = [],
    purchaseRequests = [],
    purchaseBatches = [],
    counterparties = [],
    contacts = [],
    conversionRate = null,
  } = options;
  const mockRequests = purchaseRequests.map((request) => presentMockRequest(request, products));
  const mockBatches = purchaseBatches.map((batch) => presentMockBatch(batch, products));
  await page.route('**/finik-api/**', async (route) => {
    const request = route.request();
    const method = request.method();
    const url = new URL(request.url());
    const pathname = apiPath(url);
    void options.requestLog?.push(`${method} ${pathname}${url.search ? url.search : ''}`);

    // Авторизация: POST /auth/tokens и GET /auth/me
    if (method === 'POST' && pathname === '/auth/tokens') {
      const body = request.postDataJSON() as { email?: string; password?: string };
      const account = DEMO_ACCOUNTS[role];
      if (body?.email === account.email && body?.password === account.password) {
        return ok(route, { token: `e2e-token-${role}` });
      }
      return json(route, 401, { status: 'failed', error_message: 'Invalid credentials' });
    }
    if (method === 'GET' && pathname === '/auth/me') {
      return ok(route, {
        userId: String(ROLE_USER_ID[role]),
        email: DEMO_ACCOUNTS[role].email,
        firstName: role === 'admin' ? 'Абрамов' : role === 'manager' ? 'Борисов' : 'Волков',
        lastName: role === 'admin' ? 'Алексей' : role === 'manager' ? 'Борис' : 'Виктор',
        middleName: '',
        phone: null,
        roles: [role],
        permissions: ROLE_PERMISSIONS[role],
        modules: options.modules ?? {},
      });
    }

    // RBAC: роль без права на секцию → 403 (флоу probeSection и редиректы)
    if (isDenied(pathname, role)) {
      return json(route, 403, { status: 'failed', error_message: 'Forbidden' });
    }

    // Пользователи: authApi.users() ждёт User[], а не постраничный LIST.
    if (method === 'GET' && pathname === '/users') {
      return ok(route, DEMO_USERS);
    }

    // Справочники
    if (method === 'GET' && pathname === '/wallets') {
      return ok(route, LIST(wallets));
    }
    if (method === 'GET' && pathname === '/categories') {
      const type = url.searchParams.get('type');
      const filtered = type ? categories.filter((category) => category.type === type) : categories;
      return ok(route, LIST(filtered));
    }
    if (method === 'GET' && pathname === '/counterparties') {
      return ok(route, LIST(counterparties));
    }
    if (method === 'GET' && pathname === '/contacts') {
      const counterpartyId = url.searchParams.get('counterpartyId');
      const filtered = counterpartyId
        ? contacts.filter((contact) => String(contact.counterpartyId ?? '') === counterpartyId)
        : contacts;
      return ok(route, LIST(filtered));
    }
    if (method === 'GET' && pathname === '/transactions') {
      return ok(route, LIST(transactions));
    }
    const transactionById = pathname.match(/^\/transactions\/(\d+)$/);
    if (method === 'GET' && transactionById) {
      const transaction = transactions.find((item) => item.id === Number(transactionById[1]));
      if (!transaction) {
        return json(route, 404, { status: 'failed', error_message: 'Transaction not found' });
      }
      return ok(route, {
        ...transaction,
        categoryType: transaction.categoryType ?? transaction.type,
        counterpartyId: transaction.counterpartyId ?? null,
        counterpartyName: transaction.counterpartyName ?? null,
        vatRate: transaction.vatRate ?? null,
        transferGroupId: transaction.transferGroupId ?? null,
        projectId: transaction.projectId ?? null,
        departmentId: transaction.departmentId ?? null,
        departmentName: transaction.departmentName ?? null,
        articleId: transaction.articleId ?? null,
        articleName: transaction.articleName ?? null,
        productId: transaction.productId ?? null,
        productName: transaction.productName ?? null,
        employeeId: transaction.employeeId ?? null,
        employeeName: transaction.employeeName ?? null,
      });
    }
    if (method === 'GET' && pathname === '/products') {
      return ok(route, LIST(products));
    }
    // Остатки — массив (не постраничный конверт), форма заявки обходит его циклом.
    if (method === 'GET' && pathname === '/stock/balances') {
      return ok(route, []);
    }

    // Заявки на закупку и партии закупок
    if (method === 'GET' && pathname === '/purchase-requests') {
      const status = url.searchParams.get('status');
      const mine = url.searchParams.get('mine') === '1' || url.searchParams.get('mine') === 'true';
      const search = (url.searchParams.get('search') ?? '').trim().toLowerCase();
      const filtered = mockRequests.filter((request) => {
        if (status && request['status'] !== status) return false;
        if (mine && request['requestedByUserId'] !== ROLE_USER_ID[role]) return false;
        if (search !== '') {
          const number = String(request['number'] ?? '').toLowerCase();
          const justification = String(request['justification'] ?? '').toLowerCase();
          if (!number.includes(search) && !justification.includes(search)) return false;
        }
        return true;
      });
      return ok(route, LIST(filtered));
    }
    if (method === 'POST' && pathname === '/purchase-requests') {
      const body = request.postDataJSON() as {
        priority?: string;
        justification?: string | null;
        items?: Array<{
          productId: number;
          quantity: number;
          unit?: string | null;
          estimatedUnitPrice?: number;
          vatRate?: number | null;
          note?: string | null;
        }>;
      };
      const id = Math.max(0, ...mockRequests.map((item) => Number(item['id']))) + 1;
      const items = (body.items ?? []).map((row, index) => {
        const product = products.find((candidate) => candidate.id === row.productId);
        return {
          id: id * 100 + index,
          productId: row.productId,
          productSku: product?.sku ?? null,
          productName: product?.name ?? null,
          quantity: row.quantity,
          unit: row.unit ?? product?.unit ?? 'шт',
          // Форма заявки не присылает цену/НДС — сервер берёт их из товара.
          estimatedUnitPrice: row.estimatedUnitPrice ?? product?.costPrice ?? 0,
          vatRate: row.vatRate !== undefined ? row.vatRate : (product?.vatRate ?? null),
          note: row.note ?? null,
        } satisfies MockPurchaseRequestItem;
      });
      const created = presentMockRequest(
        {
          id,
          number: `PRQ-20261130-${String(id).padStart(3, '0')}`,
          status: 'new',
          priority: (body.priority as MockPurchaseRequest['priority']) ?? 'normal',
          requestedByUserId: ROLE_USER_ID[role],
          requestedByName: DEMO_USERS.find((user) => user.email === DEMO_ACCOUNTS[role].email)
            ?.firstName ?? null,
          justification: body.justification ?? null,
          items,
        },
        products,
      );
      mockRequests.unshift(created);
      return json(route, 201, { status: 'success', data: created });
    }
    if (method === 'GET' && pathname === '/purchase-requests/approval-queue') {
      const queue = mockRequests.filter(
        (request) =>
          request['status'] === 'new'
          && request['requestedByUserId'] !== ROLE_USER_ID[role],
      );
      return ok(route, LIST(queue));
    }
    const purchaseRequestById = pathname.match(/^\/purchase-requests\/(\d+)$/);
    if (method === 'GET' && purchaseRequestById) {
      const found = mockRequests.find((item) => item['id'] === Number(purchaseRequestById[1]));
      return found
        ? ok(route, found)
        : json(route, 404, { status: 'failed', error_message: 'Purchase request not found.' });
    }
    if ((method === 'PATCH' || method === 'DELETE') && purchaseRequestById) {
      const id = Number(purchaseRequestById[1]);
      const index = mockRequests.findIndex((item) => item['id'] === id);
      if (index === -1) {
        return json(route, 404, { status: 'failed', error_message: 'Purchase request not found.' });
      }
      if (method === 'DELETE') {
        mockRequests.splice(index, 1);
        return ok(route, null);
      }

      const body = request.postDataJSON() as {
        priority?: string;
        justification?: string | null;
        projectId?: number | null;
        departmentId?: number | null;
        items?: Array<{
          productId: number;
          quantity: number;
          unit?: string | null;
          estimatedUnitPrice?: number;
          vatRate?: number | null;
          note?: string | null;
        }>;
      };
      const current = mockRequests[index];
      const nextItems = body.items === undefined
        ? (current['items'] as Array<Record<string, unknown>>)
        : body.items.map((row, itemIndex) => {
            const product = products.find((candidate) => candidate.id === row.productId);
            const estimatedUnitPrice = row.estimatedUnitPrice ?? product?.costPrice ?? 0;
            return {
              id: id * 100 + itemIndex,
              purchaseRequestId: id,
              productId: row.productId,
              productSku: product?.sku ?? null,
              productName: product?.name ?? null,
              quantity: row.quantity,
              unit: row.unit ?? product?.unit ?? 'шт',
              estimatedUnitPrice,
              vatRate: row.vatRate !== undefined ? row.vatRate : (product?.vatRate ?? null),
              totalAmount: row.quantity * estimatedUnitPrice,
              note: row.note ?? null,
              procuredQuantity: 0,
              remainingQuantity: row.quantity,
              createdAt: '2026-01-01T00:00:00+00:00',
              updatedAt: null,
            };
          });
      const totalAmount = nextItems.reduce(
        (sum, item) => sum + Number(item['totalAmount'] ?? Number(item['quantity']) * Number(item['estimatedUnitPrice'])),
        0,
      );
      const updated = {
        ...current,
        priority: body.priority ?? current['priority'],
        priorityLabel: PRIORITY_LABELS[(body.priority as NonNullable<MockPurchaseRequest['priority']>) ?? (current['priority'] as NonNullable<MockPurchaseRequest['priority']>)],
        justification: body.justification ?? null,
        projectId: body.projectId ?? null,
        departmentId: body.departmentId ?? null,
        totalAmount,
        items: nextItems,
      };
      mockRequests[index] = updated;
      return ok(route, updated);
    }
    const purchaseRequestDecision = pathname.match(
      /^\/purchase-requests\/(\d+)\/(approve|reject|cancel)$/,
    );
    if (method === 'POST' && purchaseRequestDecision) {
      const id = Number(purchaseRequestDecision[1]);
      const action = purchaseRequestDecision[2];
      const index = mockRequests.findIndex((item) => item['id'] === id);
      if (index === -1) {
        return json(route, 404, { status: 'failed', error_message: 'Purchase request not found.' });
      }
      const body = (request.postDataJSON() ?? {}) as { comment?: string };
      if (action === 'reject' && (body.comment ?? '').trim() === '') {
        return json(route, 422, {
          status: 'failed',
          error_message: 'Comment is required when rejecting a purchase request.',
          error_data: { comment: ['Comment is required.'] },
        });
      }

      const current = mockRequests[index];
      const nextStatus = action === 'approve'
        ? 'approved'
        : action === 'reject'
          ? 'rejected'
          : 'cancelled';
      const approvalStatus = action === 'approve'
        ? 'approved'
        : action === 'reject'
          ? 'rejected'
          : 'cancelled';
      const approvals = (current['approvals'] as Array<Record<string, unknown>>).map((approval) => ({
        ...approval,
        status: approvalStatus,
        statusLabel:
          approvalStatus === 'approved'
            ? 'Согласовано'
            : approvalStatus === 'rejected'
              ? 'Отклонено'
              : 'Отменено',
        decidedByUserId: ROLE_USER_ID[role],
        decidedByName: 'Абрамов Алексей',
        comment: body.comment ?? null,
        decidedAt: '2026-01-02T00:00:00+00:00',
      }));
      const updated = {
        ...current,
        status: nextStatus,
        statusLabel: REQUEST_STATUS_LABELS[nextStatus],
        decidedByUserId: ROLE_USER_ID[role],
        decidedByName: 'Абрамов Алексей',
        decidedAt: '2026-01-02T00:00:00+00:00',
        approvals,
      };
      mockRequests[index] = updated;
      return ok(route, updated);
    }

    if (method === 'GET' && pathname === '/purchase-batches') {
      const status = url.searchParams.get('status');
      const search = (url.searchParams.get('search') ?? '').trim().toLowerCase();
      const filtered = mockBatches.filter((batch) => {
        if (status && batch['status'] !== status) return false;
        if (search !== '') {
          const number = String(batch['number'] ?? '').toLowerCase();
          const notes = String(batch['notes'] ?? '').toLowerCase();
          if (!number.includes(search) && !notes.includes(search)) return false;
        }
        return true;
      });
      return ok(route, LIST(filtered));
    }
    if (method === 'POST' && pathname === '/purchase-batches') {
      const body = request.postDataJSON() as {
        kind?: string;
        warehouseId?: number | null;
        desiredDate?: string | null;
        supplierId?: number | null;
        notes?: string | null;
        items?: Array<{ purchaseRequestItemId: number; quantity: number }>;
      };
      const id = Math.max(0, ...mockBatches.map((item) => Number(item['id']))) + 1;
      const batchItems: MockPurchaseRequestItem[] = [];
      const requestIds = new Set<number>();

      for (const row of body.items ?? []) {
        for (const request of mockRequests) {
          const requestItems = (request['items'] as Array<Record<string, unknown>>) ?? [];
          const source = requestItems.find((item) => item['id'] === row.purchaseRequestItemId);
          if (!source) continue;

          requestIds.add(Number(request['id']));
          batchItems.push({
            id: Number(source['id']),
            productId: source['productId'] as number | null,
            productSku: source['productSku'] as string | null,
            productName: source['productName'] as string | null,
            quantity: row.quantity,
            unit: String(source['unit'] ?? 'шт'),
            estimatedUnitPrice: Number(source['estimatedUnitPrice']),
            vatRate: source['vatRate'] as number | null,
            note: source['note'] as string | null,
          });
        }
      }

      const supplier = body.supplierId
        ? counterparties.find((item) => item.id === body.supplierId)
        : undefined;

      const created = presentMockBatch(
        {
          id,
          number: `PB-20261130-${String(id).padStart(3, '0')}`,
          kind: (body.kind as MockPurchaseBatch['kind']) ?? 'purchase',
          warehouseId: body.warehouseId ?? null,
          desiredDate: body.desiredDate ?? null,
          supplierId: body.supplierId ?? null,
          supplierName: supplier?.name ?? null,
          notes: body.notes ?? null,
          items: batchItems,
        },
        products,
      );
      created['requests'] = Array.from(requestIds).map((requestId, index) => {
        const source = mockRequests.find((item) => item['id'] === requestId);
        return {
          id: id * 100 + index,
          purchaseRequestId: requestId,
          purchaseRequestNumber: source?.['number'] ?? null,
          includedAt: '2026-01-03T00:00:00+00:00',
        };
      });
      mockBatches.unshift(created);
      return json(route, 201, { status: 'success', data: created });
    }
    const purchaseBatchPdf = pathname.match(/^\/purchase-batches\/(\d+)\/pdf$/);
    if (method === 'GET' && purchaseBatchPdf) {
      const found = mockBatches.find((item) => item['id'] === Number(purchaseBatchPdf[1]));
      if (!found) {
        return json(route, 404, { status: 'failed', error_message: 'Purchase batch not found.' });
      }
      if (found['status'] === 'draft') {
        found['status'] = 'pdf_generated';
        found['statusLabel'] = BATCH_STATUS_LABELS.pdf_generated;
      }
      found['pdfGeneratedAt'] = '2026-01-03T10:00:00+00:00';
      return route.fulfill({
        status: 200,
        headers: {
          'Content-Type': 'application/pdf',
          'Content-Disposition': `attachment; filename="purchase-batch-${String(found['number'])}.pdf"`,
        },
        body: '%PDF-1.4\n% Finik procurement PDF mock\n',
      });
    }

    const purchaseBatchMarkSent = pathname.match(/^\/purchase-batches\/(\d+)\/mark-sent$/);
    if (method === 'POST' && purchaseBatchMarkSent) {
      const found = mockBatches.find((item) => item['id'] === Number(purchaseBatchMarkSent[1]));
      if (!found) {
        return json(route, 404, { status: 'failed', error_message: 'Purchase batch not found.' });
      }
      if (found['status'] !== 'draft' && found['status'] !== 'pdf_generated') {
        return json(route, 409, {
          status: 'failed',
          error_message: 'Purchase request cannot transition to "sent".',
        });
      }
      found['status'] = 'sent';
      found['statusLabel'] = BATCH_STATUS_LABELS.sent;
      found['sentAt'] = '2026-01-03T10:05:00+00:00';
      return ok(route, found);
    }

    const purchaseBatchEmail = pathname.match(/^\/purchase-batches\/(\d+)\/email$/);
    if (method === 'POST' && purchaseBatchEmail) {
      const found = mockBatches.find((item) => item['id'] === Number(purchaseBatchEmail[1]));
      if (!found) {
        return json(route, 404, { status: 'failed', error_message: 'Purchase batch not found.' });
      }
      const body = (request.postDataJSON() ?? {}) as { recipient?: string | null };
      const recipient = String(body.recipient ?? found['supplierEmail'] ?? '').trim();
      if (recipient === '') {
        return json(route, 422, {
          status: 'failed',
          error_message: 'Email recipient is required.',
        });
      }
      if (found['status'] === 'draft') {
        found['status'] = 'pdf_generated';
        found['statusLabel'] = BATCH_STATUS_LABELS.pdf_generated;
      }
      found['pdfGeneratedAt'] = '2026-01-03T10:00:00+00:00';
      return ok(route, { ...found, emailRecipient: recipient });
    }

    const purchaseBatchById = pathname.match(/^\/purchase-batches\/(\d+)$/);
    if (method === 'GET' && purchaseBatchById) {
      const found = mockBatches.find((item) => item['id'] === Number(purchaseBatchById[1]));
      return found
        ? ok(route, found)
        : json(route, 404, { status: 'failed', error_message: 'Purchase batch not found.' });
    }
    if (method === 'GET' && pathname === '/projects') {
      const search = (url.searchParams.get('search') ?? '').trim().toLowerCase();
      const filtered = search === ''
        ? projects
        : projects.filter((project) =>
          project.name.toLowerCase().includes(search) ||
          (project.code ?? '').toLowerCase().includes(search),
        );
      return ok(route, LIST(filtered.map((project) => ({
        id: project.id,
        name: project.name,
        code: project.code,
        status: 'active',
        statusLabel: 'Активный',
        startsAt: null,
        endsAt: null,
        budgetAmount: null,
        currency: 'RUB',
        customerId: null,
        customerName: null,
        responsibleUserId: null,
        responsibleUserName: null,
        description: null,
        createdAt: null,
        updatedAt: null,
        deletedAt: null,
      }))));
    }
    if (method === 'GET' && pathname === '/funds') {
      return ok(route, LIST([]));
    }
    if (method === 'GET' && pathname === '/funds/balances') {
      return ok(route, {
        asOf: '2026-11-07',
        baseCurrency: 'RUB',
        funds: [],
        totalAllocated: 0,
        warnings: [],
      });
    }
    if (method === 'GET' && pathname === '/funds/free-cash') {
      return ok(route, {
        asOf: '2026-11-07',
        baseCurrency: 'RUB',
        total: 0,
        allocated: 0,
        free: 0,
        safetyRatioPermille: 300,
        warnings: [],
      });
    }
    if (method === 'GET' && pathname === '/currency/rates') {
      const from = url.searchParams.get('from');
      const to = url.searchParams.get('to');
      return ok(route, {
        items: [],
        total: 0,
        page: 1,
        perPage: 1,
        pages: 0,
        conversion: { from, to, rate: conversionRate },
      });
    }

    // Batch-названия для селекторов/таблиц: массив, а не постраничный конверт.
    if (method === 'GET' && pathname === '/projects/names') {
      const ids = (url.searchParams.get('ids') ?? '').split(',').filter(Boolean).map(Number);
      return ok(route, projects.filter((project) => ids.includes(project.id)));
    }
    if (method === 'GET' && pathname === '/legal-entities/names') {
      return ok(route, []);
    }
    const legalEntityById = pathname.match(/^\/legal-entities\/(\d+)$/);
    if (method === 'GET' && legalEntityById) {
      return ok(route, {
        id: Number(legalEntityById[1]),
        name: 'ООО Ромашка',
        inn: '7701234567',
        kpp: '770101001',
        ogrn: '1027700132195',
        taxRegime: 'usn_income',
        taxRegimeLabel: 'УСН «Доходы»',
        taxRate: 6,
        region: 'Москва',
        currency: 'RUB',
        isActive: true,
        createdAt: '2026-01-01T00:00:00+00:00',
        updatedAt: '2026-01-01T00:00:00+00:00',
      });
    }

    if (method === 'GET' && pathname === '/invoices') {
      return ok(route, LIST(invoices));
    }
    if (method === 'GET' && pathname === '/invoices/payment-systems') {
      return ok(route, [
        {
          id: 1,
          name: 'Демо-подключение банка',
          providerCode: 'modulbank',
          providerName: 'Модульбанк',
          walletId: 1,
          walletName: 'Основной счёт',
          accountLast4: '0001',
          isActive: true,
          capabilities: ['payment_link', 'messenger', 'email'],
        },
      ]);
    }
    const invoiceById = pathname.match(/^\/invoices\/(\d+)$/);
    if (method === 'GET' && invoiceById) {
      const invoice = invoices.find((item) => String(item.id) === invoiceById[1]);
      return invoice ? ok(route, invoice) : json(route, 404, { status: 'failed', error_message: 'Invoice not found.' });
    }
    const invoiceSend = pathname.match(/^\/invoices\/(\d+)\/send$/);
    if (method === 'POST' && invoiceSend) {
      const invoice = invoices.find((item) => String(item.id) === invoiceSend[1]);
      return invoice ? ok(route, invoice) : json(route, 404, { status: 'failed', error_message: 'Invoice not found.' });
    }

    // Документы — реестр и контрольные отчёты
    if (method === 'GET' && pathname === '/documents') {
      return ok(route, LIST([
        { id: 1, number: 'UPD-2026-0001', kind: 'upd', kindLabel: 'УПД', status: 'draft', statusLabel: 'Черновик', issuedAt: '2026-01-15', counterpartyId: null, counterpartyName: null, amount: 100000, currency: 'RUB', title: 'УПД' },
      ]));
    }
    if (method === 'GET' && pathname === '/documents/controls/incomplete') {
      return ok(route, { items: [], total: 0 });
    }
    if (method === 'GET' && pathname === '/documents/controls/duplicates') {
      return ok(route, { groups: [], total: 0 });
    }
    if (method === 'GET' && pathname === '/documents/controls/stale-drafts') {
      return ok(route, { items: [], total: 0 });
    }
    const documentById = pathname.match(/^\/documents\/(\d+)$/);
    if (method === 'GET' && documentById) {
      return ok(route, { id: Number(documentById[1]), number: 'UPD-2026-0001', kind: 'upd', kindLabel: 'УПД', status: 'draft', statusLabel: 'Черновик', issuedAt: '2026-01-15', counterpartyId: null, counterpartyName: null, amount: 100000, currency: 'RUB', title: 'УПД' });
    }

    // CRM: сделки, воронки, справочники
    if (method === 'GET' && pathname === '/deal-pipelines') {
      return ok(route, [
        {
          id: 1,
          name: 'Продажи',
          isDefault: true,
          sortOrder: 0,
          autoWonStageId: 3,
          autoLostStageId: 4,
          dealsCount: 1,
          stages: [
            { id: 1, pipelineId: 1, name: 'Новая', sortOrder: 0, color: '#4f8cff', group: 'open', dealsCount: 1 },
            { id: 2, pipelineId: 1, name: 'Переговоры', sortOrder: 1, color: '#ffcc00', group: 'open', dealsCount: 0 },
            { id: 3, pipelineId: 1, name: 'Успех', sortOrder: 2, color: '#2ecc71', group: 'won', dealsCount: 0 },
            { id: 4, pipelineId: 1, name: 'Провал', sortOrder: 3, color: '#e74c3c', group: 'lost', dealsCount: 0 },
          ],
        },
      ]);
    }
    if (method === 'GET' && pathname === '/deal-types') {
      return ok(route, [{ id: 1, name: 'Новый клиент', color: '#4f8cff', sortOrder: 0, isActive: true, usageCount: 1 }]);
    }
    if (method === 'GET' && pathname === '/deal-tags') {
      return ok(route, [{ id: 1, name: 'VIP', color: '#8f5cff', sortOrder: 0, isActive: true, usageCount: 1 }]);
    }
    if (method === 'GET' && pathname === '/currency/codes') {
      return ok(route, [
        { code: 'RUB', name: 'Российский рубль', symbol: '₽', minorUnits: 2, isDefault: true },
        { code: 'USD', name: 'Доллар США', symbol: '$', minorUnits: 2, isDefault: false },
        { code: 'JPY', name: 'Японская иена', symbol: '¥', minorUnits: 0, isDefault: false },
        { code: 'KWD', name: 'Кувейтский динар', symbol: 'KD', minorUnits: 3, isDefault: false },
      ]);
    }
    if (method === 'GET' && pathname === '/currencies') {
      return ok(route, [
        { code: 'RUB', name: 'Российский рубль', symbol: '₽', minorUnits: 2, isActive: true, sortOrder: 0, usageCount: 1 },
        { code: 'JPY', name: 'Японская иена', symbol: '¥', minorUnits: 0, isActive: true, sortOrder: 1, usageCount: 0 },
      ]);
    }
    if (method === 'GET' && pathname === '/deals/kanban') {
      const deal = {
        id: 1,
        title: 'Внедрение CRM',
        amount: 150000,
        currency: 'RUB',
        pipelineId: 1,
        stageId: 1,
        status: 'open',
        dueDate: '2026-12-01',
        tags: [{ id: 1, name: 'VIP', color: '#8f5cff' }],
        counterparty: { id: 1, name: 'ООО Ромашка', phone: null, email: null },
        responsible: { id: 1, name: 'Борисов Борис' },
      };
      return ok(route, {
        pipeline: {
          id: 1,
          name: 'Продажи',
          isDefault: true,
          sortOrder: 0,
          autoWonStageId: 3,
          autoLostStageId: 4,
          dealsCount: 1,
          stages: [
            { id: 1, pipelineId: 1, name: 'Новая', sortOrder: 0, color: '#4f8cff', group: 'open', dealsCount: 1 },
            { id: 2, pipelineId: 1, name: 'Переговоры', sortOrder: 1, color: '#ffcc00', group: 'open', dealsCount: 0 },
            { id: 3, pipelineId: 1, name: 'Успех', sortOrder: 2, color: '#2ecc71', group: 'won', dealsCount: 0 },
            { id: 4, pipelineId: 1, name: 'Провал', sortOrder: 3, color: '#e74c3c', group: 'lost', dealsCount: 0 },
          ],
        },
        stages: [
          { stage: { id: 1, pipelineId: 1, name: 'Новая', sortOrder: 0, color: '#4f8cff', group: 'open' }, totals: [{ stageId: 1, currency: 'RUB', amount: 150000, count: 1 }], convertedTotal: 150000, conversionComplete: true, missingRates: [], deals: [deal] },
          { stage: { id: 2, pipelineId: 1, name: 'Переговоры', sortOrder: 1, color: '#ffcc00', group: 'open' }, totals: [], convertedTotal: 0, conversionComplete: true, missingRates: [], deals: [] },
          { stage: { id: 3, pipelineId: 1, name: 'Успех', sortOrder: 2, color: '#2ecc71', group: 'won' }, totals: [], convertedTotal: 0, conversionComplete: true, missingRates: [], deals: [] },
          { stage: { id: 4, pipelineId: 1, name: 'Провал', sortOrder: 3, color: '#e74c3c', group: 'lost' }, totals: [], convertedTotal: 0, conversionComplete: true, missingRates: [], deals: [] },
        ],
        totals: [{ stageId: 1, currency: 'RUB', amount: 150000, count: 1 }],
        convertedTotal: 150000,
        conversionComplete: true,
        missingRates: [],
      });
    }
    if (method === 'GET' && pathname === '/deals') {
      return ok(route, LIST([
        {
          id: 1,
          title: 'Внедрение CRM',
          amount: 150000,
          currency: 'RUB',
          pipelineId: 1,
          stageId: 1,
          status: 'open',
          dueDate: '2026-12-01',
          stage: { id: 1, pipelineId: 1, name: 'Новая', sortOrder: 0, color: '#4f8cff', group: 'open' },
          counterparty: { id: 1, name: 'ООО Ромашка', phone: null, email: null },
          responsible: { id: 1, name: 'Борисов Борис' },
          tags: [],
        },
      ]));
    }
    if (method === 'GET' && pathname === '/deals/automation/preview') {
      return ok(route, { items: [], total: 0 });
    }
    if (method === 'GET' && pathname === '/deals/1/history') {
      return ok(route, [
        {
          id: 5,
          entityType: 'deal',
          entityId: '1',
          action: 'update',
          userId: '1',
          userName: 'Абрамов Алексей Викторович',
          userRoles: ['admin'],
          changes: {
            event: 'deal.payment_link_sent',
            invoiceId: 1,
            invoiceNumber: 'СЧ-2026-0001',
            recipient: 'client@example.com',
            channel: 'email',
          },
          labels: {},
          createdAt: '2026-11-23 12:40:00',
        },
        {
          id: 4,
          entityType: 'deal',
          entityId: '1',
          action: 'update',
          userId: '1',
          userName: 'Абрамов Алексей Викторович',
          userRoles: ['admin'],
          changes: {
            event: 'deal.stage_changed',
            reason: 'manual',
            stageId: { old: 1, new: 2 },
            status: { old: 'open', new: 'open' },
          },
          labels: { stageId: { old: 'Новая', new: 'Переговоры' } },
          createdAt: '2026-11-23 12:35:00',
        },
        {
          id: 3,
          entityType: 'deal',
          entityId: '1',
          action: 'update',
          userId: null,
          userName: null,
          userRoles: [],
          changes: { event: 'deal.document_attached', documentId: 1, documentTitle: 'КП по внедрению CRM.docx', documentKind: 'other', documentSource: 'generate' },
          labels: {},
          createdAt: '2026-11-22 17:10:00',
        },
        {
          id: 2,
          entityType: 'deal',
          entityId: '1',
          action: 'update',
          userId: '2',
          userName: 'Борисов Борис Борисович',
          userRoles: ['manager'],
          changes: {
            amount: { old: 100000, new: 150000 },
            currency: { old: 'RUB', new: 'RUB' },
            tags: { old: [1], new: [1] },
          },
          labels: { tags: { old: ['VIP'], new: ['VIP'] } },
          createdAt: '2026-11-21 09:15:00',
        },
        {
          id: 1,
          entityType: 'deal',
          entityId: '1',
          action: 'create',
          userId: '2',
          userName: 'Борисов Борис Борисович',
          userRoles: ['manager'],
          changes: {},
          labels: {},
          createdAt: '2026-11-20 08:00:00',
        },
      ]);
    }
    if (method === 'GET' && pathname === '/deals/1/feed') {
      return ok(route, { tasks: [], documents: [], invoices: [], comments: [], postings: [], counts: { tasks: 0, documents: 0, invoices: 0, comments: 0, postings: 0 } });
    }
    if (method === 'GET' && pathname === '/deals/1/payments') {
      return ok(route, {
        items: [],
        summary: {
          currency: 'RUB',
          total: 150000,
          paid: 0,
          remaining: 150000,
          overpaid: 0,
          progressPercent: 0,
          paymentsCount: 0,
          missingRates: [],
        },
      });
    }
    if (method === 'GET' && pathname === '/deals/1') {
      return ok(route, {
        id: 1,
        title: 'Внедрение CRM',
        description: null,
        amount: 150000,
        currency: 'RUB',
        pipelineId: 1,
        stageId: 1,
        status: 'open',
        dueDate: '2026-12-01',
        createdAt: '2026-11-01T10:00:00+00:00',
        automationPaused: false,
        pipeline: {
          id: 1,
          name: 'Продажи',
          isDefault: true,
          sortOrder: 0,
          autoWonStageId: 3,
          autoLostStageId: 4,
          dealsCount: 1,
          stages: [
            { id: 1, pipelineId: 1, name: 'Новая', sortOrder: 0, color: '#4f8cff', group: 'open' },
            { id: 2, pipelineId: 1, name: 'Переговоры', sortOrder: 1, color: '#ffcc00', group: 'open' },
            { id: 3, pipelineId: 1, name: 'Успех', sortOrder: 2, color: '#2ecc71', group: 'won' },
            { id: 4, pipelineId: 1, name: 'Провал', sortOrder: 3, color: '#e74c3c', group: 'lost' },
          ],
        },
        stage: { id: 1, pipelineId: 1, name: 'Новая', sortOrder: 0, color: '#4f8cff', group: 'open' },
        tags: [],
        counterparty: { id: 1, name: 'ООО Ромашка', phone: null, email: null },
        responsible: { id: 1, name: 'Борисов Борис' },
      });
    }
    if (method === 'GET' && pathname === '/accounting/accounts') {
      return ok(route, [{ id: 1, code: '62.01', name: 'Расчёты с покупателями', accountType: 'asset', parentId: null, isActive: true }]);
    }
    if (method === 'GET' && pathname === '/accounting/entries') {
      return ok(route, LIST([]));
    }
    if (method === 'GET' && pathname === '/accounting/rules') {
      return ok(route, []);
    }
    if (method === 'GET' && pathname === '/accounting/periods') {
      return ok(route, []);
    }

    // Задачи / канбан
    if (method === 'GET' && pathname === '/tasks/board') {
      return ok(route, { columns: { todo: [], in_progress: [], review: [], done: [], cancelled: [] }, total: 0 });
    }
    if (method === 'GET' && pathname === '/tasks') {
      const page = Number(url.searchParams.get('page') ?? '0');
      if (page > 0) {
        return ok(route, {
          items: [],
          total: 0,
          page,
          perPage: Number(url.searchParams.get('perPage') ?? '20'),
          pages: 0,
        });
      }
      return ok(route, []);
    }
    if (method === 'GET' && pathname === '/tasks/controls/overdue') {
      return ok(route, { items: [], total: 0 });
    }
    if (method === 'GET' && pathname === '/tasks/controls/stale') {
      return ok(route, { items: [], total: 0 });
    }
    if (method === 'GET' && pathname === '/tasks/controls/due-soon') {
      return ok(route, { items: [], total: 0 });
    }

    // Налоговый календарь
    if (method === 'GET' && pathname === '/tax/calendar') {
      return ok(route, { year: 2026, dueDates: [], obligations: [], total: 0, upcoming: [] });
    }
    if (method === 'GET' && pathname === '/tax/calendar/rules') {
      return ok(route, []);
    }
    if (method === 'GET' && pathname === '/tax/obligations') {
      return ok(route, LIST([]));
    }

    // Отчёты — объектная форма для дашборда
    if (method === 'GET' && pathname in REPORT_DATA) {
      return ok(route, REPORT_DATA[pathname]);
    }

    // Настройки — пустой список (дефолты подставляются в коде)
    if (method === 'GET' && pathname === '/settings') {
      return ok(route, []);
    }

    // PUT/POST-мутации — без особых правил
    if (method !== 'GET') {
      return ok(route, []);
    }

    // Остальные GET — пустой постраничный список
    return ok(route, LIST());
  });
}

/** Запрос, который будет ждать и перехватывать следующий вызов. */
export interface WaitedRequest {
  fulfilled: Promise<void>;
  url: () => string;
  method: () => string;
  postData: () => string | null;
}

/** Регистрирует ожидание вызова эндпоинта по подстроке пути (для ассертов). */
export async function waitForApiCall(page: Page, pathPart: string): Promise<WaitedRequest> {
  let resolveFulfilled!: () => void;
  const fulfilled = new Promise<void>((resolve) => {
    resolveFulfilled = resolve;
  });
  const captured: WaitedRequest = {
    fulfilled,
    url: () => '',
    method: () => '',
    postData: () => null,
  };
  await page.route(
    `**/finik-api/**${pathPart}**`,
    async (route) => {
      captured.url = () => route.request().url();
      captured.method = () => route.request().method();
      captured.postData = () => route.request().postData();
      resolveFulfilled();
      // передать запрос следующему обработчику (installApiMock), не прерывая сеть
      await route.fallback();
    },
    { times: 1 },
  );
  return captured;
}