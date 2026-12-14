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
}
