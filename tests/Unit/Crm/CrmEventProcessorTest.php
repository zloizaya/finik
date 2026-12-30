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

namespace App\Tests\Unit\Crm;

use App\Module\Counterparty\Domain\Entity\Counterparty;
use App\Module\Crm\Application\Service\CrmEventProcessor;
use App\Module\Crm\Domain\Entity\CrmEvent;
use App\Module\Crm\Domain\Enum\CrmEventStatus;
use App\Module\Crm\Domain\Enum\CrmEventType;
use App\Module\Crm\Domain\Enum\CrmProvider;
use App\Module\Crm\Domain\ValueObject\CrmWebhookEvent;
use App\Module\PaymentSchedule\Domain\Entity\ScheduledPayment;
use App\Module\PaymentSchedule\Domain\Enum\ScheduledPaymentStatus;
use Codeception\Test\Unit;
use DateTimeImmutable;
use DateTimeZone;
use ReflectionProperty;

final class CrmEventProcessorTest extends Unit
{
    private FakeCrmEventRepository $events;

    private FakeCrmSettingsService $settings;

    private FakeCrmCounterpartyRepository $counterparties;

    private FakeScheduledPaymentService $payments;

    private CrmEventProcessor $processor;

    protected function _before(): void
    {
        $this->events = new FakeCrmEventRepository();
        $this->settings = new FakeCrmSettingsService();
        $this->counterparties = new FakeCrmCounterpartyRepository();
        $this->payments = new FakeScheduledPaymentService();
        $this->processor = new CrmEventProcessor(
            $this->events,
            $this->settings,
            $this->counterparties,
            $this->payments,
        );
    }

    public function testDealWonCreatesPaymentAndCounterparty(): void
    {
        $event = $this->wonEvent(amount: 500000, name: 'ООО Ромашка');

        $result = $this->processor->process($event);

        $this->assertTrue($result->isAccepted());
        $this->assertSame(CrmEventStatus::PROCESSED->value, $result->getStatus());
        $this->assertSame(1, $result->getScheduledPaymentId());
        $this->assertSame(1, $result->getCounterpartyId());
        $this->assertCount(1, $this->payments->created);
        $this->assertSame(500000, $this->payments->created[0]['amount']);
        $this->assertSame('in', $this->payments->created[0]['direction']);
        $this->assertTrue($this->counterparties->savedNew);
    }

    public function testDealWonReusesExistingCounterpartyByInn(): void
    {
        $existing = new Counterparty(name: 'Ромашка', inn: '7701000001');
        $this->setId($existing, 42);
        $this->counterparties->known[] = $existing;

        $event = $this->wonEvent(amount: 100000, inn: '7701000001');

        $result = $this->processor->process($event);

        $this->assertSame(42, $result->getCounterpartyId());
        $this->assertFalse($this->counterparties->savedNew);
    }

    public function testSecondDealWonIsDuplicate(): void
    {
        $event = $this->wonEvent(amount: 100000);

        $first = $this->processor->process($event);
        $second = $this->processor->process($event);

        $this->assertTrue($first->isAccepted());
        $this->assertTrue($second->isDuplicate());
        $this->assertCount(1, $this->payments->created);
    }

    public function testAlreadyProcessedExistingIsDuplicate(): void
    {
        $event = $this->wonEvent(amount: 100000);
        $this->processor->process($event);

        $existing = $this->events->findByKey(CrmProvider::AMO_CRM, 'deal-1', CrmEventType::DEAL_WON);
        $this->assertNotNull($existing);

        $result = $this->processor->process($event, $existing);
        $this->assertTrue($result->isDuplicate());
        $this->assertCount(1, $this->payments->created);
    }

    public function testDealWonWithoutAmountIsSkipped(): void
    {
        $event = $this->wonEvent(amount: null);

        $result = $this->processor->process($event);

        $this->assertSame(CrmEventStatus::SKIPPED->value, $result->getStatus());
        $this->assertFalse($result->isDuplicate());
        $this->assertCount(0, $this->payments->created);
    }

