<?php

declare(strict_types=1);

use App\Module\Wazzup\Api\Controller\WazzupChannelController;
use App\Module\Wazzup\Api\Controller\WazzupMessageController;
use App\Module\Wazzup\Api\Controller\WazzupSettingsController;
use App\Module\Wazzup\Api\Controller\WazzupWebhookController;
use Yiisoft\Router\Route;

return [
    Route::post('/wazzup/webhook/{secret}')
        ->action([WazzupWebhookController::class, 'handle'])
        ->name('wazzup/webhook'),
    Route::get('/wazzup/settings')
        ->action([WazzupSettingsController::class, 'show'])
        ->name('wazzup/settings'),
    Route::put('/wazzup/settings')
        ->action([WazzupSettingsController::class, 'update'])
        ->name('wazzup/settings/update'),
    Route::get('/wazzup/channels')
        ->action([WazzupChannelController::class, 'index'])
        ->name('wazzup/channels'),
    Route::post('/wazzup/channels/sync')
        ->action([WazzupChannelController::class, 'sync'])
        ->name('wazzup/channels/sync'),
    Route::post('/wazzup/message')
        ->action([WazzupMessageController::class, 'send'])
        ->name('wazzup/message'),
];
