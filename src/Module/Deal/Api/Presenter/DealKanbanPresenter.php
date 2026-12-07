<?php

declare(strict_types=1);

namespace App\Module\Deal\Api\Presenter;

use App\Api\Shared\Presenter\PresenterInterface;
use App\Module\Deal\Domain\Entity\Deal;
use App\Module\Deal\Domain\Entity\DealPipeline;
use App\Module\Deal\Domain\Entity\DealStage;
use App\Module\Deal\Domain\ValueObject\DealStageTotals;

use function array_map;
use function array_sum;
use function is_array;

/**
 * Канбан-доска: воронка, колонки стадий, сделки и суммы.
 *
 * @implements PresenterInterface<mixed>
 */
final readonly class DealKanbanPresenter implements PresenterInterface
{
    public function __construct(
        private DealPresenter $dealPresenter,
        private DealPipelinePresenter $pipelinePresenter,
        private DealStagePresenter $stagePresenter,
    ) {}

    public function present(mixed $value): array
    {
        if (!is_array($value) || !($value['pipeline'] ?? null) instanceof DealPipeline) {
            return [];
        }

        /** @var DealPipeline $pipeline */
        $pipeline = $value['pipeline'];
        /** @var list<DealStage> $stages */
        $stages = is_array($value['stages'] ?? null) ? $value['stages'] : [];
        /** @var array<int, list<Deal>> $dealsByStage */
        $dealsByStage = is_array($value['dealsByStage'] ?? null) ? $value['dealsByStage'] : [];
        /** @var array<int, list<DealStageTotals>> $totalsByStage */
        $totalsByStage = is_array($value['totalsByStage'] ?? null) ? $value['totalsByStage'] : [];
        /** @var array<int, array{total: int, complete: bool, missingRates: list<string>}> $conversions */
        $conversions = is_array($value['conversionsByStage'] ?? null) ? $value['conversionsByStage'] : [];
        /** @var list<DealStageTotals> $totals */
        $totals = is_array($value['totals'] ?? null) ? $value['totals'] : [];
        /** @var array{total: int, complete: bool, missingRates: list<string>} $conversion */
        $conversion = is_array($value['conversion'] ?? null)
            ? $value['conversion']
            : ['total' => 0, 'complete' => true, 'missingRates' => []];

        $columns = [];
        foreach ($stages as $stage) {
            $stageId = (int) $stage->getId();
            $stageTotals = $totalsByStage[$stageId] ?? [];
            $stageConversion = $conversions[$stageId] ?? ['total' => 0, 'complete' => true, 'missingRates' => []];

            $columns[] = [
                'stage' => $this->stagePresenter->present($stage),
                'totals' => array_map(
                    static fn(DealStageTotals $item): array => $item->toArray(),
                    $stageTotals,
                ),
                'convertedTotal' => $stageConversion['total'],
                'conversionComplete' => $stageConversion['complete'],
                'missingRates' => $stageConversion['missingRates'],
                // total — количество всех сделок стадии (не только загруженной страницы).
                'total' => array_sum(array_map(
                    static fn(DealStageTotals $item): int => $item->count,
                    $stageTotals,
                )),
                'deals' => array_map(
                    $this->dealPresenter->present(...),
                    $dealsByStage[$stageId] ?? [],
                ),
            ];
        }

        return [
            'pipeline' => $this->pipelinePresenter->present($pipeline),
            'stages' => $columns,
            'totals' => array_map(
                static fn(DealStageTotals $item): array => $item->toArray(),
                $totals,
            ),
            'convertedTotal' => $conversion['total'],
            'conversionComplete' => $conversion['complete'],
            'missingRates' => $conversion['missingRates'],
        ];
    }
}
