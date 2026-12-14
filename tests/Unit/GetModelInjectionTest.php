<?php

use PHPUnit\Framework\TestCase;

/*=============================================
Integration tests (real DB, like SecuencialModelTest). GetModel used to
interpolate request values and identifiers straight into SQL. These tests
pin the safe behavior: values are bound, identifiers are validated against
the schema, ORDER BY direction is ASC/DESC only and LIMIT is numeric.
Existing rows are read at test time; nothing is created or deleted.
=============================================*/
class GetModelInjectionTest extends TestCase
{
    private string $cwd;

    protected function setUp(): void
    {
        $this->cwd = getcwd();
        chdir(__DIR__ . '/../../api');
        require_once 'models/get.model.php';
    }

    protected function tearDown(): void
    {
        chdir($this->cwd);
    }

    private function product(): object
    {
        $rows = GetModel::getData('products', 'id_product,title_product,id_office_product', 'id_product', 'ASC', 0, 1);
        $this->assertNotEmpty($rows, 'products table needs at least one row for these tests');
        return $rows[0];
    }

    private function rowCount($rows): int
    {
        return is_array($rows) ? count($rows) : 0;
    }

    /* ---------- injection ---------- */

    public function testSearchInjectionDoesNotReturnExtraRows()
    {
        $nothing = GetModel::getDataSearch('products', 'id_product', 'title_product', 'zzz-no-match-900001', null, null, null, null);
        $injected = GetModel::getDataSearch('products', 'id_product', 'title_product', "zzz-no-match-900001' OR 1=1 -- ", null, null, null, null);

        $this->assertSame(0, $this->rowCount($nothing));
        $this->assertSame(0, $this->rowCount($injected));
    }

    public function testRelationSearchInjectionDoesNotReturnExtraRows()
    {
        $injected = GetModel::getRelDataSearch('products,categories', 'product,category', '*', 'title_product', "zzz-no-match-900001' OR 1=1 -- ", null, null, null, null);

        $this->assertSame(0, $this->rowCount($injected));
    }

    public function testOrderModeInjectionIsRejected()
    {
        $this->assertNull(GetModel::getData('products', 'id_product', 'id_product', 'DESC,(SELECT SLEEP(0))', null, null));
        $this->assertNull(GetModel::getData('products', 'id_product', 'id_product', 'DESC; DROP TABLE x', null, null));
        $this->assertNull(GetModel::getDataFilter('products', 'id_product', 'id_product', '1', 'id_product', 'ASC,(SELECT 1)', null, null));
    }

    public function testOrderByInjectionIsRejected()
    {
        $this->assertNull(GetModel::getData('products', 'id_product', 'id_product,(SELECT SLEEP(0))', 'ASC', null, null));
        $this->assertNull(GetModel::getData('products', 'id_product', 'no_such_column', 'ASC', null, null));
    }

    public function testNonNumericLimitsAreCastToIntegers()
    {
        $rows = GetModel::getData('products', 'id_product', 'id_product', 'ASC', '0 UNION SELECT 1', '2; DROP TABLE x');

        $this->assertIsArray($rows);
        $this->assertLessThanOrEqual(2, $this->rowCount($rows), 'endAt "2; DROP..." casts to 2, startAt to 0');
    }

    public function testBetweenInjectionDoesNotReturnExtraRows()
    {
        $rows = GetModel::getDataRange('orders', 'id_order', 'date_created_order', '1900-01-01', "1900-01-02' OR '1'='1", null, null, null, null, null, null);

        $this->assertSame(0, $this->rowCount($rows));
    }

    public function testInToInjectionDoesNotReturnExtraRows()
    {
        $rows = GetModel::getDataRange('orders', 'id_order', 'date_created_order', '1900-01-01', '2999-12-31', null, null, null, null, 'id_office_order', '999999) OR (1=1');

        $this->assertSame(0, $this->rowCount($rows));
    }

    public function testEqualToInjectionIsBound()
    {
        $rows = GetModel::getDataFilter('products', 'id_product', 'title_product', "x' OR '1'='1", null, null, null, null);

        $this->assertSame(0, $this->rowCount($rows));
    }

