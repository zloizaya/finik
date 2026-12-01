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

namespace App\Tests\Unit\CrmAutomation;

use App\Module\CrmAutomation\Application\Condition\ConditionEngine;
use App\Module\CrmAutomation\Domain\Condition\ConditionContext;
use App\Module\CrmAutomation\Domain\Enum\CrmAutomationEntity;
use App\Module\CrmAutomation\Domain\Enum\CrmAutomationEvent;
use Codeception\Test\Unit;

/**
 * Парсер/вычислитель условий: все операторы, вложенность, field_ref,
 * between, changed_from/to и суммы в копейках.
 */
final class ConditionEngineTest extends Unit
{
    private ConditionEngine $engine;

    protected function _before(): void
    {
        $this->engine = new ConditionEngine();
    }

    public function testAllScalarOperators(): void
    {
        $context = new ConditionContext(
            CrmAutomationEntity::Deal,
            before: ['amount' => 1_000_00, 'title' => 'Старый'],
            after: [
                'amount' => 1_500_00,
                'title' => 'Новая сделка',
                'status' => 'open',
                'description' => null,
            ],
        );

        self::assertTrue($this->engine->evaluate([
            ['field' => 'amount', 'operator' => 'eq', 'value' => 150000],
            ['field' => 'amount', 'operator' => 'neq', 'value' => 1],
            ['field' => 'amount', 'operator' => 'gt', 'value' => 100000],
            ['field' => 'amount', 'operator' => 'gte', 'value' => 150000],
            ['field' => 'amount', 'operator' => 'lt', 'value' => 200000],
            ['field' => 'amount', 'operator' => 'lte', 'value' => 150000],
            ['field' => 'title', 'operator' => 'contains', 'value' => 'сделк'],
            ['field' => 'title', 'operator' => 'not_contains', 'value' => 'договор'],
            ['field' => 'title', 'operator' => 'starts_with', 'value' => 'Новая'],
            ['field' => 'title', 'operator' => 'ends_with', 'value' => 'ка'],
            ['field' => 'status', 'operator' => 'in', 'value' => ['open', 'won']],
            ['field' => 'status', 'operator' => 'not_in', 'value' => ['lost']],
            ['field' => 'description', 'operator' => 'is_null'],
            ['field' => 'title', 'operator' => 'is_not_null'],
            ['field' => 'amount', 'operator' => 'between', 'value' => [100000, 200000]],
        ], $context));
    }

    public function testOrGroupsAndNegation(): void
    {
        $context = new ConditionContext(
            CrmAutomationEntity::Invoice,
            before: [],
            after: ['status' => 'overdue', 'amount' => 50000],
        );

        self::assertTrue($this->engine->evaluate([
            'logic' => 'or',
            'conditions' => [
                ['field' => 'status', 'operator' => 'eq', 'value' => 'paid'],
                ['field' => 'amount', 'operator' => 'lt', 'value' => 100000],
            ],
        ], $context));

        self::assertFalse($this->engine->evaluate([
            'logic' => 'or',
            'conditions' => [
                ['field' => 'status', 'operator' => 'eq', 'value' => 'paid'],
                ['field' => 'amount', 'operator' => 'gt', 'value' => 100000],
            ],
        ], $context));
    }

    public function testFieldRefComparesTwoFields(): void
    {
        $context = new ConditionContext(
            CrmAutomationEntity::Invoice,
            before: [],
            after: ['amount' => 100000, 'paidAmount' => 100000, 'outstanding' => 0],
        );

        self::assertTrue($this->engine->evaluate([
            ['field' => 'amount', 'operator' => 'field_ref', 'value' => 'paidAmount'],
            ['field' => 'outstanding', 'operator' => 'lte', 'value' => ['field_ref' => 'amount']],
        ], $context));
    }

    public function testChangedFromAndChangedTo(): void
    {
        $context = new ConditionContext(
            CrmAutomationEntity::Deal,
            before: ['stageId' => 1, 'amount' => 100000],
            after: ['stageId' => 2, 'amount' => 200000],
        );

        self::assertTrue($this->engine->evaluate([
            ['field' => 'stageId', 'operator' => 'changed_from', 'value' => 1],
            ['field' => 'stageId', 'operator' => 'changed_to', 'value' => 2],
            ['field' => 'amount', 'operator' => 'changed_from'],
        ], $context));

        self::assertFalse($this->engine->evaluate([
            ['field' => 'stageId', 'operator' => 'changed_to', 'value' => 1],
        ], $context));
    }

    public function testNestingDepthLimitIsFive(): void
    {
        $valid = ['field' => 'amount', 'operator' => 'gt', 'value' => 0];
        for ($i = 0; $i < 5; $i++) {
            $valid = ['logic' => 'and', 'conditions' => [$valid]];
        }

        self::assertSame([], $this->engine->validate(CrmAutomationEntity::Deal, $valid));

        $invalid = ['field' => 'amount', 'operator' => 'gt', 'value' => 0];
        for ($i = 0; $i < 6; $i++) {
            $invalid = ['logic' => 'and', 'conditions' => [$invalid]];
        }

        $errors = $this->engine->validate(CrmAutomationEntity::Deal, $invalid);
        self::assertNotSame([], $errors);
        self::assertStringContainsString('nesting depth', $errors[0]->message);
    }

    public function testInvalidFieldOperatorAndValueProducePaths(): void
    {
        $errors = $this->engine->validate(CrmAutomationEntity::Deal, [
            ['field' => 'unknown', 'operator' => 'eq', 'value' => 1],
            ['field' => 'title', 'operator' => 'gt', 'value' => 1],
            ['field' => 'amount', 'operator' => 'between', 'value' => [1]],
        ]);

        $paths = array_map(static fn($error): string => $error->path, $errors);
        self::assertContains('conditions.0.field', $paths);
        self::assertContains('conditions.1.operator', $paths);
        self::assertContains('conditions.2.value', $paths);
    }

    public function testCustomFieldsAreAllowedAndReadFromSnapshot(): void
    {
        $conditions = [['field' => 'custom.source', 'operator' => 'eq', 'value' => 'web']];
        self::assertSame([], $this->engine->validate(CrmAutomationEntity::Deal, $conditions));

        self::assertTrue($this->engine->evaluate($conditions, new ConditionContext(
            CrmAutomationEntity::Deal,
            before: [],
            after: ['custom' => ['source' => 'web']],
        )));
    }

    public function testSingleConditionObjectIsAccepted(): void
    {
        $condition = ['field' => 'amount', 'operator' => 'gt', 'value' => 0];

        self::assertTrue($this->engine->evaluate($condition, new ConditionContext(
            CrmAutomationEntity::Deal,
            before: [],
            after: ['amount' => 1],
        )));
    }
}
