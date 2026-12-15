<?php

use PHPUnit\Framework\TestCase;

/*=============================================
A failed write must not be an uncaught PDOException (fatal) nor a false ok:
the model returns false and the controller answers a generic 500.
=============================================*/
final class WriteModelErrorTest extends TestCase
{
    private string $cwd;

    protected function setUp(): void
    {
        $this->cwd = getcwd();
        chdir(__DIR__ . '/../../api');
        require_once 'models/post.model.php';
        require_once 'models/put.model.php';
        require_once 'models/delete.model.php';
        require_once 'controllers/post.controller.php';
        require_once 'controllers/put.controller.php';
        require_once 'controllers/delete.controller.php';
    }

    protected function tearDown(): void
    {
        PostModel::$beforeExecute = null;
        PutModel::$beforeExecute = null;
        DeleteModel::$beforeExecute = null;
        chdir($this->cwd);
    }

    private function boom(): callable
    {
        return function () {
            throw new PDOException("SQLSTATE[22007]: Incorrect integer value: '' for column 'x'");
        };
    }

    public function testPostFailureReturnsFalse(): void
    {
        PostModel::$beforeExecute = $this->boom();
        $this->assertFalse(PostModel::postData('sales', ['id_order_sale' => '']));
    }

    public function testPutFailureReturnsFalse(): void
    {
        PutModel::$beforeExecute = $this->boom();
        $this->assertFalse(PutModel::putData('products', ['stock_product' => 1], 31, 'id_product'));
    }

    public function testDeleteFailureReturnsFalse(): void
    {
        DeleteModel::$beforeExecute = $this->boom();
        $this->assertFalse(DeleteModel::deleteData('products', 31, 'id_product'));
    }

    public function testPutOnMissingRowStaysNull(): void
    {
        $this->assertNull(PutModel::putData('products', ['stock_product' => 1], -1, 'id_product'));
    }

    public function testControllersMapFalseToGeneric500(): void
    {
        foreach (['PostController', 'PutController', 'DeleteController'] as $class) {
            $this->assertSame(500, $class::statusFor(false), $class);
            $this->assertSame(404, $class::statusFor(null), $class);
            $this->assertSame(200, $class::statusFor(['comment' => 'ok']), $class);
        }
    }

    public function testResponseBodyHasNoSqlDetails(): void
    {
        ob_start();
        (new PutController())->fncResponse(false);
        $out = ob_get_clean();
        $json = json_decode($out, true);
        $this->assertSame(500, $json['status']);
        $this->assertSame('Internal Server Error', $json['results']);
        $this->assertStringNotContainsString('SQLSTATE', $out);
    }
}
