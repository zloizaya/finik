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

use App\Api\Shared\ResponseFactory;
use App\Module\Auth\Domain\Entity\User;
use App\Module\Auth\Domain\Repository\UserRepositoryInterface;
use App\Module\PaymentRequest\Api\Controller\ExternalApprovalController;
use App\Module\PaymentRequest\Domain\Exception\ApprovalTokenExpiredException;
use App\Module\PaymentRequest\Domain\Exception\ApprovalTokenNotFoundException;
use App\Module\PaymentRequest\Domain\Exception\ApprovalTokenUsedException;
use App\Module\PaymentRequest\Domain\Exception\PaymentRequestApprovalException;
use App\Module\PaymentRequest\Domain\Service\ExternalApprovalServiceInterface;
use App\Tests\Unit\PaymentRequest\Stub\StubExternalApprovalService;
use Codeception\Test\Unit;
use HttpSoft\Message\ResponseFactory as PsrResponseFactory;
use HttpSoft\Message\ServerRequest;
use Psr\Http\Message\ResponseInterface;
use Yiisoft\DataResponse\DataStream\DataStream;
use Yiisoft\DataResponse\ResponseFactory\DataResponseFactory;
use Yiisoft\Validator\Validator;
use Yiisoft\View\View;

/**
 * Публичные эндпоинты внешнего согласования: маппинг исключений сервиса на
 * HTTP-статусы и JSON/HTML-тела.
 *
 * Через API недостижимы только два статуса по одноразовым токенам — 410
 * (истёкший токен: возврата в draft нет, токены не переиздаются) и 403
 * «чужой approver» (FK cascade при удалении пользователя даёт 404). Здесь они
 * покрыты стабом сервиса. Успешный рендер HTML-страницы не проверяется: он
 * требует полный граф сущностей (заявка + токен + пользователь), это делает
 * API-сьют `tests/Api/ExternalApprovalCest.php`.
 */
final class ExternalApprovalControllerTest extends Unit
{
    private const TOKEN = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';

    public function testViewUnknownTokenReturns404Html(): void
    {
        $response = $this->controller(ApprovalTokenNotFoundException::forToken())
            ->view(self::TOKEN);

        $this->assertHtmlError($response, 404, 'Ссылка недействительна');
    }

    public function testViewExpiredTokenReturns410Html(): void
    {
        $response = $this->controller(ApprovalTokenExpiredException::forToken())
            ->view(self::TOKEN);

        $this->assertHtmlError($response, 410, 'Ссылка истекла');
    }

    public function testViewUsedTokenReturns409Html(): void
    {
        $response = $this->controller(ApprovalTokenUsedException::forToken())
            ->view(self::TOKEN);

        $this->assertHtmlError($response, 409, 'Ссылка уже использована');
    }

    public function testApproveUnknownTokenReturns404(): void
    {
        $response = $this->controller(ApprovalTokenNotFoundException::forToken())
            ->approve(self::TOKEN, $this->request());

        $this->assertJsonFailure($response, 404, 'Approval token');
    }

    public function testApproveExpiredTokenReturns410(): void
    {
        $response = $this->controller(ApprovalTokenExpiredException::forToken())
            ->approve(self::TOKEN, $this->request());

        $this->assertJsonFailure($response, 410, 'expired');
    }

    public function testApproveUsedTokenReturns409(): void
    {
        $response = $this->controller(ApprovalTokenUsedException::forToken())
            ->approve(self::TOKEN, $this->request());

        $this->assertJsonFailure($response, 409, 'already');
    }

    public function testApproveForeignApproverReturns403(): void
    {
        $response = $this->controller(PaymentRequestApprovalException::forbiddenForApprover())
            ->approve(self::TOKEN, $this->request());

        $this->assertJsonFailure($response, 403, 'not an approver');
    }

    public function testRejectForeignApproverReturns403(): void
    {
        $response = $this->controller(PaymentRequestApprovalException::forbiddenForApprover())
            ->reject(self::TOKEN, $this->request());

        $this->assertJsonFailure($response, 403, 'not an approver');
    }

