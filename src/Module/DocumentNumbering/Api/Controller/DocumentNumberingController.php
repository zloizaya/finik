<?php

declare(strict_types=1);

namespace App\Module\DocumentNumbering\Api\Controller;

use App\Api\Shared\ResponseFactory;
use App\Module\DocumentNumbering\Domain\Exception\DocumentNumberingException;
use App\Module\DocumentNumbering\Domain\Service\DocumentNumberingServiceInterface;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Router\HydratorAttribute\RouteArgument;

use function is_array;

final readonly class DocumentNumberingController
{
    public function __construct(
        private DocumentNumberingServiceInterface $service,
        private ResponseFactory $responseFactory,
    ) {
    }

    #[OA\Get(path: '/document-numbering', summary: 'Настройки нумерации документов', tags: ['DocumentNumbering'], responses: [new OA\Response(response: 200, description: 'Список настроек')])]
    public function index(): ResponseInterface
    {
        return $this->responseFactory->success(['items' => $this->service->allSettings()]);
    }

    #[OA\Put(path: '/document-numbering/{documentType}', summary: 'Сохранить настройки нумерации типа документа', tags: ['DocumentNumbering'], responses: [new OA\Response(response: 200, description: 'Сохранено'), new OA\Response(response: 422, description: 'Ошибка валидации')])]
    public function update(ServerRequestInterface $request, #[RouteArgument] string $documentType): ResponseInterface
    {
        $body = $request->getParsedBody();

        try {
            return $this->responseFactory->success(
                $this->service->save($documentType, is_array($body) ? $body : []),
            );
        } catch (DocumentNumberingException $exception) {
            return $this->responseFactory->fail($exception->getMessage(), httpCode: $exception->getHttpStatus());
        }
    }

    #[OA\Delete(path: '/document-numbering/{documentType}', summary: 'Сбросить нумерацию типа документа', tags: ['DocumentNumbering'], responses: [new OA\Response(response: 200, description: 'Сброшено')])]
    public function reset(#[RouteArgument] string $documentType): ResponseInterface
    {
        try {
            return $this->responseFactory->success($this->service->reset($documentType));
        } catch (DocumentNumberingException $exception) {
            return $this->responseFactory->fail($exception->getMessage(), httpCode: $exception->getHttpStatus());
        }
    }
}
