/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

export type DocumentNumberingResetPeriod = 'never' | 'yearly' | 'quarterly' | 'monthly';
export type DocumentNumberingSeparator = '-' | '/' | '_' | '';

export interface DocumentNumberingSetting {
  documentType: string;
  label: string;
  enabled: boolean;
  template: string;
  prefix: string;
  padding: number;
  startNumber: number;
  resetPeriod: DocumentNumberingResetPeriod;
  separator: string;
  customized: boolean;
  defaults: {
    template: string;
    prefix: string;
    padding: number;
    startNumber: number;
    resetPeriod: DocumentNumberingResetPeriod;
    separator: string;
  };
  example: string;
}

export interface DocumentNumberingSavePayload {
  enabled: boolean;
  template: string;
  prefix: string;
  padding: number;
  startNumber: number;
  resetPeriod: DocumentNumberingResetPeriod;
  separator: string;
}
