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

namespace App\Module\LegalEntity\Api\Presenter;

use App\Api\Shared\Presenter\PresenterInterface;
use App\Module\Auth\Domain\Repository\UserRepositoryInterface;
use App\Module\LegalEntity\Domain\Entity\UserLegalEntityAccess;

/**
 * @implements PresenterInterface<UserLegalEntityAccess>
 */
final readonly class LegalEntityAccessPresenter implements PresenterInterface
{
    public function __construct(
        private UserRepositoryInterface $userRepository,
    ) {
    }

    public function present(mixed $value): array
    {
        if (!$value instanceof UserLegalEntityAccess) {
            return [];
        }

        $user = $this->userRepository->findById($value->getUserId());

        return [
            'legalEntityId' => $value->getLegalEntityId(),
            'userId' => (string) $value->getUserId(),
            'email' => $user?->getEmail(),
            'firstName' => $user?->getFirstName(),
            'lastName' => $user?->getLastName(),
            'middleName' => $user?->getMiddleName(),
        ];
    }
}
