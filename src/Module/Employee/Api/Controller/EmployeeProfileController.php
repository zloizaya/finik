<?php

declare(strict_types=1);

namespace App\Module\Employee\Api\Controller;

use App\Api\Shared\ResponseFactory;
use App\Module\Employee\Domain\Exception\EmployeeProfileItemNotFoundException;
use App\Module\Employee\Domain\Service\EmployeeProfileServiceInterface;
use App\Module\Payroll\Domain\Exception\EmployeeNotFoundException;
use App\Shared\CurrentUser\CurrentUserIdHolder;
use InvalidArgumentException;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Http\Status;
use Yiisoft\Router\HydratorAttribute\RouteArgument;

use function is_array;

/** Образование, сертификаты, воинский учёт, согласия и контакты сотрудника. */
final readonly class EmployeeProfileController
{
    public function __construct(
        private EmployeeProfileServiceInterface $service,
        private CurrentUserIdHolder $currentUser,
        private ResponseFactory $responseFactory,
    ) {
    }

    #[OA\Get(path: '/employees/{id}/education', summary: 'Образование сотрудника', tags: ['Employee Profile'], responses: [
        new OA\Response(response: 200, description: 'Список'),
        new OA\Response(response: 401, description: 'Не авторизован'),
        new OA\Response(response: 403, description: 'Нет доступа'),
        new OA\Response(response: 404, description: 'Сотрудник не найден'),
    ])]
    public function education(#[RouteArgument] int $id): ResponseInterface { return $this->run(fn () => $this->service->findEducation($id)); }

    #[OA\Post(path: '/employees/{id}/education', summary: 'Добавить образование', tags: ['Employee Profile'], responses: [
        new OA\Response(response: 201, description: 'Создано'),
        new OA\Response(response: 401, description: 'Не авторизован'),
        new OA\Response(response: 403, description: 'Нет доступа'),
        new OA\Response(response: 404, description: 'Не найдено'),
        new OA\Response(response: 422, description: 'Ошибка валидации'),
    ])]
    public function createEducation(ServerRequestInterface $request, #[RouteArgument] int $id): ResponseInterface
    {
        return $this->run(fn () => $this->service->createEducation($id, $this->body($request), $this->currentUser->get()), Status::CREATED);
    }

    #[OA\Patch(path: '/employees/{id}/education/{itemId}', summary: 'Изменить образование', tags: ['Employee Profile'], responses: [
        new OA\Response(response: 200, description: 'Изменено'),
        new OA\Response(response: 401, description: 'Не авторизован'),
        new OA\Response(response: 403, description: 'Нет доступа'),
        new OA\Response(response: 404, description: 'Не найдено'),
        new OA\Response(response: 422, description: 'Ошибка валидации'),
    ])]
    public function updateEducation(ServerRequestInterface $request, #[RouteArgument] int $id, #[RouteArgument] int $itemId): ResponseInterface
    {
        return $this->run(fn () => $this->service->updateEducation($id, $itemId, $this->body($request), $this->currentUser->get()));
    }

    #[OA\Delete(path: '/employees/{id}/education/{itemId}', summary: 'Удалить образование', tags: ['Employee Profile'], responses: [
        new OA\Response(response: 200, description: 'Удалено'),
        new OA\Response(response: 404, description: 'Не найдено'),
    ])]
    public function deleteEducation(#[RouteArgument] int $id, #[RouteArgument] int $itemId): ResponseInterface
    {
        return $this->run(function () use ($id, $itemId): array {
            $this->service->deleteEducation($id, $itemId, $this->currentUser->get());
            return ['deleted' => true];
        });
    }

    #[OA\Get(path: '/employees/{id}/certifications', summary: 'Сертификаты сотрудника', tags: ['Employee Profile'], responses: [
        new OA\Response(response: 200, description: 'Список'),
        new OA\Response(response: 404, description: 'Сотрудник не найден'),
    ])]
    public function certifications(#[RouteArgument] int $id): ResponseInterface { return $this->run(fn () => $this->service->findCertifications($id)); }

    #[OA\Post(path: '/employees/{id}/certifications', summary: 'Добавить сертификат', tags: ['Employee Profile'], responses: [
        new OA\Response(response: 201, description: 'Создано'),
        new OA\Response(response: 404, description: 'Не найдено'),
        new OA\Response(response: 422, description: 'Ошибка валидации'),
    ])]
    public function createCertification(ServerRequestInterface $request, #[RouteArgument] int $id): ResponseInterface
    {
        return $this->run(fn () => $this->service->createCertification($id, $this->body($request), $this->currentUser->get()), Status::CREATED);
    }

    #[OA\Patch(path: '/employees/{id}/certifications/{itemId}', summary: 'Изменить сертификат', tags: ['Employee Profile'], responses: [
        new OA\Response(response: 200, description: 'Изменено'),
        new OA\Response(response: 404, description: 'Не найдено'),
        new OA\Response(response: 422, description: 'Ошибка валидации'),
    ])]
    public function updateCertification(ServerRequestInterface $request, #[RouteArgument] int $id, #[RouteArgument] int $itemId): ResponseInterface
    {
        return $this->run(fn () => $this->service->updateCertification($id, $itemId, $this->body($request), $this->currentUser->get()));
    }

    #[OA\Delete(path: '/employees/{id}/certifications/{itemId}', summary: 'Удалить сертификат', tags: ['Employee Profile'], responses: [
        new OA\Response(response: 200, description: 'Удалено'),
        new OA\Response(response: 404, description: 'Не найдено'),
    ])]
    public function deleteCertification(#[RouteArgument] int $id, #[RouteArgument] int $itemId): ResponseInterface
    {
        return $this->run(function () use ($id, $itemId): array {
            $this->service->deleteCertification($id, $itemId, $this->currentUser->get());
            return ['deleted' => true];
        });
    }

    #[OA\Get(path: '/employees/{id}/military', summary: 'Воинский учёт сотрудника', tags: ['Employee Profile'], responses: [
        new OA\Response(response: 200, description: 'Данные или null'),
        new OA\Response(response: 404, description: 'Сотрудник не найден'),
    ])]
    public function military(#[RouteArgument] int $id): ResponseInterface { return $this->run(fn () => $this->service->findMilitary($id)); }

    #[OA\Put(path: '/employees/{id}/military', summary: 'Сохранить воинский учёт (upsert)', tags: ['Employee Profile'], responses: [
        new OA\Response(response: 200, description: 'Сохранено'),
        new OA\Response(response: 404, description: 'Не найдено'),
        new OA\Response(response: 422, description: 'Ошибка валидации'),
    ])]
    public function saveMilitary(ServerRequestInterface $request, #[RouteArgument] int $id): ResponseInterface
    {
        return $this->run(fn () => $this->service->saveMilitary($id, $this->body($request), $this->currentUser->get()));
    }

    #[OA\Delete(path: '/employees/{id}/military', summary: 'Удалить воинский учёт', tags: ['Employee Profile'], responses: [
        new OA\Response(response: 200, description: 'Удалено'),
        new OA\Response(response: 404, description: 'Не найдено'),
    ])]
    public function deleteMilitary(#[RouteArgument] int $id): ResponseInterface
    {
        return $this->run(function () use ($id): array {
            $this->service->deleteMilitary($id, $this->currentUser->get());
            return ['deleted' => true];
        });
    }

    #[OA\Get(path: '/employees/{id}/consents', summary: 'Согласия сотрудника', tags: ['Employee Profile'], responses: [
        new OA\Response(response: 200, description: 'Список'),
        new OA\Response(response: 404, description: 'Сотрудник не найден'),
    ])]
    public function consents(#[RouteArgument] int $id): ResponseInterface { return $this->run(fn () => $this->service->findConsents($id)); }

    #[OA\Post(path: '/employees/{id}/consents', summary: 'Добавить согласие', tags: ['Employee Profile'], responses: [
        new OA\Response(response: 201, description: 'Создано'),
        new OA\Response(response: 404, description: 'Не найдено'),
        new OA\Response(response: 422, description: 'Ошибка валидации'),
    ])]
    public function createConsent(ServerRequestInterface $request, #[RouteArgument] int $id): ResponseInterface
    {
        return $this->run(fn () => $this->service->createConsent($id, $this->body($request), $this->currentUser->get()), Status::CREATED);
    }

    #[OA\Patch(path: '/employees/{id}/consents/{itemId}', summary: 'Изменить согласие', tags: ['Employee Profile'], responses: [
        new OA\Response(response: 200, description: 'Изменено'),
        new OA\Response(response: 404, description: 'Не найдено'),
        new OA\Response(response: 422, description: 'Ошибка валидации'),
    ])]
    public function updateConsent(ServerRequestInterface $request, #[RouteArgument] int $id, #[RouteArgument] int $itemId): ResponseInterface
    {
        return $this->run(fn () => $this->service->updateConsent($id, $itemId, $this->body($request), $this->currentUser->get()));
    }

    #[OA\Post(path: '/employees/{id}/consents/{itemId}/revoke', summary: 'Отозвать согласие (без удаления)', tags: ['Employee Profile'], responses: [
        new OA\Response(response: 200, description: 'Отозвано'),
        new OA\Response(response: 404, description: 'Не найдено'),
    ])]
    public function revokeConsent(#[RouteArgument] int $id, #[RouteArgument] int $itemId): ResponseInterface
    {
        return $this->run(fn () => $this->service->revokeConsent($id, $itemId, $this->currentUser->get()));
    }

    #[OA\Delete(path: '/employees/{id}/consents/{itemId}', summary: 'Удалить согласие', tags: ['Employee Profile'], responses: [
        new OA\Response(response: 200, description: 'Удалено'),
        new OA\Response(response: 404, description: 'Не найдено'),
    ])]
    public function deleteConsent(#[RouteArgument] int $id, #[RouteArgument] int $itemId): ResponseInterface
    {
        return $this->run(function () use ($id, $itemId): array {
            $this->service->deleteConsent($id, $itemId, $this->currentUser->get());
            return ['deleted' => true];
        });
    }

    #[OA\Get(path: '/employees/{id}/contacts', summary: 'Контакты сотрудника', tags: ['Employee Profile'], responses: [
        new OA\Response(response: 200, description: 'Список'),
        new OA\Response(response: 404, description: 'Сотрудник не найден'),
    ])]
    public function contacts(#[RouteArgument] int $id): ResponseInterface { return $this->run(fn () => $this->service->findContacts($id)); }

    #[OA\Post(path: '/employees/{id}/contacts', summary: 'Добавить контакт', tags: ['Employee Profile'], responses: [
        new OA\Response(response: 201, description: 'Создано'),
        new OA\Response(response: 404, description: 'Не найдено'),
        new OA\Response(response: 422, description: 'Ошибка валидации'),
    ])]
    public function createContact(ServerRequestInterface $request, #[RouteArgument] int $id): ResponseInterface
    {
        return $this->run(fn () => $this->service->createContact($id, $this->body($request), $this->currentUser->get()), Status::CREATED);
    }

    #[OA\Patch(path: '/employees/{id}/contacts/{itemId}', summary: 'Изменить контакт', tags: ['Employee Profile'], responses: [
        new OA\Response(response: 200, description: 'Изменено'),
        new OA\Response(response: 404, description: 'Не найдено'),
        new OA\Response(response: 422, description: 'Ошибка валидации'),
    ])]
    public function updateContact(ServerRequestInterface $request, #[RouteArgument] int $id, #[RouteArgument] int $itemId): ResponseInterface
    {
        return $this->run(fn () => $this->service->updateContact($id, $itemId, $this->body($request), $this->currentUser->get()));
    }

    #[OA\Delete(path: '/employees/{id}/contacts/{itemId}', summary: 'Удалить контакт', tags: ['Employee Profile'], responses: [
        new OA\Response(response: 200, description: 'Удалено'),
        new OA\Response(response: 404, description: 'Не найдено'),
    ])]
    public function deleteContact(#[RouteArgument] int $id, #[RouteArgument] int $itemId): ResponseInterface
    {
        return $this->run(function () use ($id, $itemId): array {
            $this->service->deleteContact($id, $itemId, $this->currentUser->get());
            return ['deleted' => true];
        });
    }

    /** @return array<string, mixed> */
    private function body(ServerRequestInterface $request): array
    {
        $body = $request->getParsedBody();

        return is_array($body) ? $body : [];
    }

    /** @param callable(): mixed $callback */
    private function run(callable $callback, int $status = Status::OK): ResponseInterface
    {
        try {
            $result = $callback();
        } catch (EmployeeNotFoundException | EmployeeProfileItemNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        } catch (InvalidArgumentException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        }

        $response = $this->responseFactory->success($result);
        return $status === Status::OK ? $response : $response->withStatus($status);
    }
}
