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

/** Демо-роли и учётные записи (совпадают с `user:seed` на бэкенде). */
export type DemoRole = 'admin' | 'manager' | 'accountant';

export const DEMO_ACCOUNTS: Record<DemoRole, { email: string; password: string }> = {
  admin: { email: 'admin@finik.local', password: 'secret123' },
  manager: { email: 'manager@finik.local', password: 'mng123' },
  accountant: { email: 'accountant@finik.local', password: 'acc123' },
};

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

export interface MockInvoice {
  id: number;
  number: string;
  counterpartyName: string;
  kind: 'receivable' | 'payable';
  status: string;
  amount: number;
  paidAmount: number;
  outstanding: number;
}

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
}

export interface ApiMockOptions {
  wallets?: MockWallet[];
  categories?: MockCategory[];
  invoices?: MockInvoice[];
  transactions?: MockTransaction[];
  products?: MockProduct[];
  /** Курс конвертации pair (USD->RUB на выбранную дату). */
  conversionRate?: number | null;
  /** Куда записываются URL запросов — удобно для ассертов в тестах. */
  requestLog?: string[];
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
  return DENIED_PREFIXES[role].some((prefix) => pathname.startsWith(prefix));
}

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
    invoices = [],
    transactions = [],
    products = [],
    conversionRate = null,
  } = options;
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
        userId: `e2e-${role}`,
        email: DEMO_ACCOUNTS[role].email,
        firstName: role === 'admin' ? 'Абрамов' : role === 'manager' ? 'Борисов' : 'Волков',
        lastName: role === 'admin' ? 'Алексей' : role === 'manager' ? 'Борис' : 'Виктор',
        middleName: '',
        phone: null,
        roles: [role],
      });
    }

    // RBAC: роль без права на секцию → 403 (флоу probeSection и редиректы)
    if (isDenied(pathname, role)) {
      return json(route, 403, { status: 'failed', error_message: 'Forbidden' });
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

    if (method === 'GET' && pathname === '/invoices') {
      return ok(route, LIST(invoices));
    }
    const invoiceById = pathname.match(/^\/invoices\/(\d+)$/);
    if (method === 'GET' && invoiceById) {
      const invoice = invoices.find((item) => String(item.id) === invoiceById[1]);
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

    // Задачи / канбан
    if (method === 'GET' && pathname === '/tasks/board') {
      return ok(route, { columns: { todo: [], in_progress: [], review: [], done: [], cancelled: [] }, total: 0 });
    }
    if (method === 'GET' && pathname === '/tasks') {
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
export async function waitForApiCall(page: Page, pathPart: string, timeout = 10_000): Promise<WaitedRequest> {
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