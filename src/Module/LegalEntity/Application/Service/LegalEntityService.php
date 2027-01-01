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

namespace App\Module\LegalEntity\Application\Service;

use App\Module\Audit\Domain\Enum\AuditAction;
use App\Module\Audit\Domain\Service\AuditServiceInterface;
use App\Module\Auth\Domain\Exception\UserNotFoundException;
use App\Module\Auth\Domain\Repository\UserRepositoryInterface;
use App\Module\LegalEntity\Domain\Entity\LegalEntity;
use App\Module\LegalEntity\Domain\Entity\UserLegalEntityAccess;
use App\Module\LegalEntity\Domain\Exception\LegalEntityAccessAlreadyExistsException;
use App\Module\LegalEntity\Domain\Exception\LegalEntityAccessNotFoundException;
use App\Module\LegalEntity\Domain\Exception\LegalEntityAlreadyExistsException;
use App\Module\LegalEntity\Domain\Exception\LegalEntityNotFoundException;
use App\Module\LegalEntity\Domain\Repository\LegalEntityAccessRepositoryInterface;
use App\Module\LegalEntity\Domain\Repository\LegalEntityRepositoryInterface;
use App\Module\LegalEntity\Domain\Service\LegalEntityAccessServiceInterface;
use App\Module\LegalEntity\Domain\Service\LegalEntityServiceInterface;
use App\Module\Report\Domain\Service\ReportServiceInterface;
use App\Module\Settings\Domain\Service\SettingsServiceInterface;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use DateTimeImmutable;

use function array_key_exists;
use function strtoupper;
use function trim;

final class LegalEntityService implements LegalEntityServiceInterface, LegalEntityAccessServiceInterface
{
    private const ENTITY_TYPE = 'legal_entity';

    private const ENTITY_TYPE_ACCESS = 'legal_entity_access';

    public function __construct(
        private readonly LegalEntityRepositoryInterface $legalEntityRepository,
        private readonly LegalEntityAccessRepositoryInterface $accessRepository,
        private readonly ReportServiceInterface $reportService,
        private readonly SettingsServiceInterface $settingsService,
        private readonly UserRepositoryInterface $userRepository,
        private readonly AuditServiceInterface $auditService,
        private readonly ConsolidatedReportCalculator $calculator,
    ) {
    }

    public function create(array $data): LegalEntity
    {
        $name = trim((string) ($data['name'] ?? ''));
        if ($name === '') {
            throw new \InvalidArgumentException('Legal entity name must not be empty.');
        }
        if ($this->legalEntityRepository->findByName($name) !== null) {
            throw LegalEntityAlreadyExistsException::forName($name);
        }

        $inn = $this->nullableString($data['inn'] ?? null);
        if ($inn !== null && $this->legalEntityRepository->findByInn($inn) !== null) {
            throw LegalEntityAlreadyExistsException::forInn($inn);
        }

        $legalEntity = new LegalEntity(
            name: $name,
            inn: $inn,
            kpp: $this->nullableString($data['kpp'] ?? null),
            ogrn: $this->nullableString($data['ogrn'] ?? null),
            taxRegime: (string) ($data['taxRegime'] ?? 'usn_income'),
            taxRate: $this->nullableInt($data['taxRate'] ?? null),
            region: $this->nullableString($data['region'] ?? null),
            currency: (string) ($data['currency'] ?? 'RUB'),
            isActive: !array_key_exists('isActive', $data) || (bool) $data['isActive'],
            bankAccount: $this->nullableString($data['bankAccount'] ?? null),
            bankBik: $this->nullableString($data['bankBik'] ?? null),
            bankName: $this->nullableString($data['bankName'] ?? null),
            bankCorrespondentAccount: $this->nullableString($data['bankCorrespondentAccount'] ?? null),
            directorName: $this->nullableString($data['directorName'] ?? null),
            directorStatus: $this->nullableString($data['directorStatus'] ?? null),
            directorBasis: $this->nullableString($data['directorBasis'] ?? null),
            logo: $this->nullableString($data['logo'] ?? null),
            signature: $this->nullableString($data['signature'] ?? null),
            stamp: $this->nullableString($data['stamp'] ?? null),
        );

        $this->legalEntityRepository->save($legalEntity);
        $this->auditService->log(self::ENTITY_TYPE, (string) $legalEntity->getId(), AuditAction::Create);

        return $legalEntity;
    }

    public function findById(int $id): ?LegalEntity
    {
        return $this->legalEntityRepository->findById($id);
    }

    public function findByIds(array $ids, ?array $allowedIds = null): array
    {
        if ($allowedIds === []) {
            return [];
        }

        $legalEntities = $this->legalEntityRepository->findByIds($ids);

        if ($allowedIds === null) {
            return $legalEntities;
        }

        return array_values(array_filter(
            $legalEntities,
            static fn (LegalEntity $legalEntity): bool => in_array($legalEntity->getId(), $allowedIds, true),
        ));
    }

    public function findPage(PaginationParams $params, ?string $status = null, ?array $allowedIds = null, ?string $search = null): PaginatedResult
    {
        return $this->legalEntityRepository->findPage($params, $status, $allowedIds, $search);
    }

