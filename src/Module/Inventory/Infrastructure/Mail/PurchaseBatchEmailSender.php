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

namespace App\Module\Inventory\Infrastructure\Mail;

use App\Module\Inventory\Application\Service\PurchaseBatchEmailSenderInterface;
use App\Module\Inventory\Domain\Exception\PurchaseBatchEmailException;
use App\Module\Inventory\Domain\ValueObject\PurchaseBatchPdf;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;

/**
 * Symfony Mailer (DSN `MAILER_DSN`, отправитель `MAILER_FROM_ADDRESS`).
 * Без транспорта (`null://null`) письмо принимается локально; в бою нужен
 * реальный DSN, иначе доставка фактически не выполняется.
 */
final readonly class PurchaseBatchEmailSender implements PurchaseBatchEmailSenderInterface
{
    public function __construct(
        private MailerInterface $mailer,
        private string $fromAddress,
    ) {
    }

    public function send(
        string $recipient,
        string $subject,
        string $body,
        PurchaseBatchPdf $pdf,
    ): void {
        $email = (new Email())
            ->from($this->fromAddress)
            ->to($recipient)
            ->subject($subject)
            ->text($body)
            ->attach($pdf->contents, $pdf->fileName, 'application/pdf');

        try {
            $this->mailer->send($email);
        } catch (TransportExceptionInterface $exception) {
            throw PurchaseBatchEmailException::deliveryFailed($exception->getMessage());
        }
    }
}
