<?php

declare(strict_types=1);

namespace App\Shared\CustomField\Domain\Entity;

use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;

/**
 * Значение пользовательского поля конкретной сделки.
 */
#[Entity(table: 'deal_custom_field_values')]
class DealCustomFieldValue extends AbstractCustomFieldValue
{
    #[Column(type: 'integer')]
    private int $dealId;

    public function __construct(int $fieldId, int $dealId)
    {
        parent::__construct($fieldId);
        $this->dealId = $dealId;
    }

    public function getDealId(): int
    {
        return $this->dealId;
    }

    public function getEntityId(): int
    {
        return $this->dealId;
    }
}
