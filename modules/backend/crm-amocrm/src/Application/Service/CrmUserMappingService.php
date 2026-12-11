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

namespace App\Module\Crm\Application\Service;

use App\Module\Auth\Domain\Entity\User;
use App\Module\Auth\Domain\Repository\UserRepositoryInterface;
use App\Module\Crm\Domain\Entity\CrmUserMapping;
use App\Shared\Amo\Domain\Enum\AmoImportEntityType;
use App\Module\Crm\Domain\Exception\AmoConnectionException;
use App\Module\Crm\Domain\Exception\CrmUserMappingException;
use App\Module\Crm\Domain\Repository\AmoRawEntityRepositoryInterface;
use App\Module\Crm\Domain\Repository\CrmUserMappingRepositoryInterface;
use App\Module\Crm\Domain\Service\AmoConnectionServiceInterface;
use App\Module\Crm\Domain\Service\AmoRawStorageInterface;
use App\Module\Crm\Domain\Service\CrmUserMappingServiceInterface;
use App\Module\Rbac\Domain\Service\RbacServiceInterface;
use DateTimeInterface;
use Throwable;

use function implode;
use function is_numeric;
use function is_string;
use function mb_strtolower;
use function strcmp;
use function trim;
use function usort;

/**
 * Список и изменение маппинга пользователей amoCRM → Finik.
 *
 * Источник пользователей amoCRM — только сырой архив (`crm_amocrm_raw_entities`):
 * сервис не ходит в amoCRM и работает даже после отключения интеграции.
 */
