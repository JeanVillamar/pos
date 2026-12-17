<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../cms/controllers/mailsettings.controller.php';

/* Rules of the SMTP accounts of the business */
class MailSettingsTest extends TestCase
{
    private const PUBLIC_DNS = ['203.0.114.10'];

    private $allowPrivate;

    /* An installation with a LAN mail server sets this in .env */
    protected function setUp(): void
    {
        $this->allowPrivate = getenv('POS_SMTP_ALLOW_PRIVATE');
        putenv('POS_SMTP_ALLOW_PRIVATE');
    }

    protected function tearDown(): void
    {
        putenv($this->allowPrivate === false ? 'POS_SMTP_ALLOW_PRIVATE' : 'POS_SMTP_ALLOW_PRIVATE=' . $this->allowPrivate);
    }

    private function input(array $changes = []): array
    {
        return $changes + [
            'provider' => 'other', 'host' => 'mail.negocio.com', 'port' => '587',
            'user' => 'facturas@negocio.com', 'from' => 'facturas@negocio.com', 'password' => 'clave-larga',
        ];
    }

    private function stored(array $changes = []): object
    {
        return (object) ($changes + [
            'host_mail_setting' => 'mail.negocio.com', 'port_mail_setting' => 587,
            'user_mail_setting' => 'facturas@negocio.com', 'from_mail_setting' => 'facturas@negocio.com',
        ]);
    }

    private function check(array $changes = [], ?object $stored = null, array $ips = self::PUBLIC_DNS): array
    {
        return MailSettings::validate($this->input($changes), $stored, fn () => $ips);
    }

    public function testGmailOnlyNeedsTheAddressAndTheAppPassword(): void
    {
        $result = MailSettings::validate(['provider' => 'gmail', 'user' => ' Ventas@gmail.com ', 'password' => 'abcd efgh ijkl mnop', 'host' => 'evil.test', 'port' => '25'], null, fn () => self::PUBLIC_DNS);

        $this->assertSame('', $result['error']);
        $this->assertSame('smtp.gmail.com', $result['fields']['host_mail_setting']);
        $this->assertSame(587, $result['fields']['port_mail_setting']);
        $this->assertSame('Ventas@gmail.com', $result['fields']['from_mail_setting']);
        $this->assertSame('abcdefghijklmnop', $result['password']);
    }

    public function testOwnServerKeepsItsData(): void
    {
        $result = $this->check(['port' => '465', 'password' => ' con espacios ']);

        $this->assertSame('', $result['error']);
        $this->assertSame(465, $result['fields']['port_mail_setting']);
        $this->assertSame(' con espacios ', $result['password']);
    }

    /** @dataProvider invalidInputs */
    public function testInvalidDataIsRejected(array $changes): void
    {
        $this->assertNotSame('', $this->check($changes)['error']);
    }

    public static function invalidInputs(): array
    {
        return [
            'provider' => [['provider' => 'x']], 'host with path' => [['host' => 'a.com/x']],
            'host with scheme' => [['host' => 'ssl://a.com']], 'two hosts' => [['host' => 'a.com;b.com']],
            'port 25' => [['port' => '25']], 'port text' => [['port' => '587x']],
            'from' => [['from' => "a@b.com\r\nBcc: c@d.com"]], 'user newline' => [['user' => "a\r\nb"]],
            'empty user' => [['user' => '']], 'array' => [['host' => ['a']]],
            'no password' => [['password' => '']], 'long password' => [['password' => str_repeat('a', 501)]],
        ];
    }

    /** @dataProvider internalAddresses */
    public function testInternalServersAreRejected(array $ips): void
    {
        $this->assertNotSame('', $this->check([], null, $ips)['error']);
    }

    public static function internalAddresses(): array
    {
        return [[['127.0.0.1']], [['192.168.1.5']], [['10.0.0.1']], [['169.254.169.254']], [['::1']], [['203.0.114.10', '10.0.0.1']], [[]]];
    }

    public function testABlankPasswordKeepsTheStoredOne(): void
    {
        $result = $this->check(['password' => '', 'from' => 'otro@negocio.com'], $this->stored());

        $this->assertSame('', $result['error']);
        $this->assertNull($result['password']);
    }

    /** @dataProvider connectionChanges */
    public function testChangingTheConnectionNeedsThePasswordAgain(array $changes): void
    {
        $this->assertNotSame('', $this->check($changes + ['password' => ''], $this->stored())['error']);
        $this->assertSame('', $this->check($changes, $this->stored())['error']);
    }

    public static function connectionChanges(): array
    {
        return [[['host' => 'otro.negocio.com']], [['port' => '465']], [['user' => 'otro@negocio.com']]];
    }

