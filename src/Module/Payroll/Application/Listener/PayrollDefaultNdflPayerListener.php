<?php

declare(strict_types=1);

namespace App\Module\Payroll\Application\Listener;

use App\Module\Payroll\Domain\Service\PayrollDefaultNdflPayerSynchronizerInterface;
use App\Shared\Event\BusinessEvent;
use App\Shared\Module\RequiresModule;

#[RequiresModule('payroll')]
final readonly class PayrollDefaultNdflPayerListener
{
    public function __construct(
        private PayrollDefaultNdflPayerSynchronizerInterface $synchronizer,
    ) {}

    public function __invoke(BusinessEvent $event): void
    {
        if ($event->getName() !== 'payroll.default_ndfl_payer.changed') {
            return;
        }

        $ndflPayer = $event->getString('ndflPayer');
        if ($ndflPayer === null) {
            return;
        }

        $this->synchronizer->apply($ndflPayer);
    }
}
