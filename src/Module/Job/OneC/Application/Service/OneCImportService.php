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

namespace App\Module\Job\OneC\Application\Service;

use App\Module\Counterparty\Application\Service\CounterpartyRequisiteSynchronizer;
use App\Module\Counterparty\Domain\Entity\Counterparty;
use App\Module\Counterparty\Domain\Repository\CounterpartyRepositoryInterface;
use App\Module\Inventory\Domain\Entity\Product;
use App\Module\Inventory\Domain\Repository\ProductRepositoryInterface;
use App\Module\Job\OneC\Domain\Exception\OneCInvalidDocumentException;
use App\Module\Job\OneC\Domain\Service\OneCImportServiceInterface;
use App\Module\Job\OneC\Domain\ValueObject\OneCImportResult;
use App\Module\Job\OneC\Domain\ValueObject\OneCItem;
use App\Module\Job\OneC\Infrastructure\Xml\CommerceMlParser;
use DateTimeImmutable;
use Throwable;

/**
 * Приём справочников из 1С.
 *
 * Сопоставление объектов идёт по `Ид` (идентификатор объекта в 1С): он кладётся в
 * `Counterparty::$externalId`, а для номенклатуры основным ключом служит артикул
 * (`Артикул` → `Product::$sku`). Повторный импорт того же документа обновляет
 * существующие записи, а не плодит дубликаты.
 *
 * Ошибка одного элемента не прерывает импорт: она попадает в `errors`, остальные
 * элементы обрабатываются.
 */
final readonly class OneCImportService implements OneCImportServiceInterface
{
    public function __construct(
        private CommerceMlParser $parser,
        private CounterpartyRepositoryInterface $counterpartyRepository,
        private ProductRepositoryInterface $productRepository,
        private CounterpartyRequisiteSynchronizer $requisiteSynchronizer,
    ) {
    }

    public function import(string $xml): OneCImportResult
    {
        $result = new OneCImportResult();

        foreach ($this->parser->parse($xml) as $item) {
            try {
                $result = match ($item->type) {
                    CommerceMlParser::TYPE_COUNTERPARTY => $this->importCounterparty($item, $result),
                    CommerceMlParser::TYPE_PRODUCT => $this->importProduct($item, $result),
                    default => $result->addSkipped(),
                };
            } catch (Throwable $e) {
                $result = $result->addError(
                    sprintf('%s[%s]: %s', $item->type, $item->id === '' ? '?' : $item->id, $e->getMessage()),
                );
            }
        }

        return $result;
    }

    private function importCounterparty(OneCItem $item, OneCImportResult $result): OneCImportResult
    {
        $externalId = $item->id !== '' ? $item->id : null;
        $name = $item->value('Наименование');
        if ($name === null) {
            throw OneCInvalidDocumentException::malformed('counterparty name is empty');
        }

        $inn = $item->value('ИНН');
        $existing = $externalId === null ? null : $this->counterpartyRepository->findByExternalId($externalId);
        if ($existing === null && $inn !== null) {
            $existing = $this->counterpartyRepository->findByInn($inn);
        }

        $isCustomer = $item->boolValue('Покупатель') ?? $existing?->isCustomer() ?? false;
        $isSupplier = $item->boolValue('Поставщик') ?? $existing?->isSupplier() ?? false;
        $creditLimit = $item->intValue('КредитныйЛимит') ?? $existing?->getCreditLimit();
        $paymentTermDays = $item->intValue('СрокОплаты') ?? $existing?->getPaymentTermDays();

        if ($existing === null) {
            $counterparty = new Counterparty(
                externalId: $externalId,
                name: $name,
                inn: $inn,
                kpp: $item->value('КПП'),
                ogrn: $item->value('ОГРН'),
                accountNumber: $item->value('Счет'),
                bankName: $item->value('Банк'),
                bik: $item->value('БИК'),
                correspondentAccount: $item->value('КорСчет'),
                rawPayload: $item->value('НаименованиеПолное'),
                syncedAt: new DateTimeImmutable(),
                isCustomer: $isCustomer,
                isSupplier: $isSupplier,
                creditLimit: $creditLimit,
                paymentTermDays: $paymentTermDays,
                notes: $item->value('Комментарий'),
            );
            $this->counterpartyRepository->save($counterparty);
            if ($counterparty->getId() !== null) {
                $this->requisiteSynchronizer->syncFromLegacyBankFields(
                    $counterparty->getId(),
                    $item->value('Счет'),
                    $item->value('Банк'),
                    $item->value('БИК'),
                    $item->value('КорСчет'),
                );
            }

            return $result->addCreated();
        }

        $existing->changeName($name);
        $existing->changeInn($inn);
        $existing->changeKpp($item->value('КПП'));
        $existing->changeOgrn($item->value('ОГРН'));
        $existing->changeAccountNumber($item->value('Счет'));
        $existing->changeBankName($item->value('Банк'));
        $existing->changeBik($item->value('БИК'));
        $existing->changeCorrespondentAccount($item->value('КорСчет'));
        $existing->changeRoles($isCustomer, $isSupplier);
        $existing->changeCreditLimit($creditLimit);
        $existing->changePaymentTermDays($paymentTermDays);
        if ($item->value('Комментарий') !== null) {
            $existing->changeNotes($item->value('Комментарий'));
        }
        $this->counterpartyRepository->save($existing);
        if ($existing->getId() !== null) {
            $this->requisiteSynchronizer->syncFromLegacyBankFields(
                $existing->getId(),
                $item->value('Счет'),
                $item->value('Банк'),
                $item->value('БИК'),
                $item->value('КорСчет'),
            );
        }

        return $result->addUpdated();
    }

    private function importProduct(OneCItem $item, OneCImportResult $result): OneCImportResult
    {
        $sku = $item->value('Артикул') ?? $item->id;
        if ($sku === '') {
            throw OneCInvalidDocumentException::malformed('product sku is empty');
        }

        $name = $item->value('Наименование') ?? $sku;
        $existing = $this->productRepository->findBySku($sku);

        if ($existing === null) {
            $product = new Product(
                sku: $sku,
                name: $name,
                unit: $item->value('ЕдиницаИзмерения') ?? 'шт',
                costPrice: $item->intValue('Себестоимость') ?? 0,
                salePrice: $item->intValue('ЦенаПродажи') ?? 0,
                vatRate: $item->intValue('НДС'),
            );
            $this->productRepository->save($product);

            return $result->addCreated();
        }

        $existing->changeProfile(sku: $sku, name: $name);

        $unit = $item->value('ЕдиницаИзмерения');
        if ($unit !== null) {
            $existing->changeUnit($unit);
        }

        $costPrice = $item->intValue('Себестоимость');
        if ($costPrice !== null) {
            $existing->changeCostPrice($costPrice);
        }

        $salePrice = $item->intValue('ЦенаПродажи');
        if ($salePrice !== null) {
            $existing->changeSalePrice($salePrice);
        }
        $existing->changeVatRate($item->intValue('НДС'));
        $this->productRepository->save($existing);

        return $result->addUpdated();
    }
}
