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

namespace Tests\Unit\FixedAsset;

use App\Module\FixedAsset\Domain\Entity\DepreciationEntry;
use Codeception\Test\Unit;
use ReflectionClass;

/**
 * Амортизация не создаёт операций: у записи амортизации нет transaction_id.
 *
 * Иначе EBITDA (P&L + амортизация) учитывал бы амортизацию дважды: как
 * расход в операции и как обратное начисление. Поэтому связь с Transaction
 * запрещена на уровне модели.
 */
final class DepreciationEntryInvariantTest extends Unit
{
    public function testDepreciationEntryHasNoTransactionReference(): void
    {
        $reflection = new ReflectionClass(DepreciationEntry::class);

        foreach ($reflection->getProperties() as $property) {
            self::assertNotContains(
                mb_strtolower($property->getName()),
                ['transaction', 'transactionid', 'transaction_id'],
                'DepreciationEntry must not reference a Transaction.',
            );
            self::assertStringNotContainsStringIgnoringCase(
                (string) $property->getType(),
                'Transaction',
                'DepreciationEntry property must not have a Transaction type.',
            );

            foreach ($property->getAttributes() as $attribute) {
                self::assertStringNotContainsStringIgnoringCase(
                    serialize($attribute->getArguments()),
                    'Transaction',
                    'DepreciationEntry property must not declare a Transaction relation.',
                );
            }
        }

        foreach ($reflection->getConstructor()?->getParameters() ?? [] as $parameter) {
            self::assertNotContains(
                mb_strtolower($parameter->getName()),
                ['transaction', 'transactionid', 'transaction_id'],
                'DepreciationEntry constructor must not accept a Transaction.',
            );
            self::assertStringNotContainsStringIgnoringCase(
                (string) $parameter->getType(),
                'Transaction',
                'DepreciationEntry constructor must not accept a Transaction.',
            );
        }
    }
}
