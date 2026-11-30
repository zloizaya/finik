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

namespace App\Tests\Unit\Bank;

use App\Module\Bank\Domain\Enum\BankPaymentStatus;
use App\Module\Bank\Domain\Service\BankPaymentOrder;
use App\Module\Bank\Infrastructure\Provider\Sber\SberPaymentMapper;
use Codeception\Test\Unit;
use DateTimeImmutable;

/**
 * Чистый маппинг СберБизнеса: копейки → рубли без float, тело РПП,
 * UUID externalId и статусы bankStatus.
 */
final class SberPaymentMapperTest extends Unit
{
    public function testAmountToRublesUsesIntegerArithmetic(): void
    {
        $this->assertSame('0.01', SberPaymentMapper::amountToRubles(1));
        $this->assertSame('1.00', SberPaymentMapper::amountToRubles(100));
        $this->assertSame('123.45', SberPaymentMapper::amountToRubles(12345));
        $this->assertSame('999999999999999.99', SberPaymentMapper::amountToRubles(99999999999999999));
    }

    public function testAmountToRublesKeepsTwoDecimalsForLargeValues(): void
    {
        $this->assertSame('100000000.00', SberPaymentMapper::amountToRubles(10000000000));
        $this->assertSame('0.10', SberPaymentMapper::amountToRubles(10));
    }

    public function testBuildPaymentRequestMapsOrderFields(): void
    {
        $payload = SberPaymentMapper::buildPaymentRequest(
            $this->order(),
            'a0000000-0000-4000-8000-000000000001',
        );

        $this->assertSame('42', $payload['number']);
        $this->assertSame('2026-11-24', $payload['date']);
        $this->assertSame('a0000000-0000-4000-8000-000000000001', $payload['externalId']);
        $this->assertSame('123.45', $payload['amount']);
        $this->assertSame('01', $payload['operationCode']);
        $this->assertSame('электронно', $payload['deliveryKind']);
        $this->assertSame('5', $payload['priority']);
        $this->assertSame('Оплата поставщику, НДС не облагается', $payload['purpose']);

        $this->assertSame('40802810070000000001', $payload['payerAccount']);
        $this->assertSame('ООО Плательщик', $payload['payerName']);
        $this->assertSame('7700000001', $payload['payerInn']);
        $this->assertSame('770001001', $payload['payerKpp']);
        $this->assertSame('044525225', $payload['payerBankBic']);
        $this->assertSame('30101810400000000225', $payload['payerBankCorrAccount']);

        $this->assertSame('40702810000000000002', $payload['payeeAccount']);
        $this->assertSame('ООО Ромашка', $payload['payeeName']);
        $this->assertSame('7736207543', $payload['payeeInn']);
        $this->assertSame('773601001', $payload['payeeKpp']);
        $this->assertSame('044525092', $payload['payeeBankBic']);
        $this->assertSame('30101810645250000092', $payload['payeeBankCorrAccount']);

        // Подпись не передаём: Сбер создаёт черновик CREATED.
        $this->assertArrayNotHasKey('digestSignatures', $payload);
    }

    public function testBuildPaymentRequestOmitsEmptyOptionalFields(): void
    {
        $payload = SberPaymentMapper::buildPaymentRequest(
            $this->order(recipientInn: '', recipientKpp: '', payerKpp: ''),
            'a0000000-0000-4000-8000-000000000002',
        );

        $this->assertArrayNotHasKey('payerKpp', $payload);
        $this->assertArrayNotHasKey('payeeInn', $payload);
        $this->assertArrayNotHasKey('payeeKpp', $payload);
    }

    public function testGenerateExternalIdReturnsUuidV4(): void
    {
        $externalId = SberPaymentMapper::generateExternalId();

        $this->assertMatchesRegularExpression(
            '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/',
            $externalId,
        );
        $this->assertNotSame($externalId, SberPaymentMapper::generateExternalId());
    }

