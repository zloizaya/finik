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

use App\Module\Audit\Domain\Enum\AuditAction;
use App\Module\Audit\Domain\Service\AuditServiceInterface;
use App\Module\Counterparty\Domain\Entity\Counterparty;
use App\Module\Counterparty\Domain\Enum\CounterpartyStatus;
use App\Module\Counterparty\Domain\Exception\CounterpartyNotFoundException;
use App\Module\Counterparty\Domain\Exception\CounterpartyValidationException;
use App\Module\Counterparty\Domain\Repository\CounterpartyRepositoryInterface;
use App\Module\Counterparty\Domain\Service\CounterpartyEnrichmentServiceInterface;
use App\Module\DaData\Domain\Service\DaDataClientInterface;
use App\Module\DaData\Domain\ValueObject\PartySuggestion;

use function array_slice;
use function count;
use function max;
use function mb_stripos;
use function sprintf;
use function trim;

use const MB_CASE_FOLD;

/**
 * Обогащение контрагентов данными DaData.
 */
final readonly class CounterpartyEnrichmentService implements CounterpartyEnrichmentServiceInterface
{
    private const FRESH_HOURS = 24;
    private const DEFAULT_LIMIT = 100;
    private const MAX_LIMIT = 1000;

    public function __construct(
        private CounterpartyRepositoryInterface $counterpartyRepository,
        private DaDataClientInterface $daDataClient,
        private AuditServiceInterface $auditService,
    ) {
    }

    public function enrich(int $id, bool $force = false): array
    {
        $counterparty = $this->counterpartyRepository->findById($id);
        if ($counterparty === null) {
            throw CounterpartyNotFoundException::forId($id);
        }

        $inn = trim((string) $counterparty->getInn());
        if ($inn === '') {
            throw CounterpartyValidationException::innRequired();
        }

        if (!$force && $counterparty->getDadataSyncedAt() !== null
            && $counterparty->getDadataSyncedAt()->getTimestamp() > time() - self::FRESH_HOURS * 3600
        ) {
            return ['enriched' => false, 'reason' => 'fresh', 'changes' => []];
        }

        $suggestion = $this->daDataClient->findPartyByInn($inn);
        if ($suggestion === null) {
            return ['enriched' => false, 'reason' => 'not_found', 'changes' => []];
        }

        $changes = $this->apply($counterparty, $suggestion, $force);
        $counterparty->touchDadataSyncedAt(new \DateTimeImmutable());
        $counterparty->changeDadataPayload($suggestion->raw);
        $this->counterpartyRepository->save($counterparty);
        $this->auditService->log(
            'counterparty',
            (string) $id,
            AuditAction::Update,
            null,
            ['action' => 'enrich', 'changes' => $changes],
        );

        return ['enriched' => true, 'changes' => $changes];
    }

    public function enrichBulk(array $options = []): array
    {
        $limit = $options['limit'] ?? self::DEFAULT_LIMIT;
        $limit = is_numeric($limit) ? (int) $limit : self::DEFAULT_LIMIT;
        if ($limit < 1) {
            throw CounterpartyValidationException::invalidBulkLimit($limit);
        }
        $limit = max(1, min($limit, self::MAX_LIMIT));

        $force = (bool) ($options['force'] ?? false);
        $apply = (bool) ($options['apply'] ?? false);
        $filter = trim((string) ($options['filter'] ?? ''));
        $ids = $options['ids'] ?? null;

        $candidates = [];
        if (is_array($ids) && $ids !== []) {
            foreach (array_slice($ids, 0, $limit) as $id) {
                $counterparty = $this->counterpartyRepository->findById((int) $id);
                if ($counterparty !== null && $this->matchesFilter($counterparty, $filter)) {
                    $candidates[] = $counterparty;
                }
            }
        } else {
            foreach ($this->counterpartyRepository->findAllActive() as $counterparty) {
                if (count($candidates) >= $limit) {
                    break;
                }
                if ($this->matchesFilter($counterparty, $filter)) {
                    $candidates[] = $counterparty;
                }
            }
        }

        $preview = [];
        foreach ($candidates as $counterparty) {
            $preview[] = [
                'id' => $counterparty->getId(),
                'name' => $counterparty->getName(),
                'inn' => $counterparty->getInn(),
                'hasInn' => trim((string) $counterparty->getInn()) !== '',
            ];
        }

        if (!$apply) {
            return [
                'applied' => 0,
                'skipped' => count($candidates),
                'errors' => [],
                'candidates' => $preview,
            ];
        }

        $applied = 0;
        $skipped = 0;
        $errors = [];
        foreach ($candidates as $counterparty) {
            $id = (int) $counterparty->getId();
            try {
                $result = $this->enrich($id, $force);
                if (($result['enriched'] ?? false) === true) {
                    $applied++;
                } else {
                    $skipped++;
                }
            } catch (\Throwable $e) {
                $errors[] = ['id' => $id, 'message' => $e->getMessage()];
            }
        }

        $this->auditService->log(
            'counterparty',
            'bulk',
            AuditAction::Update,
            null,
            ['action' => 'enrich-bulk', 'applied' => $applied, 'skipped' => $skipped, 'errors' => count($errors)],
        );

        return [
            'applied' => $applied,
            'skipped' => $skipped,
            'errors' => $errors,
            'candidates' => $preview,
        ];
    }

    private function matchesFilter(Counterparty $counterparty, string $filter): bool
    {
        if ($filter === '') {
            return true;
        }

        return mb_stripos($counterparty->getName(), $filter, 0, 'UTF-8') !== false
            || mb_stripos((string) $counterparty->getInn(), $filter, 0, 'UTF-8') !== false;
    }

    /**
     * @return list<array{field:string,from:mixed,to:mixed}>
     */
    private function apply(Counterparty $counterparty, PartySuggestion $suggestion, bool $force): array
    {
        $changes = [];
        $fields = [
            'kpp' => [$counterparty->getKpp(), $suggestion->kpp, 'changeKpp'],
            'ogrn' => [$counterparty->getOgrn(), $suggestion->ogrn, 'changeOgrn'],
            'legalAddress' => [$counterparty->getLegalAddress(), $suggestion->legalAddress, 'changeLegalAddress'],
            'actualAddress' => [$counterparty->getActualAddress(), $suggestion->actualAddress, 'changeActualAddress'],
            'directorName' => [$counterparty->getDirectorName(), $suggestion->directorName, 'changeDirectorName'],
            'okved' => [$counterparty->getOkved(), $suggestion->okved, 'changeOkved'],
        ];

        foreach ($fields as $field => [$current, $incoming, $setter]) {
            if ($incoming === null || trim($incoming) === '') {
                continue;
            }
            if (!$force && $current !== null && trim($current) !== '') {
                continue;
            }
            if ($current === $incoming) {
                continue;
            }
            $counterparty->{$setter}($incoming);
            $changes[] = ['field' => $field, 'from' => $current, 'to' => $incoming];
        }

        $currentStatus = $counterparty->getStatus();
        $incomingStatus = CounterpartyStatus::from($suggestion->status->value);
        if ($force || $currentStatus !== $incomingStatus) {
            $counterparty->changeStatus($incomingStatus);
            $changes[] = ['field' => 'status', 'from' => $currentStatus->value, 'to' => $incomingStatus->value];
        }

        return $changes;
    }
}
