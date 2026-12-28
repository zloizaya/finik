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

use App\Module\Imbox\Api\Controller\ImboxAmoOAuthController;
use App\Module\Imbox\Api\Controller\ImboxAttachmentController;
use App\Module\Imbox\Api\Controller\ImboxConversationController;
use App\Module\Imbox\Api\Controller\ImboxMessageController;
use App\Module\Imbox\Api\Controller\ImboxParticipantController;
use App\Module\Imbox\Api\Controller\ImboxSyncController;
use Yiisoft\Router\Route;

return [
    // --- Модуль Imbox: беседы и история сообщений ---
    // OAuth amoCRM (scope external_chat_history). Callback публичный:
    // доступ защищён одноразовым state, старт/статус — admin.
    Route::get('/imbox/amocrm/oauth/status')
        ->action([ImboxAmoOAuthController::class, 'status'])
        ->name('imbox/amocrm/oauth/status'),
    Route::get('/imbox/amocrm/oauth/start')
        ->action([ImboxAmoOAuthController::class, 'start'])
        ->name('imbox/amocrm/oauth/start'),
    Route::get('/imbox/amocrm/oauth/callback')
        ->action([ImboxAmoOAuthController::class, 'callback'])
        ->name('imbox/amocrm/oauth/callback'),
    // Только чтение из amoCRM: локальные статусы, избранное и связи.
    Route::get('/imbox/conversations/poll')
        ->action([ImboxConversationController::class, 'poll'])
        ->name('imbox/conversation/poll'),
    Route::get('/imbox/conversations/recent')
        ->action([ImboxConversationController::class, 'recent'])
        ->name('imbox/conversation/recent'),
    Route::get('/imbox/conversations')
        ->action([ImboxConversationController::class, 'index'])
        ->name('imbox/conversation/index'),
    Route::post('/imbox/sync')
        ->action([ImboxSyncController::class, 'sync'])
        ->name('imbox/sync'),
    Route::post('/imbox/conversations/bulk-status')
        ->action([ImboxConversationController::class, 'bulkStatus'])
        ->name('imbox/conversation/bulk-status'),
    Route::get('/imbox/conversations/{id}/messages')
        ->action([ImboxMessageController::class, 'index'])
        ->name('imbox/message/index'),
    Route::get('/imbox/attachments/{id}/download')
        ->action([ImboxAttachmentController::class, 'download'])
        ->name('imbox/attachment/download'),
    Route::get('/imbox/conversations/{id}/participants')
        ->action([ImboxParticipantController::class, 'index'])
        ->name('imbox/participant/index'),
    Route::get('/imbox/conversations/{id}')
        ->action([ImboxConversationController::class, 'view'])
        ->name('imbox/conversation/view'),
    Route::patch('/imbox/conversations/{id}/status')
        ->action([ImboxConversationController::class, 'status'])
        ->name('imbox/conversation/status'),
    Route::patch('/imbox/conversations/{id}/responsible')
        ->action([ImboxConversationController::class, 'responsible'])
        ->name('imbox/conversation/responsible'),
    Route::patch('/imbox/conversations/{id}/favorite')
        ->action([ImboxConversationController::class, 'favorite'])
        ->name('imbox/conversation/favorite'),
    Route::post('/imbox/conversations/{id}/read')
        ->action([ImboxConversationController::class, 'read'])
        ->name('imbox/conversation/read'),
    Route::post('/imbox/conversations/{id}/link')
        ->action([ImboxConversationController::class, 'link'])
        ->name('imbox/conversation/link'),
    Route::delete('/imbox/conversations/{id}/link/{entityType}')
        ->action([ImboxConversationController::class, 'unlink'])
        ->name('imbox/conversation/unlink'),
];
