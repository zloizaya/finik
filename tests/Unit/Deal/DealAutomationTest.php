<?php

declare(strict_types=1);

namespace App\Tests\Unit\Deal;

use App\Module\Deal\Application\Service\DealAutomationService;
use App\Module\Deal\Domain\Entity\DealStage;
use App\Module\Deal\Domain\Enum\DealStageGroup;
use App\Module\Deal\Domain\Enum\DealStatus;
use App\Module\Invoice\Domain\Entity\Invoice;
use App\Module\Invoice\Domain\Enum\InvoiceKind;
use App\Module\Invoice\Domain\Repository\InvoiceRepositoryInterface;
use App\Module\Settings\Domain\Enum\SettingKey;
use App\Module\Settings\Domain\Service\SettingsServiceInterface;
use App\Shared\Event\BusinessEvent;
use App\Shared\Event\DealEvent;
use App\Tests\Unit\Deal\Support\DealServiceFixture;
use Codeception\Test\Unit;
use DateTimeImmutable;
use Psr\Log\NullLogger;
use ReflectionProperty;

final class DealAutomationTest extends Unit
{
    use DealServiceFixture;

    private InvoiceRepositoryInterface $invoiceRepository;

    /** @var array<int, list<Invoice>> */
    private array $invoicesByDeal = [];

    private DealAutomationService $automation;

    private DealStage $lostStage;

    private int $overdueDays = SettingKey::DEFAULT_CRM_AUTO_LOSE_OVERDUE_DAYS;

    protected function _before(): void
    {
        $this->setUpDealService();

        $this->lostStage = new DealStage(
            (int) $this->pipeline->getId(),
            'Провал',
            2,
            '#CC0000',
            DealStageGroup::Lost,
        );
        $this->stages->save($this->lostStage);

        $this->pipeline->changeAutoWonStage((int) $this->wonStage->getId());
        $this->pipeline->changeAutoLostStage((int) $this->lostStage->getId());
        $this->pipelines->save($this->pipeline);

        $this->invoiceRepository = $this->createMock(InvoiceRepositoryInterface::class);
        $this->invoiceRepository->method('findByDealId')->willReturnCallback(
            fn (int $dealId): array => $this->invoicesByDeal[$dealId] ?? [],
        );

        $this->automation = $this->createAutomation(true);
    }

    public function testFullPaymentMovesDealToAutoWonStage(): void
    {
        $deal = $this->createDeal('Оплаченная сделка', (int) $this->openStage->getId(), ['amount' => 100_000]);
        $dealId = (int) $deal->getId();

        $this->invoicesByDeal[$dealId] = [$this->invoice(1, 100_000, 100_000)];
        $this->events->events = [];
        $this->audit->logs = [];

        $this->automation->onInvoicePaymentRegistered(1, $dealId, true);

        $updated = $this->deals->findById($dealId);
        $this->assertNotNull($updated);
        $this->assertSame(DealStatus::Won, $updated->getStatus());
        $this->assertSame((int) $this->wonStage->getId(), $updated->getStageId());
        $this->assertContains(DealEvent::STAGE_CHANGED, $this->events->names());
        $this->assertContains(DealEvent::WON, $this->events->names());

        $stageEvent = $this->event(DealEvent::STAGE_CHANGED);
        $this->assertSame('payment_received', $stageEvent->getString('reason'));
        $this->assertTrue($this->hasAuditEvent('deal.auto_won'));
    }

    public function testPartialPaymentDoesNotMoveDeal(): void
    {
        $deal = $this->createDeal('Частичная оплата', (int) $this->openStage->getId(), ['amount' => 100_000]);
        $dealId = (int) $deal->getId();

        $this->invoicesByDeal[$dealId] = [$this->invoice(1, 100_000, 50_000)];
        $this->events->events = [];

        $this->automation->onInvoicePaymentRegistered(1, $dealId, false);
        $this->automation->onInvoicePaymentRegistered(1, $dealId, true);

        $unchanged = $this->deals->findById($dealId);
        $this->assertNotNull($unchanged);
        $this->assertSame(DealStatus::Open, $unchanged->getStatus());
        $this->assertSame([], $this->events->names());
        $this->assertFalse($this->hasAuditEvent('deal.auto_won'));
    }

    public function testAllDealInvoicesMustBeFullyPaid(): void
    {
        $deal = $this->createDeal('Два счёта', (int) $this->openStage->getId(), ['amount' => 150_000]);
        $dealId = (int) $deal->getId();

        $first = $this->invoice(1, 100_000, 100_000);
        $second = $this->invoice(2, 50_000, 20_000);
        $this->invoicesByDeal[$dealId] = [$first, $second];

        $this->automation->onInvoicePaymentRegistered(1, $dealId, true);
        $this->assertSame(DealStatus::Open, $this->deals->findById($dealId)?->getStatus());

        $second->registerPayment(30_000);
        $this->automation->onInvoicePaymentRegistered(2, $dealId, true);

        $this->assertSame(DealStatus::Won, $this->deals->findById($dealId)?->getStatus());
    }

