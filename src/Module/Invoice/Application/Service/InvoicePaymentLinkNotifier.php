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

namespace App\Module\Invoice\Application\Service;

use App\Module\Invoice\Domain\Entity\Invoice;
use App\Module\Notification\Domain\Service\NotificationServiceInterface;

use function intdiv;
use function rtrim;
use function str_pad;
use function strlen;

use const STR_PAD_LEFT;

/**
 * Отправка платёжной ссылки по счёту через очередь уведомлений.
 *
 * Ссылка ведёт в карточку счёта SPA: отдельной публичной платёжной страницы
 * в API пока нет, поэтому получатель откроет счёт после входа в Finik.
 * Канал доставки — email (единственный настроенный в Notification канал,
 * для которого у клиента есть адрес).
 */
final readonly class InvoicePaymentLinkNotifier
{
    public function __construct(
        private NotificationServiceInterface $notifications,
        private string $baseUrl,
    ) {
    }

    public function send(Invoice $invoice, string $recipient): void
    {
        $link = rtrim($this->baseUrl, '/') . '/#/invoices/' . (string) $invoice->getId();

        $this->notifications->create(
            'Счёт №' . $invoice->getNumber() . ' к оплате',
            "Здравствуйте!\n\n"
            . 'Направляем ссылку на счёт №' . $invoice->getNumber() . ".\n"
            . 'Сумма к оплате: ' . $this->formatKopecks($invoice->getOutstanding()) . ".\n"
            . 'Ссылка: ' . $link . "\n\n"
            . 'Если вы уже оплатили счёт, просто проигнорируйте это письмо.',
            null,
            'email',
            'invoice.payment_link',
            $recipient,
        );
    }

    private function formatKopecks(int $amount): string
    {
        $rubles = intdiv($amount, 100);
        $kopecks = $amount % 100;

        return $this->groupThousands($rubles) . ',' . str_pad((string) $kopecks, 2, '0', STR_PAD_LEFT) . ' ₽';
    }

    private function groupThousands(int $value): string
    {
        $digits = (string) $value;
        $result = '';
        $length = strlen($digits);

        for ($index = 0; $index < $length; ++$index) {
            if ($index > 0 && ($length - $index) % 3 === 0) {
                $result .= ' ';
            }
            $result .= $digits[$index];
        }

        return $result;
    }
}
