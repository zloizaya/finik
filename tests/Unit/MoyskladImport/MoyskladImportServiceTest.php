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

namespace App\Tests\Unit\MoyskladImport;

use function array_values;

use App\Module\Counterparty\Domain\Entity\Counterparty;
use App\Module\Counterparty\Domain\Exception\DuplicateCounterpartyException;
use App\Module\Counterparty\Domain\Repository\CounterpartyRepositoryInterface;
use App\Module\Counterparty\Domain\Service\CounterpartyServiceInterface;
use App\Module\MoyskladImport\Application\Dto\MoyskladImportOptions;
use App\Module\MoyskladImport\Application\Dto\MoyskladImportSummary;
use App\Module\MoyskladImport\Application\Mapper\MoyskladCounterpartyMapper;
use App\Module\MoyskladImport\Application\Service\MoyskladFileLogger;
use App\Module\MoyskladImport\Application\Service\MoyskladImportService;
use App\Module\MoyskladImport\Domain\Entity\MoyskladImportMap;
use App\Module\MoyskladImport\Domain\Repository\MoyskladImportMapRepositoryInterface;
use App\Module\MoyskladImport\Domain\Service\MoyskladClientInterface;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use BadMethodCallException;
use Codeception\Test\Unit;
use ReflectionProperty;
use RuntimeException;

use function sys_get_temp_dir;
use function uniqid;

final class MoyskladImportServiceTest extends Unit
{
    /** @var list<string> */
    private array $logFiles = [];