    public function testDeletedInvoiceDoesNotBlockAutoWon(): void
    {
        $deal = $this->createDeal('Удалённый счёт', (int) $this->openStage->getId(), ['amount' => 100_000]);
        $dealId = (int) $deal->getId();

        $paid = $this->invoice(1, 100_000, 100_000);
        $deleted = $this->invoice(2, 50_000, 0, null, true);
        $this->invoicesByDeal[$dealId] = [$paid, $deleted];

        $this->automation->onInvoicePaymentRegistered(1, $dealId, true);

        $this->assertSame(DealStatus::Won, $this->deals->findById($dealId)?->getStatus());
    }

    public function testDealWithoutInvoicesIsNotAutoWon(): void
    {
        $deal = $this->createDeal('Без счетов', (int) $this->openStage->getId());
        $dealId = (int) $deal->getId();

        $this->invoicesByDeal[$dealId] = [];
        $this->events->events = [];

        $this->automation->onInvoicePaymentRegistered(1, $dealId, true);

        $this->assertSame(DealStatus::Open, $this->deals->findById($dealId)?->getStatus());
        $this->assertSame([], $this->events->names());
    }

    public function testPausedDealIsNotMoved(): void
    {
        $deal = $this->createDeal('Пауза', (int) $this->openStage->getId(), ['amount' => 100_000]);
        $dealId = (int) $deal->getId();
        $deal->pauseAutomation();
        $this->deals->save($deal);

        $this->invoicesByDeal[$dealId] = [$this->invoice(1, 100_000, 100_000, '2026-11-01')];
        $this->events->events = [];

        $this->automation->onInvoicePaymentRegistered(1, $dealId, true);

        $this->assertSame(DealStatus::Open, $this->deals->findById($dealId)?->getStatus());
        $this->assertSame([], $this->events->names());
        $this->assertSame([], $this->automation->previewOverdueInvoices(
            new DateTimeImmutable('2026-11-10'),
            7,
        ));
        $this->assertSame(0, $this->automation->scanOverdueInvoices(new DateTimeImmutable('2026-11-10')));
    }

    public function testAlreadyWonDealIsNotProcessedTwice(): void
    {
        $deal = $this->createDeal('Идемпотентность', (int) $this->openStage->getId(), ['amount' => 100_000]);
        $dealId = (int) $deal->getId();

        $this->invoicesByDeal[$dealId] = [$this->invoice(1, 100_000, 100_000)];

        $this->automation->onInvoicePaymentRegistered(1, $dealId, true);
        $this->assertSame(DealStatus::Won, $this->deals->findById($dealId)?->getStatus());

        $this->events->events = [];
        $this->audit->logs = [];

        $this->automation->onInvoicePaymentRegistered(1, $dealId, true);

        $this->assertSame([], $this->events->names());
        $this->assertFalse($this->hasAuditEvent('deal.auto_won'));
    }

    public function testPreviewOverdueInvoicesIsReadOnly(): void
    {
        $deal = $this->createDeal('Просрочка', (int) $this->openStage->getId(), ['amount' => 100_000]);
        $dealId = (int) $deal->getId();

        $this->invoicesByDeal[$dealId] = [$this->invoice(10, 50_000, 0, '2026-11-01')];
        $this->events->events = [];

        $preview = $this->automation->previewOverdueInvoices(new DateTimeImmutable('2026-11-10'), 7);

        $this->assertCount(1, $preview);
        $this->assertSame($dealId, $preview[0]['dealId']);
        $this->assertSame('Просрочка', $preview[0]['title']);
        $this->assertSame(10, $preview[0]['invoiceId']);
        $this->assertSame(9, $preview[0]['daysOverdue']);
        $this->assertSame(50_000, $preview[0]['remainingAmount']);
        $this->assertSame('RUB', $preview[0]['currency']);

        // Preview ничего не двигает и не публикует события.
        $this->assertSame(DealStatus::Open, $this->deals->findById($dealId)?->getStatus());
        $this->assertSame((int) $this->openStage->getId(), $this->deals->findById($dealId)?->getStageId());
        $this->assertSame([], $this->events->names());
    }

    public function testPreviewRespectsThreshold(): void
    {
        $deal = $this->createDeal('Порог', (int) $this->openStage->getId(), ['amount' => 100_000]);
        $dealId = (int) $deal->getId();

        $this->invoicesByDeal[$dealId] = [$this->invoice(1, 50_000, 0, '2026-11-05')];

        $this->assertSame([], $this->automation->previewOverdueInvoices(new DateTimeImmutable('2026-11-10'), 7));
        $this->assertCount(1, $this->automation->previewOverdueInvoices(new DateTimeImmutable('2026-11-10'), 3));
    }

