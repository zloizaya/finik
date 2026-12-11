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

namespace App\Module\Salebot\Application\Service;

use App\Module\Salebot\Domain\Entity\SalebotMessage;
use App\Module\Salebot\Domain\Enum\SalebotMessageDirection;
use App\Module\Salebot\Domain\Exception\SalebotException;
use App\Module\Salebot\Domain\Repository\SalebotClientRepositoryInterface;
use App\Module\Salebot\Domain\Repository\SalebotMessageRepositoryInterface;
use App\Module\Salebot\Domain\Service\SalebotClientInterface;
use App\Module\Salebot\Domain\Service\SalebotMessageServiceInterface;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use DateTimeImmutable;

use function is_numeric;
use function mb_substr;
use function trim;

final readonly class SalebotMessageService implements SalebotMessageServiceInterface
{
    private const MAX_TEXT_LENGTH = 4096;

    public function __construct(
        private SalebotClientRepositoryInterface $clients,
        private SalebotMessageRepositoryInterface $messages,
        private SalebotClientInterface $api,
    ) {
    }

    public function paginate(int $clientId, PaginationParams $params): PaginatedResult
    {
        return $this->messages->findByClient($clientId, $params);
    }

    public function recent(int $clientId, int $limit = 20): array
    {
        return $this->messages->findRecentByClient($clientId, $limit);
    }

    public function send(int $clientId, string $text): SalebotMessage
    {
        $text = mb_substr(trim($text), 0, self::MAX_TEXT_LENGTH);
        if ($text === '') {
            throw new SalebotException('Текст сообщения не может быть пустым.');
        }

        $client = $this->clients->findById($clientId);
        if ($client === null) {
            throw new SalebotException('Клиент Salebot не найден.');
        }

        $sentAt = new DateTimeImmutable();

        try {
            $response = $this->api->sendMessage($client->getExternalClientId(), $text);
        } catch (SalebotException $exception) {
            $failed = new SalebotMessage(
                clientId: $clientId,
                direction: SalebotMessageDirection::OUTBOUND,
                text: $text,
                sentAt: $sentAt,
                delivered: false,
                errorMessage: $exception->getMessage(),
            );
            $this->messages->save($failed);

            throw $exception;
        }

        $externalId = $response['id'] ?? null;
        $message = new SalebotMessage(
            clientId: $clientId,
            direction: SalebotMessageDirection::OUTBOUND,
            text: $text,
            sentAt: $sentAt,
            externalMessageId: is_numeric($externalId) ? (string) $externalId : null,
            delivered: true,
            rawPayload: $response,
        );
        $this->messages->save($message);

        $client->markMessageAt($sentAt);
        $this->clients->save($client);

        return $message;
    }
}
