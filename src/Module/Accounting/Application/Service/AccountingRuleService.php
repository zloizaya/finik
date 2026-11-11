<?php

declare(strict_types=1);

namespace App\Module\Accounting\Application\Service;

use App\Module\Accounting\Domain\Entity\AccountingRule;
use App\Module\Accounting\Domain\Enum\AccountingEventType;
use App\Module\Accounting\Domain\Exception\AccountingNotFoundException;
use App\Module\Accounting\Domain\Exception\AccountingValidationException;
use App\Module\Accounting\Domain\Repository\AccountRepositoryInterface;
use App\Module\Accounting\Domain\Repository\AccountingRuleRepositoryInterface;
use App\Module\Accounting\Domain\Service\AccountingRuleServiceInterface;
use App\Module\Audit\Domain\Enum\AuditAction;
use App\Module\Audit\Domain\Service\AuditServiceInterface;

use function array_key_exists;
use function is_bool;
use function is_int;
use function is_string;

/**
 * Настройка правил автоматических проводок.
 *
 * Счета правила обязаны существовать и быть активными. НДС включается только
 * при одновременно заданных `applyVat`, `vatAccountId` и положительной ставке.
 */
final class AccountingRuleService implements AccountingRuleServiceInterface
{
    private const ENTITY_TYPE = 'accounting_rule';

    private const MAX_VAT_RATE_BP = 10_000;

    public function __construct(
        private readonly AccountingRuleRepositoryInterface $rules,
        private readonly AccountRepositoryInterface $accounts,
        private readonly AuditServiceInterface $auditService,
    ) {}

    public function findAll(): array
    {
        return $this->rules->findAll();
    }

    public function findById(int $id): AccountingRule
    {
        return $this->rules->findById($id) ?? throw AccountingNotFoundException::forRule($id);
    }

    public function findByEventType(AccountingEventType $eventType): AccountingRule
    {
        return $this->rules->findByEventType($eventType)
            ?? throw AccountingNotFoundException::forRuleEventType($eventType->value);
    }

    public function update(int $id, array $data, ?int $actorId = null): AccountingRule
    {
        $rule = $this->findById($id);

        $debitAccountId = $rule->getDebitAccountId();
        $creditAccountId = $rule->getCreditAccountId();
        $vatAccountId = $rule->getVatAccountId();
        $vatRateBp = $rule->getVatRateBp();
        $applyVat = $rule->isApplyVat();
        $isActive = $rule->isActive();

        if (array_key_exists('debitAccountId', $data)) {
            $debitAccountId = $this->accountId($data['debitAccountId'], 'debitAccountId');
        }
        if (array_key_exists('creditAccountId', $data)) {
            $creditAccountId = $this->accountId($data['creditAccountId'], 'creditAccountId');
        }
        if (array_key_exists('vatAccountId', $data)) {
            $vatAccountId = $this->nullableAccountId($data['vatAccountId'], 'vatAccountId');
        }
        if (array_key_exists('vatRateBp', $data)) {
            $vatRateBp = $this->vatRate($data['vatRateBp']);
        }
        if (array_key_exists('applyVat', $data)) {
            $applyVat = $this->bool($data['applyVat'], 'applyVat');
        }
        if (array_key_exists('isActive', $data)) {
            $isActive = $this->bool($data['isActive'], 'isActive');
        }

        if ($isActive && $applyVat && ($vatAccountId === null || $vatRateBp === null || $vatRateBp <= 0)) {
            throw AccountingValidationException::invalid(
                'VAT requires vatAccountId and a positive vatRateBp.',
            );
        }

        $rule->changeAccounts($debitAccountId, $creditAccountId);
        $rule->changeVat($vatAccountId, $vatRateBp, $applyVat);
        $rule->setActive($isActive);

        $this->rules->save($rule);

        $this->auditService->log(
            self::ENTITY_TYPE,
            (string) $id,
            AuditAction::Update,
            $actorId,
            [
                'eventType' => $rule->getEventType()->value,
                'debitAccountId' => $debitAccountId,
                'creditAccountId' => $creditAccountId,
                'vatAccountId' => $vatAccountId,
                'vatRateBp' => $vatRateBp,
                'applyVat' => $applyVat,
                'isActive' => $isActive,
            ],
        );

        return $rule;
    }

    private function accountId(mixed $value, string $field): int
    {
        $id = $this->nullableAccountId($value, $field);
        if ($id === null) {
            throw AccountingValidationException::invalid("Accounting rule {$field} must be positive.");
        }

        return $id;
    }

    private function nullableAccountId(mixed $value, string $field): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (!is_int($value) && !is_string($value)) {
            throw AccountingValidationException::invalid("Accounting rule {$field} must be an integer.");
        }

        $id = (int) $value;
        if ($id < 1) {
            throw AccountingValidationException::invalid("Accounting rule {$field} must be positive.");
        }

        $account = $this->accounts->findById($id);
        if ($account === null) {
            throw AccountingNotFoundException::forAccount($id);
        }
        if (!$account->isActive()) {
            throw AccountingValidationException::inactiveAccount($id);
        }

        return $id;
    }

    private function vatRate(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (!is_int($value) && !is_string($value)) {
            throw AccountingValidationException::invalid('Accounting rule vatRateBp must be an integer.');
        }

        $rate = (int) $value;
        if ($rate < 0 || $rate > self::MAX_VAT_RATE_BP) {
            throw AccountingValidationException::invalid(
                'Accounting rule vatRateBp must be between 0 and ' . self::MAX_VAT_RATE_BP . '.',
            );
        }

        return $rate;
    }

    private function bool(mixed $value, string $field): bool
    {
        if (!is_bool($value)) {
            throw AccountingValidationException::invalid("Accounting rule {$field} must be a boolean.");
        }

        return $value;
    }
}
