<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../cms/controllers/secretcolumns.helper.php';
require_once __DIR__ . '/../../api/models/sensitivecolumns.php';

/*=============================================
The CMS keeps a copy of the API's secret column list so the generic forms
never render or write those columns. Both lists must stay identical.
=============================================*/
class SecretColumnsTest extends TestCase
{
    public function testCmsListMatchesTheApiList(): void
    {
        $api = array_merge(...array_values(SensitiveColumns::MAP));
        sort($api);
        $cms = SecretColumns::ALL;
        sort($cms);

        $this->assertSame($api, $cms);
    }

    public function testGenericFormSkipsSessionSecretsButNotTheWriteOnlyPasswords(): void
    {
        foreach (['token_admin', 'token_exp_admin', 'scode_admin', 'chatgpt_admin', 'keys_folder'] as $column) {
            $this->assertTrue(SecretColumns::skipInGenericForm($column), $column);
        }

        $this->assertFalse(SecretColumns::skipInGenericForm('password_admin'));
        $this->assertFalse(SecretColumns::skipInGenericForm('password_certification_information'));
        $this->assertFalse(SecretColumns::skipInGenericForm('email_admin'));
    }

    public function testFormColumnsKeepsOrderAndDropsOnlyTheSkippedOnes(): void
    {
        $columns = array_map(fn ($name) => (object) ['title_column' => $name], ['id_admin', 'token_admin', 'email_admin', 'scode_admin', 'password_admin']);

        $kept = array_map(fn ($c) => $c->title_column, SecretColumns::formColumns($columns));

        $this->assertSame(['id_admin', 'email_admin', 'password_admin'], $kept);
    }

    public function testSecretListIgnoresTheCaseOfTheTableName(): void
    {
        $this->assertSame(SensitiveColumns::forTable('admins'), SensitiveColumns::forTable('Admins'));
    }

    /* MySQL matches column names case-insensitively */
    public function testGenericFormSkipsSecretColumnsInAnyCase(): void
    {
        foreach (['token_admin', 'TOKEN_admin', 'Scode_Admin', 'KEYS_FOLDER'] as $column) {
            $this->assertTrue(SecretColumns::skipInGenericForm($column), $column);
        }

        // Only the exact name reaches the branch that hashes or encrypts the value
        $this->assertFalse(SecretColumns::skipInGenericForm('password_admin'));
        $this->assertTrue(SecretColumns::skipInGenericForm('PASSWORD_admin'));
        $this->assertFalse(SecretColumns::skipInGenericForm('title_product'));
    }

    public function testChatgptKeyIsOnlyUsedWhenItBelongsToTheSignedInAdmin(): void
    {
        $reply = fn ($row) => (object) ['status' => 200, 'results' => [(object) $row]];
        $key = '{"token":"sk-x","org":"o"}';

        $this->assertSame('sk-x', SecretColumns::chatgptKey($reply(['id_admin' => 7, 'chatgpt_admin' => $key]), 7)->token);

        // Another admin's row, no owner, no key, refused
        $this->assertNull(SecretColumns::chatgptKey($reply(['id_admin' => 1, 'chatgpt_admin' => $key]), 7));
        $this->assertNull(SecretColumns::chatgptKey($reply(['chatgpt_admin' => $key]), 7));
        $this->assertNull(SecretColumns::chatgptKey($reply(['id_admin' => 7, 'chatgpt_admin' => null]), 7));
        $this->assertNull(SecretColumns::chatgptKey((object) ['status' => 404, 'results' => 'Not Found'], 7));
        $this->assertNull(SecretColumns::chatgptKey(null, 7));
    }
}