    public function testScanMovesOverdueDealToAutoLostStage(): void
    {
        $deal = $this->createDeal('Просроченный счёт', (int) $this->openStage->getId(), ['amount' => 100_000]);
        $dealId = (int) $deal->getId();

        $this->invoicesByDeal[$dealId] = [$this->invoice(10, 50_000, 0, '2026-11-01')];
        $this->events->events = [];
        $this->audit->logs = [];

        $moved = $this->automation->scanOverdueInvoices(new DateTimeImmutable('2026-11-10'));

        $this->assertSame(1, $moved);

        $updated = $this->deals->findById($dealId);
        $this->assertNotNull($updated);
        $this->assertSame(DealStatus::Lost, $updated->getStatus());
        $this->assertSame((int) $this->lostStage->getId(), $updated->getStageId());
        $this->assertContains(DealEvent::STAGE_CHANGED, $this->events->names());
        $this->assertContains(DealEvent::LOST, $this->events->names());

        $stageEvent = $this->event(DealEvent::STAGE_CHANGED);
        $this->assertSame('invoice_overdue', $stageEvent->getString('reason'));
        $this->assertTrue($this->hasAuditEvent('deal.auto_lost'));

        // Повторный скан идемпотентен.
        $this->events->events = [];
        $this->audit->logs = [];
        $this->assertSame(0, $this->automation->scanOverdueInvoices(new DateTimeImmutable('2026-11-10')));
        $this->assertSame([], $this->events->names());
    }

    public function testScanUsesConfiguredOverdueDays(): void
    {
        $deal = $this->createDeal('Настройка дней', (int) $this->openStage->getId(), ['amount' => 100_000]);
        $dealId = (int) $deal->getId();
        $this->invoicesByDeal[$dealId] = [$this->invoice(1, 50_000, 0, '2026-11-06')];

        $this->overdueDays = 10;
        $this->assertSame(0, $this->automation->scanOverdueInvoices(new DateTimeImmutable('2026-11-10')));
        $this->assertSame(DealStatus::Open, $this->deals->findById($dealId)?->getStatus());

        $this->overdueDays = 3;
        $this->assertSame(1, $this->automation->scanOverdueInvoices(new DateTimeImmutable('2026-11-10')));
    }

    public function testFeatureFlagDisablesAutomationButPreviewStillWorks(): void
    {
        $automation = $this->createAutomation(false);
        $deal = $this->createDeal('Флаг выключен', (int) $this->openStage->getId(), ['amount' => 100_000]);
        $dealId = (int) $deal->getId();

        $this->invoicesByDeal[$dealId] = [
            $this->invoice(1, 100_000, 100_000),
            $this->invoice(2, 25_000, 0, '2026-11-01'),
        ];
        $this->events->events = [];

        $automation->onInvoicePaymentRegistered(1, $dealId, true);
        $this->assertSame(DealStatus::Open, $this->deals->findById($dealId)?->getStatus());

        $this->assertSame(0, $automation->scanOverdueInvoices(new DateTimeImmutable('2026-11-10')));
        $this->assertSame(DealStatus::Open, $this->deals->findById($dealId)?->getStatus());

        $this->assertCount(1, $automation->previewOverdueInvoices(new DateTimeImmutable('2026-11-10'), 7));
        $this->assertSame([], $this->events->names());
    }

    private function createAutomation(bool $enabled): DealAutomationService
    {
        $settings = $this->createMock(SettingsServiceInterface::class);
        $settings->method('get')->willReturnCallback(
            fn (string $key): int|string => $key === SettingKey::CrmAutoLoseOverdueDays->value
                ? $this->overdueDays
                : '',
        );

        return new DealAutomationService(
            $this->deals,
            $this->pipelines,
            $this->invoiceRepository,
            $this->dealService,
            $settings,
            $this->audit,
            new NullLogger(),
            $enabled,
        );
    }

    private function invoice(
        int $id,
        int $amount,
        int $paid = 0,
        ?string $dueDate = null,
        bool $deleted = false,
    ): Invoice {
        $invoice = new Invoice(
            'INV-' . $id,
            1,
            InvoiceKind::RECEIVABLE,
            new DateTimeImmutable('2026-01-01'),
            $amount,
            $dueDate === null ? null : new DateTimeImmutable($dueDate),
        );

        if ($paid > 0) {
            $invoice->registerPayment($paid);
        }

        if ($deleted) {
            $invoice->markDeleted();
        }

        $property = new ReflectionProperty(Invoice::class, 'id');
        $property->setValue($invoice, $id);

        return $invoice;
    }

    private function event(string $name): BusinessEvent
    {
        foreach ($this->events->businessEvents() as $event) {
            if ($event->getName() === $name) {
                return $event;
            }
        }

        $this->fail("Event {$name} was not emitted.");
    }

    private function hasAuditEvent(string $name): bool
    {
        foreach ($this->audit->logs as $log) {
            if (($log['changes']['event'] ?? null) === $name) {
                return true;
            }
        }

        return false;
    }
}