    public function testDealLostCancelsLinkedPlannedPayment(): void
    {
        $paymentId = $this->payments->seed('planned');
        $this->events->seed(
            new CrmEvent(
                provider: CrmProvider::AMO_CRM->value,
                externalId: 'deal-1',
                eventType: CrmEventType::DEAL_WON->value,
                amount: 100000,
            ),
            $paymentId,
        );

        $result = $this->processor->process($this->lostEvent());

        $this->assertSame(CrmEventStatus::PROCESSED->value, $result->getStatus());
        $this->assertSame($paymentId, $result->getScheduledPaymentId());
        $this->assertSame('cancelled', $this->payments->payments[$paymentId]->getStatus());
    }

    public function testDealLostWithoutLinkedPaymentIsSkipped(): void
    {
        $result = $this->processor->process($this->lostEvent());

        $this->assertSame(CrmEventStatus::SKIPPED->value, $result->getStatus());
    }

    public function testDealLostSkipsWhenPaymentNotPlanned(): void
    {
        $paymentId = $this->payments->seed('cancelled');
        $this->events->seed(
            new CrmEvent(
                provider: CrmProvider::AMO_CRM->value,
                externalId: 'deal-1',
                eventType: CrmEventType::DEAL_WON->value,
                amount: 100000,
            ),
            $paymentId,
        );

        $result = $this->processor->process($this->lostEvent());

        $this->assertSame(CrmEventStatus::SKIPPED->value, $result->getStatus());
    }

    public function testStageChangedDisabledIsSkipped(): void
    {
        $this->settings->stageChangeTracking = false;

        $result = $this->processor->process($this->stageChangedEvent(amount: 100000));

        $this->assertSame(CrmEventStatus::SKIPPED->value, $result->getStatus());
        $this->assertCount(0, $this->payments->created);
    }

    public function testStageChangedCreatesPaymentWhenEnabled(): void
    {
        $this->settings->stageChangeTracking = true;

        $result = $this->processor->process($this->stageChangedEvent(amount: 200000));

        $this->assertSame(CrmEventStatus::PROCESSED->value, $result->getStatus());
        $this->assertCount(1, $this->payments->created);
        $this->assertSame(200000, $this->payments->created[0]['amount']);
    }

    public function testStageChangedUpdatesLinkedPlannedPayment(): void
    {
        $this->settings->stageChangeTracking = true;
        $paymentId = $this->payments->seed('planned');
        $this->events->seed(
            new CrmEvent(
                provider: CrmProvider::AMO_CRM->value,
                externalId: 'deal-1',
                eventType: CrmEventType::DEAL_WON->value,
                amount: 100000,
            ),
            $paymentId,
        );

        $result = $this->processor->process($this->stageChangedEvent(amount: 300000));

        $this->assertSame(CrmEventStatus::PROCESSED->value, $result->getStatus());
        $this->assertSame(300000, $this->payments->payments[$paymentId]->getAmount());
        $this->assertCount(0, $this->payments->created);
    }

    public function testUnexpectedErrorMarksEventFailed(): void
    {
        $this->payments->failOnCreate = true;

        $result = $this->processor->process($this->wonEvent(amount: 100000));

        $this->assertFalse($result->isAccepted());
        $this->assertSame(CrmEventStatus::FAILED->value, $result->getStatus());

        $record = $this->events->findByKey(CrmProvider::AMO_CRM, 'deal-1', CrmEventType::DEAL_WON);
        $this->assertNotNull($record);
        $this->assertTrue($record->isFailed());
    }

    private function wonEvent(
        ?int $amount,
        ?string $name = 'ООО Ромашка',
        ?string $inn = null,
    ): CrmWebhookEvent {
        return new CrmWebhookEvent(
            provider: CrmProvider::AMO_CRM,
            type: CrmEventType::DEAL_WON,
            externalId: 'deal-1',
            amount: $amount,
            currency: 'RUB',
            counterpartyName: $name,
            counterpartyEmail: null,
            counterpartyPhone: null,
            counterpartyInn: $inn,
            dealName: 'Сделка',
            closesAt: new DateTimeImmutable('2026-10-01', new DateTimeZone('UTC')),
        );
    }

