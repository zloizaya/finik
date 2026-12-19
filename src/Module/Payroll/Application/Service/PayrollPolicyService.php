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

namespace App\Module\Payroll\Application\Service;

use App\Module\Audit\Domain\Enum\AuditAction;
use App\Module\Audit\Domain\Service\AuditServiceInterface;
use App\Module\Payroll\Domain\Entity\PayrollPolicy;
use App\Module\Payroll\Domain\Enum\PayrollPolicyStatus;
use App\Module\Payroll\Domain\Exception\PayrollPolicyExistsException;
use App\Module\Payroll\Domain\Exception\PayrollPolicyInvalidException;
use App\Module\Payroll\Domain\Exception\PayrollPolicyMissingException;
use App\Module\Payroll\Domain\Exception\PayrollPolicyNotFoundException;
use App\Module\Payroll\Domain\Repository\PayrollPolicyRepositoryInterface;
use App\Module\Payroll\Domain\Service\PayrollPolicyServiceInterface;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

use function array_key_exists;
use function in_array;
use function is_array;
use function is_string;

final readonly class PayrollPolicyService implements PayrollPolicyServiceInterface
{
    private const ENTITY_TYPE = 'payroll_policy';

    public function __construct(
        private PayrollPolicyRepositoryInterface $policies,
        private AuditServiceInterface $audit,
    ) {
    }

    public function findAll(): array
    {
        return $this->policies->findAll();
    }

    public function findById(int $id): PayrollPolicy
    {
        return $this->policies->findById($id) ?? throw PayrollPolicyNotFoundException::forId($id);
    }

    public function findCurrent(?DateTimeImmutable $date = null): PayrollPolicy
    {
        $date ??= new DateTimeImmutable('today', new DateTimeZone('UTC'));
        $date = $date->setTime(0, 0, 0);

        return $this->policies->findEffectiveForDate($date)
            ?? throw PayrollPolicyMissingException::forDate($date);
    }

    public function create(array $data): PayrollPolicy
    {
        $name = self::requiredString($data, 'name');
        $effectiveFrom = self::parseDate($data['effectiveFrom'] ?? null, 'effectiveFrom');
        $config = self::config($data,'config');
        $status = self::status($data['status'] ?? null, true);

        if ($this->policies->findByEffectiveFrom($effectiveFrom) !== null) {
            throw PayrollPolicyExistsException::forEffectiveFrom($effectiveFrom->format('Y-m-d'));
        }

        $policy = new PayrollPolicy($name, $effectiveFrom, $config, $status);
        $this->policies->save($policy);
        $this->audit->log(
            self::ENTITY_TYPE,
            (string) $policy->getId(),
            AuditAction::Create,
            null,
            [
                'name' => $policy->getName(),
                'effectiveFrom' => $policy->getEffectiveFrom()->format('Y-m-d'),
                'status' => $policy->getStatus(),
            ],
        );

        return $policy;
    }

    public function update(int $id, array $data): PayrollPolicy
    {
        $policy = $this->findById($id);
        $before = [
            'name' => $policy->getName(),
            'effectiveFrom' => $policy->getEffectiveFrom()->format('Y-m-d'),
            'status' => $policy->getStatus(),
        ];
        $changes = false;

        if (array_key_exists('name', $data)) {
            $policy->changeName(self::requiredString($data, 'name'));
            $changes = true;
        }
        if (array_key_exists('effectiveFrom', $data)) {
            $effectiveFrom = self::parseDate($data['effectiveFrom'], 'effectiveFrom');
            $existing = $this->policies->findByEffectiveFrom($effectiveFrom);
            if ($existing !== null && $existing->getId() !== $policy->getId()) {
                throw PayrollPolicyExistsException::forEffectiveFrom($effectiveFrom->format('Y-m-d'));
            }
            $policy->changeEffectiveFrom($effectiveFrom);
            $changes = true;
        }
        if (array_key_exists('status', $data)) {
            $policy->changeStatus(self::status($data['status'], true));
            $changes = true;
        }
        if (array_key_exists('config', $data)) {
            $policy->changeConfig(self::config($data, 'config'));
            $changes = true;
        }

        if (!$changes) {
            throw new InvalidArgumentException('No fields to update.');
        }

        $this->policies->save($policy);
        $this->audit->log(
            self::ENTITY_TYPE,
            (string) $id,
            AuditAction::Update,
            null,
            [
                'before' => $before,
                'after' => [
                    'name' => $policy->getName(),
                    'effectiveFrom' => $policy->getEffectiveFrom()->format('Y-m-d'),
                    'status' => $policy->getStatus(),
                ],
            ],
        );

        return $policy;
    }

    /**
     * @param array<array-key, mixed> $data
     */
    private static function requiredString(array $data, string $field): string
    {
        $value = $data[$field] ?? null;
        if (!is_string($value) || trim($value) === '') {
            throw new InvalidArgumentException($field . ' must be a non-empty string.');
        }

        return $value;
    }

    /**
     * @param array<array-key, mixed> $data
     * @return array<array-key, mixed>
     */
    private static function config(array $data, string $field): array
    {
        $value = $data[$field] ?? null;
        if (!is_array($value)) {
            throw new PayrollPolicyInvalidException('config must be an object.');
        }

        return $value;
    }

    private static function status(mixed $value, bool $allowDefault): PayrollPolicyStatus
    {
        if ($value === null) {
            if ($allowDefault) {
                return PayrollPolicyStatus::ACTIVE;
            }
            throw new InvalidArgumentException('status is required.');
        }
        if (!is_string($value) || !in_array($value, PayrollPolicyStatus::values(), true)) {
            throw new InvalidArgumentException('status must be active or archived.');
        }

        return PayrollPolicyStatus::from($value);
    }

    private static function parseDate(mixed $value, string $field): DateTimeImmutable
    {
        if (!is_string($value) || $value === '') {
            throw new InvalidArgumentException($field . ' must be a Y-m-d date.');
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value, new DateTimeZone('UTC'));
        if ($date === false || $date->format('Y-m-d') !== $value) {
            throw new InvalidArgumentException($field . ' must be a Y-m-d date.');
        }

        return $date;
    }
}
