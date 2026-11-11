<?php

declare(strict_types=1);

namespace App\Module\Deal\Domain\Service;

interface DealCurrencyConverterInterface
{
    /**
     * Переводит сумму из валюты сделки в валюту CRM по умолчанию.
     *
     * `null` — курса нет. Если передан коллектор `$missingRates`, в него
     * добавляется код валюты без курса (kanban отдаёт его в `missingRates`).
     *
     * @param list<string>|null $missingRates
     */
    public function convertToDefault(int $amount, string $from, ?array &$missingRates = null): ?int;

    /**
     * `crm.default_currency`; пустое значение наследует `currency.default`.
     */
    public function getDefaultCurrency(): string;
}
