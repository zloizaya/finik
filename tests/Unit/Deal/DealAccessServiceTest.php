<?php

declare(strict_types=1);

namespace App\Tests\Unit\Deal;

use App\Module\Deal\Application\Service\DealAccessService;
use App\Module\Deal\Domain\Entity\Deal;
use App\Module\Rbac\Domain\Service\RbacServiceInterface;
use App\Module\Settings\Domain\Enum\SettingKey;
use App\Module\Settings\Domain\Service\SettingsServiceInterface;
use App\Shared\CurrentUser\CurrentUserIdHolder;
use Codeception\Test\Unit;

final class DealAccessServiceTest extends Unit
{
    private const MANAGER_ID = 7;
    private const OTHER_USER_ID = 9;

    public function testManagerIsRestrictedWhenSettingIsEnabled(): void
    {
        $service = $this->service(['manager'], true);

        $this->assertSame(self::MANAGER_ID, $service->restrictedResponsibleId());
        $this->assertTrue($service->canAccess($this->deal(self::MANAGER_ID)));
        $this->assertFalse($service->canAccess($this->deal(self::OTHER_USER_ID)));
        $this->assertFalse($service->canAccess($this->deal(null)));
    }

    public function testManagerSeesAllDealsWhenSettingIsDisabled(): void
    {
        $service = $this->service(['manager'], false);

        $this->assertNull($service->restrictedResponsibleId());
        $this->assertTrue($service->canAccess($this->deal(self::OTHER_USER_ID)));
    }

    public function testAdminAlwaysBypassesRestriction(): void
    {
        $service = $this->service(['admin'], true);

        $this->assertNull($service->restrictedResponsibleId());
        $this->assertTrue($service->canAccess($this->deal(self::OTHER_USER_ID)));
    }

    public function testAccountantAndOtherRolesAreNotRestricted(): void
    {
        $service = $this->service(['accountant'], true);

        $this->assertNull($service->restrictedResponsibleId());
        $this->assertTrue($service->canAccess($this->deal(self::OTHER_USER_ID)));
    }

    public function testAnonymousUserIsNotRestricted(): void
    {
        $settings = $this->createMock(SettingsServiceInterface::class);
        $settings->expects($this->never())->method('get');
        $rbac = $this->createMock(RbacServiceInterface::class);
        $rbac->expects($this->never())->method('getRolesByUser');

        $service = new DealAccessService($settings, $rbac, new CurrentUserIdHolder());

        $this->assertNull($service->restrictedResponsibleId());
    }

    /**
     * @param list<string> $roles
     */
    private function service(array $roles, bool $settingEnabled): DealAccessService
    {
        $settings = $this->createMock(SettingsServiceInterface::class);
        $settings->method('get')
            ->with(SettingKey::CrmManagersSeeOnlyOwnDeals->value)
            ->willReturn($settingEnabled ? '1' : '0');

        $rbac = $this->createMock(RbacServiceInterface::class);
        $rbac->method('getRolesByUser')
            ->with((string) self::MANAGER_ID)
            ->willReturn($roles);

        $currentUser = new CurrentUserIdHolder();
        $currentUser->set(self::MANAGER_ID);

        return new DealAccessService($settings, $rbac, $currentUser);
    }

    private function deal(?int $responsibleId): Deal
    {
        return new Deal(
            title: 'Сделка',
            pipelineId: 1,
            stageId: 1,
            responsibleId: $responsibleId,
        );
    }
}
