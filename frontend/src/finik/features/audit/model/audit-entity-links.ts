/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

export interface AuditEntityLinkResult {
  available: boolean;
  href: string | null;
  reason: string | null;
}

interface AuditEntityLinkConfig {
  permission: string;
  path: (id: string) => string;
}

const ENTITY_LINKS: Record<string, AuditEntityLinkConfig> = {
  deal: { permission: 'deal/index', path: (id) => `#/deals/${id}` },
  counterparty: { permission: 'counterparty/index', path: (id) => `#/counterparties/${id}` },
  invoice: { permission: 'invoice/view', path: (id) => `#/invoices/${id}` },
  employee: { permission: 'employee/index', path: (id) => `#/employees/${id}` },
  task: { permission: 'task/index', path: (id) => `#/tasks/${id}` },
  document: { permission: 'document/view', path: (id) => `#/documents/${id}` },
  wallet: { permission: 'wallet/index', path: (id) => `#/wallets/${id}` },
  transaction: { permission: 'transaction/index', path: (id) => `#/transactions/${id}` },
  project: { permission: 'project/index', path: (id) => `#/projects/${id}` },
  contract: { permission: 'contract/view', path: (id) => `#/contracts/${id}` },
  contact: { permission: 'contact/index', path: (id) => `#/contacts/${id}` },
  product: { permission: 'product/view', path: (id) => `#/products/${id}` },
  purchase_request: {
    permission: 'purchase-request/index',
    path: (id) => `#/purchase-requests/${id}`,
  },
};

function hasPermissionString(
  roles: readonly string[] | undefined,
  permissions: readonly string[] | undefined,
  permission: string,
): boolean {
  if (roles?.includes('admin') === true) return true;
  return permissions?.includes(permission) === true;
}

/** Разрешает ссылку на карточку сущности аудита с учётом существующего маршрута и прав. */
export function resolveAuditEntityLink({
  entityType,
  entityId,
  roles,
  permissions,
}: {
  entityType: string;
  entityId: string;
  roles?: readonly string[];
  permissions?: readonly string[];
}): AuditEntityLinkResult {
  const config = ENTITY_LINKS[entityType];
  if (!config) {
    return {
      available: false,
      href: null,
      reason: 'Карточка для этого типа сущности недоступна',
    };
  }
  if (!/^\d+$/.test(entityId.trim())) {
    return {
      available: false,
      href: null,
      reason: 'Некорректный идентификатор сущности',
    };
  }
  if (!hasPermissionString(roles, permissions, config.permission)) {
    return {
      available: false,
      href: null,
      reason: 'Недостаточно прав для открытия карточки',
    };
  }
  return {
    available: true,
    href: config.path(entityId.trim()),
    reason: null,
  };
}
