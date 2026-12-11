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

use App\Module\Idempotency\Api\Middleware\IdempotencyMiddleware;
use App\Module\Uis\Api\Controller\UisCallLogController;
use App\Module\Uis\Api\Controller\UisSettingsController;
use App\Module\Uis\Api\Controller\UisWebhookController;
use Yiisoft\Router\Route;

return [
    // --- Модуль UIS: виртуальная АТС ---
    // Webhook публичный: доступ определяется секретом в URL.
    Route::post('/uis/webhook/{secret}')
        ->action([UisWebhookController::class, 'handle'])
        ->name('uis/webhook'),
    // Настройки интеграции и проверка подключения — admin.
    Route::get('/uis/settings')
        ->action([UisSettingsController::class, 'show'])
        ->name('uis/settings'),
    Route::patch('/uis/settings')
        ->action([UisSettingsController::class, 'update'])
        ->name('uis/settings/update'),
    Route::post('/uis/settings/test')
        ->action([UisSettingsController::class, 'test'])
        ->name('uis/settings/test'),
    // Журнал звонков и исходящие звонки — manager/accountant.
    Route::get('/uis/call-logs')
        ->action([UisCallLogController::class, 'index'])
        ->name('uis/call-log/index'),
    Route::get('/uis/me')
        ->action([UisCallLogController::class, 'me'])
        ->name('uis/me'),
    Route::post('/uis/callback')
        ->middleware(IdempotencyMiddleware::class)
        ->action([UisCallLogController::class, 'callback'])
        ->name('uis/callback'),
];