    public function update(int $id, array $changes): LegalEntity
    {
        $legalEntity = $this->getLegalEntity($id);
        $before = $this->snapshot($legalEntity);

        if (array_key_exists('name', $changes)) {
            $name = trim((string) $changes['name']);
            if ($name === '') {
                throw new \InvalidArgumentException('Legal entity name must not be empty.');
            }
            $existing = $this->legalEntityRepository->findByName($name);
            if ($existing !== null && $existing->getId() !== $legalEntity->getId()) {
                throw LegalEntityAlreadyExistsException::forName($name);
            }
            $legalEntity->changeName($name);
        }

        if (array_key_exists('inn', $changes)) {
            $inn = $this->nullableString($changes['inn']);
            if ($inn !== null) {
                $existing = $this->legalEntityRepository->findByInn($inn);
                if ($existing !== null && $existing->getId() !== $legalEntity->getId()) {
                    throw LegalEntityAlreadyExistsException::forInn($inn);
                }
            }
            $legalEntity->changeInn($inn);
        }

        if (array_key_exists('kpp', $changes)) {
            $legalEntity->changeKpp($this->nullableString($changes['kpp']));
        }
        if (array_key_exists('ogrn', $changes)) {
            $legalEntity->changeOgrn($this->nullableString($changes['ogrn']));
        }
        if (array_key_exists('taxRegime', $changes)) {
            $legalEntity->changeTaxRegime((string) $changes['taxRegime']);
        }
        if (array_key_exists('taxRate', $changes)) {
            $legalEntity->changeTaxRate($this->nullableInt($changes['taxRate']));
        }
        if (array_key_exists('region', $changes)) {
            $legalEntity->changeRegion($this->nullableString($changes['region']));
        }
        if (array_key_exists('currency', $changes)) {
            $legalEntity->changeCurrency((string) $changes['currency']);
        }
        if (array_key_exists('isActive', $changes)) {
            $legalEntity->setActive((bool) $changes['isActive']);
        }
        if (array_key_exists('bankAccount', $changes)) {
            $legalEntity->changeBankAccount($this->nullableString($changes['bankAccount']));
        }
        if (array_key_exists('bankBik', $changes)) {
            $legalEntity->changeBankBik($this->nullableString($changes['bankBik']));
        }
        if (array_key_exists('bankName', $changes)) {
            $legalEntity->changeBankName($this->nullableString($changes['bankName']));
        }
        if (array_key_exists('bankCorrespondentAccount', $changes)) {
            $legalEntity->changeBankCorrespondentAccount($this->nullableString($changes['bankCorrespondentAccount']));
        }
        if (array_key_exists('directorName', $changes)) {
            $legalEntity->changeDirectorName($this->nullableString($changes['directorName']));
        }
        if (array_key_exists('directorStatus', $changes)) {
            $legalEntity->changeDirectorStatus($this->nullableString($changes['directorStatus']));
        }
        if (array_key_exists('directorBasis', $changes)) {
            $legalEntity->changeDirectorBasis($this->nullableString($changes['directorBasis']));
        }
        if (array_key_exists('logo', $changes)) {
            $legalEntity->changeLogo($this->nullableString($changes['logo']));
        }
        if (array_key_exists('signature', $changes)) {
            $legalEntity->changeSignature($this->nullableString($changes['signature']));
        }
        if (array_key_exists('stamp', $changes)) {
            $legalEntity->changeStamp($this->nullableString($changes['stamp']));
        }

        $this->legalEntityRepository->save($legalEntity);
        $this->auditUpdateWithDiff($legalEntity, $before);

        return $legalEntity;
    }

    public function delete(int $id): void
    {
        $legalEntity = $this->getLegalEntity($id);
        // Строки доступа уходят каскадом FK (ON DELETE CASCADE), а кошельки,
        // контрагенты, договора и т.п. — SET NULL: объекты остаются в системе,
        // но перестают принадлежать юрлицу.
        $this->legalEntityRepository->delete($legalEntity);
        $this->auditService->log(self::ENTITY_TYPE, (string) $id, AuditAction::Delete);
    }

    public function consolidatedReport(
        DateTimeImmutable $from,
        DateTimeImmutable $to,
        int|array|null $legalEntityId = null,
        ?string $baseCurrency = null,
    ): array {
        $entities = $this->resolveEntities($legalEntityId);
        $resolvedBaseCurrency = strtoupper($baseCurrency ?? $this->settingsService->getDefaultCurrency());

        $rows = [];
        $warnings = [];

        foreach ($entities as $entity) {
            $entityId = (int) $entity->getId();
            $scope = [$entityId];
            $profitAndLoss = $this->reportService->incomeStatement($from, $to, $baseCurrency, null, $scope);
            $cashFlow = $this->reportService->cashFlow($from, $to, $baseCurrency, null, $scope);
            $balance = $this->reportService->balanceSheet($to, $baseCurrency, null, $scope);

            $rows[] = [
                'legalEntityId' => $entityId,
                'name' => $entity->getName(),
                'taxRegime' => $entity->getTaxRegimeValue(),
                'taxRate' => $entity->getTaxRate(),
                'income' => $profitAndLoss['income'],
                'expense' => $profitAndLoss['expense'],
                'profit' => $profitAndLoss['profit'],
                'netChange' => $cashFlow['netChange'],
                'assets' => $balance['assets'],
            ];

            foreach ([$profitAndLoss, $cashFlow, $balance] as $report) {
                foreach ($report['warnings'] as $warning) {
                    $warnings[] = $warning;
                }
            }
        }

        return $this->calculator->calculate(
            $from->format('Y-m-d'),
            $to->format('Y-m-d'),
            $resolvedBaseCurrency,
            $rows,
            $warnings,
        );
    }

