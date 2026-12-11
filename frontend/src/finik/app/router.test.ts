/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { afterEach, describe, expect, it } from 'vitest';
import {
  currentEmployeeId,
  currentProjectId,
  dealIdFromPath,
  dealsHash,
  employeeIdFromPath,
  hashPath,
  hashSearchParams,
  procurementBatchIdFromPath,
  purchaseRequestEditIdFromPath,
  purchaseRequestIdFromPath,
  automationRuleIdFromPath,
  isAutomationRuleNewPath,
  navigateToImboxConversation,
} from './router';

afterEach(() => {
  window.history.replaceState(null, '', '#/');
});

describe('deal routing helpers', () => {
  it('parses deal ids from the path', () => {
    expect(dealIdFromPath('deals/12')).toBe(12);
    expect(dealIdFromPath('deals/0')).toBeNull();
    expect(dealIdFromPath('deals/abc')).toBeNull();
    expect(dealIdFromPath('deals')).toBeNull();
  });

  it('strips the query string and trailing slash from the hash', () => {
    expect(hashPath('#/deals?view=table&pipeline=2')).toBe('deals');
    expect(hashPath('#/deals/')).toBe('deals');
    expect(hashPath('#/')).toBe('');
  });

  it('reads ?view= and ?pipeline= from the hash', () => {
    const params = hashSearchParams('#/deals?view=table&pipeline=2');
    expect(params.get('view')).toBe('table');
    expect(params.get('pipeline')).toBe('2');
    expect(hashSearchParams('#/deals').toString()).toBe('');
  });

  it('builds the deals hash with the view, pipeline and filters', () => {
    expect(dealsHash()).toBe('#/deals');
    expect(dealsHash({ view: 'kanban', pipelineId: 3 })).toBe('#/deals?view=kanban&pipeline=3');
    expect(dealsHash({ view: 'table', fresh: true, mine: true })).toBe(
      '#/deals?view=table&fresh=1&mine=1',
    );
    expect(dealsHash({ view: 'table', contactId: 68255 })).toBe(
      '#/deals?view=table&contactId=68255',
    );
  });
});

describe('project routing helpers', () => {
  it('reads the project id when the hash contains a tab query', () => {
    window.history.replaceState(null, '', '#/projects/2?tab=tasks');
    expect(currentProjectId()).toBe(2);
  });
});

describe('CRM automation routing helpers', () => {
  it('parses automation rule ids and the new-rule path', () => {
    expect(automationRuleIdFromPath('crm/automation/rules/12')).toBe(12);
    expect(automationRuleIdFromPath('crm/automation/rules/0')).toBeNull();
    expect(automationRuleIdFromPath('crm/automation/rules/new')).toBeNull();
    expect(isAutomationRuleNewPath('crm/automation/rules/new')).toBe(true);
    expect(isAutomationRuleNewPath('crm/automation/rules/12')).toBe(false);
  });
});

describe('Imbox routing helpers', () => {
  it('opens the exact conversation from the hash', () => {
    window.history.replaceState(null, '', '#/contacts/68255');
    navigateToImboxConversation(42);
    expect(window.location.hash).toBe('#/imbox?conversation=42');
  });
});

describe('employee routing helpers', () => {
  it('parses employee card ids and reads them from the hash', () => {
    expect(employeeIdFromPath('employees/12')).toBe(12);
    expect(employeeIdFromPath('employees/0')).toBeNull();
    expect(employeeIdFromPath('employees/abc')).toBeNull();
    expect(employeeIdFromPath('employees')).toBeNull();

    window.history.replaceState(null, '', '#/employees/12');
    expect(currentEmployeeId()).toBe(12);
  });
});

describe('procurement routing helpers', () => {
  it('parses purchase request and batch ids', () => {
    expect(purchaseRequestIdFromPath('purchase-requests/12')).toBe(12);
    expect(purchaseRequestIdFromPath('purchase-requests/0')).toBeNull();
    expect(purchaseRequestIdFromPath('purchase-requests/approval-queue')).toBeNull();

    expect(purchaseRequestEditIdFromPath('purchase-requests/12/edit')).toBe(12);
    expect(purchaseRequestEditIdFromPath('purchase-requests/0/edit')).toBeNull();
    expect(purchaseRequestEditIdFromPath('purchase-requests/12')).toBeNull();
    expect(purchaseRequestEditIdFromPath('purchase-requests/new')).toBeNull();

    expect(procurementBatchIdFromPath('procurement/batches/7')).toBe(7);
    expect(procurementBatchIdFromPath('procurement/batches/abc')).toBeNull();
    expect(procurementBatchIdFromPath('procurement')).toBeNull();
  });
});
