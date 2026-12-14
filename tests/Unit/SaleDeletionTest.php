<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../cms/controllers/saledeletion.controller.php';

final class SaleDeletionTest extends TestCase
{
	private string $dir;
	private array $deleted = [];

	protected function setUp(): void
	{
		$this->dir = sys_get_temp_dir() . '/pos-locks-sd-' . uniqid();
		$this->deleted = [];
	}

	protected function tearDown(): void
	{
		foreach (glob($this->dir . '/*') ?: [] as $f) {
			@unlink($f);
		}
		@rmdir($this->dir);
	}

	private function sale(int $id, string $status): object
	{
		return (object)['id_sale' => $id, 'status_sale' => $status];
	}

	private function del(): callable
	{
		return function (int $id) { $this->deleted[] = $id; return true; };
	}

	public function testDeletesEveryPendingSaleOfAnIdleOrder(): void
	{
		$r = SaleDeletion::run('042', fn() => [$this->sale(1, 'Pendiente'), $this->sale(2, 'Pendiente'), $this->sale(3, 'Completada')], $this->del(), null, $this->dir);

		$this->assertSame('ok', $r);
		$this->assertSame([1, 2], $this->deleted);
	}

	public function testRefusesWhileThePaymentHoldsTheOrderLock(): void
	{
		$payment = OrderLock::acquire(42, 0.2, $this->dir); // payment of order 42 in progress

		$r = SaleDeletion::run('42', fn() => [$this->sale(1, 'Pendiente')], $this->del(), null, $this->dir);

		$this->assertSame('busy', $r);
		$this->assertSame([], $this->deleted);
		OrderLock::release($payment);
	}

	public function testRechecksStatusInsideTheLockAndNeverDeletesCompletedSales(): void
	{
		// The loader runs after the lock is taken, so it reflects the completed payment
		$r = SaleDeletion::run(42, fn() => [$this->sale(1, 'Completada')], $this->del(), [1], $this->dir);

		$this->assertSame('error', $r);
		$this->assertSame([], $this->deleted);
	}

	public function testSingleDeleteOnlyTouchesTheRequestedPendingSale(): void
	{
		$r = SaleDeletion::run(42, fn() => [$this->sale(1, 'Pendiente'), $this->sale(2, 'Pendiente')], $this->del(), [2], $this->dir);

		$this->assertSame('ok', $r);
		$this->assertSame([2], $this->deleted);
	}

	public function testInvalidIdAndApiFailureDeleteNothing(): void
	{
		$this->assertSame('error', SaleDeletion::run('abc', fn() => [$this->sale(1, 'Pendiente')], $this->del(), null, $this->dir));
		$this->assertSame('error', SaleDeletion::run(42, fn() => null, $this->del(), null, $this->dir));
		$this->assertSame('error', SaleDeletion::run(42, fn() => [], $this->del(), null, $this->dir));
		$this->assertSame([], $this->deleted);
	}

	public function testLockIsReleasedAfterwards(): void
	{
		SaleDeletion::run(42, fn() => [], $this->del(), null, $this->dir);

		$again = OrderLock::acquire(42, 0.2, $this->dir);
		$this->assertNotNull($again);
		OrderLock::release($again);
	}
}
