<?php

declare(strict_types=1);

namespace App\Module\Deal\Application\Service;

use App\Module\Auth\Domain\Entity\User;
use App\Module\Auth\Domain\Repository\UserRepositoryInterface;
use App\Module\Counterparty\Domain\Repository\CounterpartyRepositoryInterface;
use App\Module\Deal\Domain\Entity\Deal;
use App\Module\Deal\Domain\Entity\DealPipeline;
use App\Module\Deal\Domain\Entity\DealStage;
use App\Module\Deal\Domain\Entity\DealType;
use App\Module\Deal\Domain\Exception\DealValidationException;
use App\Module\Deal\Domain\Repository\DealPipelineRepositoryInterface;
use App\Module\Deal\Domain\Repository\DealRepositoryInterface;
use App\Module\Deal\Domain\Repository\DealStageRepositoryInterface;
use App\Module\Deal\Domain\Repository\DealTagRepositoryInterface;
use App\Module\Deal\Domain\Repository\DealTypeRepositoryInterface;
use App\Module\Deal\Domain\Service\DealExportServiceInterface;
use App\Module\Deal\Domain\ValueObject\DealExportRow;
use App\Module\Export\Domain\Service\ExportServiceInterface;
use DateTimeImmutable;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use RuntimeException;

use function file_get_contents;
use function implode;
use function is_string;
use function sprintf;
use function strtolower;
use function sys_get_temp_dir;
use function tempnam;
use function trim;
use function unlink;

/**
 * Экспорт сделок в CSV/XLSX.
 *
 * CSV отдаётся в «машинном» формате 1С: `;`, UTF-8 BOM, суммы в минорных
 * единицах; формулы Excel нейтрализуются общим `ExportService`. XLSX пишется
 * через PhpSpreadsheet, строки сохраняются как текст — это второй барьер
 * против formula injection.
 */
