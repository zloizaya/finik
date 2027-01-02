<?php

declare(strict_types=1);

namespace App\Module\DocumentFlow\Api\Controller;

use App\Api\Shared\Presenter\CollectionPresenter;
use App\Api\Shared\ResponseFactory;
use App\Module\Counterparty\Domain\Repository\CounterpartyRepositoryInterface;
use App\Module\DocumentFlow\Api\Presenter\DocumentPresenter;
use App\Module\DocumentFlow\Domain\Exception\DocumentConflictException;
use App\Module\DocumentFlow\Domain\Exception\DocumentNotFoundException;
use App\Module\DocumentFlow\Domain\Exception\DocumentValidationException;
use App\Module\DocumentFlow\Domain\Repository\DocumentRepositoryInterface;
use App\Module\DocumentFlow\Domain\Service\DocumentControlServiceInterface;
use App\Module\DocumentFlow\Domain\Service\DocumentRegistryServiceInterface;
use App\Module\DocumentFlow\Domain\Service\DocumentServiceInterface;
use App\Module\Export\Domain\Service\ExportServiceInterface;
use App\Module\DocumentTemplate\Domain\Exception\DocumentTemplateResolutionException;
use App\Module\Pdf\Api\PdfTemplateErrorResponder;
use App\Module\Pdf\Api\PdfTemplateRequest;
use App\Module\Pdf\Application\Service\PdfGeneratorInterface;
use App\Module\DocumentFlow\Domain\Enum\DocumentKind;
use App\Module\Invoice\Domain\Repository\InvoiceRepositoryInterface;
use App\Shared\Domain\Document\PdfFilename;
use App\Shared\Api\Pagination\PaginationParams;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Http\Status;
use Yiisoft\Router\HydratorAttribute\RouteArgument;
use Yiisoft\Validator\Rule\BooleanValue;
use Yiisoft\Validator\Rule\Date\Date;
use Yiisoft\Validator\Rule\In;
use Yiisoft\Validator\Rule\Integer;
use Yiisoft\Validator\Rule\Length;
use Yiisoft\Validator\Rule\Required;
use Yiisoft\Validator\Rule\StringValue;
use Yiisoft\Validator\ValidatorInterface;

use function array_key_exists;
use function in_array;
use function is_array;
use function is_string;
use function strlen;
use function strtolower;

