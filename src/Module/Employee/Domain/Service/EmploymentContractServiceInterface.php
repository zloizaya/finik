<?php

declare(strict_types=1);

namespace App\Module\Employee\Domain\Service;

interface EmploymentContractServiceInterface
{
    public function findContracts(int $employeeId): array;
    public function findContract(int $employeeId, int $contractId): array;
    public function createContract(int $employeeId, array $data, ?int $actorId = null): array;
    public function updateContract(int $employeeId, int $contractId, array $data, ?int $actorId = null): array;
    public function deleteContract(int $employeeId, int $contractId, ?int $actorId = null): void;
    public function activateContract(int $employeeId, int $contractId, ?int $actorId = null): array;
    public function terminateContract(int $employeeId, int $contractId, array $data, ?int $actorId = null): array;
    public function findAmendments(int $employeeId, int $contractId): array;
    public function createAmendment(int $employeeId, int $contractId, array $data, ?int $actorId = null): array;
    public function updateAmendment(int $employeeId, int $contractId, int $amendmentId, array $data, ?int $actorId = null): array;
    public function deleteAmendment(int $employeeId, int $contractId, int $amendmentId, ?int $actorId = null): void;
}
