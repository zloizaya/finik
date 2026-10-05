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

namespace App\Module\DocumentTemplate\Domain\Service;

use App\Module\DocumentTemplate\Domain\Enum\DocumentType;
use App\Module\DocumentTemplate\Domain\ValueObject\PlaceholderDefinition;

/**
 * Каталог плейсхолдеров, доступных в шаблонах документа.
 *
 * Контракт живёт в модуле шаблонов (он его потребляет — отдаёт справочник в API),
 * а реализация — в модуле `Pdf`: только там известны сущности счёта, акта,
 * договора и счёта-фактуры, из которых складываются значения. Связь идёт через
 * интерфейс, прямой зависимости модулей нет.
 */
interface PlaceholderCatalogInterface
{
    /**
     * Плейсхолдеры типа документа. Значения `example` — из демонстрационных
     * данных, они показывают формат подстановки.
     *
     * @return list<PlaceholderDefinition>
     */
    public function definitions(DocumentType $documentType): array;

    /** Все ключи типа документа — для валидации загруженного файла. */
    public function keys(DocumentType $documentType): array;
}