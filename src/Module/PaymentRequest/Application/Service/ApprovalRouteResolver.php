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
use App\Module\PaymentRequest\Domain\Enum\StepMode;
use App\Module\PaymentRequest\Domain\Service\ApprovalRouteResolverInterface;

use function array_key_exists;
use function array_map;
use function array_values;
use function intval;
use function is_array;
use function is_scalar;
use function is_string;

final readonly class ApprovalRouteResolver implements ApprovalRouteResolverInterface
{
    public function match(ApprovalRoute $route, int $amount, ?int $projectId, ?int $categoryId): bool
    {
        $condition = $route->getCondition();
        if ($condition === []) {
            return true;
        }

        foreach ($condition as $key => $value) {
            switch ($key) {
                case 'amount':
                    if (!is_array($value)) {
                        return false;
                    }
                    if (array_key_exists('from', $value) && $amount < (int) $value['from']) {
                        return false;
                    }
                    if (array_key_exists('to', $value) && $amount > (int) $value['to']) {
                        return false;
                    }
                    break;

                case 'projectId':
                    if (!$this->scalarEquals($value, $projectId)) {
                        return false;
                    }
                    break;

                case 'categoryId':
                    if (!$this->scalarEquals($value, $categoryId)) {
                        return false;
                    }
                    break;

                default:
                    // Неизвестный ключ условия — безопасная опечатка, маршрут не применяется.
                    return false;
            }
        }

        return true;
    }

    /**
     * @return list<array{order: int, mode: StepMode, approverId: int}>
     */
    public function resolveSteps(ApprovalRoute $route, callable $userIdsForRole): array
    {
        $steps = $route->getSteps();
        $result = [];
        $seen = [];

        foreach ($steps as $step) {
            if (!is_array($step)) {
                continue;
            }

            $order = (int) ($step['order'] ?? 1);
            $mode = isset($step['mode']) && $step['mode'] === 'any' ? StepMode::ANY : StepMode::ALL;
            $approverIds = [];

            if (isset($step['userId'])) {
                $approverIds = [intval($step['userId'])];
            } elseif (isset($step['role']) && is_string($step['role'])) {
                $roleIds = $userIdsForRole($step['role']);
                if (!is_array($roleIds)) {
                    continue;
                }
                $approverIds = array_values(array_map(intval(...), $roleIds));
            }

            foreach ($approverIds as $approverId) {
                if ($approverId <= 0 || isset($seen[$approverId])) {
                    continue;
                }
                $seen[$approverId] = true;
                $result[] = [
                    'order' => $order,
                    'mode' => $mode,
                    'approverId' => $approverId,
                ];
            }
        }

        return $result;
    }

    private function scalarEquals(mixed $conditionValue, ?int $actual): bool
    {
        if ($conditionValue === null) {
            return $actual === null;
        }
        if (!is_scalar($conditionValue)) {
            return false;
        }
        if ($actual === null) {
            return false;
        }

        return (int) $conditionValue === $actual;
    }
}