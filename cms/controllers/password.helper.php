<?php

/**
 * bcrypt (PASSWORD_DEFAULT) throws ValueError on a NUL byte, and
 * password_verify() silently stops at it ("abc\0x" matches "abc").
 * Passwords with a NUL byte (or non-strings) are rejected up front.
 */
function pos_password_is_hashable($password): bool
{
	return is_string($password) && strpos($password, "\0") === false;
}

/**
 * Script that tells the user why the password was refused (same style as
 * the other CMS form errors).
 */
function pos_password_rejected_script(): string
{
	return '<script>fncMatPreloader("off"); fncToastr("error","La contraseña contiene caracteres no válidos.");</script>';
}
