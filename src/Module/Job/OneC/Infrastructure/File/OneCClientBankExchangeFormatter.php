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

namespace App\Module\Job\OneC\Infrastructure\File;

use App\Module\Job\OneC\Domain\Dto\OneCPaymentOrder;
use DateTimeImmutable;

use function array_slice;
use function count;
use function implode;
use function mb_str_split;
use function mb_substr;
use function str_replace;

/**
 * Сборка файла обмена «Клиент-Банк» (`1CClientBankExchange`) с платежными
 * поручениями.
 *
 * Формат строк — `<ИдентификаторРеквизита>=<Значение>` без пробелов вокруг
 * «=»; секции документа открываются `СекцияДокумент=<Вид>` и закрываются
 * `КонецДокумента`, файл — `КонецФайла`. Перевод строк Windows (`\r\n`),
 * кодировка UTF-8 (заявлена в `Кодировка`).
 *
 * Назначение платежа нарезается на части по 60 символов (`НазначениеПлатежа`,
 * `НазначениеПлатежа1`, …): банки и 1С обрезают длинную строку, а резать
 * молча хуже, чем отдать части явно.
 *
 * Единственный источник формата в проекте: используется каналом выгрузки
 * PaymentExecution (`file_1c`) и выгрузкой платежей из банка в 1С (P2/P7).
 */
final class OneCClientBankExchangeFormatter
{
    /** Максимум символов назначения платежа в одной строке (стандарт 1С). */
    public const PURPOSE_CHUNK = 60;

    /** Максимум строк назначения платежа (`НазначениеПлатежа` + N-1). */
    public const PURPOSE_MAX_LINES = 4;

    public const VERSION = '1.02';

    public const FILE_MARKER = '1CClientBankExchange';

    /**
     * @param list<OneCPaymentOrder> $orders
     */
    public function format(
        array $orders,
        string $sender,
        string $receiver = '',
        ?DateTimeImmutable $createdAt = null,
    ): string {
        $createdAt ??= new DateTimeImmutable();
        $date = $createdAt->format('d.m.Y');
        $time = $createdAt->format('H:i:s');

        $lines = [
            self::FILE_MARKER,
            $this->line('ВерсияФормата', self::VERSION),
            $this->line('Кодировка', 'UTF-8'),
            $this->line('Отправитель', $sender),
            $this->line('Получатель', $receiver),
            $this->line('ДатаСоздания', $date),
            $this->line('ВремяСоздания', $time),
        ];

        foreach ($orders as $order) {
            foreach ($this->document($order) as $line) {
                $lines[] = $line;
            }
        }

        $lines[] = 'КонецФайла';

        return implode("\r\n", $lines) . "\r\n";
    }

    /**
     * Секция одного платежного поручения.
     *
     * @return list<string>
     */
    private function document(OneCPaymentOrder $order): array
    {
        $lines = [
            'СекцияДокумент=' . OneCPaymentOrder::DOC_TYPE,
            $this->line('Номер', $order->number),
            $this->line('Дата', $order->date->format('d.m.Y')),
            $this->line('Сумма', $order->amount()),
            $this->line('ПлательщикСчет', $order->payerAccount),
            $this->line('Плательщик', $this->party($order->payerInn, $order->payerName)),
            $this->line('ПлательщикИНН', $order->payerInn),
            $this->line('ПлательщикКПП', $order->payerKpp),
            $this->line('ПлательщикРасчСчет', $order->payerAccount),
            $this->line('ПлательщикБанк1', $order->payerBankName),
            $this->line('ПлательщикБИК', $order->payerBik),
            $this->line('ПлательщикКорсчет', $order->payerCorrAccount),
            $this->line('ПолучательСчет', $order->recipientAccount),
            $this->line('Получатель', $this->party($order->recipientInn, $order->recipientName)),
            $this->line('ПолучательИНН', $order->recipientInn),
            $this->line('ПолучательКПП', $order->recipientKpp),
            $this->line('ПолучательРасчСчет', $order->recipientAccount),
            $this->line('ПолучательБанк1', $order->recipientBankName),
            $this->line('ПолучательБИК', $order->recipientBik),
            $this->line('ПолучательКорсчет', $order->recipientCorrAccount),
            $this->line('Очередность', $order->priority),
        ];

        foreach ($this->purposeLines($order->purposeWithVat()) as $index => $chunk) {
            $lines[] = $this->line($index === 0 ? 'НазначениеПлатежа' : 'НазначениеПлатежа' . $index, $chunk);
        }

        $lines[] = 'КонецДокумента';

        return $lines;
    }

    /**
     * «ИНН <инн> <наименование>» — реквизит `Плательщик`/`Получатель`.
     */
    private function party(string $inn, string $name): string
    {
        $inn = trim($inn);

        return trim($inn === '' ? $name : 'ИНН ' . $inn . ' ' . $name);
    }

    /**
     * Нарезка назначения на строки ≤ 60 символов (последняя усекается).
     *
     * @return list<string>
     */
    private function purposeLines(string $purpose): array
    {
        $purpose = str_replace(["\r", "\n"], ' ', $purpose);
        $purpose = trim($purpose);

        if ($purpose === '') {
            return [''];
        }

        $chunks = mb_str_split($purpose, self::PURPOSE_CHUNK);
        $limit = self::PURPOSE_MAX_LINES;

        if (count($chunks) > $limit) {
            $chunks = array_slice($chunks, 0, $limit);
            $last = $chunks[$limit - 1];
            $chunks[$limit - 1] = mb_substr($last, 0, self::PURPOSE_CHUNK - 3) . '...';
        }

        /** @var list<string> $chunks */
        return $chunks;
    }

    private function line(string $key, string $value): string
    {
        return $key . '=' . str_replace(["\r", "\n"], ' ', $value);
    }
}
