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

namespace App\Module\PaymentRequest\Application\Service;

use App\Module\PaymentRequest\Domain\Entity\ApprovalRoute;
use App\Module\PaymentRequest\Domain\Exception\ApprovalRouteNotFoundException;
use App\Module\PaymentRequest\Domain\Repository\ApprovalRouteRepositoryInterface;
use App\Module\PaymentRequest\Domain\Service\ApprovalRouteServiceInterface;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;

use function array_key_exists;
use function is_array;

final readonly class ApprovalRouteService implements ApprovalRouteServiceInterface
{
    public function __construct(
        private ApprovalRouteRepositoryInterface $routes,
    ) {
    }

    public function create(string $name, array $condition, array $steps): ApprovalRoute
    {
        $route = new ApprovalRoute($name, $condition, $steps);
        $this->routes->save($route);

        return $route;
    }

    public function findById(int $id): ?ApprovalRoute
    {
        return $this->routes->findById($id);
    }

    public function findPage(PaginationParams $params, ?bool $isActive = null): PaginatedResult
    {
        /** @var PaginatedResult<ApprovalRoute> $page */
        $page = $this->routes->findPage($params, $isActive);

        return $page;
    }

    public function update(int $id, array $changes): ApprovalRoute
    {
        $route = $this->routes->findById($id);
        if ($route === null) {
            throw ApprovalRouteNotFoundException::forId($id);
        }

        if (array_key_exists('name', $changes)) {
            $route->rename((string) $changes['name']);
        }
        if (array_key_exists('condition', $changes)) {
            $route->changeCondition(is_array($changes['condition']) ? $changes['condition'] : []);
        }
        if (array_key_exists('steps', $changes)) {
            $route->changeSteps(is_array($changes['steps']) ? $changes['steps'] : []);
        }
        if (array_key_exists('isActive', $changes)) {
            $route->setActive((bool) $changes['isActive']);
        }

        $this->routes->save($route);

        return $route;
    }

    public function delete(int $id): void
    {
        $route = $this->routes->findById($id);
        if ($route === null) {
            throw ApprovalRouteNotFoundException::forId($id);
        }

        $this->routes->delete($route);
    }
}