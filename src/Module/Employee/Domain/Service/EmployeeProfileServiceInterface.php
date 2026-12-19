<?php

declare(strict_types=1);

namespace App\Module\Employee\Domain\Service;

interface EmployeeProfileServiceInterface
{
    public function findEducation(int $employeeId): array;
    public function createEducation(int $employeeId, array $data, ?int $actorId = null): array;
    public function updateEducation(int $employeeId, int $id, array $data, ?int $actorId = null): array;
    public function deleteEducation(int $employeeId, int $id, ?int $actorId = null): void;

    public function findCertifications(int $employeeId): array;
    public function createCertification(int $employeeId, array $data, ?int $actorId = null): array;
    public function updateCertification(int $employeeId, int $id, array $data, ?int $actorId = null): array;
    public function deleteCertification(int $employeeId, int $id, ?int $actorId = null): void;

    public function findMilitary(int $employeeId): ?array;
    public function saveMilitary(int $employeeId, array $data, ?int $actorId = null): array;
    public function deleteMilitary(int $employeeId, ?int $actorId = null): void;

    public function findConsents(int $employeeId): array;
    public function createConsent(int $employeeId, array $data, ?int $actorId = null): array;
    public function updateConsent(int $employeeId, int $id, array $data, ?int $actorId = null): array;
    public function revokeConsent(int $employeeId, int $id, ?int $actorId = null): array;
    public function deleteConsent(int $employeeId, int $id, ?int $actorId = null): void;

    public function findContacts(int $employeeId): array;
    public function createContact(int $employeeId, array $data, ?int $actorId = null): array;
    public function updateContact(int $employeeId, int $id, array $data, ?int $actorId = null): array;
    public function deleteContact(int $employeeId, int $id, ?int $actorId = null): void;
}
