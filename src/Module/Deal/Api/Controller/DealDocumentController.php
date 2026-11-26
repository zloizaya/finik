<?php

declare(strict_types=1);

namespace App\Module\Deal\Api\Controller;

use App\Api\Shared\ResponseFactory;
use App\Module\Deal\Api\DealApiExceptionMapper;
use App\Module\Deal\Api\Request\DealInput;
use App\Module\Deal\Application\Service\DealDocumentServiceInterface;
use App\Module\DocumentFlow\Api\Presenter\DocumentPresenter;
use App\Module\DocumentFlow\Domain\Enum\DocumentKind;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Http\Status;
use Yiisoft\Router\HydratorAttribute\RouteArgument;
use Yiisoft\Validator\Rule\In;
use Yiisoft\Validator\Rule\Integer;
use Yiisoft\Validator\Rule\Required;
use Yiisoft\Validator\ValidatorInterface;

use function array_column;
use function is_array;
use function strlen;

final readonly class DealDocumentController
{
    public function __construct(
        private DealDocumentServiceInterface $service,
        private DocumentPresenter $documentPresenter,
        private ValidatorInterface $validator,
        private ResponseFactory $responseFactory,
        private ResponseFactoryInterface $psrResponseFactory,
        private DealApiExceptionMapper $errors,
    ) {}

    #[OA\Post(
        path: '/deals/{id}/documents',
        summary: 'Создать документ сделки из DOCX-шаблона',
        tags: ['Deal'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 201, description: 'Документ создан'),
            new OA\Response(response: 404, description: 'Сделка не найдена'),
            new OA\Response(response: 422, description: 'Ошибка валидации или шаблон не DOCX'),
        ],
    )]
    public function create(ServerRequestInterface $request, #[RouteArgument] int $id): ResponseInterface
    {
        $body = $request->getParsedBody();
        $data = is_array($body) ? DealInput::normalize($body) : [];

        $result = $this->validator->validate($data, [
            'documentType' => [new Required(), new In(array_column(DocumentKind::cases(), 'value'))],
            'templateId' => [new Required(), new Integer(min: 1)],
        ]);

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        try {
            $document = $this->service->generate(
                $id,
                (string) $data['documentType'],
                (int) $data['templateId'],
            );
        } catch (\Throwable $exception) {
            return $this->errors->toResponse($exception);
        }

        return $this->responseFactory
            ->success($document, $this->documentPresenter)
            ->withStatus(Status::CREATED);
    }

    #[OA\Get(
        path: '/deals/{id}/documents/{documentId}/docx',
        summary: 'Скачать DOCX документа сделки',
        tags: ['Deal'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'documentId', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'DOCX-файл'),
            new OA\Response(response: 404, description: 'Сделка не найдена'),
            new OA\Response(response: 422, description: 'Документ не принадлежит сделке или шаблон не DOCX'),
        ],
    )]
    public function docx(#[RouteArgument] int $id, #[RouteArgument] int $documentId): ResponseInterface
    {
        try {
            $rendered = $this->service->downloadDocx($id, $documentId);
        } catch (\Throwable $exception) {
            return $this->errors->toResponse($exception);
        }

        $response = $this->psrResponseFactory->createResponse(Status::OK);
        $response->getBody()->write($rendered->contents);

        return $response
            ->withHeader('Content-Type', $rendered->mimeType)
            ->withHeader('Content-Length', (string) strlen($rendered->contents))
            ->withHeader('Content-Disposition', 'attachment; filename="' . $rendered->fileName . '"');
    }
}
