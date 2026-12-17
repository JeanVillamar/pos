<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../cms/controllers/stockguard.controller.php';

/* Nothing is sold without stock */
final class StockGuardTest extends TestCase
{
    public function testAllowsOnlyWhatThereIs(): void
    {
        $this->assertNull(StockGuard::shortage('Café', 3, 3));
        $this->assertSame('No queda stock de Café.', StockGuard::shortage('Café', 0, 1));
        $this->assertSame('No queda stock de Café.', StockGuard::shortage('Café', -189, 1), 'negative is not stock');
        $this->assertSame('Solo hay 1 unidad de Café.', StockGuard::shortage('Café', 1, 2));
        $this->assertSame('Solo hay 2 unidades de Café.', StockGuard::shortage('Caf%C3%A9', 2, 5));
        $this->assertNotNull(StockGuard::shortage('Café', null, 1), 'a failed read never sells');
    }

    public function testTheUnitsOfALineAreItsOwn(): void
    {
        // 10 bought, this line already has 4 and other orders 5: the stock shows 1
        $this->assertNull(StockGuard::shortageOfLine('Café', 1, 4, 5));
        $this->assertSame('Solo hay 5 unidades de Café.', StockGuard::shortageOfLine('Café', 1, 4, 6));
        $this->assertNull(StockGuard::shortageOfLine('Café', -20, 4, 3), 'taking units out is always possible');
    }

    public function testAnOrderAddsItsLinesOfTheSameProduct(): void
    {
        $lines = [(object)['id_product_sale' => 9, 'qty_sale' => 2], (object)['id_product_sale' => 3, 'qty_sale' => 1], (object)['id_product_sale' => 9, 'qty_sale' => 1]];

        $this->assertSame([3 => 1, 9 => 3], StockGuard::quantities($lines), 'in the order the locks are taken');

        $lines[0]->status_sale = 'Completada';
        $this->assertSame([3 => 1, 9 => 1], StockGuard::quantities($lines), 'a retry does not ask again for what it already sold');
    }
}
