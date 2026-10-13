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

namespace App\Module\Bank\Api\Controller;

use App\Api\Shared\ResponseFactory;
use App\Module\Bank\Application\Service\BankProviderRegistry;
use App\Module\Bank\Domain\Service\BankProviderInterface;
use App\Module\Bank\Domain\Service\BankSettingField;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;

use function array_map;

/**
 * Справочник банковских провайдеров.
 */
final readonly class BankProviderController
{
    public function __construct(
        private BankProviderRegistry $providerRegistry,
        private ResponseFactory $responseFactory,
    ) {
    }

    #[OA\Get(
        path: '/bank/providers',
        summary: 'Список банковских провайдеров и полей подключения',
        tags: ['Bank'],
        security: [['bearerAuth' => []]],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Список провайдеров',
                content: new OA\JsonContent(
                    type: 'array',
                    items: new OA\Items(
                        type: 'object',
                        properties: [
                            new OA\Property(property: 'code', type: 'string', example: 'sber'),
                            new OA\Property(property: 'displayName', type: 'string'),
                            new OA\Property(
                                property: 'fields',
                                type: 'array',
                                items: new OA\Items(
                                    type: 'object',
                                    properties: [
                                        new OA\Property(property: 'key', type: 'string'),
                                        new OA\Property(property: 'label', type: 'string'),
                                        new OA\Property(property: 'type', type: 'string', enum: ['string', 'password', 'url', 'boolean']),
                                        new OA\Property(property: 'required', type: 'boolean'),
                                        new OA\Property(property: 'secret', type: 'boolean'),
                                        new OA\Property(property: 'placeholder', type: 'string', nullable: true),
                                        new OA\Property(property: 'default', type: 'string', nullable: true),
                                    ],
                                ),
                            ),
                        ],
                    ),
                ),
            ),
        ],
    )]
    public function index(): ResponseInterface
    {
        $providers = array_map(
            static fn (BankProviderInterface $provider): array => [
                'code' => $provider->getCode(),
                'displayName' => $provider->getDisplayName(),
                'fields' => array_map(
                    static fn (BankSettingField $field): array => [
                        'key' => $field->getKey(),
                        'label' => $field->getLabel(),
                        'type' => $field->getType(),
                        'required' => $field->isRequired(),
                        'secret' => $field->isSecret(),
                        'placeholder' => $field->getPlaceholder(),
                        'default' => $field->getDefault(),
                    ],
                    $provider->getSettingFields(),
                ),
            ],
            $this->providerRegistry->all(),
        );

        return $this->responseFactory->success($providers);
    }
}