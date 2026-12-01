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

namespace App\Module\CrmAutomation\Api\Controller;

use App\Api\Shared\ResponseFactory;
use App\Module\CrmAutomation\Api\Presenter\CrmAutomationSecretMasker;
use App\Module\CrmAutomation\Domain\Entity\CrmAutomationDraft;
use App\Module\CrmAutomation\Domain\Repository\CrmAutomationDraftRepositoryInterface;
use App\Module\LegalEntity\Domain\Exception\LegalEntityNotFoundException;
use App\Module\LegalEntity\Domain\Repository\LegalEntityRepositoryInterface;
use App\Shared\CurrentUser\CurrentUserIdHolder;
use LogicException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Http\Status;
use Yiisoft\Validator\Rule\Integer;
use Yiisoft\Validator\ValidatorInterface;

use function array_key_exists;
use function is_array;

/**
 * Автосохранение черновика правила в конструкторе.
 *
 * У пользователя один черновик; `PUT` перезаписывает payload и `updated_at`.
 * TTL 30 дней чистит команда `crm-automation:purge`.
 */
final readonly class CrmAutomationDraftController
{
    public function __construct(
        private CrmAutomationDraftRepositoryInterface $draftRepository,
        private LegalEntityRepositoryInterface $legalEntityRepository,
        private CurrentUserIdHolder $currentUser,
        private ResponseFactory $responseFactory,
        private ValidatorInterface $validator,
    ) {}

    public function view(): ResponseInterface
    {
        $draft = $this->draftRepository->findByUserId($this->currentUserId());

        return $this->responseFactory->success($this->present($draft));
    }

    public function save(ServerRequestInterface $request): ResponseInterface
    {
        $data = $this->body($request);

        $result = $this->validator->validate($data, [
            'legalEntityId' => [new Integer(min: 1, skipOnEmpty: true)],
        ]);

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        if (!array_key_exists('payload', $data) || !is_array($data['payload'])) {
            return $this->responseFactory->fail(
                'Field "payload" must be a JSON object.',
                httpCode: Status::UNPROCESSABLE_ENTITY,
            );
        }

        $legalEntityId = isset($data['legalEntityId']) ? (int) $data['legalEntityId'] : null;
        if ($legalEntityId !== null && $this->legalEntityRepository->findById($legalEntityId) === null) {
            return $this->responseFactory->notFound(LegalEntityNotFoundException::forId($legalEntityId)->getMessage());
        }

        $userId = $this->currentUserId();
        $draft = $this->draftRepository->findByUserId($userId);

        if ($draft === null) {
            $draft = new CrmAutomationDraft($userId, $legalEntityId, $data['payload']);
        } else {
            $draft->update($legalEntityId, $data['payload']);
        }

        $this->draftRepository->save($draft);

        return $this->responseFactory->success($this->present($draft));
    }

    public function delete(): ResponseInterface
    {
        $draft = $this->draftRepository->findByUserId($this->currentUserId());
        if ($draft !== null) {
            $this->draftRepository->delete($draft);
        }

        return $this->responseFactory->success(['deleted' => true]);
    }

    /**
     * @return array{id: int|null, payload: array<array-key, mixed>, legalEntityId: int|null, updatedAt: string|null}
     */
    private function present(?CrmAutomationDraft $draft): array
    {
        return [
            'id' => $draft?->getId(),
            'payload' => CrmAutomationSecretMasker::maskPayload($draft?->getPayload() ?? []),
            'legalEntityId' => $draft?->getLegalEntityId(),
            'updatedAt' => $draft?->getUpdatedAt()->format(DATE_ATOM),
        ];
    }

    private function currentUserId(): int
    {
        $userId = $this->currentUser->get();
        if ($userId === null) {
            throw new LogicException('Authenticated user is required to save automation drafts.');
        }

        return $userId;
    }

    /**
     * @return array<array-key, mixed>
     */
    private function body(ServerRequestInterface $request): array
    {
        $body = $request->getParsedBody();

        return is_array($body) ? $body : [];
    }
}
