<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../cms/controllers/pos.helper.php';

/*=============================================
The cashier's screen must show the same amounts the server recomputes: posmoney.js
rounds per line exactly like pos_calculate_order (checked here through node).
=============================================*/
class PosMoneyJsTest extends TestCase
{
    private const JS = __DIR__ . '/../../cms/views/assets/js/pos/posmoney.js';

    private function jsTotals(array $lines): array
    {
        $node = trim((string)shell_exec('command -v node'));
        if ($node === '') {
            $this->markTestSkipped('node is not available');
        }

        $script = 'const m=require(' . json_encode(realpath(self::JS) ?: self::JS) . ');'
            . 'console.log(JSON.stringify(m.posOrderTotals(JSON.parse(process.argv[1]))));';
        $out = shell_exec(escapeshellarg($node) . ' -e ' . escapeshellarg($script) . ' ' . escapeshellarg(json_encode($lines)) . ' 2>&1');

        return json_decode((string)$out, true) ?? $this->fail('node output: ' . $out);
    }

    private function assertSameAsServer(array $lines): void
    {
        $server = pos_calculate_order($lines);
        $js = $this->jsTotals($lines);

        $this->assertEqualsWithDelta($server['subtotal'], $js['subtotal'], 0.0001);
        $this->assertEqualsWithDelta($server['tax'], $js['tax'], 0.0001);
        $this->assertEqualsWithDelta($server['total'], $js['total'], 0.0001);
    }

    public function testThirtyCheapLinesRoundPerLineLikeTheServer(): void
    {
        $lines = array_fill(0, 30, ['price' => 0.05, 'qty' => 1, 'discount' => 0, 'taxRate' => 12]);

        $this->assertSameAsServer($lines);
        $this->assertEqualsWithDelta(1.80, $this->jsTotals($lines)['total'], 0.0001);
    }

    public function testMixedRatesQuantitiesAndDiscountsMatchTheServer(): void
    {
        $this->assertSameAsServer([
            ['price' => 0.05, 'qty' => 3, 'discount' => 0, 'taxRate' => 15],
            ['price' => 1.99, 'qty' => 7, 'discount' => 10, 'taxRate' => 15],
            ['price' => 2.35, 'qty' => 2, 'discount' => 0, 'taxRate' => 0],
            ['price' => 0.35, 'qty' => 11, 'discount' => 5, 'taxRate' => 12],
            ['price' => 10.005, 'qty' => 1, 'discount' => 0, 'taxRate' => 15],
            ['price' => 0.10, 'qty' => 5, 'discount' => 0, 'taxRate' => 15],
        ]);
    }

    public function testDiscountedLinesRoundHalfUpOnExactDecimalsOnBothSides(): void
    {
        // 235.70 x 3 at 25% off = 530.325 exactly -> 530.33 per line; float rounding gave 1060.64 on PHP 8.4
        $lines = array_fill(0, 2, ['price' => 235.70, 'qty' => 3, 'discount' => 25, 'taxRate' => 0]);

        $this->assertSameAsServer($lines);
        $this->assertEqualsWithDelta(1060.66, pos_calculate_order($lines)['total'], 0.0001);
        $this->assertEqualsWithDelta(1060.66, $this->jsTotals($lines)['total'], 0.0001);
    }

    public function testSeededRandomLinesMatchTheServerToTheCent(): void
    {
        mt_srand(20260715);
        $rates = [0, 12, 15];
        $discounts = [0, 5, 10, 12.5, 15, 25, 33, 50];
        $lines = [];

        for ($i = 0; $i < 500; $i++) {
            $lines[] = [
                'price' => mt_rand(1, 999999) / 100,
                'qty' => mt_rand(1, 40),
                'discount' => $discounts[mt_rand(0, count($discounts) - 1)],
                'taxRate' => $rates[mt_rand(0, 2)],
            ];
        }

        // one call per 5 lines so a mismatch pinpoints a small order
        foreach (array_chunk($lines, 5) as $chunk) {
            $server = pos_calculate_order($chunk);
            $js = $this->jsTotals($chunk);

            $this->assertEqualsWithDelta($server['subtotal'], $js['subtotal'], 0.0001, json_encode($chunk));
            $this->assertEqualsWithDelta($server['tax'], $js['tax'], 0.0001, json_encode($chunk));
            $this->assertEqualsWithDelta($server['total'], $js['total'], 0.0001, json_encode($chunk));
            foreach ($chunk as $i => $_) {
                $this->assertEqualsWithDelta($server['lines'][$i]['subtotal'], $js['lines'][$i]['subtotal'], 0.0001);
                $this->assertEqualsWithDelta($server['lines'][$i]['tax'], $js['lines'][$i]['tax'], 0.0001);
            }
        }
    }

    public function testServerTotalOfThirtyCheapLinesPassesTheTightCheckoutGuard(): void
    {
        require_once __DIR__ . '/../../cms/controllers/checkoutguard.controller.php';

        $this->assertNull(CheckoutGuard::mismatch('7', '1.80', 7, 1.80));
        $this->assertNotNull(CheckoutGuard::mismatch('7', '1.78', 7, 1.80));
        // an aggregate-rounded 1.68 is now a real mismatch, not tolerated drift
        $this->assertNotNull(CheckoutGuard::mismatch('7', '1.68', 7, 1.80));
    }
}