    public function testMapBankStatusMapsFinalNegatives(): void
    {
        foreach (
            [
                'DELETED',
                'INVALIDEDS',
                'RECALL',
                'REFUSEDBYBANK',
                'REFUSEDBYABS',
                'REQUISITEERROR',
                'REFUSED_BY_RZK',
                'FRAUDDENY',
            ] as $bankStatus
        ) {
            $this->assertSame(
                BankPaymentStatus::REJECTED,
                SberPaymentMapper::mapBankStatus($bankStatus),
                $bankStatus,
            );
        }
    }

    public function testMapBankStatusMapsCoreStatuses(): void
    {
        $this->assertSame(BankPaymentStatus::EXECUTED, SberPaymentMapper::mapBankStatus('IMPLEMENTED'));
        $this->assertSame(BankPaymentStatus::PENDING_SIGNATURE, SberPaymentMapper::mapBankStatus('CREATED'));
        $this->assertSame(BankPaymentStatus::PENDING_SIGNATURE, SberPaymentMapper::mapBankStatus('PARTSIGNED'));
        $this->assertSame(BankPaymentStatus::SENT, SberPaymentMapper::mapBankStatus('ACCEPTED'));
        $this->assertSame(BankPaymentStatus::SENT, SberPaymentMapper::mapBankStatus('DELIVERED'));
        $this->assertSame(BankPaymentStatus::SIGNED, SberPaymentMapper::mapBankStatus('SIGNED'));
        $this->assertSame(BankPaymentStatus::SENT, SberPaymentMapper::mapBankStatus('CARD2'));
        $this->assertSame(BankPaymentStatus::SENT, SberPaymentMapper::mapBankStatus('SOMETHING_NEW'));
    }

    public function testMapBankStatusNormalizesCaseAndWhitespace(): void
    {
        $this->assertSame(BankPaymentStatus::EXECUTED, SberPaymentMapper::mapBankStatus(' implemented '));
        $this->assertNull(SberPaymentMapper::mapBankStatus(null));
        $this->assertNull(SberPaymentMapper::mapBankStatus(''));
        $this->assertNull(SberPaymentMapper::mapBankStatus('   '));
    }

    public function testStatusFromPayloadSupportsBankStatusStateAndStatus(): void
    {
        $this->assertSame(
            BankPaymentStatus::EXECUTED,
            SberPaymentMapper::statusFromPayload(['bankStatus' => 'IMPLEMENTED']),
        );
        $this->assertSame(
            BankPaymentStatus::REJECTED,
            SberPaymentMapper::statusFromPayload(['state' => 'REQUISITEERROR']),
        );
        $this->assertSame(
            BankPaymentStatus::PENDING_SIGNATURE,
            SberPaymentMapper::statusFromPayload(['status' => 'CREATED']),
        );
        $this->assertNull(SberPaymentMapper::statusFromPayload(['bankComment' => 'ok']));
    }

    private function order(
        string $recipientInn = '7736207543',
        string $recipientKpp = '773601001',
        string $payerKpp = '770001001',
    ): BankPaymentOrder {
        return new BankPaymentOrder(
            number: '42',
            date: new DateTimeImmutable('2026-11-24'),
            amountKopecks: 12345,
            payerAccount: '40802810070000000001',
            payerName: 'ООО Плательщик',
            payerInn: '7700000001',
            payerKpp: $payerKpp,
            payerBankName: 'Банк плательщика',
            payerBik: '044525225',
            payerCorrAccount: '30101810400000000225',
            recipientAccount: '40702810000000000002',
            recipientName: 'ООО Ромашка',
            recipientInn: $recipientInn,
            recipientKpp: $recipientKpp,
            recipientBankName: 'Банк получателя',
            recipientBik: '044525092',
            recipientCorrAccount: '30101810645250000092',
            purpose: 'Оплата поставщику, НДС не облагается',
        );
    }
}
