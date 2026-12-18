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

namespace App\Module\Imbox\Api\Controller;

use App\Api\Shared\ResponseFactory;
use App\Module\Imbox\Api\Service\ImboxAccessScopeFactory;
use App\Module\Imbox\Application\Service\ImboxServiceInterface;
use App\Module\Imbox\Domain\Exception\ImboxException;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Yiisoft\Http\Status;
use Yiisoft\Router\HydratorAttribute\RouteArgument;

use function rawurlencode;
use function str_replace;
use function strlen;

use OpenApi\Attributes as OA;

final readonly class ImboxAttachmentController
{
    public function __construct(
        private ImboxServiceInterface $service,
        private ImboxAccessScopeFactory $scopeFactory,
        private ResponseFactory $responseFactory,
        private ResponseFactoryInterface $psrResponseFactory,
    ) {
    }

    #[OA\Get(
        path: '/imbox/attachments/{id}/download',
        summary: 'Скачать вложение сообщения Imbox',
        tags: ['Imbox'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Файл вложения', content: new OA\MediaType(mediaType: 'application/octet-stream')),
            new OA\Response(response: 403, description: 'Нет доступа к беседе', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Вложение или файл не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function download(#[RouteArgument] int $id): ResponseInterface
    {
        try {
            $file = $this->service->getAttachmentFile($id, $this->scopeFactory->forCurrentUser());
        } catch (ImboxException $exception) {
            return $this->responseFactory->fail($exception->getMessage(), httpCode: $exception->getHttpStatusCode());
        }

        $attachment = $file->attachment;
        $fileName = $attachment->getFileName() ?? 'file';
        $asciiName = str_replace(['"', "\r", "\n"], '', $fileName);

        $response = $this->psrResponseFactory->createResponse(Status::OK);
        $response->getBody()->write($file->contents);

        return $response
            ->withHeader('Content-Type', $attachment->getMimeType() ?? 'application/octet-stream')
            ->withHeader('Content-Length', (string) strlen($file->contents))
            ->withHeader(
                'Content-Disposition',
                'attachment; filename="' . $asciiName . '"; filename*=UTF-8\'\'' . rawurlencode($fileName),
            )
            ->withHeader('X-Content-Type-Options', 'nosniff');
    }
}
