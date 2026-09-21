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

namespace App\Module\SberCorrespondent\Domain\Service;

/**
 * Контрагент из справочника Sber (см. /fintech/api/v1/correspondents/rur).
 */
final readonly class SberCorrespondentDto
{
    public function __construct(
        private ?string $externalId = null,
        private ?string $name = null,
        private ?string $inn = null,
        private ?string $kpp = null,
        private ?string $ogrn = null,
        private ?string $accountNumber = null,
        private ?string $bankName = null,
        private ?string $bik = null,
        private ?string $correspondentAccount = null,
        private ?string $rawPayload = null,
    ) {
    }

    public function getExternalId(): ?string
    {
        return $this->externalId;
    }

    public function getName(): ?string
    {
        return $this->name;
    }

    public function getInn(): ?string
    {
        return $this->inn;
    }

    public function getKpp(): ?string
    {
        return $this->kpp;
    }

    public function getOgrn(): ?string
    {
        return $this->ogrn;
    }

    public function getAccountNumber(): ?string
    {
        return $this->accountNumber;
    }

    public function getBankName(): ?string
    {
        return $this->bankName;
    }

    public function getBik(): ?string
    {
        return $this->bik;
    }

    public function getCorrespondentAccount(): ?string
    {
        return $this->correspondentAccount;
    }

    public function getRawPayload(): ?string
    {
        return $this->rawPayload;
    }
}