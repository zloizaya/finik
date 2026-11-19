<?php

declare(strict_types=1);

namespace App\Module\TransactionTemplate\Application\Service;

use App\Module\LegalEntity\Domain\Service\LegalEntityAccessServiceInterface;
use App\Module\Rbac\Domain\Service\RbacServiceInterface;
use App\Module\Transaction\Domain\Entity\Transaction;
use App\Module\Transaction\Domain\Service\TransactionServiceInterface;
use App\Module\TransactionTemplate\Domain\Entity\TransactionTemplate;
use App\Module\TransactionTemplate\Domain\Exception\TransactionTemplateAccessDeniedException;
use App\Module\TransactionTemplate\Domain\Exception\TransactionTemplateInvalidTransferException;
use App\Module\TransactionTemplate\Domain\Exception\TransactionTemplateNameAlreadyExistsException;
use App\Module\TransactionTemplate\Domain\Exception\TransactionTemplateNotFoundException;
use App\Module\TransactionTemplate\Domain\Exception\TransactionTemplateValidationException;
use App\Module\TransactionTemplate\Domain\Repository\TransactionTemplateRepositoryInterface;
use App\Module\TransactionTemplate\Domain\Service\TransactionTemplateServiceInterface;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use DateTimeImmutable;

final readonly class TransactionTemplateService implements TransactionTemplateServiceInterface
{
    public function __construct(
        private TransactionTemplateRepositoryInterface $templates,
        private TransactionServiceInterface $transactions,
        private LegalEntityAccessServiceInterface $legalEntityAccess,
        private RbacServiceInterface $rbac,
    ) {}

    public function create(array $data, int $actorId): TransactionTemplate
    {
        $name = $this->requireName($data);
        $type = $this->requireType($data);
        $legalEntityId = $this->intOrNull($data['legalEntityId'] ?? null);
        $walletId = $this->intOrNull($data['walletId'] ?? null);
        $toWalletId = $this->intOrNull($data['toWalletId'] ?? null);
        $this->assertStructure($type, $walletId, $toWalletId);

        if ($this->templates->findByNameForUser($name, $actorId, $legalEntityId) !== null) {
            throw TransactionTemplateNameAlreadyExistsException::forName($name);
        }

        $template = new TransactionTemplate(
            $name,
            $type,
            $actorId,
            $walletId,
            $toWalletId,
            $this->intOrNull($data['categoryId'] ?? null),
            $this->intOrNull($data['counterpartyId'] ?? null),
            $this->intOrNull($data['projectId'] ?? null),
            $this->positiveOrNull($data['amount'] ?? null),
            $this->stringOrNull($data['description'] ?? null),
            $this->vatRateOrNull($data['vatRate'] ?? null),
            $this->boolOrDefault($data['vatIncluded'] ?? null, true),
            $legalEntityId,
            $this->boolOrDefault($data['isShared'] ?? null, false),
        );
        $this->templates->save($template);

        return $template;
    }

    public function update(int $id, array $data, int $actorId): TransactionTemplate
    {
        $template = $this->findById($id, $actorId);

        if (isset($data['type']) && $data['type'] !== $template->getType()) {
            throw TransactionTemplateValidationException::invalidField('type');
        }
        if (isset($data['name'])) {
            $name = $this->requireName($data);
            $duplicate = $this->templates->findByNameForUser($name, $template->getCreatedBy(), $template->getLegalEntityId());
            if ($duplicate !== null && $duplicate->getId() !== $template->getId()) {
                throw TransactionTemplateNameAlreadyExistsException::forName($name);
            }
            $template->changeName($name);
        }
        if (array_key_exists('walletId', $data)) {
            $template->changeWallet($this->intOrNull($data['walletId']));
        }
        if (array_key_exists('toWalletId', $data)) {
            $template->changeToWallet($this->intOrNull($data['toWalletId']));
        }
        if (array_key_exists('categoryId', $data)) {
            $template->changeCategory($this->intOrNull($data['categoryId']));
        }
        if (array_key_exists('counterpartyId', $data)) {
            $template->changeCounterparty($this->intOrNull($data['counterpartyId']));
        }
        if (array_key_exists('projectId', $data)) {
            $template->changeProject($this->intOrNull($data['projectId']));
        }
        if (array_key_exists('amount', $data)) {
            $template->changeAmount($this->positiveOrNull($data['amount']));
        }
        if (array_key_exists('description', $data)) {
            $template->changeDescription($this->stringOrNull($data['description']));
        }
        if (array_key_exists('vatRate', $data)) {
            $template->changeVatRate($this->vatRateOrNull($data['vatRate']));
        }
        if (array_key_exists('vatIncluded', $data)) {
            $template->changeVatIncluded($this->boolOrDefault($data['vatIncluded'], true));
        }
        if (array_key_exists('legalEntityId', $data)) {
            $template->changeLegalEntity($this->intOrNull($data['legalEntityId']));
        }
        if (array_key_exists('isShared', $data)) {
            $template->changeShared($this->boolOrDefault($data['isShared'], false));
        }

        $this->assertStructure($template->getType(), $template->getWalletId(), $template->getToWalletId());
        $this->templates->save($template);

        return $template;
    }

    public function delete(int $id, int $actorId): void
    {
        $this->templates->delete($this->findById($id, $actorId));
    }

    public function findById(int $id, int $actorId): TransactionTemplate
    {
        $template = $this->templates->findById($id);
        if ($template === null) {
            throw TransactionTemplateNotFoundException::forId($id);
        }
        $this->assertAccess($template, $actorId);

        return $template;
    }

    public function findPage(
        PaginationParams $params,
        int $actorId,
        ?string $type = null,
        ?string $search = null,
        ?int $walletId = null,
        ?string $access = null,
        ?string $sort = null,
        ?string $order = null,
    ): PaginatedResult {
        $items = $this->templates->findAllForUser(
            $actorId,
            $this->legalEntityAccess->accessibleIds((string) $actorId),
        );
        if ($type !== null && $type !== '') {
            $items = array_values(array_filter(
                $items,
                static fn (TransactionTemplate $template): bool => $template->getType() === $type,
            ));
        }
        if ($walletId !== null) {
            $items = array_values(array_filter(
                $items,
                static fn (TransactionTemplate $template): bool => $template->getWalletId() === $walletId
                    || $template->getToWalletId() === $walletId,
            ));
        }
        if ($access === 'shared') {
            $items = array_values(array_filter(
                $items,
                static fn (TransactionTemplate $template): bool => $template->isShared(),
            ));
        } elseif ($access === 'personal') {
            $items = array_values(array_filter(
                $items,
                static fn (TransactionTemplate $template): bool => $template->getCreatedBy() === $actorId,
            ));
        }
        if ($search !== null && $search !== '') {
            $needle = mb_strtolower($search);
            $items = array_values(array_filter(
                $items,
                static function (TransactionTemplate $template) use ($needle): bool {
                    if (mb_stripos($template->getName(), $needle) !== false) {
                        return true;
                    }
                    $description = $template->getDescription();

                    return $description !== null && mb_stripos($description, $needle) !== false;
                },
            ));
        }

        $sortField = in_array($sort, ['updatedAt', 'name', 'amount'], true) ? $sort : 'updatedAt';
        $direction = $order === 'asc' ? 1 : -1;
        usort($items, static function (TransactionTemplate $a, TransactionTemplate $b) use ($sortField, $direction): int {
            if ($sortField === 'name') {
                $cmp = strcmp(mb_strtolower($a->getName()), mb_strtolower($b->getName()));
            } elseif ($sortField === 'amount') {
                $aAmount = $a->getAmount();
                $bAmount = $b->getAmount();
                if ($aAmount === null && $bAmount === null) {
                    $cmp = 0;
                } elseif ($aAmount === null) {
                    return 1;
                } elseif ($bAmount === null) {
                    return -1;
                } else {
                    $cmp = $aAmount <=> $bAmount;
                }
            } else {
                $aDate = $a->getUpdatedAt();
                $bDate = $b->getUpdatedAt();
                if ($aDate === null && $bDate === null) {
                    $cmp = 0;
                } elseif ($aDate === null) {
                    return 1;
                } elseif ($bDate === null) {
                    return -1;
                } else {
                    $cmp = $aDate->getTimestamp() <=> $bDate->getTimestamp();
                }
            }

            if ($cmp === 0) {
                return $a->getId() <=> $b->getId();
            }

            return $cmp * $direction;
        });

        $total = count($items);
        $slice = array_slice($items, $params->offset(), $params->perPage);

        return new PaginatedResult($slice, $total, $params->page, $params->perPage);
    }

    public function apply(int $id, array $overrides, int $actorId): Transaction
    {
        $template = $this->findById($id, $actorId);

        if (isset($overrides['type']) && $overrides['type'] !== $template->getType()) {
            throw TransactionTemplateValidationException::invalidField('type');
        }

        $amount = $this->positiveOrNull($overrides['amount'] ?? null) ?? $template->getAmount();
        if ($amount === null) {
            throw TransactionTemplateValidationException::invalidField('amount');
        }
        $date = $this->resolveDate($overrides['date'] ?? null);
        $description = array_key_exists('description', $overrides)
            ? $this->stringOrNull($overrides['description'])
            : $template->getDescription();

        if ($template->getType() === TransactionTemplate::TYPE_TRANSFER) {
            $fromWalletId = $template->getWalletId();
            $toWalletId = $this->intOrNull($overrides['toWalletId'] ?? null) ?? $template->getToWalletId();
            if ($fromWalletId === null || $toWalletId === null || $fromWalletId === $toWalletId) {
                throw TransactionTemplateInvalidTransferException::invalidField('toWalletId');
            }

            /** @var list<Transaction> $transactions */
            $transactions = $this->transactions->transfer(
                $fromWalletId,
                $toWalletId,
                $amount,
                $date,
                $description,
            );

            return $transactions[0];
        }

        $walletId = $this->intOrNull($overrides['walletId'] ?? null) ?? $template->getWalletId();
        if ($walletId === null) {
            throw TransactionTemplateValidationException::invalidField('walletId');
        }
        if ($this->intOrNull($overrides['toWalletId'] ?? null) !== null) {
            throw TransactionTemplateValidationException::invalidField('toWalletId');
        }

        $categoryId = array_key_exists('categoryId', $overrides)
            ? $this->intOrNull($overrides['categoryId'])
            : $template->getCategoryId();
        $counterpartyId = array_key_exists('counterpartyId', $overrides)
            ? $this->intOrNull($overrides['counterpartyId'])
            : $template->getCounterpartyId();
        $projectId = array_key_exists('projectId', $overrides)
            ? $this->intOrNull($overrides['projectId'])
            : $template->getProjectId();
        $vatRate = array_key_exists('vatRate', $overrides)
            ? $this->vatRateOrNull($overrides['vatRate'])
            : $template->getVatRate();
        $vatIncluded = array_key_exists('vatIncluded', $overrides)
            ? $this->boolOrDefault($overrides['vatIncluded'], true)
            : $template->isVatIncluded();

        if ($template->getType() === TransactionTemplate::TYPE_INCOME) {
            return $this->transactions->createIncome(
                $walletId,
                $amount,
                $date,
                $categoryId,
                $description,
                $vatRate,
                $counterpartyId,
                $vatIncluded,
                $projectId,
            );
        }

        return $this->transactions->createExpense(
            $walletId,
            $amount,
            $date,
            $categoryId,
            $description,
            $vatRate,
            $counterpartyId,
            $vatIncluded,
            $projectId,
        );
    }

    private function assertAccess(TransactionTemplate $template, int $actorId): void
    {
        if ($template->getCreatedBy() === $actorId) {
            return;
        }
        if ($this->rbac->userHasAnyRole((string) $actorId, ['admin'])) {
            return;
        }
        if (!$template->isShared()) {
            throw TransactionTemplateAccessDeniedException::forId((int) $template->getId());
        }
        $accessible = $this->legalEntityAccess->accessibleIds((string) $actorId);
        if ($accessible !== null && !in_array($template->getLegalEntityId(), $accessible, true)) {
            throw TransactionTemplateAccessDeniedException::forId((int) $template->getId());
        }
    }

    private function assertStructure(string $type, ?int $walletId, ?int $toWalletId): void
    {
        if (!in_array($type, TransactionTemplate::TYPES, true)) {
            throw TransactionTemplateValidationException::invalidField('type');
        }
        if ($walletId === null) {
            throw TransactionTemplateValidationException::invalidField('walletId');
        }
        if ($type === TransactionTemplate::TYPE_TRANSFER) {
            if ($toWalletId === null || $toWalletId === $walletId) {
                throw TransactionTemplateInvalidTransferException::invalidField('toWalletId');
            }

            return;
        }
        if ($toWalletId !== null) {
            throw TransactionTemplateValidationException::invalidField('toWalletId');
        }
    }

    private function requireName(array $data): string
    {
        $name = $this->stringOrNull($data['name'] ?? null);
        if ($name === null || trim($name) === '') {
            throw TransactionTemplateValidationException::invalidField('name');
        }

        return trim($name);
    }

    private function requireType(array $data): string
    {
        $type = $this->stringOrNull($data['type'] ?? null);
        if ($type === null || !in_array($type, TransactionTemplate::TYPES, true)) {
            throw TransactionTemplateValidationException::invalidField('type');
        }

        return $type;
    }

    private function resolveDate(mixed $value): DateTimeImmutable
    {
        if ($value instanceof DateTimeImmutable) {
            return $value;
        }
        if (is_string($value) && $value !== '') {
            return new DateTimeImmutable($value);
        }

        return new DateTimeImmutable('today');
    }

    private function intOrNull(mixed $value): ?int
    {
        return is_int($value) || (is_string($value) && ctype_digit($value)) ? (int) $value : null;
    }

    private function positiveOrNull(mixed $value): ?int
    {
        $amount = $this->intOrNull($value);

        return $amount !== null && $amount > 0 ? $amount : null;
    }

    private function vatRateOrNull(mixed $value): ?int
    {
        $rate = $this->intOrNull($value);

        return $rate !== null && $rate >= 0 && $rate <= 100 ? $rate : null;
    }

    private function stringOrNull(mixed $value): ?string
    {
        return is_string($value) ? $value : null;
    }

    private function boolOrDefault(mixed $value, bool $default): bool
    {
        return is_bool($value) ? $value : $default;
    }
}
