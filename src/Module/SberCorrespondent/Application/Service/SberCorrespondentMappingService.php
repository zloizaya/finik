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

namespace App\Module\SberCorrespondent\Application\Service;

use App\Module\SberCorrespondent\Domain\Entity\SberCorrespondent;
use App\Module\SberCorrespondent\Domain\Repository\SberCorrespondentRepositoryInterface;
use App\Module\SberCorrespondent\Domain\Service\SberCorrespondentDto;
use DateTimeImmutable;

/**
 * Разрешение сущности контрагента при импорте выписки и маппинг DTO → entity.
 */
final readonly class SberCorrespondentMappingService
{
    public function __construct(
        private SberCorrespondentRepositoryInterface $correspondentRepository,
    ) {
    }

    /**
     * Ищет существующего контрагента по ключу: externalId, потом composite (inn + accountNumber).
     */
    public function resolveExisting(SberCorrespondentDto $dto): ?SberCorrespondent
    {
        if ($dto->getExternalId() !== null) {
            $found = $this->correspondentRepository->findByExternalId($dto->getExternalId());
            if ($found !== null) {
                return $found;
            }
        }

        if ($dto->getInn() !== null && $dto->getAccountNumber() !== null) {
            return $this->correspondentRepository->findByCompositeKey($dto->getInn(), $dto->getAccountNumber());
        }

        return null;
    }

    /**
     * Вычисляет ключ внешнего идентификатора для new entity из DTO.
     *
     * Возвращает null если идентифицировать невозможно (нужно пропустить).
     */
    public function identityKey(SberCorrespondentDto $dto): ?string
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

    public function fromDto(SberCorrespondentDto $dto, string $externalId): SberCorrespondent
    {
        return new SberCorrespondent(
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
        );
    }

    public function updateFromDto(SberCorrespondent $correspondent, SberCorrespondentDto $dto, DateTimeImmutable $syncedAt): bool
    {
        return $correspondent->updateFromDto($dto, $syncedAt);
    }
}