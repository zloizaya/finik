<?php

declare(strict_types=1);

namespace App\Module\Employee\Infrastructure\Repository;

use App\Module\Employee\Domain\Entity\EmployeeCertification;
use App\Module\Employee\Domain\Entity\EmployeeConsent;
use App\Module\Employee\Domain\Entity\EmployeeContact;
use App\Module\Employee\Domain\Entity\EmployeeEducation;
use App\Module\Employee\Domain\Entity\EmployeeMilitary;
use App\Module\Employee\Domain\Repository\EmployeeProfileRepositoryInterface;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;
use DateTimeImmutable;

use function iterator_to_array;

final class CycleEmployeeProfileRepository extends AbstractCycleRepository implements EmployeeProfileRepositoryInterface
{
    protected function entityClass(): string
    {
        return EmployeeEducation::class;
    }

    public function findEducationByEmployee(int $employeeId): array
    {
        return $this->listFor(EmployeeEducation::class, $employeeId);
    }

    public function findEducation(int $employeeId, int $id): ?EmployeeEducation
    {
        /** @var EmployeeEducation|null $entity */
        $entity = $this->repositoryFor(EmployeeEducation::class)->findOne(['id' => $id, 'employeeId' => $employeeId]);

        return $entity;
    }

    public function saveEducation(EmployeeEducation $entity): void
    {
        $this->persist($entity);
    }

    public function deleteEducation(EmployeeEducation $entity): void
    {
        $this->deleteEntity($entity);
    }

    public function findCertificationsByEmployee(int $employeeId): array
    {
        return $this->listFor(EmployeeCertification::class, $employeeId);
    }

    public function findCertificationsExpiringBetween(DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        /** @var list<EmployeeCertification> $items */
        $items = iterator_to_array(
            $this->repositoryFor(EmployeeCertification::class)
                ->select()
                ->where('expires_at', '!=', null)
                ->andWhere('expires_at', '>=', $from->format('Y-m-d 00:00:00'))
                ->andWhere('expires_at', '<=', $to->format('Y-m-d 23:59:59'))
                ->orderBy('expires_at', 'ASC')
                ->orderBy('id', 'ASC')
                ->fetchAll(),
            false,
        );

        return $items;
    }

    public function findCertification(int $employeeId, int $id): ?EmployeeCertification
    {
        /** @var EmployeeCertification|null $entity */
        $entity = $this->repositoryFor(EmployeeCertification::class)->findOne(['id' => $id, 'employeeId' => $employeeId]);

        return $entity;
    }

    public function saveCertification(EmployeeCertification $entity): void
    {
        $this->persist($entity);
    }

    public function deleteCertification(EmployeeCertification $entity): void
    {
        $this->deleteEntity($entity);
    }

    public function findMilitaryByEmployee(int $employeeId): ?EmployeeMilitary
    {
        /** @var EmployeeMilitary|null $entity */
        $entity = $this->repositoryFor(EmployeeMilitary::class)->findOne(['employeeId' => $employeeId]);

        return $entity;
    }

    public function saveMilitary(EmployeeMilitary $entity): void
    {
        $this->persist($entity);
    }

    public function deleteMilitary(EmployeeMilitary $entity): void
    {
        $this->deleteEntity($entity);
    }

    public function findConsentsByEmployee(int $employeeId): array
    {
        return $this->listFor(EmployeeConsent::class, $employeeId);
    }

    public function findConsentsExpiringBetween(DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        /** @var list<EmployeeConsent> $items */
        $items = iterator_to_array(
            $this->repositoryFor(EmployeeConsent::class)
                ->select()
                ->where('revoked_at', null)
                ->andWhere('expires_at', '!=', null)
                ->andWhere('expires_at', '>=', $from->format('Y-m-d 00:00:00'))
                ->andWhere('expires_at', '<=', $to->format('Y-m-d 23:59:59'))
                ->orderBy('expires_at', 'ASC')
                ->orderBy('id', 'ASC')
                ->fetchAll(),
            false,
        );

        return $items;
    }

    public function findConsent(int $employeeId, int $id): ?EmployeeConsent
    {
        /** @var EmployeeConsent|null $entity */
        $entity = $this->repositoryFor(EmployeeConsent::class)->findOne(['id' => $id, 'employeeId' => $employeeId]);

        return $entity;
    }

    public function saveConsent(EmployeeConsent $entity): void
    {
        $this->persist($entity);
    }

    public function deleteConsent(EmployeeConsent $entity): void
    {
        $this->deleteEntity($entity);
    }

    public function findContactsByEmployee(int $employeeId): array
    {
        return $this->listFor(EmployeeContact::class, $employeeId);
    }

    public function findContact(int $employeeId, int $id): ?EmployeeContact
    {
        /** @var EmployeeContact|null $entity */
        $entity = $this->repositoryFor(EmployeeContact::class)->findOne(['id' => $id, 'employeeId' => $employeeId]);

        return $entity;
    }

    public function saveContact(EmployeeContact $entity): void
    {
        $this->persist($entity);
    }

    public function deleteContact(EmployeeContact $entity): void
    {
        $this->deleteEntity($entity);
    }

    /**
     * @template T of object
     * @param class-string<T> $class
     * @return list<T>
     */
    private function listFor(string $class, int $employeeId): array
    {
        /** @var list<T> $items */
        $items = iterator_to_array(
            $this->repositoryFor($class)
                ->select()
                ->where('employee_id', $employeeId)
                ->orderBy('id', 'ASC')
                ->fetchAll(),
            false,
        );

        return $items;
    }
}
