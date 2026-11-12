<?php

declare(strict_types=1);

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace App\Tests\Unit\Contact;

use App\Module\Contact\Domain\ValueObject\FullName;
use App\Module\Contact\Domain\ValueObject\Phone;
use Codeception\Test\Unit;
use InvalidArgumentException;

/**
 * Нормализация телефона и ФИО контакта.
 */
final class PhoneTest extends Unit
{
    public function testNormalizesFormattedPhone(): void
    {
        $this->assertSame('+79991234567', Phone::normalize('+7 (999) 123-45-67')->value);
    }

    public function testNormalizesEightPrefix(): void
    {
        $this->assertSame('+79991234567', Phone::normalize('8 999 123 45 67')->value);
    }

    public function testNormalizesTenDigits(): void
    {
        $this->assertSame('+79991234567', Phone::normalize('9991234567')->value);
    }

    public function testFormatsPhone(): void
    {
        $this->assertSame('+7 (999) 123-45-67', Phone::normalize('9991234567')->format());
    }

    public function testRejectsShortPhone(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Phone::normalize('12345');
    }

    public function testNullablePhone(): void
    {
        $this->assertNull(Phone::fromNullable(''));
        $this->assertNull(Phone::fromNullable(null));
    }

    public function testFullNameCollapsesSpaces(): void
    {
        $this->assertSame('Иванов Иван Иванович', FullName::normalize('  Иванов   Иван  Иванович ')->value());
    }

    public function testFullNameRejectsEmpty(): void
    {
        $this->expectException(InvalidArgumentException::class);
        FullName::normalize(' ');
    }
}
