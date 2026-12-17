<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../cms/controllers/apiurl.helper.php';

/*=============================================
Every request-derived value placed in an API URL must be encoded (or cast)
so it cannot add or change query parameters, e.g. idOrderPay=1&token=x.
=============================================*/
class ApiUrlTest extends TestCase
{
    public function testIntCastsEverythingToAnInteger(): void
    {
        $this->assertSame('12', ApiUrl::int('12'));
        $this->assertSame('12', ApiUrl::int(12));
        $this->assertSame('1', ApiUrl::int('1&token=x'));
        $this->assertSame('0', ApiUrl::int('abc'));
        $this->assertSame('0', ApiUrl::int(null));
        $this->assertSame('0', ApiUrl::int(['1']));
    }

    public function testValueEncodesQueryStructureCharacters(): void
    {
        $this->assertSame('a%26b%3Dc%23d', ApiUrl::value('a&b=c#d'));
        $this->assertSame('a%20b%2Bc', ApiUrl::value('a b+c'));
        $this->assertSame('1%26token%3Dx', ApiUrl::value('1&token=x'));
        $this->assertSame('%C3%B1', ApiUrl::value('ñ'));
        $this->assertSame('', ApiUrl::value(null));
    }

    public function testValueRoundTripsThroughPhpQueryParsing(): void
    {
        $original = "O'Brien & Sons = 100% #1+ñ";
        parse_str('equalTo=' . ApiUrl::value($original), $parsed);

        $this->assertSame($original, $parsed['equalTo']);
    }

    public function testNameAcceptsOnlyIdentifiers(): void
    {
        $this->assertSame('orders', ApiUrl::name('orders'));
        $this->assertSame('id_order', ApiUrl::name('id_order'));
        $this->assertSame('', ApiUrl::name('orders?token=x'));
        $this->assertSame('', ApiUrl::name('a.b'));
        $this->assertSame('', ApiUrl::name(null));
    }

    public function testCsvEncodesEachItemAndKeepsTheSeparators(): void
    {
        $this->assertSame('1,2,3', ApiUrl::csv('1,2,3'));
        $this->assertSame('a%26b,c%20d', ApiUrl::csv('a&b,c d'));
        $this->assertSame('1,2', ApiUrl::intCsv('1,2'));
        $this->assertSame('1,0', ApiUrl::intCsv('1&x=1,zz'));
    }

    public function testSortSplitsAndValidatesColumnAndMode(): void
    {
        $this->assertSame('orderBy=date_updated_file&orderMode=DESC', ApiUrl::sort('date_updated_file-DESC'));
        $this->assertSame('orderBy=name_file&orderMode=ASC', ApiUrl::sort('name_file-asc'));
        $this->assertSame('orderBy=&orderMode=', ApiUrl::sort('name_file'), 'missing mode');
        $this->assertSame('orderBy=&orderMode=', ApiUrl::sort('a&b=1-DESC'), 'bad column');
        $this->assertSame('orderBy=&orderMode=', ApiUrl::sort('id-DESC,(SELECT 1)'), 'bad mode');
        $this->assertSame('orderBy=&orderMode=', ApiUrl::sort(null));
    }

    public function testNameRejectsATrailingNewline(): void
    {
        $this->assertSame('', ApiUrl::name("invoices\n"));
    }
}
