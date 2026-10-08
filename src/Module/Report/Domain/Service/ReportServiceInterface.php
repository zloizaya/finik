<?php

declare(strict_types=1);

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

namespace App\Module\Report\Domain\Service;

use DateTimeImmutable;

/**
 * Управленческие отчёты в базовой валюте.
 *
 * Отчёт всегда считается по тем курсам, которые есть в базе: если курс пары
 * на нужную дату отсутствует, сумма не входит в итоги (в агрегат идёт 0), а сам
 * пропуск перечисляется в `warnings` ответа — сгруппированный по паре валют и
 * дате. Так отчёт не «падает» из-за одного кошелька в валюте без курса, но и
 * недобор сумм остаётся виден. По этой же причине `exchangeDifference`
 * балансового отчёта возвращается как `null`, если непересчитанные позиции есть.
 */
interface ReportServiceInterface
{
    /**
     * Управленческий отчёт о прибылях и убытках (P&L) за период.
     * Переводы между кошельками в расчёте не участвуют.
     *
     * @return array{
     *     period: array{from: string, to: string},
     *     baseCurrency: string,
     *     income: int,
     *     expense: int,
     *     profit: int,
     *     incomeByCategory: list<array{categoryId: int|null, categoryName: string, amount: int}>,
     *     expenseByCategory: list<array{categoryId: int|null, categoryName: string, amount: int}>,
     *     warnings: list<array{
     *         code: string,
     *         currency: string,
     *         baseCurrency: string,
     *         date: string,
     *         amount: int,
     *         itemsCount: int,
     *         truncated: bool
     *     }>,
     * }
     */
    public function incomeStatement(
        DateTimeImmutable $from,
        DateTimeImmutable $to,
        ?string $baseCurrency = null,
        ?int $projectId = null,
        ?array $legalEntityFilter = null,
    ): array;

    /**
     * Управленческий отчёт о движении денежных средств (Cash Flow) за период.
     * В текущей модели доходы/расходы трактуются как операционная деятельность,
     * переводы между собственными кошельками не меняют суммарный остаток.
     *
     * @return array{
     *     period: array{from: string, to: string},
     *     baseCurrency: string,
     *     operating: int,
     *     investing: int,
     *     financing: int,
     *     netChange: int,
     *     warnings: list<array{
     *         code: string,
     *         currency: string,
     *         baseCurrency: string,
     *         date: string,
     *         amount: int,
     *         itemsCount: int,
     *         truncated: bool
     *     }>,
     * }
     */
    public function cashFlow(
        DateTimeImmutable $from,
        DateTimeImmutable $to,
        ?string $baseCurrency = null,
        ?int $projectId = null,
        ?array $legalEntityFilter = null,
    ): array;

    /**
     * Управленческий баланс (Balance Sheet) на дату.
     * Активы = сумма остатков по всем кошелькам + балансовая стоимость ОС
     * (`fixedAssets`: первоначальная стоимость минус амортизация на дату отчёта,
     * но не ниже остаточной); обязательства в управленческой модели не ведутся
     * (0); капитал = активы. Валюты у карточек ОС нет, учёт ведётся в валюте
     * баланса, поэтому ОС не влияют на курсовую разницу.
     *
     * При пересчёте в базовую валюту отчёт содержит суммы в ней (`assets`,
     * `equity`), разбивку активов по валютам (`assetsByCurrency`), оценку
     * каждого кошелька в базовой валюте (`balanceBase`) и курсовую разницу
     * (`exchangeDifference`) — разницу между текущей оценкой активов и их
     * исторической стоимостью (пересчёт каждой операции по курсу на её дату).
     * Если часть активов не пересчитана (см. `warnings`), `exchangeDifference`
     * возвращается как `null`: сравнивать неполную текущую оценку с неполной
     * исторической стоимостью бессмысленно.
     *
     * @return array{
     *     asOf: string,
     *     baseCurrency: string,
     *     assets: int,
     *     liabilities: int,
     *     equity: int,
     *     assetsByCurrency: list<array{currency: string, amount: int}>,
     *     exchangeDifference: int|null,
     *     wallets: list<array{
     *         id: int,
     *         name: string,
     *         currency: string,
     *         balance: int,
     *         balanceBase: int,
     *         rate: int|null,
     *         historicalCost: int
     *     }>,
     *     fixedAssets: list<array{
     *         id: int,
     *         name: string,
     *         inventoryNumber: string,
     *         acquiredAt: string,
     *         status: string,
     *         initialCost: int,
     *         residualValue: int,
     *         accumulatedDepreciation: int,
     *         bookValue: int
     *     }>,
     *     warnings: list<array{
     *         code: string,
     *         currency: string,
     *         baseCurrency: string,
     *         date: string,
     *         amount: int,
     *         itemsCount: int,
     *         truncated: bool
     *     }>,
     * }
     *
     * @param list<int>|null $legalEntityFilter ограничение по юрлицам (Этап N4)
     */
    public function balanceSheet(
        DateTimeImmutable $asOf,
        ?string $baseCurrency = null,
        ?int $projectId = null,
        ?array $legalEntityFilter = null,
    ): array;