    private function lostEvent(): CrmWebhookEvent
    {
        return new CrmWebhookEvent(
            provider: CrmProvider::AMO_CRM,
            type: CrmEventType::DEAL_LOST,
            externalId: 'deal-1',
            amount: null,
            currency: 'RUB',
            counterpartyName: null,
            counterpartyEmail: null,
            counterpartyPhone: null,
            counterpartyInn: null,
            dealName: null,
            closesAt: null,
        );
    }

    private function stageChangedEvent(?int $amount): CrmWebhookEvent
    {
        return new CrmWebhookEvent(
            provider: CrmProvider::AMO_CRM,
            type: CrmEventType::DEAL_STAGE_CHANGED,
            externalId: 'deal-1',
            amount: $amount,
            currency: 'RUB',
            counterpartyName: 'ООО Ромашка',
            counterpartyEmail: null,
            counterpartyPhone: null,
            counterpartyInn: null,
            dealName: 'Сделка',
            closesAt: new DateTimeImmutable('2026-10-01', new DateTimeZone('UTC')),
        );
    }

    private function setId(object $entity, int $id): void
    {
        $property = new ReflectionProperty($entity, 'id');
        $property->setValue($entity, $id);
    }
}

/**
 * In-memory журнал CRM-событий: ключ дедупликации — provider+externalId+type.
 */
final class FakeCrmEventRepository implements \App\Module\Crm\Domain\Repository\CrmEventRepositoryInterface
{
    /** @var array<int, CrmEvent> */
    public array $byId = [];

    /** @var array<string, CrmEvent> */
    public array $byKey = [];

    private int $nextId = 1;

    public function save(CrmEvent $event): void
    {
        $id = $event->getId();
        if ($id === null) {
            $id = $this->nextId++;
            $this->setId($event, $id);
        }

        $this->byId[$id] = $event;
        $this->byKey[$this->keyOf($event->getProvider(), $event->getExternalId(), $event->getEventType())] = $event;
    }

    public function findById(int $id): ?CrmEvent
    {
        return $this->byId[$id] ?? null;
    }

    public function findByKey(CrmProvider $provider, string $externalId, CrmEventType $eventType): ?CrmEvent
    {
        return $this->byKey[$this->keyOf($provider->value, $externalId, $eventType->value)] ?? null;
    }

    public function claim(CrmEvent $event): bool
    {
        $key = $this->keyOf($event->getProvider(), $event->getExternalId(), $event->getEventType());
        if (isset($this->byKey[$key])) {
            return false;
        }

        $this->save($event);

        return true;
    }

    public function findPage(
        \App\Shared\Api\Pagination\PaginationParams $params,
        ?string $provider = null,
        ?string $eventType = null,
        ?string $status = null,
            ?int $departmentId = null,
    ): \App\Shared\Api\Pagination\PaginatedResult {
        return \App\Shared\Api\Pagination\PaginatedResult::empty();
    }

    public function findByCounterparty(int $counterpartyId, int $limit = 50): array
    {
        return [];
    }

    public function seed(CrmEvent $wonEvent, int $scheduledPaymentId): void
    {
        $this->save($wonEvent);
        $wonEvent->markProcessed(null, $scheduledPaymentId);
        $this->save($wonEvent);
    }

    private function keyOf(string $provider, string $externalId, string $eventType): string
    {
        return $provider . '|' . $externalId . '|' . $eventType;
    }

    private function setId(CrmEvent $event, int $id): void
    {
        $property = new ReflectionProperty(CrmEvent::class, 'id');
        $property->setValue($event, $id);
    }
}

final class FakeCrmSettingsService implements \App\Module\Crm\Domain\Service\CrmSettingsServiceInterface
{
    public bool $stageChangeTracking = false;

