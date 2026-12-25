<?php

declare(strict_types=1);

namespace App\Module\Payroll\Domain\Exception;

use Yiisoft\ErrorHandler\Exception\UserException;

#[UserException]
final class BenefitInformationalException extends \RuntimeException
{
    public static function cannotPay(): self
    {
        return new self('Informational benefit is funded by SFR and is not paid by the employer.');
    }

    /** @return array<string, mixed> */
    public function toErrorData(): array
    {
        return ['code' => 'benefit_informational_mode'];
    }
}
