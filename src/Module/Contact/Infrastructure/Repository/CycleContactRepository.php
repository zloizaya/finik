<?php

declare(strict_types=1);

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace App\Module\Contact\Infrastructure\Repository;

use App\Module\Contact\Domain\Entity\Contact;
use App\Module\Contact\Domain\Repository\ContactRepositoryInterface;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;
use Cycle\ORM\Select\QueryBuilder;

use function mb_strtolower;
use function preg_replace;
use function str_replace;
use function trim;

final class CycleContactRepository extends AbstractCycleRepository implements ContactRepositoryInterface
{
    protected function entityClass(): string
    {
        return Contact::class;
    }

    public function findById(int $id): ?Contact
    {
        $contact = $this->repository()
            ->select()
            ->where('id', $id)
            ->andWhere('deleted_at', null)
            ->fetchOne();

        return $contact instanceof Contact ? $contact : null;
    }

    public function findWithDeleted(int $id): ?Contact
    {
        $contact = $this->repository()->findByPK($id);

        return $contact instanceof Contact ? $contact : null;
    }

    public function findByEmail(string $email): ?Contact
    {
        $contact = $this->repository()
            ->select()
            ->where('email', $email)
            ->andWhere('deleted_at', null)
            ->orderBy('id', 'ASC')
            ->fetchOne();

        return $contact instanceof Contact ? $contact : null;
    }

    public function findByPhone(string $phone): ?Contact
    {
        $contact = $this->repository()
            ->select()
            ->where('phone', $phone)
            ->andWhere('deleted_at', null)
            ->orderBy('id', 'ASC')
            ->fetchOne();

        return $contact instanceof Contact ? $contact : null;
    }

    public function findByFullName(string $fullName): ?Contact
    {
        $name = trim(preg_replace('/\s+/u', ' ', $fullName) ?? '');
        if ($name === '') {
            return null;
        }

        // Экранируем спецсимволы LIKE: в ФИО могут встречаться дефисы и точки,
        // но пользовательский ввод не должен работать как шаблон поиска.
        $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $name);
        $contact = $this->repository()
            ->select()
            ->where('full_name', 'ILIKE', $escaped)
            ->andWhere('deleted_at', null)
            ->orderBy('id', 'ASC')
            ->fetchOne();

        return $contact instanceof Contact ? $contact : null;
    }

    public function searchPage(
        PaginationParams $params,
        string $query = '',
        ?int $counterpartyId = null,
        ?string $status = null,
        bool $standalone = false,
    ): PaginatedResult {
        $select = $this->repository()->select()->where('deleted_at', null);

        if ($counterpartyId !== null) {
            $select->andWhere('counterparty_id', $counterpartyId);
        }

        if ($standalone) {
            $select->andWhere('counterparty_id', null);
        }

        if ($status !== null && trim($status) !== '') {
            $select->andWhere('status', $status);
        }

        $term = trim($query);
        if ($term !== '') {
            $like = '%' . $term . '%';
            $select->andWhere(static function (QueryBuilder $builder) use ($like): void {
                $builder
                    ->where('full_name', 'LIKE', $like)
                    ->orWhere('phone', 'LIKE', $like)
                    ->orWhere('email', 'LIKE', $like)
                    ->orWhere('position', 'LIKE', $like);
            });
        }

        /** @var PaginatedResult<Contact> $page */
        $page = $this->paginate($select, ['id' => 'ASC'], $params);

        return $page;
    }

    public function existsPhone(string $phone, ?int $exceptId = null): bool
    {
        $select = $this->repository()->select()->where('phone', $phone)->andWhere('deleted_at', null);

        if ($exceptId !== null) {
            $select->andWhere('id', '!=', $exceptId);
        }

        return $select->limit(1)->fetchOne() instanceof Contact;
    }

    public function existsEmail(string $email, ?int $exceptId = null): bool
    {
        $select = $this->repository()->select()->where('email', $email)->andWhere('deleted_at', null);

        if ($exceptId !== null) {
            $select->andWhere('id', '!=', $exceptId);
        }

        return $select->limit(1)->fetchOne() instanceof Contact;
    }

    public function save(Contact $contact): void
    {
        $this->persist($contact);
    }

    public function delete(Contact $contact): void
    {
        $contact->markDeleted();
        $this->persist($contact);
    }
}
