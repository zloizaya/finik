<?php

declare(strict_types=1);

namespace App\Module\Payroll\Infrastructure\Repository;

use App\Module\Payroll\Domain\Entity\PayrollReportExport;
use App\Module\Payroll\Domain\Repository\PayrollReportExportRepositoryInterface;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;
use Cycle\ORM\EntityManagerInterface;
use Cycle\ORM\ORMInterface;
use Cycle\ORM\Select;

final class CyclePayrollReportExportRepository extends AbstractCycleRepository implements PayrollReportExportRepositoryInterface
{
    public function __construct(ORMInterface $orm, EntityManagerInterface $entityManager)
    {
        parent::__construct($orm, $entityManager);
    }

    protected function entityClass(): string
    {
        return PayrollReportExport::class;
    }

    public function findById(int $id): ?PayrollReportExport
    {
        $entity = $this->repository()->findByPK($id);

        return $entity instanceof PayrollReportExport ? $entity : null;
    }

    public function findPage(
        PaginationParams $params,
        ?string $reportType = null,
        ?int $year = null,
    ): PaginatedResult {
        /** @var Select<PayrollReportExport> $select */
        $select = $this->repository()->select();
        if ($reportType !== null) {
            $select->andWhere('report_type', $reportType);
        }
        if ($year !== null) {
            $select->andWhere('year', $year);
        }

        return $this->paginate($select, ['id' => 'ASC'], $params);
    }

    public function save(PayrollReportExport $export): void
    {
        $this->persist($export);
    }

    public function delete(PayrollReportExport $export): void
    {
        $this->deleteEntity($export);
    }
}
