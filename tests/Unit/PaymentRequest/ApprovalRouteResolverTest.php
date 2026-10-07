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

namespace App\Tests\Unit\PaymentRequest;

use App\Module\PaymentRequest\Application\Service\ApprovalRouteResolver;
use App\Module\PaymentRequest\Domain\Entity\ApprovalRoute;
use App\Module\PaymentRequest\Domain\Enum\StepMode;
use Codeception\Test\Unit;

/**
 * Резолвер маршрута согласования: подбор активного маршрута по условию
 * (AND по ключам) и раскрытие шагов в плоский список согласующих.
 */
final class ApprovalRouteResolverTest extends Unit
{
    private ApprovalRouteResolver $resolver;

    protected function setUp(): void
    {
        $this->resolver = new ApprovalRouteResolver();
    }

    public function testEmptyConditionMatchesAnything(): void
    {
        $route = new ApprovalRoute('Все заявки', [], [[
            'order' => 1,
            'role' => 'manager',
            'mode' => 'all',
        ]]);

        $this->assertTrue($this->resolver->match($route, 1, null, null));
        $this->assertTrue($this->resolver->match($route, 999999999, 17, 42));
    }

    public function testMatchByAmountRangeInclusive(): void
    {
        $route = new ApprovalRoute('Сумма', [
            'amount' => ['from' => 100000, 'to' => 500000],
        ], [[
            'order' => 1,
            'role' => 'manager',
            'mode' => 'any',
        ]]);

        $this->assertTrue($this->resolver->match($route, 100000, null, null));
        $this->assertTrue($this->resolver->match($route, 500000, null, null));
        $this->assertTrue($this->resolver->match($route, 250000, null, null));
        $this->assertFalse($this->resolver->match($route, 99999, null, null));
        $this->assertFalse($this->resolver->match($route, 500001, null, null));
    }

    public function testMatchWithOnlyFromBound(): void
    {
        $route = new ApprovalRoute('От суммы', [
            'amount' => ['from' => 100000],
        ], [[
            'order' => 1,
            'role' => 'manager',
            'mode' => 'any',
        ]]);

        $this->assertTrue($this->resolver->match($route, 100000, null, null));
        $this->assertTrue($this->resolver->match($route, 10 ** 9, null, null));
        $this->assertFalse($this->resolver->match($route, 0, null, null));
    }

    public function testMatchByProjectAndCategory(): void
    {
        $route = new ApprovalRoute('Проект+категория', [
            'projectId' => 3,
            'categoryId' => 7,
        ], [[
            'order' => 1,
            'role' => 'manager',
            'mode' => 'any',
        ]]);

        $this->assertTrue($this->resolver->match($route, 0, 3, 7));
        $this->assertFalse($this->resolver->match($route, 0, 3, 8));
        $this->assertFalse($this->resolver->match($route, 0, 4, 7));
    }

    public function testMatchNullAgainstNullOnly(): void
    {
        $route = new ApprovalRoute('Без проекта', [
            'projectId' => null,
        ], [[
            'order' => 1,
            'role' => 'manager',
            'mode' => 'any',
        ]]);

        $this->assertTrue($this->resolver->match($route, 0, null, null));
        $this->assertFalse($this->resolver->match($route, 0, 5, null));
    }

    public function testUnknownConditionKeyNeverMatches(): void
    {
        $route = new ApprovalRoute('Опечатка', [
            'projet' => 1,
        ], [[
            'order' => 1,
            'role' => 'manager',
            'mode' => 'any',
        ]]);

        $this->assertFalse($this->resolver->match($route, 0, 1, null));
    }

    public function testMalformedAmountConditionDoesNotMatch(): void
    {
        $route = new ApprovalRoute('Битая сумма', [
            'amount' => '100000',
        ], [[
            'order' => 1,
            'role' => 'manager',
            'mode' => 'any',
        ]]);

        $this->assertFalse($this->resolver->match($route, 200000, null, null));
    }

    public function testResolveStepsFromRole(): void
    {
        $route = new ApprovalRoute('По роли', [], [
            ['order' => 1, 'role' => 'manager', 'mode' => 'all'],
        ]);

        $steps = $this->resolver->resolveSteps(
            $route,
            fn (string $role): array => ['2', '3'],
        );

        $this->assertCount(2, $steps);
        $this->assertSame(
            [
                ['order' => 1, 'mode' => StepMode::ALL, 'approverId' => 2],
                ['order' => 1, 'mode' => StepMode::ALL, 'approverId' => 3],
            ],
            $steps,
        );
    }

    public function testResolveStepsFromUserId(): void
    {
        $route = new ApprovalRoute('По пользователю', [], [
            ['order' => 2, 'userId' => '7', 'mode' => 'any'],
        ]);

        $steps = $this->resolver->resolveSteps(
            $route,
            static fn (string $role): array => [],
        );

        $this->assertSame(
            [
                ['order' => 2, 'mode' => StepMode::ANY, 'approverId' => 7],
            ],
            $steps,
        );
    }

    public function testResolveStepsDeduplicatesApproversAcrossSteps(): void
    {
        $route = new ApprovalRoute('Два шага', [], [
            ['order' => 1, 'role' => 'manager', 'mode' => 'all'],
            ['order' => 2, 'userId' => '2', 'mode' => 'any'],
        ]);

        $steps = $this->resolver->resolveSteps(
            $route,
            static fn (string $role): array => ['2'],
        );

        $this->assertSame(
            [
                ['order' => 1, 'mode' => StepMode::ALL, 'approverId' => 2],
            ],
            $steps,
        );
    }

    public function testResolveStepsSkipsInvalidApprovers(): void
    {
        $route = new ApprovalRoute('Мусор', [], [
            ['order' => 1, 'userId' => '0', 'mode' => 'all'],
            ['order' => 2, 'userId' => '-5', 'mode' => 'all'],
        ]);

        $this->assertSame([], $this->resolver->resolveSteps(
            $route,
            static fn (string $role): array => [],
        ));
    }

    public function testResolveStepsSkipsNonArrayStep(): void
    {
        $route = new ApprovalRoute('Плохой шаг', [], [
            'not-an-array',
            ['order' => 1, 'userId' => '4', 'mode' => 'any'],
        ]);

        $steps = $this->resolver->resolveSteps(
            $route,
            static fn (string $role): array => [],
        );

        $this->assertSame(
            [
                ['order' => 1, 'mode' => StepMode::ANY, 'approverId' => 4],
            ],
            $steps,
        );
    }

    public function testDefaultOrderAndMode(): void
    {
        $route = new ApprovalRoute('Дефолты', [], [
            ['userId' => '4'],
        ]);

        $steps = $this->resolver->resolveSteps(
            $route,
            static fn (string $role): array => [],
        );

        $this->assertSame(
            [
                ['order' => 1, 'mode' => StepMode::ALL, 'approverId' => 4],
            ],
            $steps,
        );
    }
}