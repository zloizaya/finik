<?php

declare(strict_types=1);

namespace App\Module\Deal\Api\Controller;

use App\Api\Shared\Presenter\CollectionPresenter;
use App\Api\Shared\ResponseFactory;
use App\Module\Accounting\Domain\Repository\AccountingEntryRepositoryInterface;
use App\Module\Deal\Api\DealApiExceptionMapper;
use App\Module\Deal\Api\Presenter\DealPostingPresenter;
use App\Module\Deal\Domain\Service\DealServiceInterface;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Yiisoft\Router\HydratorAttribute\RouteArgument;

final readonly class DealAccountingController
{
    public function __construct(
        private DealServiceInterface $deals,
        private AccountingEntryRepositoryInterface $entries,
        private DealPostingPresenter $presenter,
        private ResponseFactory $responseFactory,
        private DealApiExceptionMapper $errors,
    ) {}

    #[OA\Get(
        path: '/deals/{id}/postings',
        summary: 'Проводки сделки',
        description: 'Только чтение: accounting_entries и lines.',
        tags: ['Deal'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Проводки сделки'),
            new OA\Response(response: 404, description: 'Сделка не найдена'),
        ],
    )]
    public function index(#[RouteArgument] int $id): ResponseInterface
    {
        try {
            $this->deals->findById($id);
        } catch (\Throwable $exception) {
            return $this->errors->toResponse($exception);
        }

        $entries = $this->entries->findByDeal($id);
        $entryIds = [];
        foreach ($entries as $entry) {
            $entryIds[] = (int) $entry->getId();
        }
        $linesByEntry = $this->entries->findLinesByEntryIds($entryIds);

        $items = [];
        foreach ($entries as $entry) {
            $items[] = [
                'entry' => $entry,
                'lines' => $linesByEntry[(int) $entry->getId()] ?? [],
            ];
        }

        return $this->responseFactory->success(
            $items,
            new CollectionPresenter($this->presenter),
        );
    }
}
