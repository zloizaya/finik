<?php

declare(strict_types=1);

namespace App\Module\Employee\Domain\ValueObject;

final class EmployeeDocumentKindDefaults
{
    /**
     * @return list<array{code: string, name: string, requiresExpiry: bool, sortOrder: int}>
     */
    public static function definitions(): array
    {
        return [
            ['code' => 'passport', 'name' => 'Паспорт РФ', 'requiresExpiry' => true, 'sortOrder' => 10],
            ['code' => 'snils', 'name' => 'СНИЛС', 'requiresExpiry' => false, 'sortOrder' => 20],
            ['code' => 'inn', 'name' => 'ИНН', 'requiresExpiry' => false, 'sortOrder' => 30],
            ['code' => 'military_id', 'name' => 'Военный билет', 'requiresExpiry' => false, 'sortOrder' => 40],
            ['code' => 'driver_license', 'name' => 'Водительское удостоверение', 'requiresExpiry' => true, 'sortOrder' => 50],
            ['code' => 'medical_book', 'name' => 'Медицинская книжка', 'requiresExpiry' => true, 'sortOrder' => 60],
            ['code' => 'education_diploma', 'name' => 'Диплом об образовании', 'requiresExpiry' => false, 'sortOrder' => 70],
            ['code' => 'other', 'name' => 'Другое', 'requiresExpiry' => false, 'sortOrder' => 80],
        ];
    }
}
