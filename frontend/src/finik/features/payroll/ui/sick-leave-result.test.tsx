/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest';
import { screen } from '@testing-library/react';
import { renderWithProviders } from '../../../../test/render';
import type { SickLeaveBreakdown } from '../../../entities/payroll';
import { asKopecks } from '../../../shared/lib/money';
import { SickLeaveResultView } from './sick-leave-result';

const BREAKDOWN: SickLeaveBreakdown = {
  days: { totalCalendarDays: 10, employerDays: 3, sfrDays: 7 },
  reference: {
    year1: {
      year: 2024,
      earningsKopecks: 36500000,
      cappedEarningsKopecks: 36500000,
      limitKopecks: 222500000,
      manual: true,
    },
    year2: {
      year: 2025,
      earningsKopecks: 48000000,
      cappedEarningsKopecks: 48000000,
      limitKopecks: 266700000,
      manual: false,
    },
    averageDailyKopecks: 115753,
  },
  mrot: { monthlyKopecks: 2709300, dailyKopecks: 89073, source: 'policy', applied: false },
  experience: {
    months: 96,
    source: 'profile',
    overrideMonths: null,
    rateBps: 10000,
    rateSource: 'experience',
  },
  daily: { baseKopecks: 115753, rateBps: 10000, benefitKopecks: 115753, mrotApplied: false },
  months: [
    {
      month: '2026-04',
      startDate: '2026-04-01',
      endDate: '2026-04-10',
      calendarDays: 10,
      employerDays: 3,
      sfrDays: 7,
      employerAmount: 300000,
      sfrAmount: 700000,
      totalAmount: 1000000,
    },
  ],
  warnings: ['manual_earnings_year_2024_used', 'manual_earnings_year_2024_used'],
};

describe('SickLeaveResultView', () => {
  it('renders KPI cards, SFR badge/callout, breakdown, months table and mobile cards', () => {
    renderWithProviders(
      <SickLeaveResultView
        result={{
          currency: 'RUB',
          employerAmount: asKopecks(300000),
          sfrAmount: asKopecks(700000),
          grossAmount: asKopecks(1000000),
          ndfl: asKopecks(130000),
          ndflEmployer: asKopecks(39000),
          ndflSfr: asKopecks(91000),
          contributions: asKopecks(90000),
          netAmount: asKopecks(261000),
          netSfrAmount: asKopecks(609000),
          totalNetAmount: asKopecks(870000),
          breakdown: BREAKDOWN,
          warnings: ['manual_earnings_year_2024_used'],
        }}
      />,
    );

    expect(screen.getByText('Начислено всего')).toBeInTheDocument();
    expect(screen.getByText('К выплате сотруднику')).toBeInTheDocument();
    expect(screen.getByText('НДФЛ')).toBeInTheDocument();
    expect(screen.getByText('Страховые взносы')).toBeInTheDocument();
    expect(screen.getByText('Дни: всего / работодатель / СФР')).toBeInTheDocument();
    expect(screen.getByText('10 / 3 / 7')).toBeInTheDocument();
    expect(screen.getByText('Работодатель (первые дни)')).toBeInTheDocument();
    expect(screen.getByText('СФР (информационно)')).toBeInTheDocument();
    expect(screen.getByText('справочно')).toBeInTheDocument();
    expect(document.querySelector('[data-qa="sick-leave-sfr-badge"]')).not.toBeNull();

    // Информационный callout ровно один, без дублирования текста в карточках.
    expect(screen.getAllByText(/Доля СФР справочная/)).toHaveLength(1);
    expect(screen.getByText(/не входит в расходы и выплаты работодателя/)).toBeInTheDocument();

    expect(screen.getByText('Детали расчёта')).toBeInTheDocument();
    expect(screen.getByText('Доход за 2024 год')).toBeInTheDocument();
    expect(screen.getByText('ручные данные')).toBeInTheDocument();
    expect(screen.getByText('Доход за 2025 год')).toBeInTheDocument();
    expect(screen.getByText('начисления')).toBeInTheDocument();
    expect(screen.getByText('Средний дневной заработок')).toBeInTheDocument();
    expect(screen.getByText(/МРОТ-минимум/)).toBeInTheDocument();
    expect(screen.getByText('Процент пособия')).toBeInTheDocument();
    expect(screen.getByText('Дневное пособие')).toBeInTheDocument();
    expect(screen.getByText('Страховой стаж')).toBeInTheDocument();
    expect(screen.getByText('96 мес. (8 лет)')).toBeInTheDocument();

    // Таблица месяцев + мобильные карточки и итоговая строка.
    expect(screen.getAllByText('Дни (раб./СФР)').length).toBeGreaterThan(0);
    expect(screen.getAllByText('СФР (инфо)').length).toBeGreaterThan(0);
    expect(screen.getAllByText('Итого').length).toBeGreaterThan(0);
    expect(document.querySelector('[data-qa="sick-leave-months-total"]')).not.toBeNull();
    expect(document.querySelector('[data-qa="sick-leave-months-table"]')).not.toBeNull();
    expect(document.querySelector('[data-qa="sick-leave-months-cards"]')).not.toBeNull();
    expect(document.querySelector('[data-qa="sick-leave-month-card-2026-04"]')).not.toBeNull();
    expect(document.querySelector('[data-qa="sick-leave-month-card-total"]')).not.toBeNull();

    // Замечания дедуплицированы, сгруппированы и свёрнуты в details.
    expect(screen.getAllByText('Использован ручной доход за 2024 год')).toHaveLength(1);
    expect(screen.getByText('Замечания к расчёту')).toBeInTheDocument();
    expect(screen.getByText('Ручные данные')).toBeInTheDocument();
    expect(document.querySelector('[data-qa="sick-leave-warnings"]')?.tagName).toBe('DETAILS');
  });

  it('shows stale hint and handles missing breakdown gracefully', () => {
    renderWithProviders(
      <SickLeaveResultView
        stale
        result={{
          currency: 'RUB',
          employerAmount: null,
          sfrAmount: null,
          grossAmount: null,
          ndfl: null,
          ndflEmployer: null,
          ndflSfr: null,
          contributions: null,
          netAmount: null,
          netSfrAmount: null,
          totalNetAmount: null,
          breakdown: null,
          warnings: [],
        }}
      />,
    );

    expect(screen.getByText(/Форма изменена после расчёта/)).toBeInTheDocument();
    expect(document.querySelector('[data-qa="sick-leave-preview-stale"]')).not.toBeNull();
    expect(screen.getAllByText('—').length).toBeGreaterThan(0);
  });
});