    public ?int $defaultWalletId = null;

    public int $defaultDueDays = 0;

    public function isEnabled(CrmProvider $provider): bool
    {
        return false;
    }

    public function setEnabled(CrmProvider $provider, bool $enabled): void
    {
    }

    public function getWebhookSecret(CrmProvider $provider): ?string
    {
        return null;
    }

    public function hasWebhookSecret(CrmProvider $provider): bool
    {
        return false;
    }

    public function setWebhookSecret(CrmProvider $provider, ?string $secret): void
    {
    }

    public function generateWebhookSecret(CrmProvider $provider): string
    {
        return 'secret';
    }

    public function getDefaultDueDays(): int
    {
        return $this->defaultDueDays;
    }

    public function setDefaultDueDays(int $days): void
    {
        $this->defaultDueDays = $days;
    }

    public function getDefaultWalletId(): ?int
    {
        return $this->defaultWalletId;
    }

    public function setDefaultWalletId(?int $walletId): void
    {
        $this->defaultWalletId = $walletId;
    }

    public function isStageChangeTrackingEnabled(): bool
    {
        return $this->stageChangeTracking;
    }

    public function setStageChangeTrackingEnabled(bool $enabled): void
    {
        $this->stageChangeTracking = $enabled;
    }
}

final class FakeCrmCounterpartyRepository implements \App\Module\Counterparty\Domain\Repository\CounterpartyRepositoryInterface
{
    /** @var list<Counterparty> */
    public array $known = [];

    public bool $savedNew = false;

    private int $nextId = 1;

    public function findById(int $id): ?Counterparty
    {
        foreach ($this->known as $counterparty) {
            if ($counterparty->getId() === $id) {
                return $counterparty;
            }
        }

        return null;
    }

    public function findWithDeleted(int $id): ?Counterparty
    {
        return $this->findById($id);
    }

    public function findByExternalId(?string $externalId): ?Counterparty
    {
        return null;
    }

    public function findByInn(?string $inn): ?Counterparty
    {
        foreach ($this->known as $counterparty) {
            if ($inn !== null && $counterparty->getInn() === $inn) {
                return $counterparty;
            }
        }

        return null;
    }

    public function findByOgrn(?string $ogrn): ?Counterparty
    {
        return null;
    }

    public function findMergeCandidates(?string $inn, ?string $ogrn, ?string $name): array
    {
        return [];
    }

    public function findAllActive(): array
    {
        return $this->known;
    }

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
        foreach ($this->known as $counterparty) {
            if ($name !== null && $counterparty->getName() === $name) {
                return $counterparty;
            }
        }

        return null;
    }

    public function findByPhone(?string $phone): ?\App\Module\Counterparty\Domain\Entity\Counterparty
    {
        return null;
    }

    public function findByEmail(?string $email): ?Counterparty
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
        if ($counterparty->getId() !== null) {
            return;
        }

        $this->savedNew = true;
        $property = new ReflectionProperty(Counterparty::class, 'id');
        $property->setValue($counterparty, $this->nextId++);
        $this->known[] = $counterparty;
    }

    public function delete(Counterparty $counterparty): void
    {
    }

    public function restore(Counterparty $counterparty): void
    {
    }

    public function searchPage(
        \App\Shared\Api\Pagination\PaginationParams $params,
        string $query,
        ?string $role = null,
        bool $includeDeleted = false,
        ?int $legalEntityId = null,
    ): \App\Shared\Api\Pagination\PaginatedResult {
        return \App\Shared\Api\Pagination\PaginatedResult::empty();
    }

    public function resolveForOperation(?string $inn, ?string $name, ?string $email = null, ?string $ogrn = null): ?Counterparty
    {
        return $this->findByInn($inn) ?? $this->findByEmail($email) ?? $this->findByName($name);
    }

    public function deleteAll(): void
    {
        $this->known = [];
    }
}

final class FakeScheduledPaymentService implements \App\Module\PaymentSchedule\Domain\Service\ScheduledPaymentServiceInterface
{
    /** @var array<int, ScheduledPayment> */
    public array $payments = [];

