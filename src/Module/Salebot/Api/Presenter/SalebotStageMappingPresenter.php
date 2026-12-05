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

namespace App\Module\Salebot\Api\Presenter;

use App\Api\Shared\Presenter\PresenterInterface;
use App\Module\Salebot\Domain\Entity\SalebotStageMapping;

/**
 * @implements PresenterInterface<SalebotStageMapping>
 */
final class SalebotStageMappingPresenter implements PresenterInterface
{
    public function present(mixed $value): array
    {
        if (!$value instanceof SalebotStageMapping) {
            return [];
        }

        return [
            'id' => $value->getId(),
            'salebotFunnelId' => $value->getSalebotFunnelId(),
            'salebotStageId' => $value->getSalebotStageId(),
            'salebotStageName' => $value->getSalebotStageName(),
            'finikPipelineId' => $value->getFinikPipelineId(),
            'finikStageId' => $value->getFinikStageId(),
            'matched' => $value->getFinikStageId() !== null,
            'createdAt' => $value->getCreatedAt()->format(DATE_ATOM),
            'updatedAt' => $value->getUpdatedAt()?->format(DATE_ATOM),
        ];
    }
}