    public function testConfigAlwaysEncryptsTheConnection(): void
    {
        $row = $this->stored(['password_mail_setting' => 'x']);
        $this->assertSame('tls', MailSettings::smtpConfig($row, 'clave')['secure']);
        $row->port_mail_setting = 465;
        $config = MailSettings::smtpConfig($row, 'clave');

        $this->assertSame('ssl', $config['secure']);
        $this->assertSame('clave', $config['pass']);
        $this->assertSame('facturas@negocio.com', $config['from']);
    }

    public function testOnlyAMissingAccountUsesTheOneOfTheSystem(): void
    {
        $this->assertNull(MailSettings::rowFrom((object) ['status' => 404]));
        $this->assertSame('a', MailSettings::rowFrom((object) ['status' => 200, 'results' => [(object) ['host_mail_setting' => 'a']]])->host_mail_setting);

        $this->expectException(RuntimeException::class);
        MailSettings::rowFrom((object) ['status' => 500]);
    }

    /* The main account is used by every office: the admin of one cannot touch it */
    public function testOnlyGeneralAdminsManageTheAccounts(): void
    {
        $admin = fn ($role, $assigned, $working = 0) => (object) ['rol_admin' => $role, 'assigned_office_admin' => $assigned, 'id_office_admin' => $working, 'token_admin' => 't', 'permissions_admin' => '{"correo":"on"}'];

        $this->assertTrue(MailSettings::canManage($admin('admin', 0)));
        $this->assertTrue(MailSettings::canManage($admin('admin', 0, 3)), 'a general admin working in an office');
        $this->assertTrue(MailSettings::canManage($admin('superadmin', 3, 3)));
        $this->assertFalse(MailSettings::canManage($admin('admin', 3, 3)));
        $this->assertFalse(MailSettings::canManage($admin('admin', 3, 0)), 'the selected office is not the assigned one');
        $this->assertFalse(MailSettings::canManage($admin('admin', null)));
        $this->assertFalse(MailSettings::canManage($admin('editor', 0)));
        $this->assertFalse(MailSettings::canManage(null));
    }

    public function testAnExtraAccountNeedsItsOwnOffices(): void
    {
        $accounts = [
            (object) ['id_mail_setting' => 1, 'main_mail_setting' => 1, 'offices_mail_setting' => ''],
            (object) ['id_mail_setting' => 2, 'main_mail_setting' => null, 'offices_mail_setting' => '4,5'],
        ];
        $offices = fn ($input, $id = 0) => MailSettings::offices($input, $accounts, $id, [3, 4, 5]);

        $this->assertSame('3', $offices(['3'])['offices']);
        $this->assertSame('3,4', $offices(['4', '3', '3'], 2)['offices']);

        // none, taken by another account, unknown, malformed
        foreach ([[], null, ['4'], ['9'], ['3 OR 1'], [['3']]] as $invalid) {
            $this->assertNotSame('', $offices($invalid)['error'], json_encode($invalid));
        }
    }

    public function testTheBranchIsToldApartInTheSender(): void
    {
        $this->assertSame('Frio Polo - Sucursal Norte', MailSettings::senderName('Frio Polo', 'Sucursal Norte'));
        $this->assertSame('Frio Polo', MailSettings::senderName('Frio Polo', ''));
        $this->assertSame('FRIO POLO', MailSettings::senderName('FRIO POLO', 'Frio Polo'));
        $this->assertSame('Frio Polo Norte', MailSettings::senderName('FRIO POLO', 'Frio Polo Norte'));
    }

    public function testErrorsAreExplainedWithoutServerDetails(): void
    {
        $auth = MailSettings::explain('SMTP Error: Could not authenticate. 535 user facturas secret-host', 'gmail');
        $this->assertStringContainsString('contraseña de aplicación', $auth);
        $this->assertStringNotContainsString('secret-host', $auth);
        $this->assertStringContainsString('conectar', MailSettings::explain('SMTP Error: Could not connect to SMTP host.', 'other'));
        $this->assertStringContainsString('remitente', MailSettings::explain('The following From address failed: a@b.c', 'other'));
        $this->assertNotSame('', MailSettings::explain('???', 'other'));
    }

    /* The generic CMS forms can edit any column of the row without MailSettings */
    public function testTheStoredPasswordOnlyOpensForItsOwnAccount(): void
    {
        $previous = getenv('POS_APP_KEY');
        putenv('POS_APP_KEY=' . str_repeat('k', 40));

        try {
            $row = $this->stored();
            $row->password_mail_setting = MailSettings::seal((array) $row, 'clave');

            $this->assertStringStartsWith('enc:v1:', $row->password_mail_setting);
            $this->assertSame('clave', MailSettings::open($row));
            $row->from_mail_setting = 'otro@negocio.com';
            $this->assertSame('clave', MailSettings::open($row));

            foreach (['host_mail_setting' => 'evil.example.com', 'port_mail_setting' => 465, 'user_mail_setting' => 'x'] as $column => $value) {
                $changed = clone $row;
                $changed->$column = $value;

                try {
                    MailSettings::open($changed);
                    $this->fail($column);
                } catch (MailSettingsException $e) {
                    $this->assertStringContainsString('vuelve a escribir', $e->getMessage());
                }
            }
        } finally {
            putenv($previous === false ? 'POS_APP_KEY' : 'POS_APP_KEY=' . $previous);
        }
    }

