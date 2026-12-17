<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../cms/controllers/ajaxguard.controller.php';

/*=============================================
The office in ?offices= is only a working choice of the general admins: an
admin of one office must not leave it, nor become general with "0_x".
=============================================*/
class AssignedOfficeTest extends TestCase
{
    private function admin($office): object
    {
        return AjaxGuard::rememberOffice((object) ['rol_admin' => 'admin', 'id_office_admin' => $office, 'title_office' => 'Propia']);
    }

    public function testAnAdminOfOneOfficeStaysInIt(): void
    {
        foreach (['0_Multi-Sucursal', '5_Otra'] as $choice) {
            $admin = $this->admin(3);
            AjaxGuard::chooseOffice($admin, $choice);

            $this->assertSame(3, $admin->id_office_admin);
            $this->assertSame('Propia', $admin->title_office);
            $this->assertFalse(AjaxGuard::isGeneral($admin));
        }
    }

    public function testAGeneralAdminChangesOfficeAndComesBack(): void
    {
        $admin = $this->admin(0);

        AjaxGuard::chooseOffice($admin, '5_Sucursal_Norte');
        $this->assertSame('5', $admin->id_office_admin);
        $this->assertSame('Sucursal_Norte', $admin->title_office);
        $this->assertTrue(AjaxGuard::isGeneral($admin));

        AjaxGuard::chooseOffice($admin, '0_Multi-Sucursal');
        $this->assertSame('0', $admin->id_office_admin);
    }

    public function testMalformedChoicesAreIgnored(): void
    {
        foreach ([null, '', '5', 'x_y', '5 OR 1_x', ['5_x'], '-1_x'] as $choice) {
            $admin = $this->admin(0);
            AjaxGuard::chooseOffice($admin, $choice);
            $this->assertSame(0, $admin->id_office_admin, json_encode($choice));
        }
    }

    /* Sessions opened before this field existed */
    public function testOldSessionsAreToldApartByTheirOfficeData(): void
    {
        $this->assertTrue(AjaxGuard::isGeneral((object) ['id_office_admin' => 5]));
        $this->assertFalse(AjaxGuard::isGeneral((object) ['id_office_admin' => 0, 'phone_office' => null]));
        $this->assertFalse(AjaxGuard::isGeneral((object) ['id_office_admin' => null]));
        $this->assertFalse(AjaxGuard::isGeneral(null));
    }
}
