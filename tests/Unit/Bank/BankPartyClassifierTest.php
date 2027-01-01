<?php

declare(strict_types=1);

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace App\Tests\Unit\Bank;

use App\Module\Bank\Domain\Service\BankPartyClassifier;
use Codeception\Test\Unit;

final class BankPartyClassifierTest extends Unit
{
    private BankPartyClassifier $classifier;

    protected function _before(): void
    {
        $this->classifier = new BankPartyClassifier();
    }

    public function testRecognizesLegalFormsAndEntrepreneurs(): void
    {
        foreach ([
            'ООО Ромашка',
            'АО "Прогресс"',
            'ПАО Сбербанк',
            'ЗАО Вектор',
            'ИП Иванов',
            'Индивидуальный предприниматель Петров',
            'Фонд развития',
            'Acme LLC',
            'Non-profit Ltd.',
        ] as $name) {
            $this->assertTrue($this->classifier->isLegalEntity($name), $name);
        }
    }

    public function testRecognizesIndividualsAndAvoidsSubstringMatches(): void
    {
        foreach (['Иванов Иван Иванович', 'Петрова Анна', 'Смирнов А.А.', 'Сидоров'] as $name) {
            $this->assertFalse($this->classifier->isLegalEntity($name), $name);
        }

        $this->assertFalse($this->classifier->isLegalEntity('Мастерова Ольга'));
    }

    public function testUsesInnKppAndOgrnAsLegalSignals(): void
    {
        $this->assertTrue($this->classifier->isLegalEntity('Без названия', '7707083893'));
        $this->assertFalse($this->classifier->isLegalEntity('Иванов Иван', '770708389312'));
        $this->assertTrue($this->classifier->isLegalEntity('Иванов Иван', null, '770701001'));
        $this->assertTrue($this->classifier->isLegalEntity('Иванов Иван', null, null, '1234567890123'));
    }
}
