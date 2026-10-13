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

namespace App\Module\Currency\Infrastructure\Cbr;

use App\Module\Currency\Domain\Exception\CurrencyImportFailedException;
use DateTimeImmutable;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use SimpleXMLElement;
use Throwable;

use function libxml_clear_errors;
use function libxml_use_internal_errors;
use function simplexml_load_string;
use function str_replace;
use function strlen;
use function strtoupper;
use function trim;

/**
 * Курсы валют ЦБ РФ (XML-дневник).
 *
 * Формат: `Valute` с атрибутами `CharCode`, `Nominal` и `Value` (значение в рублях
 * за `Nominal` единиц валюты, десятичная запятая). Валюты с номиналом ≠ 1
 * (JPY, KRW и т. п.) несовместимы с моделью сумм в минорных единицах и
 * отбрасываются сервисом импорта.
 */
final class CbrHttpRatesClient implements CbrRatesClientInterface
{
    private const URL = 'https://www.cbr.ru/scripts/XML_daily.asp?date_req=';

    public function __construct(
        private readonly ClientInterface $client,
        private readonly RequestFactoryInterface $requestFactory,
    ) {
    }

    public function fetch(DateTimeImmutable $date): array
    {
        $url = self::URL . $date->format('d/m/Y');

        try {
            $response = $this->client->sendRequest(
                $this->requestFactory->createRequest('GET', $url)
                    ->withHeader('User-Agent', 'Finik/1.0 (+https://github.com/)')
                    ->withHeader('Accept', 'application/xml'),
            );
        } catch (ClientExceptionInterface $exception) {
            throw CurrencyImportFailedException::requestFailed($exception->getMessage());
        }

        $body = (string) $response->getBody();

        if ($response->getStatusCode() !== 200 || trim($body) === '') {
            throw CurrencyImportFailedException::badResponse($date->format('Y-m-d'));
        }

        return $this->parse($body, $date);
    }

    /**
     * @return list<array{currency: string, nominal: int, value: float}>
     */
    private function parse(string $xml, DateTimeImmutable $date): array
    {
        $previousErrors = libxml_use_internal_errors(true);

        try {
            $element = simplexml_load_string($xml);
        } catch (Throwable) {
            $element = false;
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previousErrors);
        }

        if (!$element instanceof SimpleXMLElement) {
            throw CurrencyImportFailedException::badResponse($date->format('Y-m-d'));
        }

        $rates = [];

        $valutes = $element->Valute ?? null;
        if ($valutes !== null) {
            foreach ($valutes as $valute) {
                /** @var SimpleXMLElement $valute */
                $code = strtoupper(trim((string) $valute->CharCode));
                $nominal = (int) $valute->Nominal;
                $value = (float) str_replace(',', '.', trim((string) $valute->Value));

                if (strlen($code) !== 3 || $nominal < 1 || $value <= 0) {
                    continue;
                }

                $rates[] = [
                    'currency' => $code,
                    'nominal' => $nominal,
                    'value' => $value,
                ];
            }
        }

        if ($rates === []) {
            throw CurrencyImportFailedException::badResponse($date->format('Y-m-d'));
        }

        return $rates;
    }
}
