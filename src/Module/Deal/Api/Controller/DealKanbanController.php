<?php

declare(strict_types=1);

namespace App\Module\Deal\Api\Controller;

use App\Api\Shared\ResponseFactory;
use App\Module\Deal\Api\DealApiExceptionMapper;
use App\Module\Deal\Api\Presenter\DealKanbanPresenter;
use App\Module\Deal\Api\Request\DealInput;
use App\Module\Deal\Domain\Entity\DealPipeline;
use App\Module\Deal\Domain\Exception\DealPipelineNotFoundException;
use App\Module\Deal\Domain\Repository\DealPipelineRepositoryInterface;
use App\Module\Deal\Domain\Repository\DealRepositoryInterface;
use App\Module\Deal\Domain\Service\DealAccessServiceInterface;
use App\Module\Deal\Domain\Service\DealCurrencyConverterInterface;
use App\Module\Deal\Domain\Service\DealServiceInterface;
use App\Module\Deal\Domain\Service\DealStageServiceInterface;
use App\Module\Deal\Domain\ValueObject\DealStageTotals;
use App\Shared\CurrentUser\CurrentUserIdHolder;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Validator\Rule\Date\Date;
use Yiisoft\Validator\Rule\In;
use Yiisoft\Validator\Rule\Integer;
use Yiisoft\Validator\ValidatorInterface;

use function array_key_exists;
use function array_unique;
use function array_values;

final readonly class DealKanbanController
{
    public function __construct(
        private DealServiceInterface $deals,
        private DealAccessServiceInterface $dealAccess,
        private DealStageServiceInterface $stages,
        private DealPipelineRepositoryInterface $pipelines,
        private DealRepositoryInterface $dealRepository,
        private DealCurrencyConverterInterface $currencyConverter,
        private CurrentUserIdHolder $currentUser,
        private ValidatorInterface $validator,
        private ResponseFactory $responseFactory,
        private DealKanbanPresenter $presenter,
        private DealApiExceptionMapper $errors,
    ) {}

    #[OA\Get(
        path: '/deals/kanban',
        summary: 'Канбан-доска сделок',
        description: 'pipelineId по умолчанию — воронка is_default. Суммы — в минорных единицах валют. '
            . 'includeDeals=false отдаёт только метаданные колонок (stage, totals, total) без массива сделок. '
            . 'Фильтры fresh=1, updatedFrom=Y-m-d, mine=1, responsibleId/responsibleUserId применяются '
            . 'и к сделкам, и к суммам колонок.',
        tags: ['Deal'],
        responses: [
            new OA\Response(response: 200, description: 'Канбан: pipeline, stages, totals'),
            new OA\Response(response: 404, description: 'Воронка не найдена'),
            new OA\Response(response: 422, description: 'Ошибка валидации query'),
        ],
    )]
    public function index(ServerRequestInterface $request): ResponseInterface
    {
        $query = DealInput::normalize($request->getQueryParams());

        $result = $this->validator->validate($query, [
            'pipelineId' => [new Integer(min: 1, skipOnEmpty: true)],
            'legalEntityId' => [new Integer(min: 1, skipOnEmpty: true)],
            'responsibleId' => [new Integer(min: 1, skipOnEmpty: true)],
            'responsibleUserId' => [new Integer(min: 1, skipOnEmpty: true)],
            'includeDeals' => [new In(['true', 'false'], skipOnEmpty: true)],
            'fresh' => [new In(['true', 'false', '1', '0'], skipOnEmpty: true)],
            'mine' => [new In(['true', 'false', '1', '0'], skipOnEmpty: true)],
            'updatedFrom' => [new Date(format: 'php:Y-m-d', skipOnEmpty: true)],
        ]);

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        try {
            $pipeline = $this->resolvePipeline($query);
        } catch (\Throwable $exception) {
            return $this->errors->toResponse($exception);
        }

        $pipelineId = (int) $pipeline->getId();
        $stages = $this->stages->findByPipeline($pipelineId);
        $legalEntityId = isset($query['legalEntityId']) ? (int) $query['legalEntityId'] : null;
        $responsibleId = $this->resolveResponsibleId($query);
        $updatedFrom = DealInput::updatedFrom($query);
        // includeDeals=false позволяет фронтенду загрузить только метаданные
        // колонок и тянуть сделки постадийно через GET /deals?stageId=&page=.
        $includeDeals = ($query['includeDeals'] ?? 'true') !== 'false';
        $deals = $includeDeals
            ? $this->deals->findByPipeline($pipelineId, $legalEntityId, $responsibleId, $updatedFrom)
            : [];
        $totals = $this->dealRepository->aggregateKanbanTotals(
            $pipelineId,
            $legalEntityId,
            $responsibleId,
            $updatedFrom,
        );

        $dealsByStage = [];
        foreach ($deals as $deal) {
            $dealsByStage[$deal->getStageId()][] = $deal;
        }

        $totalsByStage = [];
        foreach ($totals as $item) {
            $totalsByStage[$item->stageId][] = $item;
        }

        $conversionsByStage = [];
        foreach ($stages as $stage) {
            $stageId = (int) $stage->getId();
            $conversionsByStage[$stageId] = $this->convert($totalsByStage[$stageId] ?? []);
        }

        return $this->responseFactory->success($this->presenter->present([
            'pipeline' => $pipeline,
            'stages' => $stages,
            'dealsByStage' => $dealsByStage,
            'totalsByStage' => $totalsByStage,
            'conversionsByStage' => $conversionsByStage,
            'totals' => $totals,
            'conversion' => $this->convert($totals),
        ]));
    }

    /**
     * @param array<array-key, mixed> $query
     */
    private function resolveResponsibleId(array $query): ?int
    {
        $restrictedId = $this->dealAccess->restrictedResponsibleId();
        if ($restrictedId !== null) {
            return $restrictedId;
        }

        if (DealInput::bool($query['mine'] ?? null)) {
            return $this->currentUser->get();
        }

        if (isset($query['responsibleUserId'])) {
            return (int) $query['responsibleUserId'];
        }

        return isset($query['responsibleId']) ? (int) $query['responsibleId'] : null;
    }

    /**
     * @param array<array-key, mixed> $query
     */
    private function resolvePipeline(array $query): DealPipeline
    {
        if (array_key_exists('pipelineId', $query) && $query['pipelineId'] !== '') {
            $pipelineId = (int) $query['pipelineId'];
            $pipeline = $this->pipelines->findById($pipelineId);
            if ($pipeline === null) {
                throw DealPipelineNotFoundException::forId($pipelineId);
            }

            return $pipeline;
        }

        $pipeline = $this->pipelines->findDefault();
        if ($pipeline === null) {
            throw DealPipelineNotFoundException::forId(0);
        }

        return $pipeline;
    }

    /**
     * @param list<DealStageTotals> $totals
     *
     * @return array{total: int, complete: bool, missingRates: list<string>}
     */
    private function convert(array $totals): array
    {
        /** @var list<string> $missing */
        $missing = [];
        $convertedTotal = 0;
        $complete = true;

        foreach ($totals as $item) {
            $converted = $this->currencyConverter->convertToDefault(
                $item->amount,
                $item->currency,
                $missing,
            );

            if ($converted === null) {
                $complete = false;
                continue;
            }

            $convertedTotal += $converted;
        }

        /** @var list<string> $missingRates */
        $missingRates = array_values(array_unique($missing ?? []));

        return [
            'total' => $convertedTotal,
            'complete' => $complete,
            'missingRates' => $missingRates,
        ];
    }
}
