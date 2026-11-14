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

namespace App\Module\Vat\Api\Controller;

use App\Api\Shared\ResponseFactory;
use App\Module\Contract\Domain\Service\ContractServiceInterface;
use App\Module\Counterparty\Domain\Repository\CounterpartyRepositoryInterface;
use App\Module\Invoice\Domain\Service\InvoiceServiceInterface;
use App\Module\Vat\Api\Presenter\VatInvoicePresenter;
use App\Module\Vat\Domain\Exception\VatInvoiceInvalidAmountsException;
use App\Module\Vat\Domain\Exception\VatInvoiceInvalidTransitionException;
use App\Module\Vat\Domain\Exception\VatInvoiceNotFoundException;
use App\Module\Vat\Domain\Exception\VatInvoiceNumberAlreadyExistsException;
use App\Module\Vat\Domain\Service\VatInvoiceServiceInterface;
use App\Module\DocumentTemplate\Domain\Exception\DocumentTemplateResolutionException;
use App\Module\Pdf\Api\PdfTemplateErrorResponder;
use App\Module\Pdf\Api\PdfTemplateRequest;
use App\Module\Pdf\Domain\Service\PdfGeneratorInterface;
use App\Shared\Api\Pagination\PaginationParams;
use DateTimeImmutable;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Http\Status;
use Yiisoft\Router\HydratorAttribute\RouteArgument;
use Yiisoft\Validator\Rule\Date\Date;
use Yiisoft\Validator\Rule\In;
use Yiisoft\Validator\Rule\Integer;
use Yiisoft\Validator\Rule\Length;
use Yiisoft\Validator\Rule\Required;
use Yiisoft\Validator\Rule\StringValue;
use Yiisoft\Validator\ValidatorInterface;

use function is_array;
use function is_numeric;
use function strlen;

