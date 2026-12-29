/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { afterEach, describe, expect, it } from 'vitest';
import { act, renderHook } from '@testing-library/react';
import {
  currentEmployeeId,
  currentProjectId,
  currentSickLeaveEditId,
  dealIdFromPath,
  dealsHash,
  employeeIdFromPath,
  hashPath,
  hashSearchParams,
  isSickLeaveNewPath,
  navigateToEditSickLeave,
  navigateToImboxConversation,
  navigateToNewSickLeave,
  navigateToSickLeaves,
  navigate,
  procurementBatchIdFromPath,
  purchaseRequestEditIdFromPath,
  purchaseRequestIdFromPath,
  automationRuleIdFromPath,
  isAutomationRuleNewPath,
  sickLeaveEditIdFromPath,
  stockReceiptIdFromPath,
  isStockReceiptNewPath,
  useHashRoute,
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


describe('sick leave routing helpers', () => {
  it('parses new/edit paths and navigates between them', () => {
    expect(sickLeaveEditIdFromPath('payroll/sick-leaves/12/edit')).toBe(12);
    expect(sickLeaveEditIdFromPath('payroll/sick-leaves/0/edit')).toBeNull();
    expect(sickLeaveEditIdFromPath('payroll/sick-leaves/new')).toBeNull();
    expect(sickLeaveEditIdFromPath('payroll/sick-leaves/12')).toBeNull();
    expect(isSickLeaveNewPath('payroll/sick-leaves/new')).toBe(true);
    expect(isSickLeaveNewPath('payroll/sick-leaves/12/edit')).toBe(false);

    navigateToNewSickLeave();
    expect(window.location.hash).toBe('#/payroll/sick-leaves/new');
    navigateToNewSickLeave(7);
    expect(window.location.hash).toBe('#/payroll/sick-leaves/new?employeeId=7');
    navigateToEditSickLeave(12);
    expect(window.location.hash).toBe('#/payroll/sick-leaves/12/edit');
    expect(currentSickLeaveEditId()).toBe(12);
    navigateToSickLeaves();
    expect(window.location.hash).toBe('#/payroll?tab=sick-leaves');
  });

  it('resolves new/edit routes in the hash router', () => {
    const { result } = renderHook(() => useHashRoute());
    act(() => {
      window.history.replaceState(null, '', '#/payroll/sick-leaves/new');
      window.dispatchEvent(new HashChangeEvent('hashchange'));
    });
    expect(result.current).toBe('sick-leave-new');
    act(() => {
      window.history.replaceState(null, '', '#/payroll/sick-leaves/12/edit');
      window.dispatchEvent(new HashChangeEvent('hashchange'));
    });
    expect(result.current).toBe('sick-leave-edit');
  });
});

describe('stock receipt routing helpers', () => {
  it('navigates to canonical receipt routes from navigation keys', () => {
    navigate('stock-receipts');
    expect(window.location.hash).toBe('#/stock/receipts');
    navigate('stock-receipt-new');
    expect(window.location.hash).toBe('#/stock/receipts/new');
  });

  it('resolves canonical and legacy receipt hash paths', () => {
    expect(stockReceiptIdFromPath('stock/receipts/42')).toBe(42);
    expect(stockReceiptIdFromPath('stock-receipts/42')).toBe(42);
    expect(stockReceiptIdFromPath('stock/receipts/0')).toBeNull();
    expect(isStockReceiptNewPath('stock/receipts/new')).toBe(true);
    expect(isStockReceiptNewPath('stock-receipts/new')).toBe(true);
    const { result } = renderHook(() => useHashRoute());
    for (const [hash, expected] of [
      ['#/stock-receipts', 'stock-receipts'],
      ['#/stock/receipts', 'stock-receipts'],
      ['#/stock/receipts/new', 'stock-receipt-new'],
      ['#/stock/receipts/42', 'stock-receipt'],
    ] as const) {
      act(() => {
        window.history.replaceState(null, '', hash);
        window.dispatchEvent(new HashChangeEvent('hashchange'));
      });
      expect(result.current).toBe(expected);
    }
  });
});
