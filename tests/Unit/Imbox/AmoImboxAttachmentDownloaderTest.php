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

namespace App\Tests\Unit\Imbox;

use App\Module\Imbox\Application\Service\ImboxAmoOAuthServiceInterface;
use App\Module\Imbox\Domain\Exception\ImboxAttachmentDownloadException;
use App\Module\Imbox\Domain\ValueObject\AmoOAuthAccessToken;
use App\Module\Imbox\Domain\ValueObject\AmoOAuthCallbackResult;
use App\Module\Imbox\Domain\ValueObject\AmoOAuthConnectionState;
use App\Module\Imbox\Infrastructure\Amo\AmoImboxAttachmentDownloader;
use ArrayObject;
use Codeception\Test\Unit;
use HttpSoft\Message\RequestFactory;
use HttpSoft\Message\Response;
use HttpSoft\Message\Stream;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use RuntimeException;

final class AmoImboxAttachmentDownloaderTest extends Unit
{
    public function testDownloadsFileWithFilenameFromContentDisposition(): void
    {
        $requests = $this->requests();
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAusB9Wl2nGQAAAAASUVORK5CYII=');
        $client = $this->client([
            [200, [
                'Content-Type' => 'application/octet-stream',
                'Content-Disposition' => "attachment; filename*=UTF-8''%D1%84%D0%BE%D1%82%D0%BE.png",
            ], $png],
        ], $requests);

        $file = $this->downloader($client)->download('https://93.184.216.34/files/download?id=1');

        self::assertSame('фото.png', $file->fileName);
        self::assertSame('image/png', $file->mimeType);
        self::assertSame(strlen($png), $file->size);
        self::assertSame($png, $file->contents);
        self::assertCount(1, $requests);
        self::assertFalse($requests[0]->hasHeader('Authorization'));
    }

    public function testFollowsRedirect(): void
    {
        $requests = $this->requests();
        $client = $this->client([
            [302, ['Location' => '/final.txt'], ''],
            [200, ['Content-Type' => 'text/plain; charset=utf-8'], 'hello'],
        ], $requests);

        $file = $this->downloader($client)->download('https://93.184.216.34/start');

        self::assertSame('final.txt', $file->fileName);
        self::assertSame('hello', $file->contents);
        self::assertCount(2, $requests);
        self::assertSame('/final.txt', $requests[1]->getUri()->getPath());
    }

    public function testRejectsContentLargerThanLimit(): void
    {
        $client = $this->client([
            [200, ['Content-Type' => 'text/plain'], '12345'],
        ], $this->requests());

        $this->expectException(ImboxAttachmentDownloadException::class);
        $this->expectExceptionMessage('Размер вложения превышает допустимый лимит.');

        $this->downloader($client, 4)->download('https://93.184.216.34/file.txt');
    }

    public function testRejectsPrivateAddress(): void
    {
        $client = $this->client([], $this->requests());

        $this->expectException(ImboxAttachmentDownloadException::class);
        $this->expectExceptionMessage('Недопустимый адрес сервера вложения.');

        $this->downloader($client)->download('http://127.0.0.1/secret');
    }

    /**
     * @return ArrayObject<int, RequestInterface>
     */
    private function requests(): ArrayObject
    {
        return new ArrayObject();
    }

    private function downloader(ClientInterface $client, int $maxBytes = AmoImboxAttachmentDownloader::DEFAULT_MAX_BYTES): AmoImboxAttachmentDownloader
    {
        return new AmoImboxAttachmentDownloader(
            $client,
            new RequestFactory(),
            $this->oauth(),
            $maxBytes,
        );
    }

    private function oauth(): ImboxAmoOAuthServiceInterface
    {
        return new class () implements ImboxAmoOAuthServiceInterface {
            public function getStatus(): AmoOAuthConnectionState
            {
                throw new RuntimeException('not used');
            }

            public function authorizeUrl(?int $userId, string $redirectUri, string $frontendReturnUrl): string
            {
                throw new RuntimeException('not used');
            }

            public function handleCallback(string $state, string $code, ?string $referer = null, ?string $error = null): AmoOAuthCallbackResult
            {
                throw new RuntimeException('not used');
            }

            public function accessToken(): AmoOAuthAccessToken
            {
                return new AmoOAuthAccessToken('example.amocrm.ru', 'token', ['files']);
            }

            public function markInvalid(string $error): void {}

            public function markScopeMissing(string $error): void {}

            public function disconnect(): void {}
        };
    }

    /**
     * @param list<array{int, array<string, string>, string}> $responses
     * @param ArrayObject<int, RequestInterface>              $requests
     */
    private function client(array $responses, ArrayObject $requests): ClientInterface
    {
        return new class ($responses, $requests) implements ClientInterface {
            /**
             * @param list<array{int, array<string, string>, string}> $queue
             * @param ArrayObject<int, RequestInterface>              $requests
             */
            public function __construct(
                private array $queue,
                private ArrayObject $requests,
            ) {}

            public function sendRequest(RequestInterface $request): ResponseInterface
            {
                $this->requests->append($request);
                $next = array_shift($this->queue);
                if ($next === null) {
                    throw new RuntimeException('No queued response.');
                }

                $stream = new Stream();
                $stream->write($next[2]);
                $stream->rewind();

                return new Response($next[0], $next[1], $stream);
            }
        };
    }
}
