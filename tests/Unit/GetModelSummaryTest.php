<?php

use PHPUnit\Framework\TestCase;

/*=============================================
Counts and sums made by MySQL (summary=1 in the API) against the same numbers
obtained by reading every row, which is what the CMS did before. Real DB.
=============================================*/
final class GetModelSummaryTest extends TestCase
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
        GetModel::useSummary(null);
        chdir($this->cwd);
    }

    private function all(string $table, string $columns): array
    {
        return GetModel::getData($table, $columns, null, null, null, null) ?: [];
    }

    private function summary(array $spec, callable $query)
    {
        GetModel::useSummary($spec);

        try {
            return $query();
        } finally {
            GetModel::useSummary(null);
        }
    }

    public function testCountsAndSumsLikeReadingEveryRow(): void
    {
        $orders = $this->all('orders', 'total_order,status_order');
        $done = array_filter($orders, fn($o) => $o->status_order === 'Completada');

        $all = $this->summary([], fn() => GetModel::getData('orders', '*', 'id_order', 'DESC', 0, 10));
        $this->assertCount(1, $all);
        $this->assertSame(count($orders), (int)$all[0]->total, 'the page of the list does not limit the count');

        $sum = $this->summary(['sum' => 'total_order'], fn() => GetModel::getDataFilter('orders', '*', 'status_order', 'Completada', null, null, null, null));
        $this->assertSame(count($done), (int)$sum[0]->total);
        $this->assertEqualsWithDelta(array_sum(array_column($done, 'total_order')), (float)$sum[0]->suma, 0.001);
    }

    public function testNoRowsIsZeroAndNotAnError(): void
    {
        $none = $this->summary(['sum' => 'total_order'], fn() => GetModel::getDataFilter('orders', '*', 'id_order', '0', null, null, null, null));

        $this->assertSame(0, (int)$none[0]->total);
        $this->assertSame(0.0, (float)$none[0]->suma);
    }

    public function testGroupsByValueAndByMonth(): void
    {
        $expected = [];
        foreach ($this->all('orders', 'date_created_order,total_order') as $o) {
            $month = substr((string)$o->date_created_order, 0, 7);
            $expected[$month] = ($expected[$month] ?? 0) + $o->total_order;
        }
        ksort($expected);

        $rows = $this->summary(['sum' => 'total_order', 'groupBy' => 'date_created_order', 'period' => 'month'], fn() => GetModel::getData('orders', '*', null, null, null, null));
        $this->assertSame(array_map('strval', array_keys($expected)), array_map(fn($r) => (string)$r->grupo, $rows));
        $this->assertEqualsWithDelta(array_values($expected), array_map(fn($r) => (float)$r->suma, $rows), 0.001);
    }

    public function testTopKeepsTheBiggestGroups(): void
    {
        $expected = [];
        foreach ($this->all('sales', 'id_product_sale,qty_sale') as $s) {
            $expected[$s->id_product_sale] = ($expected[$s->id_product_sale] ?? 0) + $s->qty_sale;
        }
        arsort($expected);

        $rows = $this->summary(['sum' => 'qty_sale', 'groupBy' => 'id_product_sale', 'top' => '2'], fn() => GetModel::getData('sales', '*', null, null, null, null));
        $this->assertCount(min(2, count($expected)), $rows);
        $this->assertSame((int)reset($expected), (int)$rows[0]->suma);
    }

    public function testWorksBetweenRelatedTables(): void
    {
        $rows = $this->summary(['groupBy' => 'title_category'], fn() => GetModel::getRelData('products,categories', 'product,category', '*', null, null, null, null));
        $products = GetModel::getRelData('products,categories', 'product,category', 'id_product', null, null, null, null);

        $this->assertSame(count($products), array_sum(array_map(fn($r) => (int)$r->total, $rows)));
    }

    public function testRejectsWhatIsNotAColumnAndHidesTheSecretOnes(): void
    {
        foreach ([
            ['sum' => 'total_order),(SELECT 1'], ['sum' => 'no_such'], ['sum' => '*'], ['sum' => 'id_order,total_order'],
            ['groupBy' => 'id_order;DROP'], ['groupBy' => '*'], ['groupBy' => 'date_created_order', 'period' => "day')"], ['sum' => ['x']],
        ] as $spec) {
            $this->assertNull($this->summary($spec, fn() => GetModel::getData('orders', '*', null, null, null, null)), json_encode($spec));
        }

        $this->assertNull($this->summary(['groupBy' => 'token_admin'], fn() => GetModel::getData('admins', '*', null, null, null, null)));
    }

    public function testHidingSecretsKeepsTheOrderOfTheColumns(): void
    {
        // The selects and links show the second column of the row and use the first as its id
        $admin = (array)GetModel::getData('admins', '*', 'id_admin', 'ASC', 0, 1)[0];

        $this->assertSame('id_admin', array_key_first($admin));
        $this->assertArrayNotHasKey('token_admin', $admin);
    }

    public function testSearchLooksInSeveralColumnsAtOnce(): void
    {
        $client = $this->all('clients', 'id_client,name_client,surname_client,dni_client')[0];
        $search = fn($term, $link = 'name_client|surname_client|dni_client') => array_column(
            GetModel::getDataSearch('clients', 'id_client', $link, $term, null, null, null, null) ?: [],
            'id_client'
        );

        $this->assertContains($client->id_client, $search($client->name_client . '_' . $client->surname_client));
        $this->assertContains($client->id_client, $search($client->dni_client));
        $this->assertSame([], $search('zzz-no-match-900001'));
        $this->assertContains($client->id_client, $search("zzz-no-match-900001\x1F" . $client->dni_client), 'any of the texts');
        $this->assertSame([], $search($client->dni_client . ',0', 'name_client|surname_client|dni_client,id_office_client'), 'the other filters still apply');
        $this->assertNull(GetModel::getDataSearch('clients', 'id_client', 'name_client|no_such', 'a', null, null, null, null));
        $this->assertNull(GetModel::getDataSearch('admins', 'id_admin', 'email_admin|token_admin', 'a', null, null, null, null));
    }
}