final readonly class DocumentController
{
    public function __construct(
        private DocumentServiceInterface $service,
        private DocumentRegistryServiceInterface $registry,
        private DocumentControlServiceInterface $controls,
        private DocumentRepositoryInterface $documents,
        private ExportServiceInterface $exportService,
        private PdfGeneratorInterface $pdfGenerator,
        private ResponseFactoryInterface $psrResponseFactory,
        private CounterpartyRepositoryInterface $counterparties,
        private ValidatorInterface $validator,
        private ResponseFactory $responseFactory,
        private PdfTemplateErrorResponder $pdfTemplateErrors,
        private InvoiceRepositoryInterface $invoices,
    ) {
    }

    #[OA\Get(path: '/documents', summary: 'Реестр документов', tags: ['DocumentFlow'], responses: [new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse'))])]
    public function index(ServerRequestInterface $request): ResponseInterface
    {
        $query = $request->getQueryParams();
        $result = $this->validator->validate($query, PaginationParams::rules() + [
            'kind' => [new In(['upd', 'torg12', 'ttn', 'act', 'invoice', 'contract', 'other'], skipOnEmpty: true)],
            'status' => [new In(['draft', 'ready', 'signed', 'archived'], skipOnEmpty: true)],
            'counterpartyId' => [new Integer(min: 1, skipOnEmpty: true)],
            'contractId' => [new Integer(min: 1, skipOnEmpty: true)],
            'invoiceId' => [new Integer(min: 1, skipOnEmpty: true)],
            'projectId' => [new Integer(min: 1, skipOnEmpty: true)],
            'legalEntityId' => [new Integer(min: 1, skipOnEmpty: true)],
            'from' => [new Date(format: 'php:Y-m-d', skipOnEmpty: true)],
            'to' => [new Date(format: 'php:Y-m-d', skipOnEmpty: true)],
            'q' => [new StringValue(), new Length(max: 255, skipOnEmpty: true)],
            'complete' => [new BooleanValue(skipOnEmpty: true)],
            'archived' => [new BooleanValue(skipOnEmpty: true)],
            'includeDeleted' => [new BooleanValue(skipOnEmpty: true)],
        ]);
        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        $page = (int) ($query['page'] ?? 1);
        $perPage = (int) ($query['perPage'] ?? PaginationParams::DEFAULT_PER_PAGE);
        $filters = [];
        foreach (['kind', 'status', 'counterpartyId', 'contractId', 'invoiceId', 'projectId', 'legalEntityId', 'from', 'to', 'q', 'archived', 'includeDeleted'] as $key) {
            if (array_key_exists($key, $query) && $query[$key] !== '') {
                $filters[$key] = $query[$key];
            }
        }
        if (array_key_exists('complete', $query) && $query['complete'] !== '') {
            $filters['complete'] = (bool) $query['complete'];
        }

        return $this->responseFactory->paginated(
            $this->registry->search($filters, $page, $perPage),
            new DocumentPresenter($this->counterparties),
        );
    }

    #[OA\Post(path: '/documents', summary: 'Создать документ', tags: ['DocumentFlow'], responses: [new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse'))])]
    public function create(ServerRequestInterface $request): ResponseInterface
    {
        $data = $this->body($request);
        if ($data === null) {
            return $this->responseFactory->fail('body: Invalid JSON body.');
        }
        try {
            return $this->responseFactory->success(
                $this->service->create($data),
                new DocumentPresenter($this->counterparties),
            )->withStatus(Status::CREATED);
        } catch (DocumentValidationException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        } catch (DocumentConflictException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::CONFLICT);
        }
    }

    #[OA\Post(path: '/documents/completeness', summary: 'Комплектность пакета документов', tags: ['DocumentFlow'], responses: [new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse'))])]
    public function completenessBulk(ServerRequestInterface $request): ResponseInterface
    {
        $data = $this->body($request);
        $ids = $this->ids($data);
        if ($ids === null) {
            return $this->responseFactory->fail('ids: Invalid ids list.');
        }
        try {
            return $this->responseFactory->success($this->service->bulkCheckCompleteness($ids));
        } catch (DocumentValidationException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        } catch (DocumentNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        }
    }

    #[OA\Post(path: '/documents/generate', summary: 'Сгенерировать документ из источника', tags: ['DocumentFlow'], responses: [new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse'))])]
    public function generate(ServerRequestInterface $request): ResponseInterface
    {
        $data = $this->body($request);
        if ($data === null) {
            return $this->responseFactory->fail('body: Invalid JSON body.');
        }
        $kind = $data['kind'] ?? null;
        $sourceType = $data['source_entity_type'] ?? null;
        $sourceId = $data['source_entity_id'] ?? null;
        if (!is_string($kind) || !is_string($sourceType) || !is_int($sourceId)) {
            return $this->responseFactory->fail('kind, source_entity_type and source_entity_id are required.');
        }
        try {
            return $this->responseFactory->success(
                $this->service->generateFromSource($kind, $sourceType, $sourceId),
                new DocumentPresenter($this->counterparties),
            )->withStatus(Status::CREATED);
        } catch (DocumentValidationException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        } catch (DocumentNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        }
    }

    #[OA\Post(path: '/documents/archive-bulk', summary: 'Массовый архив документов', tags: ['DocumentFlow'], responses: [new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse'))])]
    public function archiveBulk(ServerRequestInterface $request): ResponseInterface
    {
        $data = $this->body($request);
        $ids = $this->ids($data);
        $reason = is_array($data) ? (string) ($data['reason'] ?? '') : '';
        if ($ids === null || trim($reason) === '') {
            return $this->responseFactory->fail('ids and reason are required.');
        }
        try {
            return $this->responseFactory->success($this->registry->archiveBulk($ids, $reason));
        } catch (DocumentValidationException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        }
    }

    #[OA\Get(path: '/documents/controls/incomplete', summary: 'Некомплектные документы', tags: ['DocumentFlow'], responses: [new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse'))])]
    public function incomplete(): ResponseInterface
    {
        return $this->responseFactory->success($this->controls->incompleteReport());
    }

    #[OA\Get(path: '/documents/controls/duplicates', summary: 'Дубли документов', tags: ['DocumentFlow'], responses: [new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse'))])]
    public function duplicates(): ResponseInterface
    {
        return $this->responseFactory->success($this->controls->duplicatesReport());
    }

    #[OA\Get(path: '/documents/controls/stale-drafts', summary: 'Черновики без движения', tags: ['DocumentFlow'], responses: [new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse'))])]
    public function staleDrafts(ServerRequestInterface $request): ResponseInterface
    {
        $days = (int) ($request->getQueryParams()['days'] ?? 7);

        return $this->responseFactory->success($this->controls->staleDraftsReport($days > 0 ? $days : 7));
    }

    #[OA\Get(path: '/documents/export', summary: 'Экспорт реестра документов', tags: ['DocumentFlow'], responses: [new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse'))])]
    public function export(ServerRequestInterface $request): ResponseInterface
    {
        $format = strtolower((string) ($request->getQueryParams()['format'] ?? 'json'));
        if (!in_array($format, ['csv', 'json'], true)) {
            return $this->responseFactory->fail('format must be csv or json.');
        }

        $page = $this->documents->searchPage([], new PaginationParams(1, 200));
        $presenter = new DocumentPresenter($this->counterparties);
        /** @var list<array<string, mixed>> $rows */
        $rows = array_map(static fn ($document): array => $presenter->present($document), $page->getItems());
        /** @var list<string> $columns */
        $columns = ['id', 'number', 'kind', 'status', 'issuedAt', 'counterpartyId', 'amount', 'currency', 'title'];
        $contents = $this->exportService->formatRows($rows, $columns, $format);
        $response = $this->psrResponseFactory->createResponse(Status::OK);
        $response->getBody()->write($contents);

        return $response
            ->withHeader(
                'Content-Type',
                $format === 'json'
                    ? 'application/json; charset=utf-8'
                    : 'text/csv; charset=utf-8',
            )
            ->withHeader('Content-Disposition', 'attachment; filename="documents.' . $format . '"');
    }

    #[OA\Get(path: '/documents/{id}/pdf', summary: 'PDF документа', tags: ['DocumentFlow'], responses: [new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse'))])]
    public function pdf(#[RouteArgument] int $id, ServerRequestInterface $request): ResponseInterface
    {
        $document = $this->documents->findById($id);
        if ($document === null) {
            return $this->responseFactory->notFound('Document not found.');
        }
        $linkedInvoice = $document->getInvoiceId() === null
            ? null
            : $this->invoices->findById($document->getInvoiceId());
        $usesInvoiceTemplate = $linkedInvoice !== null
            && ($document->getKind() === DocumentKind::Invoice || $document->getKind() === DocumentKind::Act);
        $counterpartyId = $usesInvoiceTemplate
            ? $linkedInvoice?->getCounterpartyId()
            : $document->getCounterpartyId();
        $counterpartyName = $counterpartyId === null
            ? null
            : $this->counterparties->findById($counterpartyId)?->getName();
        $templateId = PdfTemplateRequest::templateId($request);
        try {
            if ($linkedInvoice !== null && $document->getKind() === DocumentKind::Invoice) {
                $contents = $this->pdfGenerator->invoice($linkedInvoice, $counterpartyName, $templateId);
            } elseif ($linkedInvoice !== null && $document->getKind() === DocumentKind::Act) {
                $contents = $this->pdfGenerator->act($linkedInvoice, $counterpartyName, $templateId);
            } else {
                $contents = $this->pdfGenerator->document($document, $counterpartyName, $templateId);
            }
        } catch (DocumentTemplateResolutionException $exception) {
            return $this->pdfTemplateErrors->respond($exception);
        }
        $response = $this->psrResponseFactory->createResponse(Status::OK);
        $response->getBody()->write($contents);

        $label = match ($document->getKind()) {
            DocumentKind::Invoice => 'Счет',
            DocumentKind::Act => 'Акт',
            DocumentKind::Upd => 'УПД',
            DocumentKind::Torg12 => 'ТОРГ-12',
            DocumentKind::Ttn => 'ТТН',
            DocumentKind::Contract => 'Договор',
            DocumentKind::Other => 'Документ',
        };
        $number = $document->getNumber();
        $issuedAt = $document->getIssuedAt();
        if ($usesInvoiceTemplate && $linkedInvoice !== null) {
            $number = $linkedInvoice->getNumber();
            $issuedAt = $linkedInvoice->getIssuedAt();
        }
        $fileName = PdfFilename::pdf($label, $number, $issuedAt, 'document_' . $document->getKind()->value);

        return $response
            ->withHeader('Content-Type', 'application/pdf')
            ->withHeader('Content-Length', (string) strlen($contents))
            ->withHeader('Content-Disposition', $fileName->contentDisposition());
    }

    #[OA\Get(path: '/documents/{id}', summary: 'Документ по id', tags: ['DocumentFlow'], responses: [new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse'))])]
    public function view(#[RouteArgument] int $id): ResponseInterface
    {
        $document = $this->documents->findById($id);

        return $document === null
            ? $this->responseFactory->notFound('Document not found.')
            : $this->responseFactory->success($document, new DocumentPresenter($this->counterparties));
    }

    #[OA\Patch(path: '/documents/{id}', summary: 'Обновить документ', tags: ['DocumentFlow'], responses: [new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse'))])]
    public function update(#[RouteArgument] int $id, ServerRequestInterface $request): ResponseInterface
    {
        $data = $this->body($request);
        if ($data === null || $data === []) {
            return $this->responseFactory->fail('body: Empty or invalid JSON body.');
        }
        try {
            return $this->responseFactory->success(
                $this->service->update($id, $data),
                new DocumentPresenter($this->counterparties),
            );
        } catch (DocumentNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        } catch (DocumentValidationException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        } catch (DocumentConflictException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::CONFLICT);
        }
    }

    #[OA\Delete(path: '/documents/{id}', summary: 'Удалить документ', tags: ['DocumentFlow'], responses: [new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse'))])]
    public function delete(#[RouteArgument] int $id): ResponseInterface
    {
        try {
            $this->service->delete($id);

            return $this->responseFactory->success(['deleted' => true]);
        } catch (DocumentNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        } catch (DocumentConflictException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::CONFLICT);
        }
    }

    #[OA\Post(path: '/documents/{id}/restore', summary: 'Восстановить документ', tags: ['DocumentFlow'], responses: [new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse'))])]
    public function restore(#[RouteArgument] int $id): ResponseInterface
    {
        try {
            return $this->responseFactory->success(
                $this->service->restore($id),
                new DocumentPresenter($this->counterparties),
            );
        } catch (DocumentNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        }
    }

    #[OA\Post(path: '/documents/{id}/archive', summary: 'Архивировать документ', tags: ['DocumentFlow'], responses: [new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse'))])]
    public function archive(#[RouteArgument] int $id, ServerRequestInterface $request): ResponseInterface
    {
        $body = $this->body($request);
        $reason = is_array($body) ? (string) ($body['reason'] ?? '') : '';
        if (trim($reason) === '') {
            return $this->responseFactory->fail('reason: Reason is required.');
        }
        try {
            return $this->responseFactory->success(
                $this->service->archive($id, $reason),
                new DocumentPresenter($this->counterparties),
            );
        } catch (DocumentNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        } catch (DocumentConflictException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::CONFLICT);
        }
    }

    #[OA\Post(path: '/documents/{id}/unarchive', summary: 'Разархивировать документ', tags: ['DocumentFlow'], responses: [new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse'))])]
    public function unarchive(#[RouteArgument] int $id): ResponseInterface
    {
        try {
            return $this->responseFactory->success(
                $this->service->unarchive($id),
                new DocumentPresenter($this->counterparties),
            );
        } catch (DocumentNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        } catch (DocumentConflictException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::CONFLICT);
        }
    }

    #[OA\Get(path: '/documents/{id}/completeness', summary: 'Комплектность документа', tags: ['DocumentFlow'], responses: [new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse'))])]
    public function completeness(#[RouteArgument] int $id): ResponseInterface
    {
        try {
            return $this->responseFactory->success($this->service->checkCompleteness($id));
        } catch (DocumentNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        }
    }

    /** @return array<string, mixed>|null */
    private function body(ServerRequestInterface $request): ?array
    {
        $body = $request->getParsedBody();
        if (!is_array($body)) {
            return null;
        }

        /** @var array<string, mixed> $body */
        return $body;
    }

    /** @return list<int>|null */
    private function ids(mixed $data): ?array
    {
        if (!is_array($data) || !is_array($data['ids'] ?? null)) {
            return null;
        }
        $ids = [];
        foreach ($data['ids'] as $id) {
            if (!is_int($id) || $id < 1) {
                return null;
            }
            $ids[] = $id;
        }

        return $ids;
    }
}
