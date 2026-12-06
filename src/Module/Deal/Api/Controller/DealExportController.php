<?php

declare(strict_types=1);

namespace App\Module\Deal\Api\Controller;

use App\Api\Shared\ResponseFactory;
use App\Module\Deal\Api\DealApiExceptionMapper;
use App\Module\Deal\Api\Request\DealInput;
use App\Module\Deal\Domain\Enum\DealStatus;
use App\Module\Deal\Domain\Service\DealAccessServiceInterface;
use App\Module\Deal\Domain\Service\DealExportServiceInterface;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Http\Status;
use Yiisoft\Validator\Rule\In;
use Yiisoft\Validator\Rule\Integer;
use Yiisoft\Validator\Rule\Length;
use Yiisoft\Validator\Rule\StringValue;
use Yiisoft\Validator\ValidatorInterface;

use function is_scalar;
use function strlen;
use function strtolower;
use function trim;

final readonly class DealExportController
{
    public function __construct(
        private DealExportServiceInterface $service,
        private DealAccessServiceInterface $dealAccess,
        private ValidatorInterface $validator,
        private ResponseFactory $responseFactory,
        private ResponseFactoryInterface $psrResponseFactory,
        private DealApiExceptionMapper $errors,
    ) {}

    #[OA\Get(
        path: '/deals/export',
        summary: 'Экспорт сделок в CSV/XLSX',
        description: 'CSV: ;, UTF-8 BOM, защита от формул. XLSX: PhpSpreadsheet.',
        tags: ['Deal'],
        responses: [
            new OA\Response(response: 200, description: 'Файл выгрузки'),
            new OA\Response(response: 422, description: 'Некорректный format или фильтры'),
        ],
    )]
    public function index(ServerRequestInterface $request): ResponseInterface
    {
        $query = DealInput::normalize($request->getQueryParams());

        $result = $this->validator->validate($query, [
            'format' => [new In(['csv', 'xlsx'], skipOnEmpty: true)],
            'pipelineId' => [new Integer(min: 1, skipOnEmpty: true)],
            'stageId' => [new Integer(min: 1, skipOnEmpty: true)],
            'typeId' => [new Integer(min: 1, skipOnEmpty: true)],
            'tagId' => [new Integer(min: 1, skipOnEmpty: true)],
            'responsibleId' => [new Integer(min: 1, skipOnEmpty: true)],
            'counterpartyId' => [new Integer(min: 1, skipOnEmpty: true)],
            'status' => [new In(DealStatus::values(), skipOnEmpty: true)],
            'search' => [new StringValue(skipOnEmpty: true), new Length(max: 255, skipOnEmpty: true)],
        ]);

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        $format = isset($query['format']) && is_scalar($query['format'])
            ? strtolower(trim((string) $query['format']))
            : DealExportServiceInterface::FORMAT_CSV;

        $filters = DealInput::listFilters($query);
        $restrictedId = $this->dealAccess->restrictedResponsibleId();
        if ($restrictedId !== null) {
            $filters['responsibleId'] = $restrictedId;
        }

        try {
            $contents = $this->service->export($format, $filters);
        } catch (\Throwable $exception) {
            return $this->errors->toResponse($exception);
        }

        $response = $this->psrResponseFactory->createResponse(Status::OK);
        $response->getBody()->write($contents);

        return $response
            ->withHeader('Content-Type', $this->service->mimeType($format))
            ->withHeader('Content-Length', (string) strlen($contents))
            ->withHeader('Content-Disposition', 'attachment; filename="' . $this->service->filename($format) . '"');
    }
}
