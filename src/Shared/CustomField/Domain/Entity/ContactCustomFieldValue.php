<?php

declare(strict_types=1);

namespace App\Shared\CustomField\Domain\Entity;

use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;

/**
 * Значение пользовательского поля конкретного контакта.
 */
#[Entity(table: 'contact_custom_field_values')]
class ContactCustomFieldValue extends AbstractCustomFieldValue
{
    #[Column(type: 'integer')]
    private int $contactId;

    public function __construct(int $fieldId, int $contactId)
    {
        parent::__construct($fieldId);
        $this->contactId = $contactId;
    }

    public function getContactId(): int
    {
        return $this->contactId;
    }

    public function getEntityId(): int
    {
        return $this->contactId;
    }
}
