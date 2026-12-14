<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../cms/controllers/password.helper.php';

class PasswordHelperTest extends TestCase
{
    public function testRejectsNulBytesAndNonStrings(): void
    {
        $this->assertTrue(pos_password_is_hashable('clave-normal ñ 123'));
        $this->assertFalse(pos_password_is_hashable("abc\0def"));
        $this->assertFalse(pos_password_is_hashable("\0"));
        $this->assertFalse(pos_password_is_hashable(null));
        $this->assertFalse(pos_password_is_hashable(['a']));
    }

    public function testRejectedScriptIsUserFacing(): void
    {
        $this->assertStringContainsString('La contraseña contiene caracteres no válidos', pos_password_rejected_script());
    }
}
