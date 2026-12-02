<?php

declare(strict_types=1);

namespace App\Shared\CustomField\Domain\Entity;

use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;

/**
 * Значение пользовательского поля конкретного контрагента.
 */
#[Entity(table: 'counterparty_custom_field_values')]
class CounterpartyCustomFieldValue extends AbstractCustomFieldValue
{
    #[Column(type: 'integer')]
    private int $counterpartyId;

    public function __construct(int $fieldId, int $counterpartyId)
    {
        parent::__construct($fieldId);
        $this->counterpartyId = $counterpartyId;
    }

    public function getCounterpartyId(): int
    {
        return $this->counterpartyId;
    }

    public function getEntityId(): int
    {
        return $this->counterpartyId;
    }
}
