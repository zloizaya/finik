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

namespace App\Tests\Unit\Crm;

use AmoCRM\Collections\ContactsCollection;
use AmoCRM\Collections\Leads\LeadsCollection;
use AmoCRM\Models\ContactModel;
use AmoCRM\Models\LeadModel;
use App\Module\Crm\Infrastructure\Amo\AmoSdkReadApi;
use Codeception\Test\Unit;
use ReflectionClass;
use ReflectionMethod;

/**
 * SDK теряет `is_main` при сериализации вложенных контактов сделки.
 */
final class AmoSdkReadApiTest extends Unit
{
    public function testLeadItemsPreserveContactIdAndMainFlag(): void
    {
        $main = (new ContactModel())->setId(601)->setName('Иван')->setIsMain(true);
        $secondary = (new ContactModel())->setId(602)->setName('Пётр')->setIsMain(false);

        $contacts = new ContactsCollection();
        $contacts->add($main);
        $contacts->add($secondary);

        $lead = (new LeadModel())->setId(10)->setName('Сделка')->setContacts($contacts);
        $leads = new LeadsCollection();
        $leads->add($lead);

        $api = (new ReflectionClass(AmoSdkReadApi::class))->newInstanceWithoutConstructor();
        $method = new ReflectionMethod(AmoSdkReadApi::class, 'leadItemsWithContacts');
        $items = $method->invoke($api, $leads);

        $this->assertSame([
            ['id' => 601, 'is_main' => true],
            ['id' => 602, 'is_main' => false],
        ], $items[0]['contacts']);
    }
}
