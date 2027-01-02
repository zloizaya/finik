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

namespace App\Module\Bank\Application\Service;

use App\Module\Bank\Domain\Entity\BankConnection;
use App\Module\Bank\Domain\Entity\BankSyncLog;
use App\Module\Bank\Domain\Enum\BankSyncStatus;
use App\Module\Bank\Domain\Exception\BankAuthenticationException;
use App\Module\Bank\Domain\Exception\BankConnectionNotFoundException;
use App\Module\Bank\Domain\Repository\BankConnectionRepositoryInterface;
use App\Module\Bank\Domain\Repository\BankSyncLogRepositoryInterface;
use App\Module\Bank\Domain\Service\BankConnectionServiceInterface;
use App\Module\Bank\Domain\Service\BankCorrespondentDto;
use App\Module\Bank\Domain\Service\BankCorrespondentSyncResult;
use App\Module\Bank\Domain\Service\BankCorrespondentSyncServiceInterface;
use App\Module\Bank\Domain\Service\BankPartyClassifier;
use App\Module\Contact\Domain\Repository\ContactRepositoryInterface;
use App\Module\Contact\Domain\Service\ContactServiceInterface;
use App\Module\Counterparty\Application\Service\CounterpartyRequisiteSynchronizer;
use App\Module\Counterparty\Domain\Entity\Counterparty;
use App\Module\Counterparty\Domain\Repository\CounterpartyRepositoryInterface;
use DateTimeImmutable;
use Psr\Log\LoggerInterface;
use Throwable;

use function array_values;
use function implode;
use function is_array;
use function iterator_to_array;
use function mb_strlen;
use function mb_substr;
use function preg_replace;
use function trim;

/**
 * Синхронизация справочника контрагентов банка в самостоятельный модуль Counterparty.
 */
final class BankCorrespondentSyncService implements BankCorrespondentSyncServiceInterface
{
    private const SYNC_TYPE = 'correspondent';

    public function __construct(
        private readonly BankConnectionRepositoryInterface $connectionRepository,
        private readonly BankSyncLogRepositoryInterface $syncLogRepository,
        private readonly BankProviderRegistry $providerRegistry,
        private readonly BankConnectionServiceInterface $connectionService,
        private readonly CounterpartyRepositoryInterface $counterpartyRepository,
        private readonly BankPartyClassifier $partyClassifier,
        private readonly ContactRepositoryInterface $contactRepository,
        private readonly ContactServiceInterface $contactService,
        private readonly LoggerInterface $logger,
        private readonly CounterpartyRequisiteSynchronizer $requisiteSynchronizer,
    ) {
    }

    public function syncCorrespondents(int $connectionId, bool $dryRun = false): BankCorrespondentSyncResult
    {
        $connection = $this->connectionRepository->findById($connectionId);
        if ($connection === null) {
            throw BankConnectionNotFoundException::forId($connectionId);
        }

        $credentials = $this->connectionService->decryptCredentials($connection);
        $provider = $this->providerRegistry->get($connection->getProviderCode());

        try {
            $accessToken = $provider->authenticate($credentials);
            $dtos = $provider->fetchCorrespondents($credentials, $accessToken);
        } catch (BankAuthenticationException $e) {
            $this->saveLog($connection, BankSyncStatus::FAILED->value, 0, $e->getMessage());
            throw $e;
        } catch (Throwable $e) {
            $this->logger->error('Bank counterparties fetch failed.', ['error' => $e->getMessage()]);
            $this->saveLog($connection, BankSyncStatus::PARTIAL->value, 0, 'Fetch failed: ' . $e->getMessage());

            return new BankCorrespondentSyncResult(
                BankSyncStatus::PARTIAL->value,
                0,
                0,
                0,
                ['Fetch failed: ' . $e->getMessage()],
            );
        }

        $created = 0;
        $updated = 0;
        $contactsCreated = 0;
        $contactsUpdated = 0;
        $failed = 0;
        $errors = [];
        $syncedAt = new DateTimeImmutable();

        foreach ($this->iterate($dtos) as $dto) {
            try {
                $identityKey = $this->identityKey($dto);
                if ($identityKey === null) {
                    ++$failed;
                    $errors[] = 'Counterparty without external id and inn/accountNumber skipped.';
                    $this->logger->warning(
                        'Bank counterparty without identity skipped.',
                        ['name' => $dto->getName(), 'inn' => $dto->getInn()],
                    );
                    continue;
                }

                if (!$this->partyClassifier->isLegalEntity(
                    $dto->getName(),
                    $dto->getInn(),
                    $dto->getKpp(),
                    $dto->getOgrn(),
                )) {
                    $fullName = $this->normalizeContactName($dto->getName());
                    $existingContact = $this->contactRepository->findByFullName($fullName);
                    if ($existingContact !== null) {
                        ++$contactsUpdated;
                    } else {
                        if (!$dryRun) {
                            $this->contactService->create($fullName);
                        }
                        ++$contactsCreated;
                    }
                    continue;
                }

                $existing = $this->resolveExisting($dto);

                if ($existing !== null) {
                    $changed = $existing->updateFromDto($this->toCounterpartyDto($dto), $syncedAt);
                    if ($changed && !$dryRun) {
                        $this->counterpartyRepository->save($existing);
                    }
                    if (!$dryRun && $existing->getId() !== null) {
                        $this->requisiteSynchronizer->syncFromLegacyBankFields(
                            $existing->getId(),
                            $dto->getAccountNumber(),
                            $dto->getBankName(),
                            $dto->getBik(),
                            $dto->getCorrespondentAccount(),
                        );
                    }
                    if ($changed) {
                        ++$updated;
                    }
                } else {
                    $counterparty = $this->fromDto($dto, $identityKey);
                    if (!$dryRun) {
                        $this->counterpartyRepository->save($counterparty);
                        if ($counterparty->getId() !== null) {
                            $this->requisiteSynchronizer->syncFromLegacyBankFields(
                                $counterparty->getId(),
                                $dto->getAccountNumber(),
                                $dto->getBankName(),
                                $dto->getBik(),
                                $dto->getCorrespondentAccount(),
                            );
                        }
                    }
                    ++$created;
                }
            } catch (Throwable $e) {
                ++$failed;
                $errors[] = 'Error processing "' . ($dto->getName() ?? 'unknown') . '": ' . $e->getMessage();
                $this->logger->error(
                    'Bank counterparty mapping failed.',
                    ['name' => $dto->getName(), 'error' => $e->getMessage()],
                );
            }
        }

        $status = $failed === 0
            ? BankSyncStatus::SUCCESS->value
            : BankSyncStatus::PARTIAL->value;

        $this->saveLog(
            $connection,
            $status,
            $created + $updated + $failed,
            $errors === [] ? null : implode("\n", $errors),
        );

        return new BankCorrespondentSyncResult(
            $status,
            $created,
            $updated,
            $failed,
            $errors,
            $contactsCreated,
            $contactsUpdated,
        );
    }

