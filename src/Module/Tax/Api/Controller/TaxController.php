<?php

declare(strict_types=1);

namespace App\Module\Tax\Api\Controller;

use App\Api\Shared\ResponseFactory;
use App\Module\Tax\Application\Service\TaxServiceInterface;
use App\Module\Tax\Domain\Entity\TaxProfile;
use App\Module\Tax\Domain\Enum\TaxRegime;
use App\Module\Tax\Domain\Repository\TaxProfileRepositoryInterface;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\RequestModel\Attribute\Route;
use Yiisoft\Validator\Rule\BooleanValue;
use Yiisoft\Validator\Rule\In;
use Yiisoft\Validator\Rule\Integer;
use Yiisoft\Validator\Rule\Required;
use Yiisoft\Validator\ValidatorInterface;
use DateTimeImmutable;

final readonly class TaxController
{
    public function __construct(
        private TaxServiceInterface $taxService,
        private TaxProfileRepositoryInterface $taxProfileRepository,
        private ResponseFactory $responseFactory,
        private ValidatorInterface $validator,
    ) {
    }

    #[OA\Get(path: '/tax/profile', tags: ['Tax'], security: [['bearerAuth' => []]])]
    #[Route(path: '/tax/profile', methods: ['GET'], name: 'tax/profile/index')]
    public function profile(ServerRequestInterface $request): ResponseInterface
    {
        $profile = $this->taxProfileRepository->findActive();
        if (!$profile) {
            return $this->responseFactory->fail('Tax profile not found', httpCode: 404);
        }
        return $this->responseFactory->success($this->profileToArray($profile));
    }

    #[OA\Post(path: '/tax/profile', tags: ['Tax'], security: [['bearerAuth' => []]])]
    #[Route(path: '/tax/profile', methods: ['POST'], name: 'tax/profile/create')]
    public function create(ServerRequestInterface $request): ResponseInterface
    {
        $data = $request->getParsedBody() ?? [];
        $result = $this->validator->validate($data, [
            'regime' => [new Required(), new In(['usn_income', 'usn_income_expense', 'patent', 'osno'])],
            'rate' => [new Integer(min: 1, max: 100, skipOnEmpty: true)],
            'isActive' => [new BooleanValue(skipOnEmpty: true)],
        ]);
        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }
        $existing = $this->taxProfileRepository->findActive();
        if ($existing) {
            $this->taxProfileRepository->delete($existing);
        }
        $profile = new TaxProfile(
            TaxRegime::from($data['regime']),
            isset($data['rate']) ? (int)$data['rate'] : null,
            null,
            isset($data['isActive']) ? (bool)$data['isActive'] : true,
        );
        $this->taxProfileRepository->save($profile);
        return $this->responseFactory->success($this->profileToArray($profile), httpCode: 201);
    }

    #[OA\Get(path: '/tax/calculation', tags: ['Tax'], security: [['bearerAuth' => []]])]
    #[Route(path: '/tax/calculation', methods: ['GET'], name: 'tax/calculation')]
    public function calculation(ServerRequestInterface $request): ResponseInterface
    {
        $query = $request->getQueryParams();
        $from = $query['from'] ?? '';
        $to = $query['to'] ?? '';
        try {
            $res = $this->taxService->calculate($from, $to);
            return $this->responseFactory->success($res);
        } catch (\Throwable $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: 422);
        }
    }

    #[OA\Get(path: '/tax/calendar', tags: ['Tax'], security: [['bearerAuth' => []]])]
    #[Route(path: '/tax/calendar', methods: ['GET'], name: 'tax/calendar')]
    public function calendar(ServerRequestInterface $request): ResponseInterface
    {
        $query = $request->getQueryParams();
        $year = (int)($query['year'] ?? date('Y'));
        return $this->responseFactory->success(['year' => $year, 'dueDates' => []]);
    }

    private function profileToArray(TaxProfile $p): array
    {
        return [
            'id' => $p->getId(),
            'regime' => $p->getRegime()->value,
            'rate' => $p->getRate(),
            'region' => $p->getRegion(),
            'isActive' => $p->isActive(),
            'createdAt' => $p->getCreatedAt()->format('c'),
        ];
    }
}
