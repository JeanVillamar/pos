<?php

use PHPUnit\Framework\TestCase;

/*=============================================
Integración (requiere MySQL, como SecuencialModelTest).
Un admin sin contraseña registrada no debe poder entrar con
cualquier clave: la rama "usuarios de apps externas" de
PostController::postLogin no aplica a la tabla admins.
=============================================*/
class AdminLoginTest extends TestCase
{
    private const EMAIL = 'login-test-900001@example.com';

    private string $cwd;

    protected function setUp(): void
    {
        $this->cwd = getcwd();
        chdir(__DIR__ . '/../../api');
        require_once 'controllers/post.controller.php';
        $this->deleteTestAdmin();
    }

    protected function tearDown(): void
    {
        $this->deleteTestAdmin();
        chdir($this->cwd);
    }

    private function deleteTestAdmin(): void
    {
        Connection::connect()->prepare('DELETE FROM admins WHERE email_admin = ?')->execute([self::EMAIL]);
    }

    private function insertAdmin($password): void
    {
        Connection::connect()
            ->prepare("INSERT INTO admins (email_admin, password_admin, rol_admin, status_admin, id_office_admin) VALUES (?, ?, 'admin', 1, 0)")
            ->execute([self::EMAIL, $password]);
    }

    private function login(string $password): array
    {
        ob_start();
        (new PostController())->postLogin('admins', ['email_admin' => self::EMAIL, 'password_admin' => $password], 'admin');
        return json_decode(ob_get_clean(), true);
    }

    public function testAdminConContrasenaVaciaNoEntraConCualquierClave(): void
    {
        $this->insertAdmin('');

        $response = $this->login('cualquier-cosa');

        $this->assertNotSame(200, $response['status']);
    }

    public function testAdminConContrasenaNullNoEntraConCualquierClave(): void
    {
        $this->insertAdmin(null);

        $response = $this->login('cualquier-cosa');

        $this->assertNotSame(200, $response['status']);
    }

    public function testAdminConContrasenaCorrectaSigueEntrando(): void
    {
        $this->insertAdmin(crypt('clave-de-prueba', '$2a$07$azybxcags23425sdg23sdfhsd$'));

        $response = $this->login('clave-de-prueba');

        $this->assertSame(200, $response['status']);
    }

    private function storedHash(): string
    {
        $stmt = Connection::connect()->prepare('SELECT password_admin FROM admins WHERE email_admin = ?');
        $stmt->execute([self::EMAIL]);
        return $stmt->fetchColumn();
    }

    private const LEGACY_SALT = '$2a$07$azybxcags23425sdg23sdfhsd$';

    public function testHashHeredadoEntraYSeMigraAPasswordHash(): void
    {
        $this->insertAdmin(crypt('clave-de-prueba', self::LEGACY_SALT));

        $response = $this->login('clave-de-prueba');

        $this->assertSame(200, $response['status']);
        $hash = $this->storedHash();
        $this->assertStringStartsWith('$2y$', $hash);
        $this->assertGreaterThanOrEqual(10, password_get_info($hash)['options']['cost']);
        $this->assertTrue(password_verify('clave-de-prueba', $hash));
        // Second login keeps working with the migrated hash.
        $this->assertSame(200, $this->login('clave-de-prueba')['status']);
        $this->assertSame($hash, $this->storedHash());
    }

    public function testRehashDoesNotOverwriteAPasswordChangedAfterTheRead(): void
    {
        $legacy = crypt('clave-vieja', self::LEGACY_SALT);
        $this->insertAdmin($legacy);
        $id = Connection::connect()->query("SELECT id_admin FROM admins WHERE email_admin = '" . self::EMAIL . "'")->fetchColumn();

        // An admin changes the password after login read $legacy
        $changed = password_hash('clave-nueva', PASSWORD_DEFAULT);
        Connection::connect()->prepare('UPDATE admins SET password_admin = ? WHERE id_admin = ?')->execute([$changed, $id]);

        $applied = PutModel::putColumnIfUnchanged('admins', 'password_admin', $legacy, password_hash('clave-vieja', PASSWORD_DEFAULT), $id, 'id_admin');

        $this->assertFalse($applied);
        $this->assertSame($changed, $this->storedHash());
        // And it still applies when nothing changed in between
        $new = password_hash('clave-vieja', PASSWORD_DEFAULT);
        $this->assertTrue(PutModel::putColumnIfUnchanged('admins', 'password_admin', $changed, $new, $id, 'id_admin'));
        $this->assertSame($new, $this->storedHash());
        // Hostile identifiers are refused instead of interpolated
        $this->assertFalse(PutModel::putColumnIfUnchanged('admins; DROP TABLE x', 'password_admin', $new, 'x', $id, 'id_admin'));
    }

    public function testRegistroRechazaPasswordConByteNuloSinLanzarExcepcion(): void
    {
        ob_start();
        (new PostController())->postRegister('admins', [
            'email_admin' => self::EMAIL, 'password_admin' => "abc\0def",
            'rol_admin' => 'admin', 'status_admin' => 1, 'id_office_admin' => 0,
        ], 'admin');
        $response = json_decode(ob_get_clean(), true);

        $this->assertSame(400, $response['status']);
        $count = Connection::connect()->prepare('SELECT COUNT(*) FROM admins WHERE email_admin = ?');
        $count->execute([self::EMAIL]);
        $this->assertSame(0, (int)$count->fetchColumn());
    }

    public function testLoginNoAceptaPasswordConByteNuloQueTruncaAlVerdadero(): void
    {
        $this->insertAdmin(password_hash('abc', PASSWORD_DEFAULT));

        $this->assertSame(200, $this->login('abc')['status']);
        $this->assertNotSame(200, $this->login("abc\0cualquier-cosa")['status']);
    }

    public function testHashNuevoConPasswordHashEntra(): void
    {
        $this->insertAdmin(password_hash('clave-de-prueba', PASSWORD_DEFAULT));

        $this->assertSame(200, $this->login('clave-de-prueba')['status']);
    }

    public function testClaveIncorrectaSeRechazaConHashNuevoYHeredado(): void
    {
        $this->insertAdmin(password_hash('clave-de-prueba', PASSWORD_DEFAULT));
        $this->assertNotSame(200, $this->login('otra-clave')['status']);

        $this->deleteTestAdmin();
        $legacy = crypt('clave-de-prueba', self::LEGACY_SALT);
        $this->insertAdmin($legacy);
        $this->assertNotSame(200, $this->login('otra-clave')['status']);
        // A rejected login must not rewrite the stored hash.
        $this->assertSame($legacy, $this->storedHash());
    }

    public function testClaveVaciaSeRechazaContraUnHashReal(): void
    {
        $this->insertAdmin(password_hash('clave-de-prueba', PASSWORD_DEFAULT));

        $this->assertNotSame(200, $this->login('')['status']);
    }

    public function testRegistroGuardaPasswordHash(): void
    {
        ob_start();
        (new PostController())->postRegister('admins', [
            'email_admin' => self::EMAIL, 'password_admin' => 'clave-de-prueba',
            'rol_admin' => 'admin', 'status_admin' => 1, 'id_office_admin' => 0,
        ], 'admin');
        ob_end_clean();

        $hash = $this->storedHash();
        $this->assertStringStartsWith('$2y$', $hash);
        $this->assertTrue(password_verify('clave-de-prueba', $hash));
    }
}
