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

namespace App\Tests\Unit\PaymentRequest;

use App\Module\PaymentRequest\Api\Controller\WebhookController;
use App\Tests\Unit\PaymentRequest\Stub\StubExternalApprovalService;
use Codeception\Test\Unit;
use HttpSoft\Message\ResponseFactory as PsrResponseFactory;
use HttpSoft\Message\ServerRequest;
use Psr\Http\Message\ResponseInterface;

/**
 * Webhook-контроллер решений по заявкам: поведение секретов.
 *
 * API-сьют (`tests/Api/ExternalApprovalCest.php`) гоняет webhook'и с
 * настроенным секретом; здесь закрыт контракт «пустой секрет в окружении» —
 * раньше это молча отключало проверку заголовка (обход), теперь webhook
 * отвечает 503. Стаб сервиса бросает на каждый вызов — успех любого сценария
 * доказывает, что `approve()/reject()` не достигались.
 */
final class WebhookControllerTest extends Unit
{
    private const TELEGRAM_SECRET = 'test-telegram-secret';
    private const MAX_SECRET = 'test-max-secret';
    private const TOKEN = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';

    public function testTelegramDisabledWhenSecretEmpty(): void
    {
        $stub = new StubExternalApprovalService();
        $controller = $this->controller($stub, telegramSecret: '', maxSecret: self::MAX_SECRET);

        $response = $controller->telegram($this->telegramRequest([
            'X-Telegram-Bot-Api-Secret-Token' => self::TELEGRAM_SECRET,
        ]));

        $this->assertJsonPayload($response, 503, 'webhook is disabled');
        $this->assertSame(0, $stub->calls);
    }

    public function testMaxDisabledWhenSecretEmpty(): void
    {
        $stub = new StubExternalApprovalService();
        $controller = $this->controller($stub, telegramSecret: self::TELEGRAM_SECRET, maxSecret: '');

        $response = $controller->max($this->maxRequest(
            ['X-Max-Bot-Secret' => self::MAX_SECRET],
            'Согласовать ' . self::TOKEN,
        ));

        $this->assertJsonPayload($response, 503, 'webhook is disabled');
        $this->assertSame(0, $stub->calls);
    }

    public function testTelegramDisabledIgnoresEvenCorrectHeader(): void
    {
        // Заголовок совпал бы с прежним дефолтным секретом — без env webhook
        // всё равно отключён (503), а не 200/403.
        $stub = new StubExternalApprovalService();
        $controller = $this->controller($stub, telegramSecret: '', maxSecret: self::MAX_SECRET);

        $response = $controller->telegram($this->telegramRequest([
            'X-Telegram-Bot-Api-Secret-Token' => 'finik-telegram-secret',
        ]));

        $this->assertJsonPayload($response, 503, 'webhook is disabled');
        $this->assertSame(0, $stub->calls);
    }

    public function testTelegramWrongSecretReturns403(): void
    {
        $stub = new StubExternalApprovalService();
        $controller = $this->controller($stub);

        $response = $controller->telegram($this->telegramRequest([
            'X-Telegram-Bot-Api-Secret-Token' => 'wrong-secret',
        ]));

        $this->assertJsonPayload($response, 403, 'invalid secret');
        $this->assertSame(0, $stub->calls);
    }

    public function testTelegramMissingHeaderReturns403(): void
    {
        $stub = new StubExternalApprovalService();
        $controller = $this->controller($stub);

        $response = $controller->telegram($this->telegramRequest());

        $this->assertJsonPayload($response, 403, 'invalid secret');
        $this->assertSame(0, $stub->calls);
    }

    public function testMaxWrongSecretReturns403(): void
    {
        $stub = new StubExternalApprovalService();
        $controller = $this->controller($stub);

        $response = $controller->max($this->maxRequest(
            ['X-Max-Bot-Secret' => 'wrong-secret'],
            'Согласовать ' . self::TOKEN,
        ));

        $this->assertJsonPayload($response, 403, 'invalid secret');
        $this->assertSame(0, $stub->calls);
    }

    public function testTelegramValidSecretMalformedPayloadReturns200(): void
    {
        $stub = new StubExternalApprovalService();
        $controller = $this->controller($stub);

        $response = $controller->telegram($this->telegramRequest(
            ['X-Telegram-Bot-Api-Secret-Token' => self::TELEGRAM_SECRET],
            [],
        ));

        $this->assertJsonPayload($response, 200, 'unsupported payload', ok: false);
        $this->assertSame(0, $stub->calls);
    }

    private function controller(
        StubExternalApprovalService $stub,
        string $telegramSecret = self::TELEGRAM_SECRET,
        string $maxSecret = self::MAX_SECRET,
    ): WebhookController {
        return new WebhookController($stub, $telegramSecret, $maxSecret, new PsrResponseFactory());
    }

    /**
     * @param array<string, string> $headers
     * @param array<string, mixed> $parsedBody
     */
    private function telegramRequest(array $headers = [], array $parsedBody = ['callback_query' => ['data' => '']]): ServerRequest
    {
        return new ServerRequest(
            serverParams: ['REMOTE_ADDR' => '127.0.0.1'],
            parsedBody: $parsedBody,
            method: 'POST',
            headers: $headers + ['User-Agent' => 'PHPUnit'],
        );
    }

    /**
     * @param array<string, string> $headers
     */
    private function maxRequest(array $headers, string $text): ServerRequest
    {
        return new ServerRequest(
            serverParams: ['REMOTE_ADDR' => '127.0.0.1'],
            parsedBody: ['message' => ['text' => $text]],
            method: 'POST',
            headers: $headers + ['User-Agent' => 'PHPUnit'],
        );
    }

    private function assertJsonPayload(
        ResponseInterface $response,
        int $status,
        string $errorPart,
        bool $ok = false,
    ): void {
        $this->assertSame($status, $response->getStatusCode());
        $this->assertStringContainsString('application/json', $response->getHeaderLine('Content-Type'));

        $data = json_decode((string) $response->getBody(), true);
        $this->assertIsArray($data);
        $this->assertSame($ok, $data['ok'] ?? null);
        $this->assertStringContainsString($errorPart, (string) ($data['error'] ?? ''));
    }
}
