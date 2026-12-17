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

    /*=============================================
    Roles and page permissions (B2)
    =============================================*/

    public function testBuilderPolicyAllowsOnlySuperadminAndAdmin(): void
    {
        $this->assertSame(200, AjaxGuard::decide($this->admin('superadmin'), AjaxGuard::BUILDER));
        $this->assertSame(200, AjaxGuard::decide($this->admin('admin'), AjaxGuard::BUILDER));
        $this->assertSame(403, AjaxGuard::decide($this->admin('editor'), AjaxGuard::BUILDER));
        $this->assertSame(401, AjaxGuard::decide(null, AjaxGuard::BUILDER));
    }

    public function testPagePolicyChecksEditorPermissions(): void
    {
        $this->assertSame(200, AjaxGuard::decide($this->admin('editor', 't', '{"pos":"on"}'), AjaxGuard::page('pos')));
        $this->assertSame(403, AjaxGuard::decide($this->admin('editor', 't', '{"clientes":"on"}'), AjaxGuard::page('pos')));
        $this->assertSame(403, AjaxGuard::decide($this->admin('editor', 't', '{"pos":"off"}'), AjaxGuard::page('pos')));
        $this->assertSame(403, AjaxGuard::decide($this->admin('editor', 't', ''), AjaxGuard::page('pos')));
        $this->assertSame(403, AjaxGuard::decide($this->admin('editor', 't', 'not json'), AjaxGuard::page('pos')));
        $this->assertSame(200, AjaxGuard::decide($this->admin('admin', 't', ''), AjaxGuard::page('pos')));
    }

    public function testPermissionsStoredUrlEncodedAreUnderstood(): void
    {
        $encoded = '%7B%22pos%22%3A%22on%22%2C%22clientes%22%3A%22on%22%7D';

        $this->assertTrue(AjaxGuard::hasPagePermission($this->admin('editor', 't', $encoded), 'clientes'));
        $this->assertFalse(AjaxGuard::hasPagePermission($this->admin('editor', 't', $encoded), 'caja'));
    }

    public function testEditorsNeverTouchBuilderTables(): void
    {
        $editor = $this->admin('editor', 't', '{"admins":"on","informacion":"on"}');

        foreach (['admins', 'informations', 'modules', 'pages', 'folders', 'columns'] as $table) {
            $this->assertSame(403, AjaxGuard::canAccessTable($editor, $table, ['admins', 'informacion']), $table);
        }
    }

    public function testEditorTableAccessFollowsThePageThatOwnsTheTable(): void
    {
        $editor = $this->admin('editor', 't', '{"productos":"on"}');

        $this->assertSame(200, AjaxGuard::canAccessTable($editor, 'products', ['productos']));
        $this->assertSame(200, AjaxGuard::canAccessTable($editor, 'products', ['pos', 'productos']));
        $this->assertSame(403, AjaxGuard::canAccessTable($editor, 'purchases', ['compras']));
        $this->assertSame(403, AjaxGuard::canAccessTable($editor, 'unknown_table', []));
    }

    public function testAdminsReachAnyWellFormedTableAndNoOneAMalformedOne(): void
    {
        $admin = $this->admin('admin');

        $this->assertSame(200, AjaxGuard::canAccessTable($admin, 'admins', []));
        $this->assertSame(403, AjaxGuard::canAccessTable($admin, 'admins?x=1', []));
        $this->assertSame(403, AjaxGuard::canAccessTable($admin, '../admins', []));
        $this->assertSame(403, AjaxGuard::canAccessTable($admin, '', []));
        $this->assertSame(401, AjaxGuard::canAccessTable(null, 'products', ['productos']));
    }

    public function testCsrfSafeMethodsAreExempt(): void
    {
        $this->assertSame(200, AjaxGuard::csrfDecision('GET', 'abc', null));
        $this->assertSame(200, AjaxGuard::csrfDecision('HEAD', null, null));
        $this->assertSame(200, AjaxGuard::csrfDecision('OPTIONS', 'abc', ''));
    }

    public function testCsrfMutatingRequestNeedsMatchingToken(): void
    {
        $this->assertSame(200, AjaxGuard::csrfDecision('POST', 'abc123', 'abc123'));
        $this->assertSame(403, AjaxGuard::csrfDecision('POST', 'abc123', null));
        $this->assertSame(403, AjaxGuard::csrfDecision('POST', 'abc123', ''));
        $this->assertSame(403, AjaxGuard::csrfDecision('POST', 'abc123', 'other'));
        $this->assertSame(403, AjaxGuard::csrfDecision('POST', 'abc123', ['abc123']));
    }

    public function testCsrfFailsClosedWithoutSessionToken(): void
    {
        $this->assertSame(403, AjaxGuard::csrfDecision('POST', null, null));
        $this->assertSame(403, AjaxGuard::csrfDecision('POST', '', ''));
        $this->assertSame(403, AjaxGuard::csrfDecision('DELETE', 'abc', 'x'));
    }

    /* Its own endpoint checks the office; the generic ones cannot */
    public function testMailSettingsAreClosedToTheGenericEndpoints(): void
    {
        foreach (['superadmin', 'admin', 'editor'] as $role) {
            $admin = (object) ['rol_admin' => $role, 'token_admin' => 't', 'permissions_admin' => '{"correo":"on"}'];

            foreach (['mail_settings', 'MAIL_SETTINGS'] as $table) {
                $this->assertSame(403, AjaxGuard::canAccessTable($admin, $table, ['correo']), "$role $table");
            }
        }
    }

    /* Invoices and credit notes are only created by issuing them: their office picks the email account */
    public function testIssuedDocumentsAreNotCreatedFromTheGenericForm(): void
    {
        $this->assertTrue(AjaxGuard::isIssued('invoices'));
        $this->assertTrue(AjaxGuard::isIssued('Credit_Notes'));
        $this->assertFalse(AjaxGuard::isIssued('products'));
        $this->assertFalse(AjaxGuard::isIssued(null));
    }
}
