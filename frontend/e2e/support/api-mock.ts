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
}

export interface MockProject {
  id: number;
  name: string;
  code: string | null;
}

export interface ApiMockOptions {
  wallets?: MockWallet[];
  categories?: MockCategory[];
  projects?: MockProject[];
  invoices?: MockInvoice[];
  transactions?: MockTransaction[];
  products?: MockProduct[];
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
    projects = [],
    invoices = [],
    transactions = [],
    products = [],
    counterparties = [],
    contacts = [],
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