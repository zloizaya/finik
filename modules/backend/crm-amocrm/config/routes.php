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

use App\Module\Crm\Api\Controller\AmoConnectionController;
use App\Module\Crm\Api\Controller\AmoImportController;
use App\Module\Crm\Api\Controller\CrmUserMappingController;
use Yiisoft\Router\Route;

return [
    // Подключение к amoCRM по долгоживущему токену — admin.
    Route::get('/crm/amocrm/connection')
        ->action([AmoConnectionController::class, 'show'])
        ->name('crm/amocrm/connection'),
    Route::put('/crm/amocrm/connection')
        ->action([AmoConnectionController::class, 'connect'])
        ->name('crm/amocrm/connection/connect'),
    Route::put('/crm/amocrm/connection/oauth')
        ->action([AmoConnectionController::class, 'saveOAuth'])
        ->name('crm/amocrm/connection/oauth'),
    Route::post('/crm/amocrm/connection/test')
        ->action([AmoConnectionController::class, 'test'])
        ->name('crm/amocrm/connection/test'),
    Route::delete('/crm/amocrm/connection')
        ->action([AmoConnectionController::class, 'disconnect'])
        ->name('crm/amocrm/connection/disconnect'),
    Route::get('/crm/amocrm/import/runs')
        ->action([AmoImportController::class, 'runs'])
        ->name('crm/amocrm/import/runs'),
    Route::post('/crm/amocrm/import/extract')
        ->action([AmoImportController::class, 'extract'])
        ->name('crm/amocrm/import/extract'),
    Route::post('/crm/amocrm/import/load')
        ->action([AmoImportController::class, 'load'])
        ->name('crm/amocrm/import/load'),
    // Маппинг пользователей amoCRM → Finik. Литеральный маршрут — до {amoUserId}.
    Route::get('/crm/amocrm/user-mappings')
        ->action([CrmUserMappingController::class, 'index'])
        ->name('crm/amocrm/user-mappings'),
    Route::put('/crm/amocrm/user-mappings/{amoUserId}')
        ->action([CrmUserMappingController::class, 'update'])
        ->name('crm/amocrm/user-mappings/update'),
    Route::delete('/crm/amocrm/user-mappings/{amoUserId}')
        ->action([CrmUserMappingController::class, 'delete'])
        ->name('crm/amocrm/user-mappings/delete'),
];