    private function normalizeContactName(?string $name): string
    {
        $fullName = trim(preg_replace('/\s+/u', ' ', $name ?? '') ?? '');
        $fullName = mb_substr($fullName, 0, 255);
        if (mb_strlen($fullName) < 2) {
            throw new \InvalidArgumentException('Bank correspondent individual has no full name.');
        }

        return $fullName;
    }

    /**
     * @param iterable<BankCorrespondentDto> $dtos
     *
     * @return list<BankCorrespondentDto>
     */
    private function iterate(iterable $dtos): array
    {
        if (is_array($dtos)) {
            return array_values($dtos);
        }

        /** @var list<BankCorrespondentDto> $list */
        $list = iterator_to_array($dtos, false);

        return $list;
    }

    private function fromDto(BankCorrespondentDto $dto, string $externalId): Counterparty
    {
        return new Counterparty(
            $externalId,
            $dto->getName(),
            $dto->getInn(),
            $dto->getKpp(),
            $dto->getOgrn(),
            $dto->getAccountNumber(),
            $dto->getBankName(),
            $dto->getBik(),
            $dto->getCorrespondentAccount(),
            $dto->getRawPayload(),
            new DateTimeImmutable(),
        );
    }

    private function toCounterpartyDto(BankCorrespondentDto $dto): \App\Module\Counterparty\Domain\Service\CounterpartyDto
    {
        return new \App\Module\Counterparty\Domain\Service\CounterpartyDto(
            $dto->getExternalId(),
            $dto->getName(),
            $dto->getInn(),
            $dto->getKpp(),
            $dto->getOgrn(),
            $dto->getAccountNumber(),
            $dto->getBankName(),
            $dto->getBik(),
            $dto->getCorrespondentAccount(),
            $dto->getRawPayload(),
        );
    }

    /**
     * Ищет существующего контрагента по ключу: externalId, потом composite (inn + accountNumber).
     */
    private function resolveExisting(BankCorrespondentDto $dto): ?Counterparty
    {
        if ($dto->getExternalId() !== null && trim($dto->getExternalId()) !== '') {
            $found = $this->counterpartyRepository->findByExternalId($dto->getExternalId());
            if ($found !== null) {
                return $found;
            }
        }

        if ($dto->getInn() !== null && $dto->getAccountNumber() !== null) {
            $byComposite = $this->counterpartyRepository->findByCompositeKey($dto->getInn(), $dto->getAccountNumber());
            if ($byComposite !== null) {
                return $byComposite;
            }
        }

        if ($dto->getInn() !== null && trim($dto->getInn()) !== '') {
            return $this->counterpartyRepository->findByInn(trim($dto->getInn()));
        }

        return null;
    }

    /**
     * Вычисляет ключ внешнего идентификатора для новой сущности из DTO.
     *
     * Возвращает null, если идентифицировать невозможно (нужно пропустить).
     */
    private function identityKey(BankCorrespondentDto $dto): ?string
    {
        $externalId = $dto->getExternalId();
        if ($externalId !== null && trim($externalId) !== '') {
            return trim($externalId);
        }

        $inn = $dto->getInn();
        $account = $dto->getAccountNumber();
        if ($inn !== null && trim($inn) !== '' && $account !== null && trim($account) !== '') {
            return 'composite:' . $inn . ':' . $account;
        }

        return null;
    }

    private function saveLog(
        BankConnection $connection,
        string $status,
        int $operationsCount,
        ?string $errorMessage,
    ): void {
        $this->syncLogRepository->save(
            new BankSyncLog($connection, self::SYNC_TYPE, $status, null, null, $operationsCount, $errorMessage),
        );
    }
}