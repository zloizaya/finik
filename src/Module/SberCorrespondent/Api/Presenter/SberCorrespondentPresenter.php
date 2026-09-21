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

namespace App\Module\SberCorrespondent\Api\Presenter;

use App\Api\Shared\Presenter\PresenterInterface;
use App\Module\SberCorrespondent\Domain\Entity\SberCorrespondent;

/**
 * @implements PresenterInterface<SberCorrespondent>
 */
final readonly class SberCorrespondentPresenter implements PresenterInterface
{
    public function present(mixed $value): array
    {
        if (!$value instanceof SberCorrespondent) {
            return [];
        }

        return [
            'id' => $value->getId(),
            'externalId' => $value->getExternalId(),
            'name' => $value->getName(),
            'inn' => $value->getInn(),
            'kpp' => $value->getKpp(),
            'ogrn' => $value->getOgrn(),
            'accountNumber' => $value->getAccountNumber(),
            'bankName' => $value->getBankName(),
            'bik' => $value->getBik(),
            'correspondentAccount' => $value->getCorrespondentAccount(),
            'syncedAt' => $value->getSyncedAt()->format(DATE_ATOM),
        ];
    }
}