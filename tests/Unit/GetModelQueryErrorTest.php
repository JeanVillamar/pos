<?php

use PHPUnit\Framework\TestCase;

/*=============================================
A failed query must be distinguishable from an empty result:
the model returns false (not null/[]) and the controller answers 500.
=============================================*/
final class GetModelQueryErrorTest extends TestCase
{
    private string $cwd;

    protected function setUp(): void
    {
        $this->cwd = getcwd();
        chdir(__DIR__ . '/../../api');
        require_once 'models/get.model.php';
        require_once 'controllers/get.controller.php';
    }

    protected function tearDown(): void
    {
        GetModel::$beforeExecute = null;
        chdir($this->cwd);
    }

    public function testQueryErrorReturnsFalse(): void
    {
        GetModel::$beforeExecute = function () {
            throw new PDOException('SQLSTATE[HY000]: forced');
        };
        $this->assertFalse(GetModel::getData('products', 'id_product', null, null, null, null));
    }

    public function testEmptyResultStaysEmptyArray(): void
    {
        $rows = GetModel::getDataFilter('products', 'id_product', 'id_product', '-1', null, null, null, null);
        $this->assertSame([], $rows);
    }

    public function testInvalidIdentifierStaysNull(): void
    {
        $this->assertNull(GetModel::getData('no_such_table_xyz', '*', null, null, null, null));
    }

    public function testControllerMapsStatuses(): void
    {
        $this->assertSame(500, GetController::statusFor(false));
        $this->assertSame(404, GetController::statusFor(null));
        $this->assertSame(404, GetController::statusFor([]));
        $this->assertSame(200, GetController::statusFor([(object)['a' => 1]]));
    }
}
