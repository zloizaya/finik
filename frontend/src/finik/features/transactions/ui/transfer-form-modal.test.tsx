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

import { describe, expect, it, vi, beforeEach } from 'vitest';
import { fireEvent, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { renderWithProviders } from '../../../../test/render';
import { TransferFormModal } from './transfer-form-modal';
import { useWalletsQuery } from '../../wallets/api/wallet-api';
import { useCurrencyConversionQuery } from '../../currency/api/currency-api';
import { useCreateTransferMutation } from '../api/transaction-api';

vi.mock('../../wallets/api/wallet-api', () => ({ useWalletsQuery: vi.fn() }));
vi.mock('../../currency/api/currency-api', () => ({ useCurrencyConversionQuery: vi.fn() }));
vi.mock('../api/transaction-api', () => ({ useCreateTransferMutation: vi.fn() }));
vi.mock('../../currency/ui/money-with-base', () => ({ MoneyWithBase: () => null }));
vi.mock('../../../shared/lib/toasts', () => ({ notifyError: vi.fn(), notifySuccess: vi.fn() }));

const mockWalletsQuery = vi.mocked(useWalletsQuery);
const mockConversionQuery = vi.mocked(useCurrencyConversionQuery);
const mockCreateTransfer = vi.mocked(useCreateTransferMutation);

const USD_WALLET = { id: 1, name: 'Кошелёк USD', currency: 'USD', isActive: true };
const RUB_WALLET = { id: 2, name: 'Кошелёк RUB', currency: 'RUB', isActive: true };
const RUB_WALLET_2 = { id: 3, name: 'Касса', currency: 'RUB', isActive: true };

const USER_RUB_USD = { id: 4, name: 'Кошелёк EUR', currency: 'EUR', isActive: true };

function mockQueries(options?: { rate?: number | null }) {
  const rate = options?.rate === undefined ? 8493 : options.rate;
  mockWalletsQuery.mockReturnValue({
    data: { items: [USD_WALLET, RUB_WALLET, RUB_WALLET_2, USER_RUB_USD], total: 4 },
    isLoading: false,
  } as unknown as ReturnType<typeof useWalletsQuery>);
  mockConversionQuery.mockReturnValue({
    data: { conversion: { from: 'USD', to: 'RUB', rate } },
    isLoading: false,
  } as unknown as ReturnType<typeof useCurrencyConversionQuery>);
  mockCreateTransfer.mockReturnValue({
    mutateAsync: vi.fn().mockResolvedValue([]),
  } as unknown as ReturnType<typeof useCreateTransferMutation>);
}

/** Клик по триггеру Select (data-qa) и выбор пункта по тексту в попапе. */
async function chooseOption(
  user: ReturnType<typeof userEvent.setup>,
  qa: string,
  optionName: string,
): Promise<void> {
  const root = document.querySelector<HTMLElement>(`[data-qa="${qa}"]`);
  expect(root).not.toBeNull();
  const trigger = root?.querySelector('button') ?? root;
  await user.click(trigger as HTMLElement);

  let picked: HTMLElement | undefined;
  await waitFor(() => {
    // у Gravity Select попап предыдущего селекта остаётся в DOM после выбора,
    // поэтому ищем пункт только в последнем (активном) listbox.
    const listboxes = Array.from(
      document.querySelectorAll<HTMLElement>('[role="listbox"]'),
    );
    const listbox = listboxes[listboxes.length - 1];
    expect(listbox).toBeDefined();
    picked = Array.from(
      listbox?.querySelectorAll<HTMLElement>('[role="option"]') ?? [],
    ).find((el) => el.textContent?.includes(optionName));
    expect(picked).toBeDefined();
  });
  // Полный pointer-сценарий userEvent иногда закрывает попап Gravity Select
  // до вызова onClick пункта. Для теста достаточно прямого клика по option.
  const option = picked?.closest<HTMLElement>('[role="option"]') ?? picked;
  expect(option).toBeDefined();
  fireEvent.click(option as HTMLElement);

  // userEvent может вернуть управление до коммита выбора Gravity Select.
  // Под параллельной нагрузкой полного прогона коммит иногда занимает больше
  // секунды, поэтому ждём с запасом и перечитываем живой узел.
  await waitFor(
    () =>
      expect(
        document.querySelector<HTMLElement>(`[data-qa="${qa}"]`)?.textContent,
      ).toContain(optionName),
    { timeout: 5000 },
  );
}

/** Поле ввода по data-qa: Gravity вешает qa либо на <input>, либо на обёртку. */
function inputByQa(qa: string): HTMLInputElement {
  const el = document.querySelector(`[data-qa="${qa}"]`);
  expect(el).not.toBeNull();
  if (el instanceof HTMLInputElement) return el;
  const input = el?.querySelector('input');
  expect(input).toBeInstanceOf(HTMLInputElement);
  return input as HTMLInputElement;
}

function openModal() {
  return renderWithProviders(<TransferFormModal open onClose={vi.fn()} />);
}

describe('TransferFormModal', () => {
  beforeEach(() => {
    vi.clearAllMocks();
    mockQueries();
  });

  it('auto-fills rate and credited amount for cross-currency wallets (TZ-5)', async () => {
    const user = userEvent.setup();
    openModal();

    await chooseOption(user, 'transfer-from-select', 'Кошелёк USD · USD');
    await chooseOption(user, 'transfer-to-select', 'Кошелёк RUB · RUB');

    await waitFor(() =>
      expect(document.querySelector('[data-qa="transfer-cross-currency"]')).not.toBeNull(),
    );

    await user.type(inputByQa('transfer-amount-input'), '1000');

    // автоподстановка идёт через эффект (курьер курса) — ждём установки значения
    await waitFor(() => expect(inputByQa('transfer-rate-input')).toHaveValue('84,93'));
    await waitFor(() => expect(inputByQa('transfer-to-amount-input')).toHaveValue('84930,00'));
  });

  it('keeps a manually edited rate when the amount changes, and recalculates the credited amount with it', async () => {
    const user = userEvent.setup();
    openModal();

    await chooseOption(user, 'transfer-from-select', 'Кошелёк USD · USD');
    await chooseOption(user, 'transfer-to-select', 'Кошелёк RUB · RUB');
    await user.type(inputByQa('transfer-amount-input'), '1000');
    await waitFor(() => expect(inputByQa('transfer-rate-input')).toHaveValue('84,93'));

    const rateInput = inputByQa('transfer-rate-input');
    await user.clear(rateInput);
    await user.type(rateInput, '90,00');
    await waitFor(() => expect(inputByQa('transfer-to-amount-input')).toHaveValue('90000,00'));

    const amountInput = inputByQa('transfer-amount-input');
    await user.clear(amountInput);
    await user.type(amountInput, '2000');
    // ручной курс пережил изменение суммы: 2000 × 90,00
    await waitFor(() => expect(inputByQa('transfer-rate-input')).toHaveValue('90,00'));
    await waitFor(() => expect(inputByQa('transfer-to-amount-input')).toHaveValue('180000,00'));
  });

  it('returns to the market rate when «Пересчитать по курсу» is pressed', async () => {
    const user = userEvent.setup();
    openModal();

    await chooseOption(user, 'transfer-from-select', 'Кошелёк USD · USD');
    await chooseOption(user, 'transfer-to-select', 'Кошелёк RUB · RUB');
    await user.type(inputByQa('transfer-amount-input'), '1000');

    const rateInput = inputByQa('transfer-rate-input');
    await user.clear(rateInput);
    await user.type(rateInput, '90,00');

    const fillButton = document.querySelector<HTMLElement>('[data-qa="transfer-fill-by-rate"]');
    expect(fillButton).not.toBeNull();
    await user.click(fillButton as HTMLElement);

    await waitFor(() => expect(inputByQa('transfer-rate-input')).toHaveValue('84,93'));
    await waitFor(() => expect(inputByQa('transfer-to-amount-input')).toHaveValue('84930,00'));
  });

  it('hides cross-currency fields for wallets of the same currency', async () => {
    const user = userEvent.setup();
    openModal();

    await chooseOption(user, 'transfer-from-select', 'Кошелёк RUB · RUB');
    await chooseOption(user, 'transfer-to-select', 'Касса · RUB');

    expect(document.querySelector('[data-qa="transfer-cross-currency"]')).toBeNull();
    expect(document.querySelector('[data-qa="transfer-rate-input"]')).toBeNull();
    expect(document.querySelector('[data-qa="transfer-fill-by-rate"]')).toBeNull();
  });

  it('shows validation errors on an empty submit', async () => {
    const user = userEvent.setup();
    openModal();

    const submit = document.querySelector<HTMLElement>('[data-qa="transfer-submit"]');
    expect(submit).not.toBeNull();
    await user.click(submit as HTMLElement);

    expect(await screen.findByText('Выберите кошелёк списания')).toBeInTheDocument();
    expect(screen.getByText('Выберите кошелёк зачисления')).toBeInTheDocument();
    expect(screen.getByText('Введите сумму')).toBeInTheDocument();
  });

  it('rejects a transfer to the same wallet', async () => {
    const user = userEvent.setup();
    openModal();

    await chooseOption(user, 'transfer-from-select', 'Кошелёк RUB · RUB');
    await chooseOption(user, 'transfer-to-select', 'Кошелёк RUB · RUB');
    await user.type(inputByQa('transfer-amount-input'), '500');

    const submit = document.querySelector<HTMLElement>('[data-qa="transfer-submit"]');
    await user.click(submit as HTMLElement);

    expect(
      await screen.findByText('Кошелёк списания и кошелёк зачисления должны различаться'),
    ).toBeInTheDocument();
  });
}, 15_000);
