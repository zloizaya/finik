<?php

declare(strict_types=1);

namespace App\Module\Pdf\Application\Service;

use App\Module\Counterparty\Domain\Entity\Counterparty;
use App\Module\LegalEntity\Domain\Entity\LegalEntity;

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
}
