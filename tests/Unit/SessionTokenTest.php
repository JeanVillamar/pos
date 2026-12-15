<?php

use Firebase\JWT\JWT;
use PHPUnit\Framework\TestCase;

/*=============================================
Session tokens must not be reproducible from public
information (id, email, issue time) plus a secret
that lives in the source code.
=============================================*/
class SessionTokenTest extends TestCase
{
    private const LEGACY_SECRET = 'dfhsdfg34dfchs4xgsrsdry46';

    protected function setUp(): void
    {
        $this->cwd = getcwd();
        chdir(__DIR__ . '/../../api');
        require_once 'controllers/post.controller.php';
    }

    protected function tearDown(): void
    {
        chdir($this->cwd);
    }

    private string $cwd;

    public function testTwoTokensForTheSamePayloadDiffer(): void
    {
        $payload = Connection::jwt(1, 'a@example.com');

        $this->assertNotSame(PostController::signToken($payload), PostController::signToken($payload));
    }

    public function testTheHardcodedSecretNoLongerReproducesAToken(): void
    {
        $payload = Connection::jwt(1, 'a@example.com');

        $token = PostController::signToken($payload);

        // Signed by hand: the library refuses to use a secret this short
        [$header, $body, $signature] = explode('.', $token);
        $legacy = JWT::urlsafeB64Encode(hash_hmac('sha256', "$header.$body", self::LEGACY_SECRET, true));

        $this->assertSame(strlen($legacy), strlen($signature));
        $this->assertNotSame($legacy, $signature);
    }

    public function testTokenKeepsPayloadAndStorageFormat(): void
    {
        $payload = Connection::jwt(7, 'b@example.com');

        $token = PostController::signToken($payload);

        $this->assertMatchesRegularExpression('/^[\w-]+\.[\w-]+\.[\w-]+$/', $token);
        $this->assertSame(7, json_decode(base64_decode(explode('.', $token)[1]), true)['data']['id']);
        $this->assertLessThanOrEqual(1000, strlen($token));
    }
}
