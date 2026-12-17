<?php

use PHPUnit\Framework\TestCase;

/*=============================================
Integration tests (real DB; token tests insert and delete one throwaway admin). The generic GET endpoints must
never return, filter by or sort by a secret column (admin password hash,
session token, recovery code, ChatGPT key, certificate password). Internal
callers (token validation, login) opt in explicitly through
GetModel::trusted().
=============================================*/
class GetModelSecretsTest extends TestCase
{
    private const SECRETS = ['password_admin', 'token_admin', 'token_exp_admin', 'scode_admin', 'chatgpt_admin'];

    private string $cwd;

    protected function setUp(): void
    {
        $this->cwd = getcwd();
        chdir(__DIR__ . '/../../api');
        require_once 'models/get.model.php';
        require_once 'controllers/get.controller.php';
        require_once 'controllers/post.controller.php';
    }

    protected function tearDown(): void
    {
        chdir($this->cwd);
    }

    private function assertNoSecretKeys($rows, string $label): void
    {
        $this->assertIsArray($rows, $label);
        $this->assertNotEmpty($rows, $label);

        foreach ($rows as $row) {
            foreach (self::SECRETS as $secret) {
                $this->assertArrayNotHasKey($secret, (array) $row, "$label leaks $secret");
            }
        }
    }

    /* ---------- responses ---------- */

    public function testSelectStarOnAdminsOmitsSecrets(): void
    {
        $rows = GetModel::getData('admins', '*', null, null, null, null);

        $this->assertNoSecretKeys($rows, 'select=*');
        $this->assertObjectHasProperty('email_admin', $rows[0]);
        $this->assertObjectHasProperty('id_admin', $rows[0]);
    }

    public function testSelectStarWithFilterSearchAndRangeOmitsSecrets(): void
    {
        $this->assertNoSecretKeys(GetModel::getDataFilter('admins', '*', 'rol_admin', 'superadmin', null, null, null, null), 'filter');
        $this->assertNoSecretKeys(GetModel::getDataSearch('admins', '*', 'email_admin', '@', null, null, null, null), 'search');
        $this->assertNoSecretKeys(GetModel::getDataRange('admins', '*', 'id_admin', 0, 999999, null, null, null, null, null, null), 'range');
    }

    public function testExplicitSecretSelectIsRejected(): void
    {
        foreach (self::SECRETS as $secret) {
            $this->assertNull(GetModel::getData('admins', "id_admin,$secret", null, null, null, null), $secret);
            $this->assertNull(GetModel::getData('admins', "admins.$secret", null, null, null, null), "admins.$secret");
        }
    }

    public function testRelationsOmitSecretsForStarAndRejectExplicitSecrets(): void
    {
        $rows = GetModel::getRelData('admins,offices', 'admin,office', '*', null, null, null, null);
        $this->assertNoSecretKeys($rows, 'relations *');

        $rows = GetModel::getRelData('admins,offices', 'admin,office', 'admins.*,offices.id_office', null, null, null, null);
        $this->assertNoSecretKeys($rows, 'relations admins.*');

        $this->assertNull(GetModel::getRelData('admins,offices', 'admin,office', 'admins.password_admin', null, null, null, null));
        $this->assertNull(GetModel::getRelDataFilter('admins,offices', 'admin,office', 'id_admin', 'token_admin', 'x', null, null, null, null));
    }

    /* ---------- oracles: filtering or ordering by a secret ---------- */

    public function testSecretColumnsCannotBeUsedAsFilterSearchRangeOrOrder(): void
    {
        $this->assertNull(GetModel::getDataFilter('admins', 'id_admin', 'token_admin', 'x', null, null, null, null));
        $this->assertNull(GetModel::getDataFilter('admins', 'id_admin', 'scode_admin', '', null, null, null, null));
        $this->assertNull(GetModel::getDataSearch('admins', 'id_admin', 'password_admin', '$2y$', null, null, null, null));
        $this->assertNull(GetModel::getDataRange('admins', 'id_admin', 'token_exp_admin', 0, 99999999999, null, null, null, null, null, null));
        $this->assertNull(GetModel::getDataRange('admins', 'id_admin', 'id_admin', 0, 99999, null, null, null, null, 'chatgpt_admin', 'x'));
        $this->assertNull(GetModel::getData('admins', 'id_admin', 'password_admin', 'ASC', null, null));
    }

