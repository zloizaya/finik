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

return [
    'yiisoft/yii-console' => [
        'commands' => [
            'crm:amocrm:extract' => App\Module\Crm\Console\AmoExtractCommand::class,
            'crm:amocrm:load' => App\Module\Crm\Console\AmoLoadCommand::class,
            'crm:amocrm:apply-user-mappings' => App\Module\Crm\Console\ApplyUserMappingsCommand::class,
            'crm:amocrm:verify' => App\Module\Crm\Console\AmoVerifyCommand::class,
            'crm:amocrm:verify-links' => App\Module\Crm\Console\AmoVerifyLinksCommand::class,
            'crm:amocrm:export-product-links' => App\Module\Crm\Console\AmoProductLinksExportCommand::class,
            'crm:amocrm:import-deal-items' => App\Module\Crm\Console\AmoDealItemsImportCommand::class,
        ],
    ],
];