final readonly class CrmUserMappingService implements CrmUserMappingServiceInterface
{
    public function __construct(
        private AmoConnectionServiceInterface $connection,
        private AmoRawEntityRepositoryInterface $rawEntities,
        private AmoRawStorageInterface $storage,
        private CrmUserMappingRepositoryInterface $mappings,
        private UserRepositoryInterface $users,
        private RbacServiceInterface $rbac,
    ) {
    }

    public function listMappings(): array
    {
        $accountId = $this->accountId();
        $mappingsByAmoUser = [];
        if ($accountId !== null) {
            foreach ($this->mappings->findByAccount($accountId) as $mapping) {
                $mappingsByAmoUser[$mapping->getAmoUserId()] = $mapping;
            }
        }

        $finikUsersById = [];
        $users = [];
        foreach ($this->users->findAll() as $user) {
            $userId = $user->getId();
            if ($userId === null || $userId < 1) {
                continue;
            }

            $finikUsersById[$userId] = $user;
            $users[] = [
                'id' => $userId,
                'email' => $user->getEmail(),
                'name' => $this->userDisplayName($user),
                'roles' => $this->rbac->getRolesByUser((string) $userId),
            ];
        }
        usort($users, static fn(array $left, array $right): int => self::compareUsers($left, $right));

        $items = [];
        if ($accountId !== null) {
            foreach ($this->rawEntities->findByType($accountId, AmoImportEntityType::USERS->value) as $rawEntity) {
                try {
                    $payload = $this->storage->read($rawEntity->getStoragePath());
                } catch (Throwable) {
                    // Повреждённый/удалённый raw-файл не должен ломать весь
                    // список: администратор увидит остальных пользователей.
                    continue;
                }

                $amoUserId = self::intValue($payload['id'] ?? $rawEntity->getAmoId());
                if ($amoUserId === null) {
                    continue;
                }

                $mapping = $mappingsByAmoUser[$amoUserId] ?? null;
                $finikUserId = $mapping?->getFinikUserId();
                $finikUser = $finikUserId === null ? null : ($finikUsersById[$finikUserId] ?? null);
                $amoName = self::stringValue($payload['name'] ?? null) ?? $mapping?->getAmoName();
                $amoEmail = self::stringValue($payload['email'] ?? null) ?? $mapping?->getAmoEmail();

                $items[] = [
                    'amoUserId' => $amoUserId,
                    'amoName' => $amoName,
                    'amoEmail' => $amoEmail,
                    'finikUserId' => $finikUser?->getId(),
                    'finikUserName' => $finikUser === null ? null : $this->userDisplayName($finikUser),
                    'finikUserEmail' => $finikUser?->getEmail(),
                    'updatedAt' => $mapping?->getUpdatedAt()?->format(DateTimeInterface::ATOM),
                ];
            }
        }

        usort($items, static fn(array $left, array $right): int => self::compareUsers($left, $right, 'amo'));

        return ['items' => $items, 'users' => $users];
    }

    public function saveMapping(int $amoUserId, ?int $finikUserId): array
    {
        if ($amoUserId < 1) {
            throw CrmUserMappingException::amoUserNotFound($amoUserId);
        }

        $accountId = $this->accountId();
        if ($accountId === null) {
            throw AmoConnectionException::notConfigured();
        }

        $rawEntity = $this->rawEntities->findByKey(
            $accountId,
            AmoImportEntityType::USERS->value,
            (string) $amoUserId,
        );
        if ($rawEntity === null) {
            throw CrmUserMappingException::amoUserNotFound($amoUserId);
        }

        $finikUser = null;
        if ($finikUserId !== null) {
            $finikUser = $this->users->findById($finikUserId);
            if ($finikUser === null) {
                throw CrmUserMappingException::finikUserNotFound($finikUserId);
            }
        }

        $payload = $this->storage->read($rawEntity->getStoragePath());
        $amoName = self::stringValue($payload['name'] ?? null);
        $amoEmail = self::stringValue($payload['email'] ?? null);

        $mapping = $this->mappings->findByAmoUser($accountId, $amoUserId);
        if ($mapping === null) {
            $mapping = new CrmUserMapping($accountId, $amoUserId, $amoName, $amoEmail);
            $mapping->touch();
        } else {
            $mapping->changeAmoIdentity($amoName, $amoEmail);
        }
        $mapping->assign($finikUserId);
        $this->mappings->save($mapping);

        return $this->present($mapping, $finikUser);
    }

    public function deleteMapping(int $amoUserId): bool
    {
        if ($amoUserId < 1) {
            return false;
        }

        $accountId = $this->accountId();
        if ($accountId === null) {
            return false;
        }

        $mapping = $this->mappings->findByAmoUser($accountId, $amoUserId);
        if ($mapping === null) {
            return false;
        }

        $this->mappings->delete($mapping);

        return true;
    }

    /**
     * @return array{
     *     amoUserId: int,
     *     amoName: string|null,
     *     amoEmail: string|null,
     *     finikUserId: int|null,
     *     finikUserName: string|null,
     *     finikUserEmail: string|null,
     *     updatedAt: string|null
     * }
     */
    private function present(CrmUserMapping $mapping, ?User $finikUser): array
    {
        return [
            'amoUserId' => $mapping->getAmoUserId(),
            'amoName' => $mapping->getAmoName(),
            'amoEmail' => $mapping->getAmoEmail(),
            'finikUserId' => $finikUser?->getId(),
            'finikUserName' => $finikUser === null ? null : $this->userDisplayName($finikUser),
            'finikUserEmail' => $finikUser?->getEmail(),
            'updatedAt' => $mapping->getUpdatedAt()?->format(DateTimeInterface::ATOM),
        ];
    }

    private function accountId(): ?string
    {
        $accountId = $this->connection->getState()->accountId;

        return $accountId === null ? null : (string) $accountId;
    }

    private function userDisplayName(User $user): string
    {
        $parts = [];
        foreach ([$user->getLastName(), $user->getFirstName(), $user->getMiddleName()] as $part) {
            if ($part !== null && trim($part) !== '') {
                $parts[] = trim($part);
            }
        }

        return $parts === [] ? $user->getEmail() : implode(' ', $parts);
    }

    /**
     * @param array<array-key, mixed> $left
     * @param array<array-key, mixed> $right
     */
    private static function compareUsers(array $left, array $right, string $prefix = ''): int
    {
        $leftName = $left[$prefix . 'name'] ?? null;
        $rightName = $right[$prefix . 'name'] ?? null;
        $leftEmail = $left[$prefix . 'email'] ?? null;
        $rightEmail = $right[$prefix . 'email'] ?? null;
        $leftLabel = is_string($leftName) && trim($leftName) !== ''
            ? $leftName
            : (is_string($leftEmail) ? $leftEmail : '');
        $rightLabel = is_string($rightName) && trim($rightName) !== ''
            ? $rightName
            : (is_string($rightEmail) ? $rightEmail : '');

        $comparison = strcmp(mb_strtolower($leftLabel), mb_strtolower($rightLabel));
        if ($comparison !== 0) {
            return $comparison;
        }

        $leftId = $prefix === 'amo' ? (int) ($left['amoUserId'] ?? 0) : (int) ($left['id'] ?? 0);
        $rightId = $prefix === 'amo' ? (int) ($right['amoUserId'] ?? 0) : (int) ($right['id'] ?? 0);

        return $leftId <=> $rightId;
    }

    private static function intValue(mixed $value): ?int
    {
        if (!is_numeric($value)) {
            return null;
        }

        $int = (int) $value;

        return $int > 0 ? $int : null;
    }

    private static function stringValue(mixed $value): ?string
    {
        if (!is_string($value)) {
            return null;
        }

        $value = trim($value);

        return $value === '' ? null : $value;
    }
}