    /**
     * Дебиторка: задолженность контрагентов перед компанией на дату.
     * Учитываются незакрытые счета kind=receivable (status sent/partially_paid/overdue);
     * сумма — неоплаченный остаток. Просрочено — остаток по счетам с dueAt < asOf.
     * Опциональный projectId ограничивает счета проектом (Этап N1).
     *
     * @return array{
     *     asOf: string,
     *     kind: string,
     *     baseCurrency: string,
     *     total: int,
     *     byCounterparty: list<array{
     *         counterpartyId: int,
     *         counterpartyName: string,
     *         amount: int,
     *         overdueAmount: int,
     *         buckets: array{d0_30: int, d31_60: int, d61_90: int, d90plus: int}
     *     }>,
     *     warnings: list<array{
     *         code: string,
     *         currency: string,
     *         baseCurrency: string,
     *         date: string,
     *         amount: int,
     *         itemsCount: int,
     *         truncated: bool
     *     }>,
     * }
     */
    public function receivables(
        DateTimeImmutable $asOf,
        ?string $baseCurrency = null,
        ?int $projectId = null,
        ?array $legalEntityFilter = null,
    ): array;

    /**
     * Кредиторка: задолженность компании перед контрагентами на дату.
     * Учитываются незакрытые счета kind=payable (status sent/partially_paid/overdue).
     *
     * @return array{
     *     asOf: string,
     *     kind: string,
     *     baseCurrency: string,
     *     total: int,
     *     byCounterparty: list<array{
     *         counterpartyId: int,
     *         counterpartyName: string,
     *         amount: int,
     *         overdueAmount: int,
     *         buckets: array{d0_30: int, d31_60: int, d61_90: int, d90plus: int}
     *     }>,
     *     warnings: list<array{
     *         code: string,
     *         currency: string,
     *         baseCurrency: string,
     *         date: string,
     *         amount: int,
     *         itemsCount: int,
     *         truncated: bool
     *     }>,
     * }
     */
    public function payables(
        DateTimeImmutable $asOf,
        ?string $baseCurrency = null,
        ?int $projectId = null,
        ?array $legalEntityFilter = null,
    ): array;

    /**
     * Разбивка задолженности ($kind = receivable|payable) по срокам просрочки на дату.
     * Бакеты: 0-30, 31-60, 61-90, 90+ дней просрочки (по dueAt относительно asOf).
     * Непросроченные счета входят в amount, но не попадают ни в один бакет.
     *
     * @return array{
     *     asOf: string,
     *     kind: string,
     *     baseCurrency: string,
     *     total: int,
     *     byCounterparty: list<array{
     *         counterpartyId: int,
     *         counterpartyName: string,
     *         amount: int,
     *         overdueAmount: int,
     *         buckets: array{d0_30: int, d31_60: int, d61_90: int, d90plus: int}
     *     }>,
     *     warnings: list<array{
     *         code: string,
     *         currency: string,
     *         baseCurrency: string,
     *         date: string,
     *         amount: int,
     *         itemsCount: int,
     *         truncated: bool
     *     }>,
     * }
     */
    public function agingReport(
        DateTimeImmutable $asOf,
        string $kind,
        ?string $baseCurrency = null,
        ?int $projectId = null,
        ?array $legalEntityFilter = null,
    ): array;

    /**
     * Отчёт по ФОТ за период: gross (начислено), НДФЛ, страховые взносы работодателя,
     * net (к выплате), плюс разбивка по сотрудникам. Начисления в статусе cancelled
     * исключаются; период начисления пересекается с [from, to].
     *
     * @param list<int>|null $legalEntityFilter ограничение по юрлицам (Этап N4)
     *
     * @return array<string, mixed>
     */
    public function payrollReport(
        DateTimeImmutable $from,
        DateTimeImmutable $to,
        ?string $baseCurrency = null,
        ?array $legalEntityFilter = null,
    ): array;

    /**
     * Книга продаж/покупок по счетам-фактурам за период (статусы issued/paid).
     * Суммы в рублях (налоговая валюта). Дополнительно — сверка НДС по операциям
     * (income/expense с заданной ставкой НДС), приведённая к рублям по курсу
     * на дату операции.
     *
     * @return array{
     *     period: array{from: string, to: string},
     *     currency: string,
     *     sales: array<string, mixed>,
     *     purchases: array<string, mixed>,
     *     payableVat: int,
     *     byTransactions: array<string, mixed>,
     *     warnings: list<array{
     *         code: string,
     *         currency: string,
     *         baseCurrency: string,
     *         date: string,
     *         amount: int,
     *         itemsCount: int,
     *         truncated: bool
     *     }>,
     * }
     */
    public function vatReport(
        DateTimeImmutable $from,
        DateTimeImmutable $to,
        ?array $legalEntityFilter = null,
    ): array;
}
