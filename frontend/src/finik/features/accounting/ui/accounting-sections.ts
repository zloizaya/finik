import type { Account, AccountType } from '../../../entities/accounting';

export interface AccountSection {
  key: string;
  title: string;
  order: number;
  accounts: Account[];
}

interface SectionMeta {
  key: string;
  title: string;
  order: number;
}

const SECTION_BY_FIRST_DIGIT: Record<string, SectionMeta> = {
  '0': { key: 'section-1', title: 'Раздел 1: Внеоборотные активы', order: 1 },
  '1': { key: 'section-2', title: 'Раздел 2: Производственные запасы', order: 2 },
  '2': { key: 'section-3', title: 'Раздел 3: Затраты на производство', order: 3 },
  '3': { key: 'section-3', title: 'Раздел 3: Затраты на производство', order: 3 },
  '4': { key: 'section-4', title: 'Раздел 4: Готовая продукция и товары', order: 4 },
  '5': { key: 'section-5', title: 'Раздел 5: Денежные средства', order: 5 },
  '6': { key: 'section-6', title: 'Раздел 6: Расчеты', order: 6 },
  '7': { key: 'section-6', title: 'Раздел 6: Расчеты', order: 6 },
  '8': { key: 'section-7', title: 'Раздел 7: Капитал', order: 7 },
  '9': { key: 'section-8', title: 'Раздел 8: Финансовые результаты', order: 8 },
};

const OTHER_SECTION: SectionMeta = {
  key: 'section-other',
  title: 'Прочие счета',
  order: 99,
};

export const ACCOUNT_TYPE_THEMES: Record<AccountType, 'info' | 'warning' | 'success' | 'danger' | 'normal'> = {
  asset: 'info',
  liability: 'warning',
  income: 'success',
  expense: 'danger',
  equity: 'normal',
};

function sectionForCode(code: string): SectionMeta {
  const firstDigit = code.trim().charAt(0);
  return SECTION_BY_FIRST_DIGIT[firstDigit] ?? OTHER_SECTION;
}

function compareAccounts(left: Account, right: Account): number {
  return left.code.localeCompare(right.code, 'ru', { numeric: true }) || left.id - right.id;
}

/** Группирует счета по разделам плана счетов (по первой цифре кода). */
export function groupAccountsBySection(accounts: Account[]): AccountSection[] {
  const sections = new Map<string, AccountSection>();

  for (const account of accounts) {
    const meta = sectionForCode(account.code);
    const section = sections.get(meta.key) ?? { ...meta, accounts: [] };
    section.accounts.push(account);
    sections.set(meta.key, section);
  }

  return [...sections.values()]
    .map((section) => ({ ...section, accounts: [...section.accounts].sort(compareAccounts) }))
    .sort((left, right) => left.order - right.order);
}
