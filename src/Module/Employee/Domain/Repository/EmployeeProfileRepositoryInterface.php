<?php

declare(strict_types=1);

namespace App\Module\Employee\Domain\Repository;

use App\Module\Employee\Domain\Entity\EmployeeCertification;
use App\Module\Employee\Domain\Entity\EmployeeConsent;
use App\Module\Employee\Domain\Entity\EmployeeContact;
use App\Module\Employee\Domain\Entity\EmployeeEducation;
use App\Module\Employee\Domain\Entity\EmployeeMilitary;

interface EmployeeProfileRepositoryInterface
{
    /** @return list<EmployeeEducation> */
    public function findEducationByEmployee(int $employeeId): array;

    public function findEducation(int $employeeId, int $id): ?EmployeeEducation;

    public function saveEducation(EmployeeEducation $entity): void;

    public function deleteEducation(EmployeeEducation $entity): void;

    /** @return list<EmployeeCertification> */
    public function findCertificationsByEmployee(int $employeeId): array;

    /**
     * Сертификаты сотрудников с истекающим сроком в диапазоне включительно.
     *
     * @return list<EmployeeCertification>
     */
    public function findCertificationsExpiringBetween(\DateTimeImmutable $from, \DateTimeImmutable $to): array;

    public function findCertification(int $employeeId, int $id): ?EmployeeCertification;

    public function saveCertification(EmployeeCertification $entity): void;

    public function deleteCertification(EmployeeCertification $entity): void;

    public function findMilitaryByEmployee(int $employeeId): ?EmployeeMilitary;

    public function saveMilitary(EmployeeMilitary $entity): void;

    public function deleteMilitary(EmployeeMilitary $entity): void;

    /** @return list<EmployeeConsent> */
    public function findConsentsByEmployee(int $employeeId): array;

    /**
     * Действующие (не отозванные) согласия с истекающим сроком в диапазоне включительно.
     *
     * @return list<EmployeeConsent>
     */
    public function findConsentsExpiringBetween(\DateTimeImmutable $from, \DateTimeImmutable $to): array;

    public function findConsent(int $employeeId, int $id): ?EmployeeConsent;

    public function saveConsent(EmployeeConsent $entity): void;

    public function deleteConsent(EmployeeConsent $entity): void;

    /** @return list<EmployeeContact> */
    public function findContactsByEmployee(int $employeeId): array;

    public function findContact(int $employeeId, int $id): ?EmployeeContact;

    public function saveContact(EmployeeContact $entity): void;

    public function deleteContact(EmployeeContact $entity): void;
}
