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
use App\Module\Contract\Domain\Entity\Contract;
use App\Module\Contract\Domain\Repository\ContractRepositoryInterface;
use App\Module\Counterparty\Domain\Entity\Counterparty;
use App\Module\Counterparty\Domain\Repository\CounterpartyRepositoryInterface;
use App\Module\Currency\Domain\Repository\CurrencyRepositoryInterface;
use App\Module\Currency\Domain\Service\CurrencyServiceInterface;
use App\Module\Deal\Domain\Entity\DealPipeline;
use App\Module\Deal\Domain\Entity\DealStage;
use App\Module\Deal\Domain\Enum\DealStageGroup;
use App\Module\Deal\Domain\Enum\DealStatus;
use App\Module\Deal\Domain\Exception\DealValidationException;
use App\Module\Deal\Domain\Repository\DealPipelineRepositoryInterface;
use App\Module\Deal\Domain\Repository\DealRepositoryInterface;
use App\Module\Deal\Domain\Repository\DealStageRepositoryInterface;
use App\Module\Deal\Domain\Repository\DealTagRepositoryInterface;
use App\Module\Deal\Domain\Repository\DealTypeRepositoryInterface;
use App\Module\Deal\Domain\Service\DealPipelineServiceInterface;
use App\Module\Deal\Domain\Service\DealServiceInterface;
use App\Module\Deal\Domain\Service\DealStageServiceInterface;
use App\Module\Deal\Domain\Service\DealTagServiceInterface;
use App\Module\Deal\Domain\Service\DealTypeServiceInterface;
use App\Module\Job\OneC\Domain\Service\OneCDealImportServiceInterface;
use App\Module\Job\OneC\Domain\ValueObject\OneCDealImportItem;
use App\Module\Job\OneC\Domain\ValueObject\OneCDealImportResult;
use App\Module\Job\OneC\Infrastructure\Xml\DealCommerceMlParser;
use App\Module\Project\Domain\Repository\ProjectRepositoryInterface;
use Throwable;

use function count;
use function mb_strlen;
use function mb_strtolower;
use function preg_match;
use function sprintf;
use function strtolower;
use function strtoupper;
use function trim;

/**
 * Приём сделок из 1С (CommerceML 3.1).
 *
 * Сопоставление — по `deals.external_id`: повторный импорт обновляет сделку,
 * отсутствующая создаётся. Ошибка одной строки не прерывает документ.
 *
 * Неоднозначности формата разрешены так: `Статус` используется только для
 * выбора группы при автосоздании стадии, а статус существующей сделки всегда
 * определяется группой её стадии (R22). `Дата` и `ДатаЗавершения` выгружаются
 * для 1С, но при импорте не переписывают `created_at`/`closed_at` — ими
 * управляет сервис сделок.
 */
