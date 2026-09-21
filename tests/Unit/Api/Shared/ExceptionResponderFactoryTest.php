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

namespace App\Tests\Unit\Api\Shared;

use App\Api\Shared\ExceptionResponderFactory;
use App\Api\Shared\ResponseFactory;
use Codeception\Test\Unit;
use HttpSoft\Message\ResponseFactory as PsrResponseFactory;
use HttpSoft\Message\ServerRequest;
use LogicException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Yiisoft\DataResponse\DataStream\DataStream;
use Yiisoft\DataResponse\ResponseFactory\DataResponseFactory;
use Yiisoft\Di\Container;
use Yiisoft\ErrorHandler\Exception\UserException;
use Yiisoft\ErrorHandler\Middleware\ExceptionResponder;
use Yiisoft\Injector\Injector;
use Yiisoft\Input\Http\InputValidationException;
use Yiisoft\Validator\Result;

final class ExceptionResponderFactoryTest extends Unit
{
    public function testInputValidationException(): void
    {
        $request = new ServerRequest();
        $handler = new class implements RequestHandlerInterface {
            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                throw new InputValidationException(
                    (new Result())->addError('error1', valuePath: ['name']),
                );
            }
        };

        $response = $this->createExceptionResponder()->process($request, $handler);
        $body = $response->getBody();

        $this->assertInstanceOf(DataStream::class, $body);
        $this->assertSame(
            [
                'status' => 'failed',
                'error_message' => 'Validation failed.',
                'error_data' => [
                    'name' => ['error1'],
                ],
            ],
            $body->getData(),
        );
    }

    public function testUserException(): void
    {
        $request = new ServerRequest();
        $handler = new class implements RequestHandlerInterface {
            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                throw new UserException('Hello, Exception!');
            }
        };

        $response = $this->createExceptionResponder()->process($request, $handler);
        $body = $response->getBody();

        $this->assertInstanceOf(DataStream::class, $body);
        $this->assertSame(
            [
                'status' => 'failed',
                'error_message' => 'Hello, Exception!',
                'error_code' => 0,
            ],
            $body->getData(),
        );
    }

    public function testOtherThrowable(): void
    {
        $request = new ServerRequest();
        $handler = new class implements RequestHandlerInterface {
            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                throw new LogicException('Hello, Exception!');
            }
        };

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Hello, Exception!');
        $this->createExceptionResponder()->process($request, $handler);
    }

    private function createExceptionResponder(): ExceptionResponder
    {
        return (new ExceptionResponderFactory(
            new PsrResponseFactory(),
            new ResponseFactory(
                new DataResponseFactory(
                    new PsrResponseFactory(),
                ),
            ),
            new Injector(new Container()),
        ))->create();
    }
}
