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

namespace App\Module\SberCorrespondent\Application\Service;

use App\Module\SberCorrespondent\Domain\Entity\SberCorrespondent;
use App\Module\SberCorrespondent\Domain\Repository\SberCorrespondentRepositoryInterface;
use App\Module\SberStatement\Domain\Service\SberAccessTokenProviderInterface;
use App\Module\SberCorrespondent\Domain\Service\SberCorrespondentFetcherInterface;
use App\Module\SberCorrespondent\Domain\Service\SberCorrespondentSyncResult;
use App\Module\SberCorrespondent\Domain\Service\SberCorrespondentSyncServiceInterface;
use App\Shared\Domain\Exception\SberAuthenticationException;
use DateTimeImmutable;
use Psr\Log\LoggerInterface;
use Throwable;

final class SberCorrespondentSyncService implements SberCorrespondentSyncServiceInterface
{
    public function __construct(
        private readonly SberCorrespondentFetcherInterface $fetcher,
        private readonly SberAccessTokenProviderInterface $tokenProvider,
        private readonly SberCorrespondentMappingService $mappingService,
        private readonly SberCorrespondentRepositoryInterface $correspondentRepository,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function syncCorrespondents(bool $dryRun = false): SberCorrespondentSyncResult
    {
        $token = $this->tokenProvider->getAccessToken();

        try {
            $dtos = $this->fetcher->fetchCorrespondents($token);
        } catch (SberAuthenticationException $e) {
            throw $e;
        } catch (Throwable $e) {
            $this->logger->error('Sber correspondents fetch failed.', ['error' => $e->getMessage()]);

            return new SberCorrespondentSyncResult(
                SberCorrespondentSyncResult::STATUS_PARTIAL,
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
                    $errors[] = 'Correspondent without external id and inn/accountNumber skipped.';
                    $this->logger->warning(
                        'Sber correspondent without identity skipped.',
                        ['name' => $dto->getName(), 'inn' => $dto->getInn()],
                    );
                    continue;
                }

                $existing = $this->mappingService->resolveExisting($dto);

                if ($existing !== null) {
                    $changed = $this->mappingService->updateFromDto($existing, $dto, $syncedAt);
                    if ($changed && !$dryRun) {
                        $this->correspondentRepository->save($existing);
                    }
                    if ($changed) {
                        ++$updated;
                    }
                } else {
                    $correspondent = $this->mappingService->fromDto($dto, $identityKey);
                    if (!$dryRun) {
                        $this->correspondentRepository->save($correspondent);
                    }
                    ++$created;
                }
            } catch (Throwable $e) {
                ++$failed;
                $errors[] = 'Error processing "' . ($dto->getName() ?? 'unknown') . '": ' . $e->getMessage();
                $this->logger->error(
                    'Sber correspondent mapping failed.',
                    ['name' => $dto->getName(), 'error' => $e->getMessage()],
                );
            }
        }

        $status = $failed === 0
            ? SberCorrespondentSyncResult::STATUS_SUCCESS
            : SberCorrespondentSyncResult::STATUS_PARTIAL;

        return new SberCorrespondentSyncResult($status, $created, $updated, $failed, $errors);
    }

    public function search(string $search, int $limit, int $offset): array
    {
        return $this->correspondentRepository->search($search, $limit, $offset);
    }

    public function findById(int $id): ?SberCorrespondent
    {
        return $this->correspondentRepository->findById($id);
    }
}