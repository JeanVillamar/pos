<?php

use PHPUnit\Framework\TestCase;

/*=============================================
Pure authorization decisions for the CMS AJAX endpoints. Every
cms/ajax/*.php file forwards the server API key through CurlController,
so these decisions are the only barrier between an anonymous visitor
and the data.
=============================================*/
class AjaxGuardTest extends TestCase
{
    private function admin(string $rol = 'editor', string $token = 'tok-123', string $permissions = '{"pos":"on"}'): stdClass
    {
        return (object) [
            'id_admin' => 3,
            'rol_admin' => $rol,
            'token_admin' => $token,
            'permissions_admin' => $permissions,
        ];
    }

    public function testNoSessionAdminIsAnonymous(): void
    {
        $this->assertSame(401, AjaxGuard::decide(null, AjaxGuard::ANY));
        $this->assertSame(401, AjaxGuard::decide('', AjaxGuard::ANY));
        $this->assertSame(401, AjaxGuard::decide([], AjaxGuard::ANY));
    }

    public function testSessionWithoutRoleOrTokenIsRejected(): void
    {
        $this->assertSame(401, AjaxGuard::decide((object) ['id_admin' => 1], AjaxGuard::ANY));
        $this->assertSame(401, AjaxGuard::decide($this->admin('hacker'), AjaxGuard::ANY));
        $this->assertSame(401, AjaxGuard::decide($this->admin('editor', ''), AjaxGuard::ANY));
    }

    public function testAnyAuthenticatedRoleIsAllowedByAnyPolicy(): void
    {
        foreach (['superadmin', 'admin', 'editor'] as $rol) {
            $this->assertSame(200, AjaxGuard::decide($this->admin($rol), AjaxGuard::ANY));
        }
    }

    public function testTokenComesFromTheSessionNotFromTheRequest(): void
    {
        $_POST['token'] = 'forged-token';
        $_SESSION['admin'] = $this->admin('editor', 'real-session-token');

        $this->assertSame('real-session-token', AjaxGuard::token());

        unset($_SESSION['admin'], $_POST['token']);
    }

    public function testTokenIsEmptyWithoutSession(): void
    {
        unset($_SESSION['admin']);
        $_POST['token'] = 'forged-token';

        $this->assertSame('', AjaxGuard::token());

        unset($_POST['token']);
    }
}