    protected function tearDown(): void
    {
        foreach ($this->logFiles as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
        parent::tearDown();
    }

    public function testCreatesCounterpartyAndSkipsUnchangedOnSecondRun(): void
    {
        $rows = [$this->rawCounterparty()];
        $client = new FakeMoyskladClient($rows);
        $mapRepository = new InMemoryMoyskladImportMapRepository();
        $service = new RecordingCounterpartyService();
        $counterpartyRepository = new FakeCounterpartyRepository();
        $importService = $this->makeService($client, $mapRepository, $service, $counterpartyRepository);

        $first = $importService->import(new MoyskladImportOptions(entity: 'counterparties'));

        self::assertSame(1, $first->getImported());
        self::assertSame(0, $first->getUpdated());
        self::assertSame(0, $first->getSkipped());
        self::assertSame(0, $first->getErrors());
        self::assertSame([], $client->queries[0] ?? null);
        self::assertCount(1, $service->created);
        self::assertSame('ООО Ромашка', $service->created[0]['name']);
        self::assertSame('7701234567', $service->created[0]['inn']);
        self::assertSame('Москва, ул. Примерная, 1', $service->created[0]['legalAddress']);
        self::assertSame('Иванов Иван Иванович', $service->created[0]['directorName']);
        self::assertSame('active', $service->created[0]['status']);
        self::assertTrue($service->created[0]['isCustomer']);
        self::assertFalse($service->created[0]['isSupplier']);

        $savedMap = $mapRepository->findByMoyskladId('counterparty', 'ms-1');
        self::assertNotNull($savedMap);
        self::assertSame(1, $savedMap->getFinikId());
        self::assertSame(64, strlen($savedMap->getHash()));

        $counterpartyRepository->byId[1] = $service->lastCreated;
        $second = $importService->import(new MoyskladImportOptions(entity: 'counterparties'));

        self::assertSame(0, $second->getImported());
        self::assertSame(0, $second->getUpdated());
        self::assertSame(1, $second->getSkipped());
        self::assertSame(0, $second->getErrors());
        self::assertCount(1, $service->created);
        self::assertSame([], $service->updated);
        self::assertSame(1, $mapRepository->findByMoyskladId('counterparty', 'ms-1')?->getFinikId());
    }

    public function testForceUpdatesEvenWhenHashIsUnchanged(): void
    {
        $mapRepository = new InMemoryMoyskladImportMapRepository();
        $service = new RecordingCounterpartyService();
        $counterpartyRepository = new FakeCounterpartyRepository();
        $created = $this->counterpartyWithId(7, 'ООО Ромашка');
        $counterpartyRepository->byId[7] = $created;
        $mapRepository->save(new MoyskladImportMap('counterparty', 'ms-1', str_repeat('a', 64), 7));

        $importService = $this->makeService(
            new FakeMoyskladClient([$this->rawCounterparty()]),
            $mapRepository,
            $service,
            $counterpartyRepository,
        );

        $summary = $importService->import(new MoyskladImportOptions(entity: 'counterparties', force: true));

        self::assertSame(0, $summary->getImported());
        self::assertSame(1, $summary->getUpdated());
        self::assertSame(0, $summary->getSkipped());
        self::assertCount(1, $service->updated);
        self::assertSame(7, $service->updated[0]['id']);
        self::assertSame(64, strlen((string) $mapRepository->findByMoyskladId('counterparty', 'ms-1')?->getHash()));
    }

    public function testChangedSourceUpdatesExistingCounterparty(): void
    {
        $mapRepository = new InMemoryMoyskladImportMapRepository();
        $service = new RecordingCounterpartyService();
        $counterpartyRepository = new FakeCounterpartyRepository();
        $counterparty = $this->counterpartyWithId(15, 'ООО Старое имя');
        $counterpartyRepository->byId[15] = $counterparty;
        $mapRepository->save(new MoyskladImportMap('counterparty', 'ms-1', str_repeat('b', 64), 15));

        $raw = $this->rawCounterparty();
        $raw['name'] = 'ООО Новое имя';
        $importService = $this->makeService(
            new FakeMoyskladClient([$raw]),
            $mapRepository,
            $service,
            $counterpartyRepository,
        );

        $summary = $importService->import(new MoyskladImportOptions(entity: 'counterparties'));

        self::assertSame(0, $summary->getImported());
        self::assertSame(1, $summary->getUpdated());
        self::assertSame(0, $summary->getSkipped());
        self::assertCount(1, $service->updated);
        self::assertSame(15, $service->updated[0]['id']);
        self::assertSame('ООО Новое имя', $service->updated[0]['fields']['name']);
    }

    public function testDryRunDoesNotWriteToServicesOrMap(): void
    {
        $mapRepository = new InMemoryMoyskladImportMapRepository();
        $service = new RecordingCounterpartyService();
        $counterpartyRepository = new FakeCounterpartyRepository();
        $importService = $this->makeService(
            new FakeMoyskladClient([$this->rawCounterparty()]),
            $mapRepository,
            $service,
            $counterpartyRepository,
        );

        $summary = $importService->import(new MoyskladImportOptions(entity: 'counterparties', dryRun: true));

        self::assertSame(1, $summary->getImported());
        self::assertSame([], $service->created);
        self::assertSame([], $service->updated);
        self::assertNull($mapRepository->findByMoyskladId('counterparty', 'ms-1'));
    }

    public function testMappingErrorIncrementsErrorsAndDoesNotStopOtherRows(): void
    {
        $broken = $this->rawCounterparty();
        unset($broken['name']);
        $client = new FakeMoyskladClient([$broken, array_merge($this->rawCounterparty(), ['id' => 'ms-2'])]);
        $mapRepository = new InMemoryMoyskladImportMapRepository();
        $service = new RecordingCounterpartyService();
        $importService = $this->makeService(
            $client,
            $mapRepository,
            $service,
            new FakeCounterpartyRepository(),
        );

        $summary = $importService->import(new MoyskladImportOptions(entity: 'counterparties'));

        self::assertSame(1, $summary->getImported());
        self::assertSame(1, $summary->getErrors());
        self::assertCount(1, $service->created);
        self::assertSame('ms-2', $service->created[0]['externalId']);
    }

    public function testDuplicateResponseFallsBackToUpdatingExistingByEmail(): void
    {
        $existing = $this->counterpartyWithId(99, 'ООО Ромашка');
        $counterpartyRepository = new FakeCounterpartyRepository();
        $counterpartyRepository->byId[99] = $existing;
        $counterpartyRepository->byEmail = $existing;
        $service = new RecordingCounterpartyService();
        $service->throwDuplicateOnCreate = true;
        $mapRepository = new InMemoryMoyskladImportMapRepository();
        $importService = $this->makeService(
            new FakeMoyskladClient([$this->rawCounterparty()]),
            $mapRepository,
            $service,
            $counterpartyRepository,
        );

        $summary = $importService->import(new MoyskladImportOptions(entity: 'counterparties'));

        self::assertSame(0, $summary->getImported());
        self::assertSame(1, $summary->getUpdated());
        self::assertSame(0, $summary->getErrors());
        self::assertSame(99, $service->updated[0]['id']);
        self::assertSame(99, $mapRepository->findByMoyskladId('counterparty', 'ms-1')?->getFinikId());
    }

    public function testUnsupportedEntityIsRejected(): void
    {
        $importService = $this->makeService(
            new FakeMoyskladClient([]),
            new InMemoryMoyskladImportMapRepository(),
            new RecordingCounterpartyService(),
            new FakeCounterpartyRepository(),
        );

        $this->expectException(\InvalidArgumentException::class);
        $importService->import(new MoyskladImportOptions(entity: 'unknown'));
    }

    /**
     * @return array<string, mixed>
     */
    private function rawCounterparty(): array
    {
        return [
            'id' => 'ms-1',
            'name' => 'ООО Ромашка',
            'inn' => '7701234567',
            'kpp' => '770101001',
            'ogrn' => '1027700132195',
            'legalAddress' => 'Москва, ул. Примерная, 1',
            'actualAddress' => 'Москва, ул. Фактическая, 2',
            'director' => 'Иванов Иван Иванович',
            'status' => 'active',
            'okved' => '62.01',
            'isCustomer' => true,
            'isSupplier' => false,
            'email' => 'mail@example.com',
            'phone' => '+79990001122',
        ];
    }

    private function makeService(
        MoyskladClientInterface $client,
        MoyskladImportMapRepositoryInterface $mapRepository,
        CounterpartyServiceInterface $counterpartyService,
        CounterpartyRepositoryInterface $counterpartyRepository,
    ): MoyskladImportService {
        $logFile = sys_get_temp_dir() . '/moysklad-import-test-' . uniqid('', true) . '.log';
        $this->logFiles[] = $logFile;

        return new MoyskladImportService(
            $client,
            new MoyskladCounterpartyMapper(),
            $mapRepository,
            $counterpartyService,
            $counterpartyRepository,
            new MoyskladFileLogger($logFile),
        );
    }

    private function counterpartyWithId(int $id, string $name): Counterparty
    {
        $counterparty = new Counterparty(null, $name);
        $property = new ReflectionProperty(Counterparty::class, 'id');
        $property->setValue($counterparty, $id);

        return $counterparty;
    }
}

final class FakeMoyskladClient implements MoyskladClientInterface
{
    /** @var array<string,mixed>|null */
    public ?array $lastQuery = null;