    public function testOtherSensitiveTablesAreCovered(): void
    {
        $rows = GetModel::getData('informations', '*', null, null, null, null);
        $this->assertNotEmpty($rows);
        $this->assertObjectNotHasProperty('password_certification_information', $rows[0]);
        $this->assertObjectHasProperty('ruc_information', $rows[0]);

        $this->assertNull(GetModel::getData('informations', 'password_certification_information', null, null, null, null));
        $this->assertNull(GetModel::getData('folders', 'keys_folder', null, null, null, null));
    }

    public function testNonSecretTablesStillReturnEverything(): void
    {
        $rows = GetModel::getData('products', '*', 'id_product', 'ASC', 0, 1);

        $this->assertNotEmpty($rows);
        $this->assertObjectHasProperty('title_product', $rows[0]);
    }

    /* ---------- trusted internal access keeps working ---------- */

    public function testTrustedScopeStillSeesSecretsAndRestoresTheDefault(): void
    {
        $rows = GetModel::trusted(fn () => GetModel::getData('admins', '*', null, null, null, null));

        $this->assertObjectHasProperty('password_admin', $rows[0]);
        $this->assertObjectHasProperty('token_admin', $rows[0]);

        $this->assertNull(GetModel::getData('admins', 'password_admin', null, null, null, null), 'scope must not leak out');
    }

    public function testTrustedScopeIsRestoredWhenTheCallbackThrows(): void
    {
        try {
            GetModel::trusted(function () {
                throw new RuntimeException('boom');
            });
        } catch (RuntimeException $e) {
        }

        $this->assertNull(GetModel::getData('admins', 'token_admin', null, null, null, null));
    }

    public function testTokenValidationStillFindsARealToken(): void
    {
        $token = GetModel::trusted(fn () => GetModel::getData('admins', 'token_admin', null, null, null, null))[0]->token_admin ?? null;

        if (empty($token)) {
            $this->markTestSkipped('no admin with a token in the test database');
        }

        $this->assertContains(Connection::tokenValidate($token, 'admins', 'admin'), ['ok', 'expired']);
        $this->assertSame('no-auth', Connection::tokenValidate('definitely-not-a-token', 'admins', 'admin'));
    }

    /* ---------- narrow, explicit secret lookups ---------- */

    public function testChatgptKeyRequiresAValidToken(): void
    {
        $this->assertNull(GetModel::chatgptByToken('definitely-not-a-token'));
        $this->assertNull(GetModel::chatgptByToken(''));
    }

    private const TOKEN_EMAIL = 'secrets-test-900002@example.com';

    /* Run $callback with a throwaway admin that owns $token until $expires. */
    private function withAdminToken(string $token, int $expires, callable $callback, ?int $office = 0, string $role = 'editor', int $status = 1): void
    {
        $db = Connection::connect();
        $delete = $db->prepare('DELETE FROM admins WHERE email_admin = ?');
        $delete->execute([self::TOKEN_EMAIL]);

        try {
            $db->prepare("INSERT INTO admins (email_admin, rol_admin, status_admin, id_office_admin, token_admin, token_exp_admin) VALUES (?, ?, ?, ?, ?, ?)")
                ->execute([self::TOKEN_EMAIL, $role, $status, $office, $token, $expires]);
            $callback();
        } finally {
            $delete->execute([self::TOKEN_EMAIL]);
        }
    }

    /* [ruc, office] of one configured issuer */
    private function issuer(): array
    {
        $issuer = GetModel::getData('informations', 'ruc_information,id_office_information', null, null, null, null)[0];

        return [$issuer->ruc_information, (int) $issuer->id_office_information];
    }

    public function testCertificateIsBoundToTheRequestedOffice(): void
    {
        [$ruc, $office] = $this->issuer();

        // Even a general admin must name the office that issues the document
        $this->withAdminToken('secrets-test-bound', time() + 600, function () use ($ruc, $office) {
            $this->assertSame($office, (int) GetModel::certificateByOffice($ruc, $office, 'secrets-test-bound')[0]->id_office_information);

            foreach ([$office + 900000, 0, -1, null, '', 'x', [$office]] as $other) {
                $this->assertNull(GetModel::certificateByOffice($ruc, $other, 'secrets-test-bound'));
            }
        });
    }