    public function testApproveOrderViolationReturns409(): void
    {
        $response = $this->controller(PaymentRequestApprovalException::orderViolation(2))
            ->approve(self::TOKEN, $this->request());

        $this->assertJsonFailure($response, 409, 'step 2 must be decided first');
    }

    public function testRejectAlreadyDecidedStepReturns409(): void
    {
        $response = $this->controller(PaymentRequestApprovalException::alreadyDecided())
            ->reject(self::TOKEN, $this->request());

        $this->assertJsonFailure($response, 409, 'already been decided');
    }

    public function testApproveNotPendingRequestReturns409(): void
    {
        $response = $this->controller(PaymentRequestApprovalException::notPending())
            ->approve(self::TOKEN, $this->request());

        $this->assertJsonFailure($response, 409, 'while the request is pending');
    }

    public function testApproveRejectsOverlongCommentWithoutCallingService(): void
    {
        $stub = new StubExternalApprovalService();
        $stub->decideException = new \AssertionError('validate() must fail before the service is called');

        $response = $this->controllerWith($stub)
            ->approve(self::TOKEN, $this->request(['comment' => str_repeat('x', 2001)]));

        $this->assertSame(422, $response->getStatusCode());
        $body = $response->getBody();
        $this->assertInstanceOf(DataStream::class, $body);
        $data = $body->getData();
        $this->assertSame('failed', $data['status']);
        $this->assertSame(0, $stub->calls);
    }

    public function testApproveTrimsEmptyCommentToNull(): void
    {
        $stub = new StubExternalApprovalService();
        $stub->decideException = ApprovalTokenNotFoundException::forToken();

        $this->controllerWith($stub)
            ->approve(self::TOKEN, $this->request(['comment' => '   ']));

        $this->assertSame(1, $stub->calls);
        $this->assertNull($stub->lastComment);
    }

    // ---------------------------------------------------------------------
    // Хелперы
    // ---------------------------------------------------------------------

    private function controller(\Throwable $decideException): ExternalApprovalController
    {
        $stub = new StubExternalApprovalService();
        $stub->decideException = $decideException;
        $stub->describeException = $decideException;

        return $this->controllerWith($stub);
    }

    private function controllerWith(StubExternalApprovalService $stub): ExternalApprovalController
    {
        $users = new class implements UserRepositoryInterface {
            public function findById(int $id): ?User
            {
                return null;
            }

            public function findByEmail(string $email): ?User
            {
                return null;
            }

            public function findAll(?int $departmentId = null): array
            {
                return [];
            }

            public function save(User $user): void
            {
            }

            public function delete(User $user): void
            {
            }
        };

        $psrFactory = new PsrResponseFactory();

        return new ExternalApprovalController(
            $stub,
            $users,
            new View(dirname(__DIR__, 3) . '/resources'),
            new ResponseFactory(new DataResponseFactory($psrFactory)),
            $psrFactory,
            new Validator(),
        );
    }

    /**
     * @param array<string, mixed> $parsedBody
     */
    private function request(array $parsedBody = []): ServerRequest
    {
        return new ServerRequest(
            serverParams: ['REMOTE_ADDR' => '127.0.0.1'],
            parsedBody: $parsedBody,
            method: 'POST',
            headers: ['User-Agent' => 'PHPUnit'],
        );
    }

    private function assertHtmlError(ResponseInterface $response, int $status, string $title): void
    {
        $this->assertSame($status, $response->getStatusCode());
        $this->assertStringContainsString('text/html', $response->getHeaderLine('Content-Type'));

        $html = (string) $response->getBody();
        $this->assertStringContainsString('<!DOCTYPE html>', $html);
        $this->assertStringContainsString('data-qa="approval-error"', $html);
        $this->assertStringContainsString($title, $html);
    }

    private function assertJsonFailure(ResponseInterface $response, int $status, string $messagePart): void
    {
        $this->assertSame($status, $response->getStatusCode());

        $body = $response->getBody();
        $this->assertInstanceOf(DataStream::class, $body);

        $data = $body->getData();
        $this->assertIsArray($data);
        $this->assertSame('failed', $data['status']);
        $this->assertIsString($data['error_message']);
        $this->assertStringContainsString($messagePart, $data['error_message']);
    }
}