    /** @var list<array<string,mixed>> */
    public array $queries = [];

    /** @param list<array<string,mixed>> $rows */
    public function __construct(private readonly array $rows)
    {
    }

    public function get(string $path, array $query = []): array
    {
        return [];
    }

    /**
     * @param array<string,mixed> $query
     * @return iterable<int, array<string,mixed>>
     */
    public function fetchAll(string $entity, array $query = []): iterable
    {
        $this->lastQuery = $query;
        $this->queries[] = $query;
        yield from $this->rows;
    }
}

final class InMemoryMoyskladImportMapRepository implements MoyskladImportMapRepositoryInterface
{
    /** @var array<string, MoyskladImportMap> */
    private array $maps = [];

    /**
     * @return list<MoyskladImportMap>
     */
    public function findAll(): array
    {
        return array_values($this->maps);
    }

    public function findById(int $id): ?MoyskladImportMap
    {
        foreach ($this->maps as $map) {
            if ($map->getId() === $id) {
                return $map;
            }
        }

        return null;
    }

    public function findByMoyskladId(string $entityType, string $moyskladId): ?MoyskladImportMap
    {
        return $this->maps[$entityType . ':' . $moyskladId] ?? null;
    }

    public function save(MoyskladImportMap $map): void
    {
        $this->maps[$map->getEntityType() . ':' . $map->getMoyskladId()] = $map;
    }

    public function delete(MoyskladImportMap $map): void
    {
        unset($this->maps[$map->getEntityType() . ':' . $map->getMoyskladId()]);
    }
}

final class RecordingCounterpartyService implements CounterpartyServiceInterface
{
    /** @var list<array<string,mixed>> */
    public array $created = [];

    /** @var list<array{id: int, fields: array<string,mixed>}> */
    public array $updated = [];

    public ?Counterparty $lastCreated = null;

    public bool $throwDuplicateOnCreate = false;

    private int $nextId = 1;

    /** @var array<int, Counterparty> */
    private array $byId = [];