    /** @var list<array{amount: int, direction: string, currency: string, counterpartyId: ?int}> */
    public array $created = [];

    public bool $failOnCreate = false;

    private int $nextId = 1;

    public function findAll(
        ?int $walletId = null,
        ?string $direction = null,
        ?string $status = null,
        ?DateTimeImmutable $from = null,
        ?DateTimeImmutable $to = null,
        ?array $allowedProjectIds = null,
        ?int $departmentId = null,
    ): array {
        return [];
    }

    public function findById(int $id): ?ScheduledPayment
    {
        return $this->payments[$id] ?? null;
    }

    public function create(
        DateTimeImmutable $dueDate,
        int $amount,
        string $direction,
        string $currency = 'RUB',
        ?int $counterpartyId = null,
        ?int $contractId = null,
        ?int $invoiceId = null,
        ?int $walletId = null,
        ?int $categoryId = null,
        ?string $description = null,
        ?int $projectId = null,
        ?int $departmentId = null,
    ): ScheduledPayment {
        if ($this->failOnCreate) {
            throw new \RuntimeException('boom');
        }

        $payment = new ScheduledPayment(
            dueDate: $dueDate,
            amount: $amount,
            direction: $direction,
            currency: $currency,
            counterpartyId: $counterpartyId,
            walletId: $walletId,
            description: $description,
            projectId: $projectId,
        );
        $property = new ReflectionProperty(ScheduledPayment::class, 'id');
        $property->setValue($payment, $this->nextId);
        $this->payments[$this->nextId] = $payment;
        $this->created[] = [
            'amount' => $amount,
            'direction' => $direction,
            'currency' => $currency,
            'counterpartyId' => $counterpartyId,
        ];

        return $payment;
    }

    public function update(int $id, array $fields): ScheduledPayment
    {
        $payment = $this->payments[$id];

        if (($fields['cancel'] ?? false) === true) {
            $payment->cancel();
        }

        if (isset($fields['amount']) && is_int($fields['amount'])) {
            $property = new ReflectionProperty(ScheduledPayment::class, 'amount');
            $property->setValue($payment, $fields['amount']);
        }

        return $payment;
    }

    public function markPaid(int $scheduledId, int $transactionId, int $amount): ScheduledPayment
    {
        return $this->payments[$scheduledId];
    }

    public function delete(int $id): void
    {
    }

    public function getForecast(
        DateTimeImmutable $from,
        DateTimeImmutable $to,
        ?int $walletId = null,
        ?int $projectId = null,
        ?array $legalEntityFilter = null,
        ?string $baseCurrency = null,
    ): array {
        return [];
    }

    public function getPaymentCalendar(
        DateTimeImmutable $from,
        DateTimeImmutable $to,
        ?int $walletId = null,
        ?int $projectId = null,
        ?array $legalEntityFilter = null,
        ?string $baseCurrency = null,
    ): array {
        return [
            'rows' => [],
            'meta' => [
                'openingBalanceDate' => $from->format('Y-m-d'),
                'actualBalance' => 0,
                'actualBalanceDate' => $from->format('Y-m-d'),
                'baseCurrency' => 'RUB',
                'wallets' => [],
                'warnings' => [],
            ],
        ];
    }

    public function overdueDetection(DateTimeImmutable $asOf): int
    {
        return 0;
    }

    public function seed(string $status): int
    {
        $payment = new ScheduledPayment(
            dueDate: new DateTimeImmutable('2026-10-01'),
            amount: 100000,
            direction: 'in',
        );
        $property = new ReflectionProperty(ScheduledPayment::class, 'id');
        $property->setValue($payment, $this->nextId);
        $paymentId = $this->nextId;
        $this->payments[$paymentId] = $payment;
        $this->nextId++;

        if ($status !== ScheduledPaymentStatus::PLANNED->value) {
            $payment->cancel();
        }

        return $paymentId;
    }
}