    public function testCertificatePasswordNeedsALiveSessionToken(): void
    {
        [$ruc, $office] = $this->issuer();

        $this->withAdminToken('secrets-test-live', time() + 600, function () use ($ruc, $office) {
            $rows = GetModel::certificateByOffice($ruc, $office, 'secrets-test-live');

            $this->assertNotEmpty($rows);
            $this->assertCount(1, $rows);
            $this->assertObjectHasProperty('password_certification_information', $rows[0]);

            $this->assertNull(GetModel::certificateByOffice($ruc, $office, ''));
            $this->assertNull(GetModel::certificateByOffice($ruc, $office, 'not-a-token'));
            $this->assertNull(GetModel::certificateByOffice("1' OR '1'='1", $office, 'secrets-test-live'));
            $this->assertNull(GetModel::certificateByOffice('', $office, 'secrets-test-live'));
        });

        $this->withAdminToken('secrets-test-expired', time() - 600, function () use ($ruc, $office) {
            $this->assertNull(GetModel::certificateByOffice($ruc, $office, 'secrets-test-expired'));
        });
    }

    public function testCertificatePasswordIsLimitedToTheOfficeOfTheAdmin(): void
    {
        [$ruc, $office] = $this->issuer();

        $this->withAdminToken('secrets-test-own', time() + 600, function () use ($ruc, $office) {
            $this->assertNotEmpty(GetModel::certificateByOffice($ruc, $office, 'secrets-test-own'));
        }, $office);

        $this->withAdminToken('secrets-test-other', time() + 600, function () use ($ruc, $office) {
            $this->assertNull(GetModel::certificateByOffice($ruc, $office, 'secrets-test-other'));
        }, $office + 900000);
    }

    public function testCertificatePasswordNeedsAnActiveAccountThatCanInvoice(): void
    {
        [$ruc, $office] = $this->issuer();
        $read = fn () => GetModel::certificateByOffice($ruc, $office, 'secrets-test-role');

        // Cashiers are editors and sign the invoices they issue
        foreach (['superadmin', 'admin', 'editor'] as $role) {
            $this->withAdminToken('secrets-test-role', time() + 600, fn () => $this->assertNotEmpty($read(), $role), 0, $role);
        }

        $this->withAdminToken('secrets-test-role', time() + 600, fn () => $this->assertNull($read()), 0, 'viewer');
        $this->withAdminToken('secrets-test-role', time() + 600, fn () => $this->assertNull($read()), 0, 'admin', 0);

        // Only an explicit office 0 is a general admin
        foreach ([null, -1] as $adminOffice) {
            $this->withAdminToken('secrets-test-role', time() + 600, fn () => $this->assertNull($read()), $adminOffice);
        }
    }

    public function testChatgptKeyNeedsAnActiveBuilderAccount(): void
    {
        $read = fn () => GetModel::chatgptByToken('secrets-test-gpt');

        // Same roles as AjaxGuard::BUILDER, the only caller
        foreach (['superadmin', 'admin'] as $role) {
            $this->withAdminToken('secrets-test-gpt', time() + 600, fn () => $this->assertNotEmpty($read(), $role), 0, $role);
        }

        $this->withAdminToken('secrets-test-gpt', time() + 600, fn () => $this->assertNull($read()), 0, 'editor');
        $this->withAdminToken('secrets-test-gpt', time() + 600, fn () => $this->assertNull($read()), 0, 'admin', 0);
    }

    public function testChatgptKeyNamesItsOwner(): void
    {
        $this->withAdminToken('secrets-test-gpt', time() + 600, function () {
            $this->assertSame(['id_admin', 'chatgpt_admin'], array_keys((array) GetModel::chatgptByToken('secrets-test-gpt')[0]));
        }, 0, 'admin');
    }

    public function testSecretLookupsReportDatabaseFailures(): void
    {
        [$ruc, $office] = $this->issuer();

        $this->withAdminToken('secrets-test-live', time() + 600, function () use ($ruc, $office) {
            foreach (['FROM informations', 'chatgpt_admin'] as $column) {
                // Fail only the credential query
                GetModel::$beforeExecute = function ($sql) use ($column) {
                    if (strpos($sql, $column) !== false) {
                        throw new PDOException('forced');
                    }
                };

                try {
                    $result = $column === 'chatgpt_admin'
                        ? GetModel::chatgptByToken('secrets-test-live')
                        : GetModel::certificateByOffice($ruc, $office, 'secrets-test-live');
                } finally {
                    GetModel::$beforeExecute = null;
                }

                $this->assertFalse($result, $column);
            }
        });
    }

