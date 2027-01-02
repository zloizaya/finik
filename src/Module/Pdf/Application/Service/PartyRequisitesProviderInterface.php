<?php

declare(strict_types=1);

namespace App\Module\Pdf\Application\Service;

use App\Module\Counterparty\Domain\Entity\Counterparty;
use App\Module\Counterparty\Domain\Entity\CounterpartyRequisite;
use App\Module\LegalEntity\Domain\Entity\LegalEntity;
use App\Module\LegalEntity\Domain\Entity\LegalEntityRequisite;

/**
 * Доступ к реквизитам сторон документа для плейсхолдеров бланков.
 */
interface PartyRequisitesProviderInterface
{
    /**
     * Юрлицо по id; при null — первое активное юрлицо (юрлицо по умолчанию).
     */
    public function legalEntity(?int $id): ?LegalEntity;

    public function counterparty(?int $id): ?Counterparty;

    /**
     * Банковские реквизиты юрлица: явно выбранные или реквизиты по умолчанию.
     */
    public function requisite(?int $legalEntityId, ?int $requisiteId = null): ?LegalEntityRequisite;

    /**
     * Банковские реквизиты контрагента: явно выбранные или реквизиты по умолчанию.
     */
    public function counterpartyRequisite(?int $counterpartyId, ?int $requisiteId = null): ?CounterpartyRequisite;
}
