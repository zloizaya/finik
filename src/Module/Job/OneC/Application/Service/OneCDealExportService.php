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

namespace App\Module\Job\OneC\Application\Service;

use App\Module\Auth\Domain\Entity\User;
use App\Module\Auth\Domain\Repository\UserRepositoryInterface;
use App\Module\Contract\Domain\Repository\ContractRepositoryInterface;
use App\Module\Counterparty\Domain\Repository\CounterpartyRepositoryInterface;
use App\Module\Deal\Domain\Entity\Deal;
use App\Module\Deal\Domain\Entity\DealStage;
use App\Module\Deal\Domain\Entity\DealType;
use App\Module\Deal\Domain\Enum\DealStatus;
use App\Module\Deal\Domain\Repository\DealRepositoryInterface;
use App\Module\Deal\Domain\Repository\DealStageRepositoryInterface;
use App\Module\Deal\Domain\Repository\DealTagRepositoryInterface;
use App\Module\Deal\Domain\Repository\DealTypeRepositoryInterface;
use App\Module\Job\OneC\Domain\Exception\OneCInvalidDocumentException;
use App\Module\Job\OneC\Domain\Service\OneCDealExportServiceInterface;
use App\Module\Job\OneC\Domain\ValueObject\OneCDealExportRow;
use App\Module\Job\OneC\Infrastructure\Format\DealCommerceMlFormatter;
use App\Module\Project\Domain\Repository\ProjectRepositoryInterface;
use DateTimeImmutable;

use function preg_replace;
use function sprintf;
use function trim;

/**
 * Выгрузка сделок в 1С в формате CommerceML 3.1.
 *
 * Период фильтрует по дате создания сделки. Справочники выгружаются
 * человекочитаемыми именами (контрагент, ответственный, договор, проект, тип,
 * теги) — так 1С может сопоставить их без знания внутренних id.
 */
final readonly class OneCDealExportService implements OneCDealExportServiceInterface
{
    private const MAX_PERIOD_DAYS = 1825;

    public function __construct(
        private DealRepositoryInterface $deals,
        private DealStageRepositoryInterface $stages,
        private DealTypeRepositoryInterface $types,
        private DealTagRepositoryInterface $tags,
        private CounterpartyRepositoryInterface $counterparties,
        private UserRepositoryInterface $users,
        private ContractRepositoryInterface $contracts,
        private ProjectRepositoryInterface $projects,
        private DealCommerceMlFormatter $formatter,
    ) {}

    public function export(
        string $from,
        string $to,
        ?int $pipelineId = null,
        ?DealStatus $status = null,
    ): string {
        $start = $this->parseDate($from, 'from');
        $end = $this->parseDate($to, 'to');
        if ($start > $end) {
            throw OneCInvalidDocumentException::malformed('period start is after period end');
        }
        if ($start->diff($end)->days > self::MAX_PERIOD_DAYS) {
            throw OneCInvalidDocumentException::malformed('period is longer than 5 years');
        }

        $filters = [
            'createdFrom' => $start,
            'createdTo' => $end,
        ];
        if ($pipelineId !== null) {
            $filters['pipelineId'] = $pipelineId;
        }
        if ($status !== null) {
            $filters['status'] = $status;
        }

        /** @var array<int, DealStage> $stages */
        $stages = [];
        foreach ($this->stages->findAll() as $stage) {
            $stages[(int) $stage->getId()] = $stage;
        }

        /** @var array<int, DealType> $types */
        $types = [];
        foreach ($this->types->findAll() as $type) {
            $types[(int) $type->getId()] = $type;
        }

        $rows = [];
        foreach ($this->deals->findAll($filters) as $deal) {
            $rows[] = $this->toRow($deal, $stages, $types);
        }

        return $this->formatter->format($from, $to, $rows);
    }

    public function filename(string $from, string $to): string
    {
        $stamp = static function (string $value): string {
            $parsed = date_create_immutable($value);
            $name = $parsed === false ? 'invalid' : $parsed->format('Ymd');

            return preg_replace('/[^A-Za-z0-9\-_]/', '', $name) ?? 'invalid';
        };

        return sprintf('finik_deals_%s_%s.xml', $stamp($from), $stamp($to));
    }

    /**
     * @param array<int, DealStage> $stages
     * @param array<int, DealType> $types
     */
    private function toRow(Deal $deal, array $stages, array $types): OneCDealExportRow
    {
        $id = (int) $deal->getId();

        $tagNames = [];
        foreach ($this->tags->findTagsByDeal($id) as $tag) {
            $tagNames[] = $tag->getName();
        }

        $stage = $stages[$deal->getStageId()] ?? null;
        $typeId = $deal->getTypeId();
        $type = $typeId === null ? null : ($types[$typeId] ?? null);

        return new OneCDealExportRow(
            // Сделка, созданная в Finik, не имеет 1С-идентификатора. Синтетический
            // `finik-{id}` позволяет безопасно принять её обратно без коллизий
            // с числовыми `Ид` из 1С.
            id: $deal->getExternalId() ?? 'finik-' . $id,
            number: (string) $id,
            date: $deal->getCreatedAt()->format('Y-m-d'),
            title: $deal->getTitle(),
            amount: $deal->getAmount(),
            currency: $deal->getCurrency(),
            stage: $stage?->getName(),
            status: $deal->getStatus()->value,
            counterparty: $this->counterpartyName($deal->getCounterpartyId()),
            responsible: $this->responsibleName($deal->getResponsibleId()),
            contract: $this->contractNumber($deal->getContractId()),
            project: $this->projectName($deal->getProjectId()),
            type: $type?->getName(),
            tags: $tagNames,
            closedAt: $deal->getClosedAt()?->format('Y-m-d'),
        );
    }

    private function counterpartyName(?int $counterpartyId): ?string
    {
        if ($counterpartyId === null) {
            return null;
        }

        return $this->counterparties->findById($counterpartyId)?->getName();
    }

    private function responsibleName(?int $responsibleId): ?string
    {
        if ($responsibleId === null) {
            return null;
        }

        $user = $this->users->findById($responsibleId);
        if (!$user instanceof User) {
            return null;
        }

        $name = trim(sprintf(
            '%s %s',
            (string) $user->getFirstName(),
            (string) $user->getLastName(),
        ));

        return $name === '' ? $user->getEmail() : $name;
    }

    private function contractNumber(?int $contractId): ?string
    {
        if ($contractId === null) {
            return null;
        }

        return $this->contracts->findById($contractId)?->getNumber();
    }

    private function projectName(?int $projectId): ?string
    {
        if ($projectId === null) {
            return null;
        }

        return $this->projects->findById($projectId)?->getName();
    }

    private function parseDate(string $value, string $field): DateTimeImmutable
    {
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', trim($value));
        if ($parsed === false || $parsed->format('Y-m-d') !== trim($value)) {
            throw OneCInvalidDocumentException::malformed("'{$field}' must be a date in Y-m-d");
        }

        return $parsed;
    }
}
