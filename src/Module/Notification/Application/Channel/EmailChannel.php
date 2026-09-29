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

namespace App\Module\Notification\Application\Channel;

use App\Module\Notification\Domain\Entity\Notification;
use App\Module\Notification\Domain\Enum\NotificationChannel;
use App\Module\Notification\Domain\Exception\ChannelDeliveryException;
use App\Module\Notification\Domain\Service\NotificationChannelInterface;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;

use function filter_var;

use const FILTER_VALIDATE_EMAIL;

/**
 * Email-канал (symfony/mailer, DSN в `MAILER_DSN`, адрес отправителя —
 * `MAILER_FROM_ADDRESS`). Без DSN доставка невозможна — уведомление
 * переводится в `failed` с понятной ошибкой.
 */
final class EmailChannel implements NotificationChannelInterface
{
    public function __construct(
        private readonly MailerInterface $mailer,
        private readonly string $fromAddress,
    ) {
    }

    public function getCode(): string
    {
        return NotificationChannel::EMAIL->value;
    }

    public function send(Notification $notification): void
    {
        $to = $notification->getRecipient();

        if ($to === null || filter_var($to, FILTER_VALIDATE_EMAIL) === false) {
            throw new ChannelDeliveryException("Invalid email recipient: {$to}.");
        }

        $email = (new Email())
            ->from($this->fromAddress)
            ->to($to)
            ->subject($notification->getSubject())
            ->text($notification->getBody());

        try {
            $this->mailer->send($email);
        } catch (TransportExceptionInterface $exception) {
            throw new ChannelDeliveryException($exception->getMessage(), 0, $exception);
        }

        $notification->markSent();
    }
}
