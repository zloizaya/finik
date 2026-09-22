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

namespace App\Module\Counterparty\Application\Service;

use App\Module\Counterparty\Domain\Entity\Counterparty;
use App\Module\Counterparty\Domain\Repository\CounterpartyRepositoryInterface;
use App\Module\Counterparty\Domain\Service\CounterpartyFetcherInterface;
use App\Module\Counterparty\Domain\Service\CounterpartySyncResult;
use App\Module\Counterparty\Domain\Service\CounterpartySyncServiceInterface;
use App\Module\SberStatement\Domain\Service\SberAccessTokenProviderInterface;
use App\Shared\Domain\Exception\SberAuthenticationException;
use DateTimeImmutable;
use Psr\Log\LoggerInterface;
use Throwable;

final class CounterpartySyncService implements CounterpartySyncServiceInterface
{
    public function __construct(
        private readonly CounterpartyFetcherInterface $fetcher,
        private readonly SberAccessTokenProviderInterface $tokenProvider,
        private readonly CounterpartyMappingService $mappingService,
        private readonly CounterpartyRepositoryInterface $counterpartyRepository,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function syncCounterparties(bool $dryRun = false): CounterpartySyncResult
    {
        $token = $this->tokenProvider->getAccessToken();

        try {
            $dtos = $this->fetcher->fetchCounterparties($token);
        } catch (SberAuthenticationException $e) {
            throw $e;
        } catch (Throwable $e) {
            $this->logger->error('Sber counterparties fetch failed.', ['error' => $e->getMessage()]);

            return new CounterpartySyncResult(
                CounterpartySyncResult::STATUS_PARTIAL,
                0,
                0,
                0,
                ['Fetch failed: ' . $e->getMessage()],
            );
        }

        $created = 0;
        $updated = 0;
        $failed = 0;
        $errors = [];
        $syncedAt = new DateTimeImmutable();

        foreach ($dtos as $dto) {
            try {
                $identityKey = $this->mappingService->identityKey($dto);
                if ($identityKey === null) {
                    ++$failed;
                    $errors[] = 'Counterparty without external id and inn/accountNumber skipped.';
                    $this->logger->warning(
                        'Sber counterparty without identity skipped.',
                        ['name' => $dto->getName(), 'inn' => $dto->getInn()],
                    );
                    continue;
                }

                $existing = $this->mappingService->resolveExisting($dto);

                if ($existing !== null) {
                    $changed = $this->mappingService->updateFromDto($existing, $dto, $syncedAt);
                    if ($changed && !$dryRun) {
                        $this->counterpartyRepository->save($existing);
                    }
                    if ($changed) {
                        ++$updated;
                    }
                } else {
                    $counterparty = $this->mappingService->fromDto($dto, $identityKey);
                    if (!$dryRun) {
                        $this->counterpartyRepository->save($counterparty);
                    }
                    ++$created;
                }
            } catch (Throwable $e) {
                ++$failed;
                $errors[] = 'Error processing "' . ($dto->getName() ?? 'unknown') . '": ' . $e->getMessage();
                $this->logger->error(
                    'Sber counterparty mapping failed.',
                    ['name' => $dto->getName(), 'error' => $e->getMessage()],
                );
            }
        }

        $status = $failed === 0
            ? CounterpartySyncResult::STATUS_SUCCESS
            : CounterpartySyncResult::STATUS_PARTIAL;

        return new CounterpartySyncResult($status, $created, $updated, $failed, $errors);
    }
}