    public function testSecretLookupsReportAFailedTokenValidation(): void
    {
        GetModel::$beforeExecute = function () {
            throw new PDOException('forced');
        };

        try {
            $chatgpt = GetModel::chatgptByToken('any-token');
            $certificate = GetModel::certificateByOffice('0999999999001', 1, 'any-token');
        } finally {
            GetModel::$beforeExecute = null;
        }

        $this->assertFalse($chatgpt);
        $this->assertFalse($certificate);
    }

    /* ---------- login/register responses ---------- */

    public function testPostResponsesStripEverySecretExceptTheSessionToken(): void
    {
        $row = (object) [
            'id_admin' => 1,
            'password_admin' => 'hash',
            'scode_admin' => '123456',
            'chatgpt_admin' => '{"token":"sk-x"}',
            'token_admin' => 'jwt',
            'token_exp_admin' => '999',
        ];

        ob_start();
        (new PostController())->fncResponse([$row], null, 'admin');
        $json = json_decode(ob_get_clean(), true);

        $result = $json['results'][0];
        $this->assertArrayNotHasKey('password_admin', $result);
        $this->assertArrayNotHasKey('scode_admin', $result);
        $this->assertArrayNotHasKey('chatgpt_admin', $result);
        $this->assertSame('jwt', $result['token_admin']);
        $this->assertSame('999', $result['token_exp_admin']);
    }

    /* Uses an extra account, so the main one of a real database is not touched */
    public function testMailPasswordOnlyLeavesTheApiEncrypted(): void
    {
        $db = Connection::connect();
        $user = 'mail-test-900003';
        $delete = $db->prepare('DELETE FROM mail_settings WHERE user_mail_setting = ?');
        $delete->execute([$user]);

        try {
            $db->prepare("INSERT INTO mail_settings (offices_mail_setting, provider_mail_setting, host_mail_setting, port_mail_setting, user_mail_setting, from_mail_setting, password_mail_setting) VALUES ('999998,999999', 'other', 'mail.example.test', 587, ?, 'a@example.test', 'enc:v1:abc')")->execute([$user]);
            $id = (int) $db->lastInsertId();

            $this->assertSame('enc:v1:abc', GetModel::mailAccount(['office' => '999999'])[0]->password_mail_setting);
            $this->assertSame($id, (int) GetModel::mailAccount(['account' => (string) $id])[0]->id_mail_setting);

            $generic = GetModel::getDataFilter('mail_settings', '*', 'user_mail_setting', $user, null, null, null, null);
            $this->assertSame('587', (string) $generic[0]->port_mail_setting);
            $this->assertObjectNotHasProperty('password_mail_setting', $generic[0]);

            $db->prepare("UPDATE mail_settings SET password_mail_setting = 'plain' WHERE user_mail_setting = ?")->execute([$user]);
            $this->assertFalse(GetModel::mailAccount(['office' => '999999']));

            foreach ([[], ['office' => '-1'], ['office' => 'x'], ['office' => ['1']], ['office' => '1,2'], ['account' => '0'], ['account' => '']] as $invalid) {
                $this->assertNull(GetModel::mailAccount($invalid), json_encode($invalid));
            }
        } finally {
            $delete->execute([$user]);
        }
    }

    public function testAnOfficeUsesItsExtraAccountOrTheMainOne(): void
    {
        $main = (object) ['id_mail_setting' => 2, 'main_mail_setting' => 1, 'offices_mail_setting' => ''];
        $extra = (object) ['id_mail_setting' => 1, 'main_mail_setting' => null, 'offices_mail_setting' => '4,15'];

        $this->assertSame($extra, GetModel::mailAccountOf([$main, $extra], 15));
        $this->assertSame($main, GetModel::mailAccountOf([$extra, $main], 5));
        $this->assertSame($main, GetModel::mailAccountOf([$extra, $main], 0));
        $this->assertNull(GetModel::mailAccountOf([$extra], 5));
        $this->assertNull(GetModel::mailAccountOf([], 5));
    }
}