final readonly class DealExportService implements DealExportServiceInterface
{
    private const COLUMNS = [
        'id',
        'title',
        'counterparty',
        'amountKopecks',
        'currency',
        'stage',
        'pipeline',
        'type',
        'status',
        'responsible',
        'tags',
        'dueDate',
        'createdAt',
    ];

    private const UTF8_BOM = "\xEF\xBB\xBF";

    public function __construct(
        private DealRepositoryInterface $deals,
        private DealPipelineRepositoryInterface $pipelines,
        private DealStageRepositoryInterface $stages,
        private DealTypeRepositoryInterface $types,
        private DealTagRepositoryInterface $tags,
        private CounterpartyRepositoryInterface $counterparties,
        private UserRepositoryInterface $users,
        private ExportServiceInterface $exportService,
    ) {}

    public function collect(array $filters = []): array
    {
        /** @var array<int, DealPipeline> $pipelines */
        $pipelines = [];
        foreach ($this->pipelines->findAll() as $pipeline) {
            $pipelines[(int) $pipeline->getId()] = $pipeline;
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
            $rows[] = $this->toRow($deal, $pipelines, $stages, $types);
        }

        return $rows;
    }

    public function export(string $format = self::FORMAT_CSV, array $filters = []): string
    {
        $format = $this->normalizeFormat($format);
        $rows = $this->collect($filters);

        return $format === self::FORMAT_CSV
            ? self::UTF8_BOM . $this->toCsv($rows)
            : $this->toXlsx($rows);
    }

    public function filename(string $format = self::FORMAT_CSV): string
    {
        $format = $this->normalizeFormat($format);

        return sprintf('deals_%s.%s', (new DateTimeImmutable())->format('Ymd_His'), $format);
    }

    public function mimeType(string $format = self::FORMAT_CSV): string
    {
        $format = $this->normalizeFormat($format);

        if ($format === self::FORMAT_CSV) {
            return 'text/csv; charset=utf-8';
        }

        return 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';
    }

    /**
     * @param array<int, DealPipeline> $pipelines
     * @param array<int, DealStage> $stages
     * @param array<int, DealType> $types
     */
    private function toRow(Deal $deal, array $pipelines, array $stages, array $types): DealExportRow
    {
        $id = (int) $deal->getId();

        $tagNames = [];
        foreach ($this->tags->findTagsByDeal($id) as $tag) {
            $tagNames[] = $tag->getName();
        }

        $stage = $stages[$deal->getStageId()] ?? null;
        $pipeline = $pipelines[$deal->getPipelineId()] ?? null;
        $typeId = $deal->getTypeId();
        $type = $typeId === null ? null : ($types[$typeId] ?? null);

        return new DealExportRow(
            id: $id,
            title: $deal->getTitle(),
            counterparty: $this->counterpartyName($deal->getCounterpartyId()),
            amountKopecks: $deal->getAmount(),
            currency: $deal->getCurrency(),
            stage: $stage?->getName() ?? '',
            pipeline: $pipeline?->getName() ?? '',
            type: $type?->getName() ?? '',
            status: $deal->getStatus()->value,
            responsible: $this->responsibleName($deal->getResponsibleId()),
            tags: $tagNames,
            dueDate: $deal->getDueDate(),
            createdAt: $deal->getCreatedAt(),
        );
    }

    /**
     * @param list<DealExportRow> $rows
     */
    private function toCsv(array $rows): string
    {
        $data = [];
        foreach ($rows as $row) {
            $line = $row->toArray();
            $line['tags'] = implode(',', $row->tags);
            $data[] = $line;
        }

        return $this->exportService->formatRows($data, self::COLUMNS, self::FORMAT_CSV);
    }

    /**
     * @param list<DealExportRow> $rows
     */
    private function toXlsx(array $rows): string
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Deals');

        foreach (self::COLUMNS as $index => $column) {
            $sheet->setCellValueExplicit(
                Coordinate::stringFromColumnIndex($index + 1) . '1',
                $column,
                DataType::TYPE_STRING,
            );
        }

        $rowNumber = 2;
        foreach ($rows as $row) {
            $line = $row->toArray();
            $line['tags'] = implode(',', $row->tags);

            foreach (self::COLUMNS as $index => $column) {
                $coordinate = Coordinate::stringFromColumnIndex($index + 1) . $rowNumber;
                $value = $line[$column] ?? null;

                if ($column === 'id' || $column === 'amountKopecks') {
                    $sheet->setCellValue($coordinate, (int) $value);
                    continue;
                }

                // Строковые значения пишем явно как STRING: PhpSpreadsheet
                // иначе трактует значение, начинающееся с «=», как формулу.
                $sheet->setCellValueExplicit(
                    $coordinate,
                    is_string($value) ? $value : '',
                    DataType::TYPE_STRING,
                );
            }

            $rowNumber++;
        }

        $path = tempnam(sys_get_temp_dir(), 'finik_deals_');
        if ($path === false) {
            throw new RuntimeException('Unable to create a temporary file for XLSX export.');
        }

        try {
            (new Xlsx($spreadsheet))->save($path);
            $contents = file_get_contents($path);
        } finally {
            @unlink($path);
            $spreadsheet->disconnectWorksheets();
        }

        if ($contents === false) {
            throw new RuntimeException('Unable to read the generated XLSX file.');
        }

        return $contents;
    }

    private function counterpartyName(?int $counterpartyId): string
    {
        if ($counterpartyId === null) {
            return '';
        }

        return $this->counterparties->findById($counterpartyId)?->getName() ?? '';
    }

    private function responsibleName(?int $responsibleId): string
    {
        if ($responsibleId === null) {
            return '';
        }

        $user = $this->users->findById($responsibleId);

        return $user instanceof User ? $this->userName($user) : '';
    }

    private function userName(User $user): string
    {
        $name = trim(sprintf(
            '%s %s',
            (string) $user->getFirstName(),
            (string) $user->getLastName(),
        ));

        return $name === '' ? $user->getEmail() : $name;
    }

    private function normalizeFormat(string $format): string
    {
        $format = strtolower(trim($format));
        if ($format !== self::FORMAT_CSV && $format !== self::FORMAT_XLSX) {
            throw DealValidationException::invalid(
                sprintf('Unsupported deal export format "%s"; expected csv or xlsx.', $format),
            );
        }

        return $format;
    }
}
