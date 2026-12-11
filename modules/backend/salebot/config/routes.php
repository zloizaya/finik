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
use App\Module\Salebot\Api\Controller\SalebotClientController;
use App\Module\Salebot\Api\Controller\SalebotSettingsController;
use App\Module\Salebot\Api\Controller\SalebotStageMappingController;
use App\Module\Salebot\Api\Controller\SalebotWebhookController;
use Yiisoft\Router\Route;

return [
    // --- Модуль Salebot: двусторонняя интеграция с чат-ботом ---
    // Webhook публичный: доступ определяется токеном в URL.
    Route::post('/salebot/webhook/{token}')
        ->action([SalebotWebhookController::class, 'handle'])
        ->name('salebot/webhook'),
    // Настройки интеграции — admin (права из точных маршрутов).
    Route::get('/salebot/settings')
        ->action([SalebotSettingsController::class, 'show'])
        ->name('salebot/settings'),
    Route::patch('/salebot/settings')
        ->action([SalebotSettingsController::class, 'update'])
        ->name('salebot/settings/update'),
    Route::post('/salebot/settings/test')
        ->action([SalebotSettingsController::class, 'test'])
        ->name('salebot/settings/test'),
    Route::post('/salebot/settings/rotate-webhook')
        ->action([SalebotSettingsController::class, 'rotateWebhook'])
        ->name('salebot/settings/rotate-webhook'),
    // Клиенты Salebot: список и история.
    Route::get('/salebot/clients')
        ->action([SalebotClientController::class, 'index'])
        ->name('salebot/client/index'),
    Route::get('/salebot/clients/{id}/messages')
        ->action([SalebotClientController::class, 'messages'])
        ->name('salebot/client/messages'),
    Route::post('/salebot/clients/{id}/send-message')
        ->middleware(IdempotencyMiddleware::class)
        ->action([SalebotClientController::class, 'send'])
        ->name('salebot/client/send'),
    Route::get('/salebot/counterparties/{id}')
        ->action([SalebotClientController::class, 'counterparty'])
        ->name('salebot/counterparty/view'),
    Route::post('/salebot/sync/clients')
        ->action([SalebotClientController::class, 'sync'])
        ->name('salebot/sync/clients'),
    Route::get('/salebot/stage-mappings')
        ->action([SalebotStageMappingController::class, 'index'])
        ->name('salebot/stage-mapping/index'),
    Route::patch('/salebot/stage-mappings/{id}')
        ->action([SalebotStageMappingController::class, 'update'])
        ->name('salebot/stage-mapping/update'),
    Route::delete('/salebot/stage-mappings/{id}')
        ->action([SalebotStageMappingController::class, 'delete'])
        ->name('salebot/stage-mapping/delete'),
];
