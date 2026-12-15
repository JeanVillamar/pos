<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../cms/controllers/admins.controller.php';

/*=============================================
An admin with a branch office gets the office columns from a generic GET,
which never returns secrets: the session must keep the login token.
=============================================*/
class LoginOfficeSessionTest extends TestCase
{
    private function login(): object
    {
        return (object)['id_admin' => 8, 'rol_admin' => 'editor', 'id_office_admin' => 2, 'token_admin' => 'jwt'];
    }

    public function testOfficeColumnsAreAddedAndTheTokenIsKept(): void
    {
        $response = (object)['status' => 200, 'results' => [(object)['id_admin' => 8, 'id_office' => 2, 'id_local_office' => 2, 'title_office' => 'Colinas']]];

        $admin = AdminsController::withOffice($this->login(), $response);

        $this->assertSame('jwt', $admin->token_admin);
        $this->assertSame('Colinas', $admin->title_office);
        $this->assertSame('editor', $admin->rol_admin);
    }

    public function testLoginIsRefusedWithoutTheOfficeData(): void
    {
        foreach ([null, (object)['status' => 404, 'results' => 'Not Found'], (object)['status' => 200, 'results' => [(object)['id_office' => null]]]] as $response) {
            $this->assertNull(AdminsController::withOffice($this->login(), $response));
        }
    }

    public function testLoginNeverReplacesTheAuthenticatedRecord(): void
    {
        $source = file_get_contents(__DIR__ . '/../../cms/controllers/admins.controller.php');

        $this->assertSame(1, substr_count($source, '$login = CurlController::request('));
    }
}