    public function create(
        string $name,
        ?string $inn = null,
        ?string $kpp = null,
        ?string $ogrn = null,
        ?string $accountNumber = null,
        ?string $bankName = null,
        ?string $bik = null,
        ?string $correspondentAccount = null,
        bool $isCustomer = false,
        bool $isSupplier = false,
        ?int $creditLimit = null,
        ?int $paymentTermDays = null,
        ?string $notes = null,
        ?int $legalEntityId = null,
        ?string $email = null,
        ?string $phone = null,
        ?int $responsibleUserId = null,
        bool $isAvailableForAll = true,
        ?array $customFields = null,
        ?string $okved = null,
        ?string $legalAddress = null,
        ?string $actualAddress = null,
        ?string $directorName = null,
        ?string $externalId = null,
        ?string $status = null,
        ?string $directorStatus = null,
        ?string $directorBasis = null,
    ): Counterparty {
        if ($this->throwDuplicateOnCreate) {
            throw DuplicateCounterpartyException::forEmail((string) $email);
        }
        $this->created[] = [
            'name' => $name,
            'inn' => $inn,
            'kpp' => $kpp,
            'ogrn' => $ogrn,
            'isCustomer' => $isCustomer,
            'isSupplier' => $isSupplier,
            'email' => $email,
            'phone' => $phone,
            'okved' => $okved,
            'legalAddress' => $legalAddress,
            'actualAddress' => $actualAddress,
            'directorName' => $directorName,
            'directorStatus' => $directorStatus,
            'directorBasis' => $directorBasis,
            'externalId' => $externalId,
            'status' => $status,
        ];
        $counterparty = new Counterparty(
            externalId: $externalId,
            name: $name,
            inn: $inn,
            kpp: $kpp,
            ogrn: $ogrn,
            isCustomer: $isCustomer,
            isSupplier: $isSupplier,
            email: $email,
            phone: $phone,
            okved: $okved,
            legalAddress: $legalAddress,
            actualAddress: $actualAddress,
            directorName: $directorName,
            status: $status ?? 'active',
        );
        $id = $this->nextId++;
        $property = new ReflectionProperty(Counterparty::class, 'id');
        $property->setValue($counterparty, $id);
        $this->byId[$id] = $counterparty;
        $this->lastCreated = $counterparty;

        return $counterparty;
    }

    public function searchPage(
        PaginationParams $params,
        string $search,
        ?string $role = null,
        bool $includeDeleted = false,
        ?int $legalEntityId = null,
    ): PaginatedResult {
        throw new BadMethodCallException('Not used in this test.');
    }

    public function findById(int $id): ?Counterparty
    {
        return $this->byId[$id] ?? null;
    }

    public function update(int $id, array $fields): Counterparty
    {
        $this->updated[] = ['id' => $id, 'fields' => $fields];
        if (isset($this->byId[$id])) {
            return $this->byId[$id];
        }

        $counterparty = new Counterparty(null, (string) ($fields['name'] ?? ''));
        $property = new ReflectionProperty(Counterparty::class, 'id');
        $property->setValue($counterparty, $id);
        $this->byId[$id] = $counterparty;

        return $counterparty;
    }

    public function setCustomField(int $id, string $code, mixed $value, ?int $actorId = null): Counterparty
    {
        throw new BadMethodCallException('Not used in this test.');
    }

    public function delete(int $id): void
    {
        throw new BadMethodCallException('Not used in this test.');
    }

    public function restore(int $id): void
    {
        throw new BadMethodCallException('Not used in this test.');
    }
}

final class FakeCounterpartyRepository implements CounterpartyRepositoryInterface
{
    /** @var array<int, Counterparty> */
    public array $byId = [];

    public ?Counterparty $byEmail = null;

    public function findById(int $id): ?Counterparty
    {
        return $this->byId[$id] ?? null;
    }

    public function findWithDeleted(int $id): ?Counterparty
    {
        return $this->byId[$id] ?? null;
    }

    public function findByExternalId(?string $externalId): ?Counterparty
    {
        return null;
    }

    public function findByInn(?string $inn): ?Counterparty
    {
        return null;
    }

    public function findByOgrn(?string $ogrn): ?Counterparty
    {
        return null;
    }

    /** @return list<Counterparty> */
    public function findMergeCandidates(?string $inn, ?string $ogrn, ?string $name): array
    {
        return [];
    }

    /** @return list<Counterparty> */
    public function findAllActive(): array
    {
        return array_values($this->byId);
    }

    /** @return list<Counterparty> */
    public function findByMergedInto(int $canonicalId): array
    {
        return [];
    }

    public function isMerged(int $id): bool
    {
        return false;
    }

    public function findByName(?string $name): ?Counterparty
    {
        return null;
    }

    public function findByEmail(?string $email): ?Counterparty
    {
        return $this->byEmail;
    }

    public function findByPhone(?string $phone): ?Counterparty
    {
        return null;
    }

    public function existsEmail(string $email, ?int $exceptId = null): bool
    {
        return false;
    }

    public function findByCompositeKey(?string $inn, ?string $accountNumber): ?Counterparty
    {
        return null;
    }

    public function save(Counterparty $counterparty): void
    {
    }

    public function delete(Counterparty $counterparty): void
    {
    }

    public function restore(Counterparty $counterparty): void
    {
    }

    public function searchPage(
        PaginationParams $params,
        string $query,
        ?string $role = null,
        bool $includeDeleted = false,
        ?int $legalEntityId = null,
    ): PaginatedResult {
        throw new BadMethodCallException('Not used in this test.');
    }

    public function resolveForOperation(?string $inn, ?string $name, ?string $email = null, ?string $ogrn = null): ?Counterparty
    {
        return null;
    }

    public function deleteAll(): void
    {
        $this->byId = [];
    }
}
