<?php

declare(strict_types=1);

namespace Tests\Unit\Shared;

use App\Shared\Domain\Document\PdfFilename;
use Codeception\Test\Unit;
use DateTimeImmutable;

final class PdfFilenameTest extends Unit
{
    public function testBuildsDisplayAndAsciiNameWithNumberAndDate(): void
    {
        $file = PdfFilename::pdf('Счет', '135', new DateTimeImmutable('2027-01-01'), 'invoice');

        $this->assertSame('Счет 135 от 01.01.2027.pdf', $file->displayName);
        $this->assertSame('invoice_135_2027-01-01.pdf', $file->asciiName);
        $this->assertSame(
            'attachment; filename="invoice_135_2027-01-01.pdf"; filename*=UTF-8\'\'' . rawurlencode('Счет 135 от 01.01.2027.pdf'),
            $file->contentDisposition(),
        );
    }

    public function testOmitsMissingParts(): void
    {
        $withoutNumber = PdfFilename::pdf('Счет', null, new DateTimeImmutable('2027-01-01'), 'invoice');
        $this->assertSame('Счет от 01.01.2027.pdf', $withoutNumber->displayName);
        $this->assertSame('invoice_2027-01-01.pdf', $withoutNumber->asciiName);

        $withoutDate = PdfFilename::pdf('Акт', '7', null, 'act');
        $this->assertSame('Акт 7.pdf', $withoutDate->displayName);
        $this->assertSame('act_7.pdf', $withoutDate->asciiName);

        $withoutBoth = PdfFilename::pdf('Договор', null, null, 'contract');
        $this->assertSame('Договор.pdf', $withoutBoth->displayName);
        $this->assertSame('contract.pdf', $withoutBoth->asciiName);
    }

    public function testSanitizesForbiddenCharactersAndSpaces(): void
    {
        $file = PdfFilename::pdf('Счет-фактура', '  A/B:C*D?  ', new DateTimeImmutable('2027-02-03'), 'vat_invoice');

        $this->assertSame('Счет-фактура A B C D от 03.02.2027.pdf', $file->displayName);
        $this->assertSame('vat_invoice_A-B-C-D_2027-02-03.pdf', $file->asciiName);
    }

    public function testAsciiFallbackOmitsNonAsciiNumber(): void
    {
        $file = PdfFilename::pdf('Счет', 'СЧ', new DateTimeImmutable('2027-01-01'), 'invoice');

        $this->assertSame('Счет СЧ от 01.01.2027.pdf', $file->displayName);
        $this->assertSame('invoice_2027-01-01.pdf', $file->asciiName);
    }
}
