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

namespace App\Tests\Unit\Uis;

use App\Api\Shared\ResponseFactory;
use App\Module\Uis\Api\Controller\UisSettingsController;
use App\Module\Uis\Application\Service\UisClientInterface;
use App\Module\Uis\Application\Service\UisSettingsServiceInterface;
use App\Shared\Security\MissingSecretBoxKeyException;
use Codeception\Test\Unit;
use HttpSoft\Message\ResponseFactory as PsrResponseFactory;
use Yiisoft\DataResponse\DataStream\DataStream;
use Yiisoft\DataResponse\ResponseFactory\DataResponseFactory;

final class UisSettingsControllerTest extends Unit
{
    public function testShowReturnsSettingsWhenMasterKeyIsMissing(): void
    {
        $settings = $this->createMock(UisSettingsServiceInterface::class);
        $settings->method('ensureWebhookSecret')
            ->willThrowException(MissingSecretBoxKeyException::forKeyName('CREDENTIALS_MASTER_KEY'));
        $settings->method('isEnabled')->willReturn(false);
        $settings->method('getApiEndpoint')->willReturn('');
        $settings->method('hasToken')->willReturn(false);
        $settings->method('getEmployeeMap')->willReturn([]);

        $controller = new UisSettingsController(
            $settings,
            $this->createMock(UisClientInterface::class),
            $this->createResponseFactory(),
        );

        $response = $controller->show();
        $body = $response->getBody();

        $this->assertSame(200, $response->getStatusCode());
        $this->assertInstanceOf(DataStream::class, $body);
        $data = $body->getData();
        $this->assertSame('success', $data['status']);
        $this->assertFalse($data['data']['webhookConfigured']);
        $this->assertNull($data['data']['webhookPath']);
        $this->assertNull($data['data']['webhookUrl']);
        $this->assertStringContainsString('CREDENTIALS_MASTER_KEY', $data['data']['webhookError']);
    }

    private function createResponseFactory(): ResponseFactory
    {
        return new ResponseFactory(
            new DataResponseFactory(
                new PsrResponseFactory(),
            ),
        );
    }
}
