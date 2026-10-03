<?php

declare(strict_types=1);

namespace App\Module\Approval\Domain\Enum;

enum ApprovalStatus: string
{
    case PENDING = 'pending';
    case APPROVED = 'approved';
    case REJECTED = 'rejected';
}
