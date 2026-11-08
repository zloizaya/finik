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
use App\Module\Department\Domain\Repository\DepartmentRepositoryInterface;
use App\Module\Article\Domain\Repository\ArticleRepositoryInterface;
use App\Module\Counterparty\Domain\Repository\CounterpartyRepositoryInterface;
use App\Module\Inventory\Domain\Repository\ProductRepositoryInterface;
use App\Module\Payroll\Domain\Repository\EmployeeRepositoryInterface;
use App\Module\Transaction\Domain\Entity\Transaction;

/**
 * @implements PresenterInterface<Transaction>
 */
final readonly class TransactionPresenter implements PresenterInterface
{
    public function __construct(
        private CounterpartyRepositoryInterface $counterpartyRepository,
        private ?ArticleRepositoryInterface $articleRepository = null,
        private ?ProductRepositoryInterface $productRepository = null,
        private ?EmployeeRepositoryInterface $employeeRepository = null,
        private ?DepartmentRepositoryInterface $departmentRepository = null,
    ) {
    }

    public function present(mixed $value): array
    {
        if (!$value instanceof Transaction) {
            return [];
        }

        $category = $value->getCategory();
        $counterpartyId = $value->getCounterpartyId();
        $counterparty = $counterpartyId === null
            ? null
            : $this->counterpartyRepository->findById($counterpartyId);

        $articleId = $value->getArticleId();
        $articleName = $articleId === null
            ? null
            : $this->articleRepository?->findById($articleId)?->getName();

        $productId = $value->getProductId();
        $productName = $productId === null
            ? null
            : $this->productRepository?->findById($productId)?->getName();

        $employeeId = $value->getEmployeeId();
        $employeeName = $employeeId === null
            ? null
            : $this->employeeRepository?->findById($employeeId)?->getFullName();

        return [
            'id' => $value->getId(),
            'type' => $value->getType(),
            'amount' => $value->getAmount(),
            'date' => $value->getDate()->format('Y-m-d'),
            'walletId' => $value->getWallet()->getId(),
            'walletName' => $value->getWallet()->getName(),
            'categoryId' => $category?->getId(),
            'categoryName' => $category?->getName(),
            'categoryType' => $category?->getType(),
            'description' => $value->getDescription(),
            'counterpartyId' => $value->getCounterpartyId(),
            'counterpartyName' => $counterparty?->getName(),
            'vatRate' => $value->getVatRate(),
            'vatIncluded' => $value->isVatIncluded(),
            'vatAmount' => $value->getVatAmount(),
            'netAmount' => $value->getNetAmount(),
            'grossAmount' => $value->getGrossAmount(),
            'transferGroupId' => $value->getTransferGroupId(),
            'projectId' => $value->getProjectId(),
            'departmentId' => $value->getDepartmentId(),
            'departmentName' => ($departmentId = $value->getDepartmentId()) === null ? null : $this->departmentRepository?->findById($departmentId)?->getName(),
            'articleId' => $articleId,
            'articleName' => $articleName,
            'productId' => $productId,
            'productName' => $productName,
            'employeeId' => $employeeId,
            'employeeName' => $employeeName,
            'currency' => $value->getWallet()->getCurrency(),
            'toAmount' => $value->getToAmount(),
            'toCurrency' => $value->getToCurrency(),
            'rate' => $value->getRate(),
        ];
    }
}