    public function testUnknownIdentifiersAreRejected()
    {
        $this->assertNull(GetModel::getData('products', 'id_product,password_x', null, null, null, null));
        $this->assertNull(GetModel::getData('products; DROP TABLE x', '*', null, null, null, null));
        $this->assertNull(GetModel::getData('no_such_table', '*', null, null, null, null));
        $this->assertNull(GetModel::getData('products', 'id_product FROM admins -- ', null, null, null, null));
        $this->assertNull(GetModel::getDataFilter('products', '*', 'no_such_column', '1', null, null, null, null));
        $this->assertNull(GetModel::getDataSearch('products', '*', 'title_product OR 1=1 -- ', 'a', null, null, null, null));
        $this->assertNull(GetModel::getDataRange('orders', '*', 'date_created_order', 'a', 'b', null, null, null, null, 'no_such_column', '1'));
        $this->assertNull(GetModel::getRelData('products,categories', 'product,category', '*, (SELECT 1)', null, null, null, null));
        $this->assertNull(GetModel::getRelData('products,categories', "product,category' OR 1=1", '*', null, null, null, null));
    }

    /* ---------- regression: legit calls keep working ---------- */

    public function testSelectAllAndColumnList()
    {
        $all = GetModel::getData('products', '*', null, null, null, null);
        $some = GetModel::getData('products', 'id_product,title_product', null, null, null, null);

        $this->assertNotEmpty($all);
        $this->assertObjectHasProperty('title_product', $all[0]);
        $this->assertNotEmpty($some);
        $this->assertObjectHasProperty('id_product', $some[0]);
        $this->assertObjectNotHasProperty('sku_product', $some[0]);
    }

    public function testLegitSearchFindsKnownRow()
    {
        $product = $this->product();
        $word = substr($product->title_product, 0, 4);

        $rows = GetModel::getDataSearch('products', 'id_product,title_product', 'title_product', $word, null, null, null, null);

        $this->assertContains($product->id_product, array_column($rows, 'id_product'));
    }

    public function testSearchWithExtraEqualColumn()
    {
        $product = $this->product();
        $word = substr($product->title_product, 0, 4);

        $rows = GetModel::getDataSearch('products', 'id_product', 'title_product,id_office_product', $word . ',' . $product->id_office_product, null, null, null, null);

        $this->assertContains($product->id_product, array_column($rows, 'id_product'));
    }

    public function testLegitFilterWithOrderAndLimits()
    {
        $product = $this->product();

        $rows = GetModel::getDataFilter('products', 'id_product', 'id_office_product', (string)$product->id_office_product, 'id_product', 'desc', '0', '5');

        $this->assertNotEmpty($rows);
        $this->assertLessThanOrEqual(5, count($rows));
        $ids = array_map('intval', array_column($rows, 'id_product'));
        $sorted = $ids;
        rsort($sorted);
        $this->assertSame($sorted, $ids);
    }

    public function testMultiColumnFilter()
    {
        $product = $this->product();

        $rows = GetModel::getDataFilter('products', 'id_product', 'id_product,id_office_product', $product->id_product . ',' . $product->id_office_product, null, null, null, null);

        $this->assertCount(1, $rows);
    }

    public function testLegitRelationQueries()
    {
        $sales = GetModel::getRelData('sales,products', 'sale,product', '*', 'id_sale', 'DESC', '0', '3');

        $this->assertNotEmpty($sales);
        $this->assertLessThanOrEqual(3, count($sales));

        $order = $sales[0]->id_order_sale;
        $filtered = GetModel::getRelDataFilter('sales,products', 'sale,product', '*', 'id_order_sale', (string)$order, null, null, null, null);

        $this->assertNotEmpty($filtered);
        $this->assertObjectHasProperty('title_product', $filtered[0]);

        $product = $this->product();
        $found = GetModel::getRelDataSearch('products,categories', 'product,category', 'id_product', 'title_product,id_office_product,id_product', substr($product->title_product, 0, 4) . ',' . $product->id_office_product . ',' . $product->id_product, 'id_product', 'DESC', '0', '10');

        $this->assertContains($product->id_product, array_column($found, 'id_product'));
    }

    public function testLegitRanges()
    {
        $rows = GetModel::getDataRange('orders', 'id_order', 'date_created_order', '1900-01-01', '2999-12-31', 'id_order', 'DESC', '0', '5', null, null);

        $this->assertNotEmpty($rows);
        $this->assertLessThanOrEqual(5, count($rows));

        $office = GetModel::getData('orders', 'id_office_order', null, null, 0, 1)[0]->id_office_order;
        $filtered = GetModel::getDataRange('orders', 'id_order', 'date_created_order', '1900-01-01', '2999-12-31', null, null, null, null, 'id_office_order', (string)$office);

        $this->assertNotEmpty($filtered);

        $rel = GetModel::getRelDataRange('sales,products', 'sale,product', '*', 'date_created_sale', '1900-01-01', '2999-12-31', 'id_sale', 'DESC', '0', '3', null, null);

        $this->assertNotEmpty($rel);
    }
}
