<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../cms/controllers/creditstock.controller.php';
require_once __DIR__ . '/../../cms/controllers/selectoptions.controller.php';
require_once __DIR__ . '/../../cms/controllers/assets.helper.php';

/* What keeps the CMS fast when there are years of sales */
final class GrowthTest extends TestCase
{
    public function testSearchTermMatchesPlainAndEncodedText(): void
    {
        // Some rows were stored with urlencode(): "Mu%C3%B1oz+L%C3%B3pez"
        $matches = function (string $term, string $stored): bool {
            foreach (explode("\x1F", rawurldecode(ApiUrl::term($term))) as $like) {
                $like = str_replace("\x1E", ',', $like);
                $regex = preg_replace_callback('/\\\\(.)|./su', fn($m) => $m[0] === '_' ? '.' : preg_quote($m[1] ?? $m[0], '/'), $like);
                if (preg_match('/' . $regex . '/iu', $stored)) {
                    return true;
                }
            }
            return false;
        };

        foreach (['Muñoz López', 'Mu%C3%B1oz+L%C3%B3pez'] as $stored) {
            $this->assertTrue($matches('Muñoz López', $stored), $stored);
            $this->assertTrue($matches('muñoz', $stored), $stored);
            $this->assertTrue($matches('MUÑOZ', $stored), $stored);
            $this->assertFalse($matches('Múgica', $stored), $stored);
        }

        foreach (['ñ', 'café', '%', ',', '_', '\\'] as $term) {
            $this->assertFalse($matches($term, 'SKU-caf-1501'), "$term is part of what must be found");
        }
        $this->assertTrue($matches('50%', 'Descuento 50%25'));

        $this->assertStringNotContainsString(',', rawurldecode(ApiUrl::term('a,0')), 'a comma would move the other filters');
        $this->assertStringNotContainsString('&', ApiUrl::term('a&token=x'));
        $this->assertSame('', ApiUrl::term(['x']));
    }

    public function testStockIsComputedForEveryProductAtOnce(): void
    {
        $products = [(object)['id_product' => 1, 'stock_product' => 8], (object)['id_product' => 2, 'stock_product' => 5], (object)['id_product' => 3, 'stock_product' => 0]];
        $bought = [(object)['grupo' => 1, 'suma' => '20'], (object)['grupo' => 2, 'suma' => '9']];
        $sold = [(object)['grupo' => 1, 'suma' => '12'], (object)['grupo' => 2, 'suma' => '7']];
        $credited = [(object)['grupo' => 2, 'suma' => '1'], (object)['grupo' => 3, 'suma' => '4']];
        $refused = [
            (object)['id_product_credit_item' => 3, 'qty_credit_item' => 4, 'status_credit_note' => 'NO AUTORIZADO', 'last_error_credit_note' => null],
        ];

        $this->assertSame([2], CreditStock::outdated($products, $bought, $sold, $credited, $refused), 'only product 2 changed: 9 - 7 + 1 = 3');
    }

    public function testRelationUsesTheOfficeOfTheUser(): void
    {
        $column = (object)['title_column' => 'id_product_purchase', 'matrix_column' => 'products'];
        $office = (object)['title_column' => 'id_office_purchase', 'matrix_column' => 'offices'];
        $editor = (object)['rol_admin' => 'editor', 'id_office_admin' => 3, 'phone_office' => ''];
        $general = (object)['rol_admin' => 'admin', 'id_office_admin' => 0];

        $this->assertSame('', SelectOptions::filter($column, $general));
        $this->assertSame(['id_office_product', '3'], SelectOptions::filter($column, $editor));
        $this->assertSame(['id_office', '3'], SelectOptions::filter($office, $editor));
    }

    public function testScriptsAndStylesCarryTheirVersion(): void
    {
        $html = '<script src="/views/assets/js/forms/forms.js"></script><link href="/views/assets/css/no-such.css"><img src="/views/assets/img/a.png"><a href="/ventas">';
        $time = filemtime(__DIR__ . '/../../cms/views/assets/js/forms/forms.js');

        $this->assertSame(str_replace('forms.js"', "forms.js?v=$time\"", $html), pos_version_assets($html));
    }

    /* The lists asked for every id only to count them */
    public function testNothingCountsByReadingEveryRow(): void
    {
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(__DIR__ . '/../../cms', FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file->getExtension() !== 'php' || str_contains($file->getPathname(), '/vendor/')) {
                continue;
            }
            $this->assertDoesNotMatchRegularExpression('/CurlController::request\([^;]*\)->total/', file_get_contents($file->getPathname()), $file->getPathname());
        }
    }
}
