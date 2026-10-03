<?php

declare(strict_types=1);

namespace Tests\Unit\Vat;

use App\Module\Vat\Application\Service\VatService;
use App\Module\Vat\Domain\Exception\VatInvalidRateException;
use Codeception\Test\Unit;

class VatServiceTest extends Unit
{
    private VatService $service;

    protected function _before(): void
    {
        $this->service = new VatService();
    }

    public function testExtractVatIncluded(): void
    {
        $r = $this->service->extractVat(11800, 20, true);
        $this->assertSame(11800, $r->gross);
    }

    public function testExtractVatExcluded(): void
    {
        $r = $this->service->extractVat(10000, 20, false);
        $this->assertSame(10000, $r->net);
        $this->assertSame(2000, $r->vat);
        $this->assertSame(12000, $r->gross);
    }

    public function testInvalidRate(): void
    {
        $this->expectException(VatInvalidRateException::class);
        $this->service->extractVat(10000, 150, true);
    }
}
