<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../cms/controllers/pos.helper.php';

final class OrderIdValidationTest extends TestCase
{
    public function testAcceptsPositiveIntegers(): void
    {
        $this->assertSame(194, pos_valid_id('194'));
        $this->assertSame(7, pos_valid_id(7));
    }

    /** @dataProvider invalid */
    public function testRejectsEverythingElse($value): void
    {
        $this->assertNull(pos_valid_id($value));
    }

    public static function invalid(): array
    {
        return [[''], ['0'], [0], ['-3'], ['1.5'], ['abc'], ['12abc'], [null], [[]], [' 5 '], ['99999999999']];
    }

    public function testOrderAcceptsSalesOnlyWhenPendingAndInOffice(): void
    {
        $this->assertTrue(pos_order_accepts_sales((object)['status_order' => 'Pendiente', 'id_office_order' => 3], 3));
        $this->assertFalse(pos_order_accepts_sales((object)['status_order' => 'Completada', 'id_office_order' => 3], 3));
        $this->assertFalse(pos_order_accepts_sales((object)['status_order' => 'Pendiente', 'id_office_order' => 1], 3));
        $this->assertFalse(pos_order_accepts_sales(null, 3));
    }
}
