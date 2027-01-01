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

namespace App\Module\Bank\Domain\Service;

use function preg_match;
use function preg_quote;
use function trim;

/**
 * Определяет, является ли участник банковской операции юридическим лицом
 * или ИП. Такие записи ведутся в справочнике Counterparty, физические лица —
 * в самостоятельном справочнике Contact.
 *
 * Классификатор намеренно не делает сетевых запросов: он опирается на
 * организационно-правовую форму в наименовании и реквизиты (ИНН/КПП/ОГРН).
 */
final class BankPartyClassifier
{
    /** Организационно-правовые формы и маркеры юрлиц/ИП (без учёта регистра). */
    private const LEGAL_MARKERS = [
        'ООО',
        'ОАО',
        'ЗАО',
        'ПАО',
        'НАО',
        'АО',
        'ИП',
        'НКО',
        'АНО',
        'ТСЖ',
        'ТСН',
        'ЖСК',
        'ЖК',
        'СНТ',
        'ДНП',
        'ГУП',
        'МУП',
        'ФГУП',
        'ФГБУ',
        'ГБУ',
        'МБУ',
        'ГАУ',
        'КФХ',
        'Фонд',
        'Ассоциация',
        'Союз',
        'Кооператив',
        'Товарищество',
        'Партнёрство',
        'Партнерство',
        'Учреждение',
        'Предприятие',
        'Объединение',
        'Коллегия адвокатов',
        'Адвокатское бюро',
        'Индивидуальный предприниматель',
        'Общество с ограниченной ответственностью',
        'Акционерное общество',
        'Публичное акционерное общество',
        'Закрытое акционерное общество',
        'Открытое акционерное общество',
        'Непубличное акционерное общество',
        'Автономная некоммерческая организация',
        'Некоммерческое партнёрство',
        'Некоммерческое партнерство',
        'Потребительский кооператив',
        'Религиозная организация',
        'LLC',
        'Ltd',
        'Limited',
        'Inc',
        'Incorporated',
        'GmbH',
        'PLC',
        'Corp',
        'Corporation',
        'LLP',
    ];

    public function isLegalEntity(
        ?string $name,
        ?string $inn = null,
        ?string $kpp = null,
        ?string $ogrn = null,
    ): bool {
        if ($kpp !== null && trim($kpp) !== '') {
            return true;
        }
        if ($ogrn !== null && trim($ogrn) !== '') {
            return true;
        }

        $inn = $inn === null ? '' : trim($inn);
        if (preg_match('/^[0-9]{10}$/', $inn) === 1) {
            return true;
        }

        $name = $name === null ? '' : trim($name);
        if ($name === '') {
            return false;
        }

        foreach (self::LEGAL_MARKERS as $marker) {
            $pattern = '/(?<![\p{L}\p{N}])' . preg_quote($marker, '/') . '(?![\p{L}\p{N}])/iu';
            if (preg_match($pattern, $name) === 1) {
                return true;
            }
        }

        return false;
    }
}
