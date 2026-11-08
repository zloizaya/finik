<?php

declare(strict_types=1);

namespace App\Module\Tax\Api\Controller;

use App\Api\Shared\ResponseFactory;
use App\Module\Tax\Domain\Entity\TaxCalendarRule;
use App\Module\Tax\Domain\Exception\TaxObligationNotFoundException;
use App\Module\Tax\Domain\Service\TaxCalendarServiceInterface;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Http\Status;
use Yiisoft\Router\HydratorAttribute\RouteArgument;
use Yiisoft\Validator\Rule\BooleanValue;
use Yiisoft\Validator\Rule\In;
use Yiisoft\Validator\Rule\Integer;
use Yiisoft\Validator\ValidatorInterface;

use function is_array;

final readonly class TaxCalendarController
{
    public function __construct(
        private TaxCalendarServiceInterface $service,
        private ValidatorInterface $validator,
        private ResponseFactory $responseFactory,
    ) {
    }

    #[OA\Get(path: '/tax/calendar', summary: 'Налоговый календарь', tags: ['Tax'], responses: [new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse'))])]
    public function index(ServerRequestInterface $request): ResponseInterface
    {
        $query = $request->getQueryParams();
        $result = $this->validator->validate($query, [
            'year' => [new Integer(min: 2000, max: 2100, skipOnEmpty: true)],
            'status' => [new In(['planned', 'paid', 'overdue', 'cancelled'], skipOnEmpty: true)],
            'upcoming' => [new BooleanValue(skipOnEmpty: true)],
        ]);
        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }
        $year = (int) ($query['year'] ?? date('Y'));
        if (($query['upcoming'] ?? false) === true || ($query['upcoming'] ?? null) === '1') {
            $items = $this->service->upcoming(30);

            return $this->responseFactory->success([
                'year' => $year,
                'dueDates' => [],
                'obligations' => array_map(static fn ($item): array => [
                    'id' => $item->getId(),
                    'kind' => $item->getKind()->value,
                    'dueDate' => $item->getDueDate()->format('Y-m-d'),
                    'amount' => $item->getAmount(),
                    'status' => $item->getStatus()->value,
                ], $items),
                'total' => count($items),
                'upcoming' => [],
            ]);
        }

        /** @var array<string, mixed> $query */
        return $this->responseFactory->success($this->service->list($year, $query));
    }

    #[OA\Post(path: '/tax/calendar/generate', summary: 'Сгенерировать налоговый календарь на год', tags: ['Tax'], responses: [new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse'))])]
    public function generate(ServerRequestInterface $request): ResponseInterface
    {
        $data = $request->getParsedBody();
        if ($data !== null && !is_array($data)) {
            return $this->responseFactory->fail('body: Invalid JSON body.');
        }
        $year = (int) (($data['year'] ?? date('Y')));
        $profileId = isset($data['profile_id']) && $data['profile_id'] !== '' ? (int) $data['profile_id'] : null;
        try {
            return $this->responseFactory->success($this->service->generateForYear($year, $profileId))->withStatus(Status::CREATED);
        } catch (TaxObligationNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        }
    }

    #[OA\Get(path: '/tax/calendar/rules', summary: 'Правила налогового календаря', tags: ['Tax'], responses: [new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse'))])]
    public function rules(): ResponseInterface
    {
        return $this->responseFactory->success(array_map(static fn (TaxCalendarRule $rule): array => [
            'id' => $rule->getId(),
            'regime' => $rule->getRegime()->value,
            'kind' => $rule->getKind()->value,
            'periodicity' => $rule->getPeriodicity()->value,
            'dueMonthOffset' => $rule->getDueMonthOffset(),
            'dueDay' => $rule->getDueDay(),
            'isActive' => $rule->isActive(),
            'note' => $rule->getNote(),
        ], $this->service->rules()));
    }

    #[OA\Patch(path: '/tax/calendar/rules/{id}', summary: 'Изменить правило календаря', tags: ['Tax'], responses: [new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse'))])]
    public function updateRule(#[RouteArgument] int $id, ServerRequestInterface $request): ResponseInterface
    {
        $data = $request->getParsedBody();
        if (!is_array($data) || $data === []) {
            return $this->responseFactory->fail('body: Empty or invalid JSON body.');
        }
        $result = $this->validator->validate($data, [
            'due_month_offset' => [new Integer(min: 0, max: 12, skipOnEmpty: true)],
            'due_day' => [new Integer(min: 1, max: 31, skipOnEmpty: true)],
            'is_active' => [new BooleanValue(skipOnEmpty: true)],
        ]);
        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }
        try {
            $rule = $this->service->updateRule($id, $data);

            return $this->responseFactory->success([
                'id' => $rule->getId(),
                'dueMonthOffset' => $rule->getDueMonthOffset(),
                'dueDay' => $rule->getDueDay(),
                'isActive' => $rule->isActive(),
            ]);
        } catch (TaxObligationNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        }
    }
}