final readonly class VatInvoiceController
{
    private const KIND_LIST = ['sale', 'purchase'];
    private const STATUS_LIST = ['draft', 'issued', 'paid', 'cancelled'];

    public function __construct(
        private VatInvoiceServiceInterface $service,
        private CounterpartyRepositoryInterface $counterpartyRepository,
        private ContractServiceInterface $contractService,
        private InvoiceServiceInterface $invoiceService,
        private ValidatorInterface $validator,
        private ResponseFactory $responseFactory,
        private ResponseFactoryInterface $psrResponseFactory,
        private PdfGeneratorInterface $pdfGenerator,
        private PdfTemplateErrorResponder $pdfTemplateErrors,
    ) {
    }

    #[OA\Get(
        path: '/vat-invoices',
        summary: 'Список счетов-фактур',
        tags: ['Vat'],
        parameters: [
            new OA\Parameter(name: 'kind', in: 'query', schema: new OA\Schema(type: 'string', enum: ['sale', 'purchase'])),
            new OA\Parameter(name: 'status', in: 'query', schema: new OA\Schema(type: 'string', enum: ['draft', 'issued', 'paid', 'cancelled'])),
            new OA\Parameter(name: 'counterpartyId', in: 'query', schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'from', in: 'query', schema: new OA\Schema(type: 'string', format: 'date')),
            new OA\Parameter(name: 'to', in: 'query', schema: new OA\Schema(type: 'string', format: 'date')),
            new OA\Parameter(name: 'page', in: 'query', schema: new OA\Schema(type: 'integer', minimum: 1)),
            new OA\Parameter(name: 'perPage', in: 'query', schema: new OA\Schema(type: 'integer', minimum: 1, maximum: 200)),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Страница счетов-фактур'),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function index(ServerRequestInterface $request): ResponseInterface
    {
        $query = $request->getQueryParams();

        $result = $this->validator->validate($query, [
            ...PaginationParams::rules(),
            'kind' => [new In(self::KIND_LIST, skipOnEmpty: true)],
            'status' => [new In(self::STATUS_LIST, skipOnEmpty: true)],
            'counterpartyId' => [new Integer(min: 1, skipOnEmpty: true)],
            'from' => [new Date(format: 'php:Y-m-d', skipOnEmpty: true)],
            'to' => [new Date(format: 'php:Y-m-d', skipOnEmpty: true)],
            'includeDeleted' => [new In(['true', 'false', '1', '0'], skipOnEmpty: true)],
        ]);

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        $from = isset($query['from']) ? new DateTimeImmutable((string) $query['from']) : null;
        $to = isset($query['to']) ? new DateTimeImmutable((string) $query['to']) : null;
        if ($from !== null && $to !== null && $from > $to) {
            return $this->responseFactory->fail('Invalid period.', httpCode: Status::UNPROCESSABLE_ENTITY);
        }

        $invoices = $this->service->findPage(
            PaginationParams::fromQuery($query),
            isset($query['kind']) ? (string) $query['kind'] : null,
            isset($query['status']) ? (string) $query['status'] : null,
            isset($query['counterpartyId']) ? (int) $query['counterpartyId'] : null,
            $from,
            $to,
            ($query['includeDeleted'] ?? '') === 'true' || ($query['includeDeleted'] ?? '') === '1',
        );

        return $this->responseFactory->paginated(
            $invoices,
            new VatInvoicePresenter($this->counterpartyRepository),
        );
    }

    #[OA\Post(
        path: '/vat-invoices',
        summary: 'Создать счёт-фактуру',
        tags: ['Vat'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['number', 'counterpartyId', 'kind', 'netAmount', 'vatRate'],
                properties: [
                    new OA\Property(property: 'number', type: 'string', maxLength: 64),
                    new OA\Property(property: 'counterpartyId', type: 'integer', minimum: 1),
                    new OA\Property(property: 'kind', type: 'string', enum: ['sale', 'purchase']),
                    new OA\Property(property: 'issuedAt', type: 'string', format: 'date', description: 'Дата выставления, по умолчанию сегодня'),
                    new OA\Property(property: 'netAmount', allOf: [new OA\Schema(ref: '#/components/schemas/MoneyMinor')], minimum: 0, description: 'Сумма без НДС, копейки'),
                    new OA\Property(property: 'vatRate', type: 'integer', minimum: 0, maximum: 100, description: 'Ставка НДС, %'),
                    new OA\Property(property: 'vatAmount', type: 'integer', minimum: 0, nullable: true, description: 'Сумма НДС (вычисляется, если передана — проверяется)'),
                    new OA\Property(property: 'grossAmount', allOf: [new OA\Schema(ref: '#/components/schemas/MoneyMinor')], minimum: 0, nullable: true, description: 'Итог с НДС (вычисляется, если передана — проверяется)'),
                    new OA\Property(property: 'contractId', type: 'integer', minimum: 1, nullable: true),
                    new OA\Property(property: 'invoiceId', type: 'integer', minimum: 1, nullable: true),
                ],
                type: 'object',
            ),
        ),
        responses: [
            new OA\Response(response: 201, description: 'Счёт-фактура создана'),
            new OA\Response(response: 404, description: 'Контрагент/договор/счёт не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 409, description: 'Дубликат номера', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function create(ServerRequestInterface $request): ResponseInterface
    {
        $body = $request->getParsedBody();
        /** @var array<string, mixed> $data */
        $data = is_array($body) ? $body : [];

        $check = $this->validator->validate($data, [
            'number' => [new Required(), new StringValue(), new Length(min: 1, max: 64)],
            'counterpartyId' => [new Required(), new Integer(min: 1)],
            'kind' => [new Required(), new In(self::KIND_LIST)],
            'issuedAt' => [new Date(format: 'php:Y-m-d', skipOnEmpty: true)],
            'netAmount' => [new Required(), new Integer(min: 0)],
            'vatRate' => [new Required(), new Integer(min: 0, max: 100)],
            'vatAmount' => [new Integer(min: 0, skipOnEmpty: true)],
            'grossAmount' => [new Integer(min: 0, skipOnEmpty: true)],
            'contractId' => [new Integer(min: 1, skipOnEmpty: true)],
            'invoiceId' => [new Integer(min: 1, skipOnEmpty: true)],
        ]);
        if (!$check->isValid()) {
            return $this->responseFactory->failValidation($check);
        }

        $counterpartyId = (int) $data['counterpartyId'];
        if ($this->counterpartyRepository->findById($counterpartyId) === null) {
            return $this->responseFactory->notFound('Counterparty not found.');
        }

        $contractId = $this->optionalId($data, 'contractId');
        if ($contractId !== null && $this->contractService->findById($contractId) === null) {
            return $this->responseFactory->notFound('Contract not found.');
        }

        $invoiceId = $this->optionalId($data, 'invoiceId');
        if ($invoiceId !== null && $this->invoiceService->findById($invoiceId) === null) {
            return $this->responseFactory->notFound('Invoice not found.');
        }

        $issuedAt = isset($data['issuedAt']) && $data['issuedAt'] !== ''
            ? new DateTimeImmutable((string) $data['issuedAt'])
            : new DateTimeImmutable('today');

        try {
            $invoice = $this->service->create(
                (string) $data['number'],
                $counterpartyId,
                (string) $data['kind'],
                $issuedAt,
                (int) $data['netAmount'],
                (int) $data['vatRate'],
                $contractId,
                $invoiceId,
                isset($data['vatAmount']) ? (int) $data['vatAmount'] : null,
                isset($data['grossAmount']) ? (int) $data['grossAmount'] : null,
            );
        } catch (VatInvoiceNumberAlreadyExistsException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::CONFLICT);
        } catch (VatInvoiceInvalidAmountsException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        }

        return $this->responseFactory
            ->success($invoice, new VatInvoicePresenter($this->counterpartyRepository))
            ->withStatus(Status::CREATED);
    }

    #[OA\Get(
        path: '/vat-invoices/{id}',
        summary: 'Детали счёта-фактуры',
        tags: ['Vat'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Счёт-фактура'),
            new OA\Response(response: 404, description: 'Не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function view(#[RouteArgument] int $id): ResponseInterface
    {
        $invoice = $this->service->findById($id);

        if ($invoice === null) {
            return $this->responseFactory->notFound('Vat invoice not found.');
        }

        return $this->responseFactory->success(
            $invoice,
            new VatInvoicePresenter($this->counterpartyRepository),
        );
    }

    #[OA\Patch(
        path: '/vat-invoices/{id}',
        summary: 'Изменить счёт-фактуру',
        tags: ['Vat'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: 'number', type: 'string', maxLength: 64, nullable: true),
                    new OA\Property(property: 'counterpartyId', type: 'integer', minimum: 1, nullable: true),
                    new OA\Property(property: 'kind', type: 'string', enum: ['sale', 'purchase'], nullable: true),
                    new OA\Property(property: 'issuedAt', type: 'string', format: 'date', nullable: true),
                    new OA\Property(property: 'netAmount', allOf: [new OA\Schema(ref: '#/components/schemas/MoneyMinor')], minimum: 0, nullable: true),
                    new OA\Property(property: 'vatRate', type: 'integer', minimum: 0, maximum: 100, nullable: true),
                    new OA\Property(property: 'vatAmount', type: 'integer', minimum: 0, nullable: true),
                    new OA\Property(property: 'grossAmount', allOf: [new OA\Schema(ref: '#/components/schemas/MoneyMinor')], minimum: 0, nullable: true),
                    new OA\Property(property: 'contractId', type: 'integer', minimum: 1, nullable: true),
                    new OA\Property(property: 'invoiceId', type: 'integer', minimum: 1, nullable: true),
                ],
                type: 'object',
            ),
        ),
        responses: [
            new OA\Response(response: 200, description: 'Счёт-фактура обновлена'),
            new OA\Response(response: 404, description: 'Контрагент/договор/счёт не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 409, description: 'Дубликат номера или запрещённый статус', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибка валидации или несогласованные суммы', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function update(#[RouteArgument] int $id, ServerRequestInterface $request): ResponseInterface
    {
        $body = $request->getParsedBody();
        /** @var array<string, mixed> $data */
        $data = is_array($body) ? $body : [];

        $check = $this->validator->validate($data, [
            'number' => [new StringValue(skipOnEmpty: true), new Length(min: 1, max: 64, skipOnEmpty: true)],
            'counterpartyId' => [new Integer(min: 1, skipOnEmpty: true)],
            'kind' => [new In(self::KIND_LIST, skipOnEmpty: true)],
            'issuedAt' => [new Date(format: 'php:Y-m-d', skipOnEmpty: true)],
            'netAmount' => [new Integer(min: 0, skipOnEmpty: true)],
            'vatRate' => [new Integer(min: 0, max: 100, skipOnEmpty: true)],
            'vatAmount' => [new Integer(min: 0, skipOnEmpty: true)],
            'grossAmount' => [new Integer(min: 0, skipOnEmpty: true)],
            'contractId' => [new Integer(min: 1, skipOnEmpty: true)],
            'invoiceId' => [new Integer(min: 1, skipOnEmpty: true)],
        ]);
        if (!$check->isValid()) {
            return $this->responseFactory->failValidation($check);
        }

        $counterpartyId = $this->optionalId($data, 'counterpartyId');
        if ($counterpartyId !== null && $this->counterpartyRepository->findById($counterpartyId) === null) {
            return $this->responseFactory->notFound('Counterparty not found.');
        }

        $contractId = $this->optionalId($data, 'contractId');
        if ($contractId !== null && $this->contractService->findById($contractId) === null) {
            return $this->responseFactory->notFound('Contract not found.');
        }

        $invoiceId = $this->optionalId($data, 'invoiceId');
        if ($invoiceId !== null && $this->invoiceService->findById($invoiceId) === null) {
            return $this->responseFactory->notFound('Invoice not found.');
        }

        try {
            $invoice = $this->service->update($id, $data);
        } catch (VatInvoiceNotFoundException) {
            return $this->responseFactory->notFound('Vat invoice not found.');
        } catch (VatInvoiceNumberAlreadyExistsException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::CONFLICT);
        } catch (VatInvoiceInvalidTransitionException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::CONFLICT);
        } catch (VatInvoiceInvalidAmountsException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        }

        return $this->responseFactory->success(
            $invoice,
            new VatInvoicePresenter($this->counterpartyRepository),
        );
    }

    #[OA\Post(
        path: '/vat-invoices/{id}/issue',
        summary: 'Выпустить счёт-фактуру (draft → issued)',
        tags: ['Vat'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Счёт-фактура выпущена'),
            new OA\Response(response: 404, description: 'Не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 409, description: 'Статус не позволяет выпуск', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function issue(#[RouteArgument] int $id): ResponseInterface
    {
        try {
            $invoice = $this->service->issue($id);
        } catch (VatInvoiceNotFoundException) {
            return $this->responseFactory->notFound('Vat invoice not found.');
        } catch (VatInvoiceInvalidTransitionException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::CONFLICT);
        }

        return $this->responseFactory->success(
            $invoice,
            new VatInvoicePresenter($this->counterpartyRepository),
        );
    }

    #[OA\Post(
        path: '/vat-invoices/{id}/cancel',
        summary: 'Отменить счёт-фактуру',
        tags: ['Vat'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Счёт-фактура отменена'),
            new OA\Response(response: 404, description: 'Не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 409, description: 'Статус не позволяет отмену', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function cancel(#[RouteArgument] int $id): ResponseInterface
    {
        try {
            $invoice = $this->service->cancel($id);
        } catch (VatInvoiceNotFoundException) {
            return $this->responseFactory->notFound('Vat invoice not found.');
        } catch (VatInvoiceInvalidTransitionException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::CONFLICT);
        }

        return $this->responseFactory->success(
            $invoice,
            new VatInvoicePresenter($this->counterpartyRepository),
        );
    }

    #[OA\Post(
        path: '/vat-invoices/{id}/pay',
        summary: 'Отметить счёт-фактуру оплаченной (issued → paid)',
        tags: ['Vat'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Счёт-фактура оплачена'),
            new OA\Response(response: 404, description: 'Не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 409, description: 'Статус не позволяет оплату', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function pay(#[RouteArgument] int $id): ResponseInterface
    {
        try {
            $invoice = $this->service->pay($id);
        } catch (VatInvoiceNotFoundException) {
            return $this->responseFactory->notFound('Vat invoice not found.');
        } catch (VatInvoiceInvalidTransitionException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::CONFLICT);
        }

        return $this->responseFactory->success(
            $invoice,
            new VatInvoicePresenter($this->counterpartyRepository),
        );
    }

    #[OA\Delete(
        path: '/vat-invoices/{id}',
        summary: 'Удалить счёт-фактуру',
        tags: ['Vat'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Счёт-фактура удалена (soft delete)'),
            new OA\Response(response: 404, description: 'Не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function delete(#[RouteArgument] int $id): ResponseInterface
    {
        try {
            $this->service->delete($id);
        } catch (VatInvoiceNotFoundException) {
            return $this->responseFactory->notFound('Vat invoice not found.');
        }

        return $this->responseFactory->success(['deleted' => true]);
    }

    #[OA\Get(
        path: '/vat-invoices/{id}/pdf',
        summary: 'Скачать счёт-фактуру в PDF',
        tags: ['Vat'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'PDF-документ', content: new OA\MediaType(mediaType: 'application/pdf')),
            new OA\Response(response: 404, description: 'Счёт-фактура не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function pdf(#[RouteArgument] int $id, ServerRequestInterface $request): ResponseInterface
    {
        $invoice = $this->service->findById($id);

        if ($invoice === null) {
            return $this->responseFactory->notFound('Vat invoice not found.');
        }

        $counterparty = $this->counterpartyRepository->findById($invoice->getCounterpartyId());

        try {
            $contents = $this->pdfGenerator->vatInvoice(
                $invoice,
                $counterparty?->getName(),
                PdfTemplateRequest::templateId($request),
            );
        } catch (DocumentTemplateResolutionException $exception) {
            return $this->pdfTemplateErrors->respond($exception);
        }

        $response = $this->psrResponseFactory->createResponse(Status::OK);
        $response->getBody()->write($contents);

        return $response
            ->withHeader('Content-Type', 'application/pdf')
            ->withHeader('Content-Disposition', 'attachment; filename="vat_invoice_' . $invoice->getNumber() . '.pdf"');
    }

    #[OA\Post(
        path: '/vat-invoices/{id}/restore',
        summary: 'Восстановить удалённый счёт-фактуру',
        tags: ['Vat'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Счёт-фактура восстановлена'),
            new OA\Response(response: 404, description: 'Не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function restore(#[RouteArgument] int $id): ResponseInterface
    {
        try {
            $this->service->restore($id);
        } catch (VatInvoiceNotFoundException) {
            return $this->responseFactory->notFound('Vat invoice not found.');
        }

        return $this->responseFactory->success(['restored' => true]);
    }

    /**
     * @param array<string, mixed> $data
     */
    private function optionalId(array $data, string $key): ?int
    {
        $value = $data[$key] ?? null;

        if (!is_numeric($value)) {
            return null;
        }

        return (int) $value;
    }
}