    /* DNS may change after saving: the address that was checked is the one used */
    public function testTheConnectionGoesToTheCheckedAddress(): void
    {
        $config = ['host' => 'mail.negocio.com', 'port' => 587];

        $this->assertSame('203.0.114.10', MailSettings::pin($config, fn () => self::PUBLIC_DNS)['connect']);
        $this->assertSame('[2606:4700::1]', MailSettings::pin($config, fn () => ['2606:4700::1'])['connect']);
        // Every address was checked: the next one is tried when the first is down
        $this->assertSame('203.0.114.10;[2606:4700::1]', MailSettings::pin($config, fn () => ['203.0.114.10', '2606:4700::1'])['connect']);
        $this->assertSame('mail.negocio.com', MailSettings::pin($config, fn () => self::PUBLIC_DNS)['host']);

        foreach ([['127.0.0.1'], ['203.0.114.10', '10.0.0.1'], []] as $ips) {
            try {
                MailSettings::pin($config, fn () => $ips);
                $this->fail(json_encode($ips));
            } catch (MailSettingsException $e) {
                $this->assertStringContainsString('servidor SMTP', MailSettings::problem($e));
            }
        }

        putenv('POS_SMTP_ALLOW_PRIVATE=1');
        $this->assertSame('192.168.1.5', MailSettings::pin($config, fn () => ['192.168.1.5'])['connect']);
    }

    public function testUnexpectedProblemsAreNotShown(): void
    {
        $this->assertStringNotContainsString('secreto', MailSettings::problem(new RuntimeException('secreto')));
    }

    /* Two admins at once: the old host must not be written next to a new password */
    public function testKeepingThePasswordDoesNotRewriteTheAccount(): void
    {
        $kept = MailSettings::columns($this->check(['password' => ''], $this->stored()));
        $this->assertSame(['provider_mail_setting', 'from_mail_setting', 'last_error_mail_setting'], array_keys($kept));
    }

    /* The main account disappeared while the form of an extra one was open */
    public function testAnAccountIsNeverSavedAsTheOtherKind(): void
    {
        $this->assertSame('', MailSettings::kindError('main', true));
        $this->assertSame('', MailSettings::kindError('extra', false));

        foreach ([['extra', true], ['main', false], [null, true], [['main'], true]] as [$kind, $isMain]) {
            $this->assertNotSame('', MailSettings::kindError($kind, $isMain), json_encode($kind));
        }
    }

    /* A late result must not be written on the account that replaced it */
    public function testTheRevisionChangesWithTheAccountButNotWithItsWarning(): void
    {
        $row = $this->stored(['id_mail_setting' => 4, 'password_mail_setting' => 'enc:v1:a', 'last_error_mail_setting' => '']);
        $revision = MailSettings::revision($row);

        $this->assertSame($revision, MailSettings::smtpConfig($row, 'clave')['revision']);
        $this->assertSame($revision, MailSettings::revision((object) (['last_error_mail_setting' => 'x'] + (array) $row)));

        foreach (['password_mail_setting' => 'enc:v1:b', 'from_mail_setting' => 'b@negocio.com', 'host_mail_setting' => 'x.com'] as $column => $value) {
            $this->assertNotSame($revision, MailSettings::revision((object) ([$column => $value] + (array) $row)), $column);
        }
    }

    /* The document is already AUTORIZADO: a short hiccup of the API is retried on the spot */
    public function testOnlyAFailedLookupIsRetried(): void
    {
        $calls = 0;
        $read = function () use (&$calls) {
            if (++$calls < MailSettings::LOOKUP_TRIES) {
                MailSettings::rowFrom((object) ['status' => 0]);
            }

            return 'cuenta';
        };

        $this->assertSame('cuenta', MailSettings::lookup($read, 0));
        $this->assertSame(MailSettings::LOOKUP_TRIES, $calls);

        foreach ([[MailLookupException::class, MailSettings::LOOKUP_TRIES], [MailSettingsException::class, 1]] as [$class, $expected]) {
            $calls = 0;

            try {
                MailSettings::lookup(function () use (&$calls, $class) {
                    $calls++;
                    throw new $class('x');
                }, 0);
                $this->fail();
            } catch (MailSettingsException $e) {
                $this->assertSame($class, get_class($e));
                $this->assertSame($expected, $calls);
            }
        }
    }
}