final readonly class OneCDealImportService implements OneCDealImportServiceInterface
{
    private const DEFAULT_PIPELINE_NAME = 'Сделки';

    public function __construct(
        private DealCommerceMlParser $parser,
        private DealServiceInterface $dealService,
        private DealRepositoryInterface $deals,
        private DealPipelineRepositoryInterface $pipelines,
        private DealStageRepositoryInterface $stages,
        private DealTypeRepositoryInterface $types,
        private DealTagRepositoryInterface $tags,
        private CurrencyRepositoryInterface $currencies,
        private CounterpartyRepositoryInterface $counterparties,
        private UserRepositoryInterface $users,
        private ContractRepositoryInterface $contracts,
        private ProjectRepositoryInterface $projects,
        private DealPipelineServiceInterface $pipelineService,
        private DealStageServiceInterface $stageService,
        private DealTypeServiceInterface $typeService,
        private DealTagServiceInterface $tagService,
        private CurrencyServiceInterface $currencyService,
    ) {}

    public function import(
        string $xml,
        bool $dryRun = false,
        bool $createMissingDictionaries = false,
        ?int $actorId = null,
    ): OneCDealImportResult {
        $items = $this->parser->parse($xml);
        $result = new OneCDealImportResult();

        foreach ($items as $item) {
            try {
                $result = $this->importItem($item, $result, $dryRun, $createMissingDictionaries, $actorId);
            } catch (Throwable $e) {
                $result = $result->addError(sprintf(
                    'Deal %s: %s',
                    $item->externalId === '' ? '?' : $item->externalId,
                    $e->getMessage(),
                ));
            }
        }

        return $result;
    }

    private function importItem(
        OneCDealImportItem $item,
        OneCDealImportResult $result,
        bool $dryRun,
        bool $createMissingDictionaries,
        ?int $actorId,
    ): OneCDealImportResult {
        $externalId = trim($item->externalId);
        if ($externalId === '') {
            throw DealValidationException::invalid('external id is empty.');
        }
        if (mb_strlen($externalId) > 64) {
            throw DealValidationException::invalid('external id must not exceed 64 characters.');
        }

        $title = trim($item->title);
        if ($title === '') {
            throw DealValidationException::invalid('deal title is empty.');
        }

        $status = $this->parseStatus($item->status);
        [$pipeline, $stage] = $this->resolvePipelineAndStage(
            $item,
            $status,
            $createMissingDictionaries,
            $dryRun,
            $actorId,
        );

        /** @var array{
         *     title: string,
         *     externalId: string,
         *     pipelineId?: int,
         *     stageId?: int,
         *     amount?: int,
         *     currency?: string,
         *     typeId?: int,
         *     responsibleId?: int,
         *     counterpartyId?: int,
         *     contractId?: int,
         *     projectId?: int,
         *     tags?: list<int>
         * } $data
         */
        $data = ['title' => $title, 'externalId' => $externalId];
        if ($pipeline !== null) {
            $data['pipelineId'] = (int) $pipeline->getId();
        }
        if ($stage !== null) {
            $data['stageId'] = (int) $stage->getId();
        }

        $this->applyAmount($item, $data);
        $this->applyCurrency($item, $data, $createMissingDictionaries, $dryRun);
        $this->applyType($item, $data, $createMissingDictionaries, $dryRun, $actorId);
        $this->applyResponsible($item, $data);
        $this->applyCounterparty($item, $data, $createMissingDictionaries, $dryRun);
        $this->applyContract($item, $data);
        $this->applyProject($item, $data);
        $this->applyTags($item, $data, $createMissingDictionaries, $dryRun, $actorId);

        $existing = $this->deals->findByExternalId($externalId);

        // Обратный импорт выгрузки Finik: локальная сделка без 1С-идентификатора
        // выгружается как `finik-{id}`. Совпадение по id принимаем только если
        // у сделки ещё нет другого внешнего идентификатора.
        if ($existing === null && preg_match('/^finik-(\d+)$/', $externalId, $matches) === 1) {
            $candidate = $this->deals->findWithDeleted((int) $matches[1]);
            if ($candidate !== null && $candidate->getExternalId() === null) {
                $existing = $candidate;
            }
        }

        if ($existing !== null && $existing->isDeleted()) {
            if ($dryRun) {
                return $result->addUpdated();
            }

            $existing = $this->dealService->restore((int) $existing->getId(), $actorId);
        }

        if ($existing !== null) {
            // Если сделка уже существует, а в документе нет воронки/стадии —
            // не трогаем текущее положение.
            if ($item->pipeline === null && $item->stage === null) {
                unset($data['pipelineId'], $data['stageId']);
            }

            if (!$dryRun) {
                $this->dealService->update((int) $existing->getId(), $data, $actorId);
            }

            return $result->addUpdated();
        }

        if (!$dryRun) {
            if (!isset($data['pipelineId'])) {
                throw DealValidationException::invalid('Deal pipeline could not be resolved.');
            }

            /** @var array{
             *     title: string,
             *     externalId: string,
             *     pipelineId: int,
             *     stageId?: int,
             *     amount?: int,
             *     currency?: string,
             *     typeId?: int,
             *     responsibleId?: int,
             *     counterpartyId?: int,
             *     contractId?: int,
             *     projectId?: int,
             *     tags?: list<int>
             * } $dealData
             */
            $dealData = $data;
            $this->dealService->create($dealData, $actorId);
        }

        return $result->addImported();
    }

    /**
     * @return array{0: DealPipeline|null, 1: DealStage|null}
     */
    private function resolvePipelineAndStage(
        OneCDealImportItem $item,
        ?DealStatus $status,
        bool $createMissing,
        bool $dryRun,
        ?int $actorId,
    ): array {
        $pipelineName = $item->pipeline === null ? null : trim($item->pipeline);
        $stageName = $item->stage === null ? null : trim($item->stage);

        if ($pipelineName !== null && $pipelineName !== '') {
            $pipeline = $this->findPipelineByName($pipelineName);
            if ($pipeline === null) {
                if (!$createMissing) {
                    throw DealValidationException::invalid("Deal pipeline \"{$pipelineName}\" not found.");
                }
                if (!$dryRun) {
                    $pipeline = $this->pipelineService->create(['name' => $pipelineName], $actorId);
                }
            }

            if ($pipeline === null) {
                // dryRun + createMissingDictionaries: воронка была бы создана.
                return [null, null];
            }

            return [$pipeline, $this->resolveStage($pipeline, $stageName, $status, $createMissing, $dryRun, $actorId)];
        }

        if ($stageName !== null && $stageName !== '') {
            $matches = $this->findStageMatches($stageName);
            if (count($matches) === 1) {
                return [$matches[0][0], $matches[0][1]];
            }
        }

        $pipeline = $this->pipelines->findDefault();
        if ($pipeline === null) {
            $all = $this->pipelines->findAll();
            $pipeline = $all === [] ? null : $all[0];
        }

        if ($pipeline === null) {
            if (!$createMissing) {
                throw DealValidationException::invalid('No deal pipeline exists; create one before importing deals.');
            }
            if (!$dryRun) {
                $pipeline = $this->pipelineService->create(['name' => self::DEFAULT_PIPELINE_NAME], $actorId);
            }

            return [$pipeline, null];
        }

        return [$pipeline, $this->resolveStage($pipeline, $stageName, $status, $createMissing, $dryRun, $actorId)];
    }

    private function resolveStage(
        DealPipeline $pipeline,
        ?string $stageName,
        ?DealStatus $status,
        bool $createMissing,
        bool $dryRun,
        ?int $actorId,
    ): ?DealStage {
        $pipelineId = (int) $pipeline->getId();
        $stages = $this->stages->findByPipeline($pipelineId);

        if ($stageName === null || $stageName === '') {
            return $stages[0] ?? null;
        }

        foreach ($stages as $stage) {
            if ($stage->getName() === $stageName) {
                return $stage;
            }
        }

        $fallback = null;
        foreach ($stages as $stage) {
            if (mb_strtolower($stage->getName()) === mb_strtolower($stageName)) {
                $fallback = $stage;
                break;
            }
        }
        if ($fallback !== null) {
            return $fallback;
        }

        if (!$createMissing) {
            throw DealValidationException::invalid(
                "Deal stage \"{$stageName}\" not found in pipeline \"{$pipeline->getName()}\".",
            );
        }

        if ($dryRun) {
            return null;
        }

        $group = match ($status) {
            DealStatus::Won => DealStageGroup::Won,
            DealStatus::Lost => DealStageGroup::Lost,
            default => DealStageGroup::Open,
        };

        return $this->stageService->create([
            'pipelineId' => $pipelineId,
            'name' => $stageName,
            'group' => $group,
        ], $actorId);
    }

    private function findPipelineByName(string $name): ?DealPipeline
    {
        $fallback = null;
        foreach ($this->pipelines->findAll() as $pipeline) {
            if ($pipeline->getName() === $name) {
                return $pipeline;
            }
            if ($fallback === null && mb_strtolower($pipeline->getName()) === mb_strtolower($name)) {
                $fallback = $pipeline;
            }
        }

        return $fallback;
    }

    /**
     * @return list<array{0: DealPipeline, 1: DealStage}>
     */
    private function findStageMatches(string $stageName): array
    {
        $matches = [];
        foreach ($this->pipelines->findAll() as $pipeline) {
            foreach ($this->stages->findByPipeline((int) $pipeline->getId()) as $stage) {
                if ($stage->getName() === $stageName) {
                    $matches[] = [$pipeline, $stage];
                }
            }
        }

        return $matches;
    }

    private function parseStatus(?string $value): ?DealStatus
    {
        if ($value === null || trim($value) === '') {
            return null;
        }

        $status = DealStatus::tryFrom(strtolower(trim($value)));
        if ($status === null) {
            throw DealValidationException::invalid("Deal status \"{$value}\" is unknown.");
        }

        return $status;
    }

    /**
     * @param array<string, mixed> $data
     */
    private function applyAmount(OneCDealImportItem $item, array &$data): void
    {
        if ($item->amount === null || trim($item->amount) === '') {
            return;
        }

        $amount = trim($item->amount);
        if (preg_match('/^-?\d+$/', $amount) !== 1) {
            throw DealValidationException::invalid("Deal amount \"{$amount}\" is not an integer.");
        }

        $value = (int) $amount;
        if ($value < 0) {
            throw DealValidationException::negativeAmount($value);
        }

        $data['amount'] = $value;
    }

    /**
     * @param array<string, mixed> $data
     */
    private function applyCurrency(
        OneCDealImportItem $item,
        array &$data,
        bool $createMissing,
        bool $dryRun,
    ): void {
        if ($item->currency === null || trim($item->currency) === '') {
            return;
        }

        $code = strtoupper(trim($item->currency));
        if (preg_match('/^[A-Z]{3}$/', $code) !== 1) {
            throw DealValidationException::unknownCurrency($code);
        }

        $currency = $this->currencies->findByCode($code);
        if ($currency === null || !$currency->isActive()) {
            if (!$createMissing) {
                throw DealValidationException::unknownCurrency($code);
            }
            if (!$dryRun) {
                $this->currencyService->createCurrency($code, $code);
            }
        }

        $data['currency'] = $code;
    }

    /**
     * @param array<string, mixed> $data
     */
    private function applyType(
        OneCDealImportItem $item,
        array &$data,
        bool $createMissing,
        bool $dryRun,
        ?int $actorId,
    ): void {
        if ($item->type === null || trim($item->type) === '') {
            return;
        }

        $name = trim($item->type);
        $type = $this->types->findByName($name);
        if ($type !== null && !$type->isActive()) {
            throw DealValidationException::inactiveType((int) $type->getId());
        }
        if ($type === null) {
            if (!$createMissing) {
                throw DealValidationException::invalid("Deal type \"{$name}\" not found.");
            }
            if (!$dryRun) {
                $type = $this->typeService->create(['name' => $name], $actorId);
            }
        }

        if ($type !== null) {
            $data['typeId'] = (int) $type->getId();
        }
    }

    /**
     * @param array<string, mixed> $data
     */
    private function applyResponsible(OneCDealImportItem $item, array &$data): void
    {
        if ($item->responsible === null || trim($item->responsible) === '') {
            return;
        }

        $needle = trim($item->responsible);
        $user = $this->findUser($needle);
        if ($user === null) {
            throw DealValidationException::invalid("Responsible user \"{$needle}\" not found.");
        }

        $data['responsibleId'] = (int) $user->getId();
    }

    private function findUser(string $needle): ?User
    {
        foreach ($this->users->findAll() as $user) {
            $name = trim(sprintf(
                '%s %s',
                (string) $user->getFirstName(),
                (string) $user->getLastName(),
            ));

            if ($name === $needle || $user->getEmail() === $needle) {
                return $user;
            }
        }

        return null;
    }

    /**
     * @param array<string, mixed> $data
     */
    private function applyCounterparty(
        OneCDealImportItem $item,
        array &$data,
        bool $createMissing,
        bool $dryRun,
    ): void {
        if ($item->counterparty === null || trim($item->counterparty) === '') {
            return;
        }

        $name = trim($item->counterparty);
        $counterparty = $this->counterparties->findByName($name);
        if ($counterparty === null) {
            if (!$createMissing) {
                throw DealValidationException::invalid("Counterparty \"{$name}\" not found.");
            }
            if (!$dryRun) {
                $counterparty = new Counterparty(name: $name);
                $this->counterparties->save($counterparty);
            }
        }

        if ($counterparty !== null && $counterparty->getId() !== null) {
            $data['counterpartyId'] = (int) $counterparty->getId();
        }
    }

    /**
     * @param array<string, mixed> $data
     */
    private function applyContract(OneCDealImportItem $item, array &$data): void
    {
        if ($item->contract === null || trim($item->contract) === '') {
            return;
        }

        $number = trim($item->contract);
        $contract = $this->findContractByNumber($number);
        if ($contract === null) {
            throw DealValidationException::invalid("Contract \"{$number}\" not found.");
        }

        $data['contractId'] = (int) $contract->getId();
    }

    private function findContractByNumber(string $number): ?Contract
    {
        foreach ($this->contracts->findAll() as $contract) {
            if ($contract->getNumber() === $number) {
                return $contract;
            }
        }

        return null;
    }

    /**
     * @param array<string, mixed> $data
     */
    private function applyProject(OneCDealImportItem $item, array &$data): void
    {
        if ($item->project === null || trim($item->project) === '') {
            return;
        }

        $name = trim($item->project);
        $project = $this->projects->findByName($name);
        if ($project === null || $project->isDeleted()) {
            throw DealValidationException::invalid("Project \"{$name}\" not found.");
        }

        $data['projectId'] = (int) $project->getId();
    }

    /**
     * @param array<string, mixed> $data
     */
    private function applyTags(
        OneCDealImportItem $item,
        array &$data,
        bool $createMissing,
        bool $dryRun,
        ?int $actorId,
    ): void {
        if ($item->tags === null) {
            return;
        }

        $tagIds = [];
        foreach ($item->tags as $tagName) {
            $tagName = trim($tagName);
            if ($tagName === '') {
                continue;
            }

            $tag = $this->tags->findByName($tagName);
            if ($tag === null) {
                if (!$createMissing) {
                    throw DealValidationException::invalid("Deal tag \"{$tagName}\" not found.");
                }
                if (!$dryRun) {
                    $tag = $this->tagService->create(['name' => $tagName], $actorId);
                }
            }

            if ($tag !== null) {
                $tagIds[] = (int) $tag->getId();
            }
        }

        $data['tags'] = $tagIds;
    }
}
