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
use App\Module\LegalEntity\Domain\Entity\LegalEntity;

/**
 * @implements PresenterInterface<LegalEntity>
 */
final readonly class LegalEntityPresenter implements PresenterInterface
{
    public function present(mixed $value): array
    {
        if (!$value instanceof LegalEntity) {
            return [];
        }

        $regime = $value->getTaxRegime();

        return [
            'id' => $value->getId(),
            'name' => $value->getName(),
            'inn' => $value->getInn(),
            'kpp' => $value->getKpp(),
            'ogrn' => $value->getOgrn(),
            'taxRegime' => $value->getTaxRegimeValue(),
            'taxRegimeLabel' => $regime->label(),
            'taxRate' => $value->getTaxRate(),
            'region' => $value->getRegion(),
            'currency' => $value->getCurrency(),
            'isActive' => $value->isActive(),
            'bankAccount' => $value->getBankAccount(),
            'bankBik' => $value->getBankBik(),
            'bankName' => $value->getBankName(),
            'bankCorrespondentAccount' => $value->getBankCorrespondentAccount(),
            'directorName' => $value->getDirectorName(),
            'directorStatus' => $value->getDirectorStatus(),
            'directorBasis' => $value->getDirectorBasis(),
            'logo' => $value->getLogo(),
            'signature' => $value->getSignature(),
            'stamp' => $value->getStamp(),
            'createdAt' => $value->getCreatedAt()?->format(DATE_ATOM),
            'updatedAt' => $value->getUpdatedAt()?->format(DATE_ATOM),
        ];
    }
}
