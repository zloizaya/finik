<?php

declare(strict_types=1);

namespace App\Module\Tax\Api\Controller;

use App\Api\Shared\ResponseFactory;
use App\Module\LegalEntity\Domain\Exception\LegalEntityNotFoundException;
use App\Module\Tax\Api\Presenter\TaxProfileListPresenter;
use App\Module\Tax\Domain\Entity\TaxProfile;
use App\Module\Tax\Domain\Exception\TaxProfileConflictException;
use App\Module\Tax\Domain\Exception\TaxProfileNotFoundException;
use App\Module\Tax\Domain\Exception\TaxProfileValidationException;
use App\Module\Tax\Domain\Service\TaxProfileServiceInterface;
use App\Shared\Api\Pagination\PaginationParams;
use App\Shared\Domain\Tax\TaxRegime;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Http\Status;
use Yiisoft\Router\HydratorAttribute\RouteArgument;
use Yiisoft\Validator\Rule\In;
use Yiisoft\Validator\Rule\Integer;
use Yiisoft\Validator\ValidatorInterface;

use function array_key_exists;
use function is_array;
use function is_scalar;
use function trim;

final readonly class TaxProfileController
{
    public function __construct(
        private TaxProfileServiceInterface $service,
        private ResponseFactory $responseFactory,
        private ValidatorInterface $validator,
    ) {
    }

    #[OA\Get(path: '/tax/profiles', summary: 'Список налоговых профилей', tags: ['Tax'], responses: [new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(ref: '#/components/schemas/PaginatedResponse'))])]
    public function index(ServerRequestInterface $request): ResponseInterface
    {
        $query = $request->getQueryParams();
        $result = $this->validator->validate($query, [
            ...PaginationParams::rules(),
            'regime' => [new In(TaxRegime::values(), skipOnEmpty: true)],
            'status' => [new In(['all', 'active', 'inactive', 'archived'], skipOnEmpty: true)],
            'legalEntityId' => [new Integer(min: 1, skipOnEmpty: true)],
            'sort' => [new In(['name', 'regime', 'createdAt'], skipOnEmpty: true)],
            'order' => [new In(['asc', 'desc'], skipOnEmpty: true)],
        ]);
        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        $search = isset($query['search']) && is_scalar($query['search']) ? trim((string) $query['search']) : '';
        $regime = isset($query['regime']) && is_string($query['regime']) && $query['regime'] !== '' ? $query['regime'] : null;
        $status = isset($query['status']) && is_string($query['status']) && $query['status'] !== '' && $query['status'] !== 'all'
            ? $query['status']
            : null;
        $legalEntityId = isset($query['legalEntityId']) && $query['legalEntityId'] !== '' ? (int) $query['legalEntityId'] : null;
        $sort = isset($query['sort']) && is_string($query['sort']) && $query['sort'] !== '' ? $query['sort'] : 'name';
        $order = isset($query['order']) && is_string($query['order']) && $query['order'] !== '' ? $query['order'] : 'asc';

        $page = $this->service->list(
            PaginationParams::fromQuery($query),
            $search,
            $regime,
            $status,
            $legalEntityId,
            $sort,
            $order,
        );

        return $this->responseFactory->paginated($page, new TaxProfileListPresenter());
    }

    #[OA\Get(path: '/tax/profiles/{id}', summary: 'Налоговый профиль', tags: ['Tax'], responses: [new OA\Response(response: 200, description: 'OK')])]
    public function view(#[RouteArgument] int $id): ResponseInterface
    {
        try {
            return $this->responseFactory->success($this->present($this->service->findById($id)));
        } catch (TaxProfileNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        }
    }

    #[OA\Post(path: '/tax/profiles', summary: 'Создать налоговый профиль', tags: ['Tax'], responses: [new OA\Response(response: 201, description: 'Создан')])]
    public function create(ServerRequestInterface $request): ResponseInterface
    {
        $data = $request->getParsedBody();
        if ($data !== null && !is_array($data)) {
            return $this->responseFactory->fail('body: Invalid JSON body.', httpCode: Status::UNPROCESSABLE_ENTITY);
        }
        try {
            $profile = $this->service->create(is_array($data) ? $data : []);

            return $this->responseFactory->success($this->present($profile))->withStatus(Status::CREATED);
        } catch (LegalEntityNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        } catch (TaxProfileValidationException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        } catch (TaxProfileConflictException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::CONFLICT);
        }
    }

    #[OA\Patch(path: '/tax/profiles/{id}', summary: 'Изменить налоговый профиль', tags: ['Tax'], responses: [new OA\Response(response: 200, description: 'OK')])]
    public function update(#[RouteArgument] int $id, ServerRequestInterface $request): ResponseInterface
    {
        $data = $request->getParsedBody();
        if (!is_array($data) || $data === []) {
            return $this->responseFactory->fail('body: Empty or invalid JSON body.', httpCode: Status::UNPROCESSABLE_ENTITY);
        }
        try {
            return $this->responseFactory->success($this->present($this->service->update($id, $data)));
        } catch (TaxProfileNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        } catch (LegalEntityNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        } catch (TaxProfileValidationException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        } catch (TaxProfileConflictException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::CONFLICT);
        }
    }

    #[OA\Post(path: '/tax/profiles/{id}/archive', summary: 'Архивировать налоговый профиль', tags: ['Tax'], responses: [new OA\Response(response: 200, description: 'OK')])]
    public function archive(#[RouteArgument] int $id): ResponseInterface
    {
        try {
            return $this->responseFactory->success($this->present($this->service->archive($id)));
        } catch (TaxProfileNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        }
    }

    #[OA\Post(path: '/tax/profiles/{id}/restore', summary: 'Восстановить налоговый профиль', tags: ['Tax'], responses: [new OA\Response(response: 200, description: 'OK')])]
    public function restore(#[RouteArgument] int $id): ResponseInterface
    {
        try {
            return $this->responseFactory->success($this->present($this->service->restore($id)));
        } catch (TaxProfileNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        }
    }

    #[OA\Delete(path: '/tax/profiles/{id}', summary: 'Удалить налоговый профиль', tags: ['Tax'], responses: [new OA\Response(response: 200, description: 'OK'), new OA\Response(response: 409, description: 'Профиль используется')])]
    public function delete(#[RouteArgument] int $id): ResponseInterface
    {
        try {
            $this->service->delete($id);

            return $this->responseFactory->success(['deleted' => true]);
        } catch (TaxProfileNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        } catch (TaxProfileConflictException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::CONFLICT);
        }
    }

    #[OA\Post(path: '/tax/profiles/{id}/generate-rules', summary: 'Сгенерировать правила календаря по профилю', tags: ['Tax'], responses: [new OA\Response(response: 200, description: 'OK')])]
    public function generateRules(#[RouteArgument] int $id): ResponseInterface
    {
        try {
            return $this->responseFactory->success($this->service->generateRules($id));
        } catch (TaxProfileNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        } catch (TaxProfileConflictException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::CONFLICT);
        }
    }

    /** @return array<string, mixed> */
    private function present(TaxProfile $profile): array
    {
        return [
            'id' => $profile->getId(),
            'name' => $profile->getName(),
            'regime' => $profile->getRegime()->value,
            'rate' => $profile->getRate(),
            'region' => $profile->getRegion(),
            'legalEntityId' => $profile->getLegalEntityId(),
            'isActive' => $profile->isActive(),
            'periodStart' => $profile->getPeriodStart()?->format('Y-m-d'),
            'periodEnd' => $profile->getPeriodEnd()?->format('Y-m-d'),
            'archivedAt' => $profile->getArchivedAt()?->format(DATE_ATOM),
            'note' => $profile->getNote(),
            'createdAt' => $profile->getCreatedAt()->format(DATE_ATOM),
        ];
    }
}
