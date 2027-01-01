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

namespace App\Module\Transaction\Api\Presenter;

use App\Api\Shared\Presenter\PresenterInterface;
use App\Module\Auth\Domain\Repository\UserRepositoryInterface;
use App\Module\Bank\Domain\Enum\BankProviderCode;
use App\Module\Bank\Domain\Repository\BankConnectionRepositoryInterface;
use App\Module\Category\Domain\Repository\CategoryRepositoryInterface;
use App\Module\Contact\Domain\Repository\ContactRepositoryInterface;
use App\Module\Department\Domain\Repository\DepartmentRepositoryInterface;
use App\Module\Counterparty\Domain\Repository\CounterpartyRepositoryInterface;
use App\Module\Inventory\Domain\Repository\ProductRepositoryInterface;
use App\Module\Payroll\Domain\Repository\EmployeeRepositoryInterface;
use App\Module\Transaction\Domain\Entity\Transaction;
use App\Module\Transaction\Domain\ValueObject\TransactionOrigin;
use App\Module\Wallet\Domain\Repository\WalletRepositoryInterface;

/**
 * @implements PresenterInterface<Transaction>
 */
final readonly class TransactionPresenter implements PresenterInterface
{
    public function __construct(
        private CounterpartyRepositoryInterface $counterpartyRepository,
        private ?ProductRepositoryInterface $productRepository = null,
        private ?EmployeeRepositoryInterface $employeeRepository = null,
        private ?DepartmentRepositoryInterface $departmentRepository = null,
        private ?UserRepositoryInterface $userRepository = null,
        private ?BankConnectionRepositoryInterface $bankConnectionRepository = null,
        private ?CategoryRepositoryInterface $categoryRepository = null,
        private ?WalletRepositoryInterface $walletRepository = null,
        private ?ContactRepositoryInterface $contactRepository = null,
    ) {
    }

    public function present(mixed $value): array
    {
        if (!$value instanceof Transaction) {
            return [];
        }

        $categoryId = $value->getCategoryId();
        $category = $categoryId === null
            ? null
            : $this->categoryRepository?->findById($categoryId);
        $counterpartyId = $value->getCounterpartyId();
        $counterparty = $counterpartyId === null
            ? null
            : $this->counterpartyRepository->findById($counterpartyId);
        $contactId = $value->getContactId();
        $contact = $contactId === null
            ? null
            : $this->contactRepository?->findById($contactId);

        $productId = $value->getProductId();
        $productName = $productId === null
            ? null
            : $this->productRepository?->findById($productId)?->getName();

        $employeeId = $value->getEmployeeId();
        $employeeName = $employeeId === null
            ? null
            : $this->employeeRepository?->findById($employeeId)?->getFullName();

        $createdByType = $value->getSourceType();
        $createdByName = $this->resolveCreatedByName(
            $createdByType,
            $value->getCreatedByUserId(),
            $value->getBankConnectionId(),
        );

        return [
            'id' => $value->getId(),
            'type' => $value->getType(),
            'amount' => $value->getAmount(),
            'date' => $value->getDate()->format('Y-m-d'),
            'walletId' => $walletId = $value->getWalletId(),
            'walletName' => $this->walletRepository?->findById($walletId)?->getName(),
            'categoryId' => $categoryId,
            'categoryName' => $category?->getName(),
            'categoryType' => $category?->getType(),
            'description' => $value->getDescription(),
            'counterpartyId' => $value->getCounterpartyId(),
            'counterpartyName' => $counterparty?->getName(),
            'contactId' => $value->getContactId(),
            'contactName' => $contact?->getFullName(),
            'vatRate' => $value->getVatRate(),
            'vatIncluded' => $value->isVatIncluded(),
            'vatAmount' => $value->getVatAmount(),
            'netAmount' => $value->getNetAmount(),
            'grossAmount' => $value->getGrossAmount(),
            'transferGroupId' => $value->getTransferGroupId(),
            'projectId' => $value->getProjectId(),
            'departmentId' => $value->getDepartmentId(),
            'departmentName' => ($departmentId = $value->getDepartmentId()) === null ? null : $this->departmentRepository?->findById($departmentId)?->getName(),
            'productId' => $productId,
            'productName' => $productName,
            'employeeId' => $employeeId,
            'employeeName' => $employeeName,
            'createdByType' => $createdByType,
            'createdByUserId' => $value->getCreatedByUserId(),
            'createdByName' => $createdByName,
            'bankConnectionId' => $value->getBankConnectionId(),
            'currency' => $this->walletRepository?->findById($value->getWalletId())?->getCurrency(),
            'toAmount' => $value->getToAmount(),
            'toCurrency' => $value->getToCurrency(),
            'rate' => $value->getRate(),
        ];
    }

    private function resolveCreatedByName(
        ?string $createdByType,
        ?int $createdByUserId,
        ?int $bankConnectionId,
    ): ?string {
        if ($createdByType === TransactionOrigin::TYPE_BANK) {
            if ($bankConnectionId === null || $this->bankConnectionRepository === null) {
                return 'Банк';
            }

            $connection = $this->bankConnectionRepository->findById($bankConnectionId);
            if ($connection === null) {
                return 'Банк';
            }

            $displayName = $connection->getDisplayName();
            if ($displayName !== null && trim($displayName) !== '') {
                return $displayName;
            }

            return BankProviderCode::tryFrom($connection->getProviderCode())?->label() ?? 'Банк';
        }

        if ($createdByType === TransactionOrigin::TYPE_USER) {
            if ($createdByUserId === null || $this->userRepository === null) {
                return 'Пользователь';
            }

            $user = $this->userRepository->findById($createdByUserId);
            if ($user === null) {
                return 'Пользователь #' . $createdByUserId;
            }

            $name = trim(
                (string) $user->getLastName() . ' '
                . (string) $user->getFirstName() . ' '
                . (string) $user->getMiddleName(),
            );

            return $name !== '' ? $name : $user->getEmail();
        }

        if ($createdByType === TransactionOrigin::TYPE_SYSTEM) {
            return 'Система';
        }

        return null;
    }
}