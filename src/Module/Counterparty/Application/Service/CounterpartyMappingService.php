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

namespace App\Module\Counterparty\Application\Service;

use App\Module\Counterparty\Domain\Entity\Counterparty;
use App\Module\Counterparty\Domain\Repository\CounterpartyRepositoryInterface;
use App\Module\Counterparty\Domain\Service\CounterpartyDto;
use DateTimeImmutable;

/**
 * Разрешение сущности контрагента при импорте и маппинг DTO → entity.
 */
final readonly class CounterpartyMappingService
{
    public function __construct(
        private CounterpartyRepositoryInterface $counterpartyRepository,
    ) {
    }

    /**
     * Ищет существующего контрагента по ключу: externalId, потом composite (inn + accountNumber).
     */
    public function resolveExisting(CounterpartyDto $dto): ?Counterparty
    {
        if ($dto->getExternalId() !== null && trim($dto->getExternalId()) !== '') {
            $found = $this->counterpartyRepository->findByExternalId($dto->getExternalId());
            if ($found !== null) {
                return $found;
            }
        }

        if ($dto->getInn() !== null && $dto->getAccountNumber() !== null) {
            return $this->counterpartyRepository->findByCompositeKey($dto->getInn(), $dto->getAccountNumber());
        }

        return null;
    }

    /**
     * Вычисляет ключ внешнего идентификатора для новой сущности из DTO.
     *
     * Возвращает null, если идентифицировать невозможно (нужно пропустить).
     */
    public function identityKey(CounterpartyDto $dto): ?string
    {
        $externalId = $dto->getExternalId();
        if ($externalId !== null && trim($externalId) !== '') {
            return trim($externalId);
        }

        $inn = $dto->getInn();
        $account = $dto->getAccountNumber();
        if ($inn !== null && trim($inn) !== '' && $account !== null && trim($account) !== '') {
            return 'composite:' . $inn . ':' . $account;
        }

        return null;
    }

    public function fromDto(CounterpartyDto $dto, string $externalId): Counterparty
    {
        return new Counterparty(
            $externalId,
            $dto->getName(),
            $dto->getInn(),
            $dto->getKpp(),
            $dto->getOgrn(),
            $dto->getAccountNumber(),
            $dto->getBankName(),
            $dto->getBik(),
            $dto->getCorrespondentAccount(),
            $dto->getRawPayload(),
            new DateTimeImmutable(),
        );
    }

    public function updateFromDto(Counterparty $counterparty, CounterpartyDto $dto, DateTimeImmutable $syncedAt): bool
    {
        return $counterparty->updateFromDto($dto, $syncedAt);
    }
}