    public function accessibleIds(string $userId): ?array
    {
        if (!ctype_digit($userId)) {
            return null;
        }

        $ids = $this->accessRepository->findEntityIdsByUser((int) $userId);

        // Строк нет — ограничение не задано (семантика «сверху», как у скоупов роли).
        return $ids === [] ? null : $ids;
    }

    public function listAccess(int $legalEntityId): array
    {
        $this->getLegalEntity($legalEntityId);

        return $this->accessRepository->findByEntity($legalEntityId);
    }

    public function grant(int $legalEntityId, int $userId): UserLegalEntityAccess
    {
        $this->getLegalEntity($legalEntityId);

        if ($this->userRepository->findById($userId) === null) {
            throw UserNotFoundException::forId($userId);
        }

        if ($this->accessRepository->findByUserAndEntity($userId, $legalEntityId) !== null) {
            throw LegalEntityAccessAlreadyExistsException::forUser($userId);
        }

        $access = new UserLegalEntityAccess($userId, $legalEntityId);
        $this->accessRepository->save($access);
        $this->auditService->log(
            self::ENTITY_TYPE_ACCESS,
            $legalEntityId . ':' . $userId,
            AuditAction::Create,
        );

        return $access;
    }

    public function revoke(int $legalEntityId, int $userId): void
    {
        $this->getLegalEntity($legalEntityId);

        $access = $this->accessRepository->findByUserAndEntity($userId, $legalEntityId);

        if ($access === null) {
            throw LegalEntityAccessNotFoundException::forUser($userId);
        }

        $this->accessRepository->delete($access);
        $this->auditService->log(
            self::ENTITY_TYPE_ACCESS,
            $legalEntityId . ':' . $userId,
            AuditAction::Delete,
        );
    }

    /**
     * @param int|list<int>|null $filter
     * @return list<LegalEntity>
     */
    private function resolveEntities(int|array|null $filter): array
    {
        if ($filter === null) {
            return $this->legalEntityRepository->findAll();
        }

        if (is_int($filter)) {
            return [$this->getLegalEntity($filter)];
        }

        return $this->legalEntityRepository->findByIds($filter);
    }

    private function getLegalEntity(int $id): LegalEntity
    {
        $legalEntity = $this->legalEntityRepository->findById($id);

        if ($legalEntity === null) {
            throw LegalEntityNotFoundException::forId($id);
        }

        return $legalEntity;
    }

    /** @return array<string, mixed> */
    private function snapshot(LegalEntity $legalEntity): array
    {
        return [
            'name' => $legalEntity->getName(),
            'inn' => $legalEntity->getInn(),
            'kpp' => $legalEntity->getKpp(),
            'ogrn' => $legalEntity->getOgrn(),
            'taxRegime' => $legalEntity->getTaxRegimeValue(),
            'taxRate' => $legalEntity->getTaxRate(),
            'region' => $legalEntity->getRegion(),
            'currency' => $legalEntity->getCurrency(),
            'isActive' => $legalEntity->isActive(),
            'bankAccount' => $legalEntity->getBankAccount(),
            'bankBik' => $legalEntity->getBankBik(),
            'bankName' => $legalEntity->getBankName(),
            'bankCorrespondentAccount' => $legalEntity->getBankCorrespondentAccount(),
            'directorName' => $legalEntity->getDirectorName(),
            'directorStatus' => $legalEntity->getDirectorStatus(),
            'directorBasis' => $legalEntity->getDirectorBasis(),
            'logo' => $legalEntity->getLogo(),
            'signature' => $legalEntity->getSignature(),
            'stamp' => $legalEntity->getStamp(),
        ];
    }

    /**
     * @param array<string, mixed> $before
     */
    private function auditUpdateWithDiff(LegalEntity $legalEntity, array $before): void
    {
        $changes = $this->auditService->diff($before, $this->snapshot($legalEntity));

        if ($changes === []) {
            return;
        }

        $this->auditService->log(
            self::ENTITY_TYPE,
            (string) $legalEntity->getId(),
            AuditAction::Update,
            null,
            $changes,
        );
    }

    private function nullableString(mixed $value): ?string
    {
        if ($value === null || trim((string) $value) === '') {
            return null;
        }

        return trim((string) $value);
    }

    private function nullableInt(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        return (int) $value;
    }
}
