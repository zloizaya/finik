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

use App\Module\Bizon365\Api\Controller\Bizon365ReportController;
use App\Module\Bizon365\Api\Controller\Bizon365SettingsController;
use App\Module\Bizon365\Api\Controller\Bizon365SyncController;
use Yiisoft\Router\Route;

return [
    // --- Модуль Bizon365: вебинары, зрители и заказы ---
    Route::get('/bizon365/settings')
        ->action([Bizon365SettingsController::class, 'show'])
        ->name('bizon365/settings/view'),
    Route::patch('/bizon365/settings')
        ->action([Bizon365SettingsController::class, 'update'])
        ->name('bizon365/settings/update'),
    Route::post('/bizon365/settings/test')
        ->action([Bizon365SettingsController::class, 'test'])
        ->name('bizon365/settings/test'),
    Route::get('/bizon365/sync/status')
        ->action([Bizon365SyncController::class, 'status'])
        ->name('bizon365/sync/status'),
    Route::post('/bizon365/sync/webinars')
        ->action([Bizon365SyncController::class, 'webinars'])
        ->name('bizon365/sync/webinars'),
    Route::post('/bizon365/sync/webinars/{id}/viewers')
        ->action([Bizon365SyncController::class, 'viewers'])
        ->name('bizon365/sync/viewers'),
    Route::post('/bizon365/sync/orders')
        ->action([Bizon365SyncController::class, 'orders'])
        ->name('bizon365/sync/orders'),
    Route::post('/bizon365/sync/match')
        ->action([Bizon365SyncController::class, 'match'])
        ->name('bizon365/sync/match'),
    Route::get('/bizon365/webinars')
        ->action([Bizon365ReportController::class, 'webinars'])
        ->name('bizon365/webinar/index'),
    Route::get('/bizon365/webinars/{id}/viewers')
        ->action([Bizon365ReportController::class, 'viewers'])
        ->name('bizon365/webinar/viewers'),
    Route::get('/bizon365/orders')
        ->action([Bizon365ReportController::class, 'orders'])
        ->name('bizon365/order/index'),
    Route::get('/bizon365/counterparty/{id}')
        ->action([Bizon365ReportController::class, 'counterparty'])
        ->name('bizon365/counterparty/view'),
];
