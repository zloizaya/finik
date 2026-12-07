<?php

declare(strict_types=1);

namespace App\Module\Absence\Domain\Service;

use App\Module\Absence\Domain\Entity\Absence;

interface AbsenceServiceInterface
{
    /**
     * @param array{from?: string|null, to?: string|null, userId?: int|null, typeId?: int|null} $filters
     * @return list<Absence>
     */
    public function findAll(array $filters = []): array;

    public function findById(int $id): Absence;

    /**
     * @param array{userId: int, typeId: int, startDate: string, endDate: string, comment?: string|null} $data
     */
    public function create(array $data, ?int $actorId = null): Absence;

    /**
     * @param array{userId?: int, typeId?: int, startDate?: string, endDate?: string, comment?: string|null} $data
     */
    public function update(int $id, array $data, ?int $actorId = null): Absence;

    public function delete(int $id, ?int $actorId = null): void;

    /**
     * Календарь отсутствий: сотрудники + разложенные по дням записи.
     *
     * @return array{
     *     from: string,
     *     to: string,
     *     employees: list<array{userId: int, name: string}>,
     *     days: list<array{
     *         date: string,
     *         userId: int,
     *         absenceId: int,
     *         typeId: int,
     *         color: string,
     *         isStart: bool,
     *         isEnd: bool
     *     }>
     * }
     */
    public function calendar(string $from, string $to): array;

    /**
     * @return list<array{userId: int, name: string, email: string}>
     */
    public function employees(): array;
}
