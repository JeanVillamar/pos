<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../cms/controllers/orderlock.controller.php';

final class OrderLockTest extends TestCase
{
	private string $dir;

	protected function setUp(): void
	{
		$this->dir = sys_get_temp_dir() . '/pos-locks-test-' . uniqid();
	}

	protected function tearDown(): void
	{
		foreach (glob($this->dir . '/*') ?: [] as $f) {
			@unlink($f);
		}
		@rmdir($this->dir);
	}

	public function testSecondAcquisitionOfSameOrderFailsWhileHeld(): void
	{
		$first = OrderLock::acquire(10, 0.2, $this->dir);
		$this->assertNotNull($first);

		$this->assertNull(OrderLock::acquire(10, 0.2, $this->dir));

		OrderLock::release($first);
		$again = OrderLock::acquire(10, 0.2, $this->dir);
		$this->assertNotNull($again, 'lock must be reusable after release');
		OrderLock::release($again);
	}

	public function testDifferentOrdersDoNotBlockEachOther(): void
	{
		$a = OrderLock::acquire(1, 0.2, $this->dir);
		$b = OrderLock::acquire(2, 0.2, $this->dir);

		$this->assertNotNull($a);
		$this->assertNotNull($b);

		OrderLock::release($a);
		OrderLock::release($b);
	}

	public function testUnwritableDirectoryReturnsNull(): void
	{
		$this->assertNull(OrderLock::acquire(1, 0.1, '/proc/nonexistent/locks'));
	}

	public function testNormalizeIdAcceptsOnlyPositiveDecimalIntegers(): void
	{
		$this->assertSame(42, OrderLock::normalizeId('42'));
		$this->assertSame(42, OrderLock::normalizeId('042'));
		$this->assertSame(42, OrderLock::normalizeId(' 42 '));
		$this->assertSame(42, OrderLock::normalizeId(42));
		foreach (['0', '000', '', '-1', '4a2', '42.0', '+42', '1e3', '42; DROP', '9999999999999999999', null, 0, -5, 4.2, []] as $bad) {
			$this->assertNull(OrderLock::normalizeId($bad), var_export($bad, true));
		}
	}

	public function testEquivalentSpellingsOfOneOrderShareTheSameLock(): void
	{
		$first = OrderLock::acquire('42', 0.2, $this->dir);
		$this->assertNotNull($first);

		$this->assertNull(OrderLock::acquire('042', 0.2, $this->dir));
		$this->assertNull(OrderLock::acquire(42, 0.2, $this->dir));

		OrderLock::release($first);
	}

	public function testInvalidIdsNeverAcquireALock(): void
	{
		$this->assertNull(OrderLock::acquire('abc', 0.1, $this->dir));
		$this->assertNull(OrderLock::acquire('0', 0.1, $this->dir));
	}

	public function testNamedLockSerializesOneKeyOnly(): void
	{
		$first = OrderLock::acquireNamed('stock-31', 0.0, $this->dir);
		$this->assertNotNull($first);
		$this->assertNull(OrderLock::acquireNamed('stock-31', 0.0, $this->dir));

		$other = OrderLock::acquireNamed('stock-32', 0.0, $this->dir);
		$this->assertNotNull($other);

		OrderLock::release($first);
		$again = OrderLock::acquireNamed('stock-31', 0.0, $this->dir);
		$this->assertNotNull($again);
		OrderLock::release($again);
		OrderLock::release($other);
	}

	public function testNamedLockRejectsUnsafeNames(): void
	{
		$this->assertNull(OrderLock::acquireNamed('../evil', 0.0, $this->dir));
		$this->assertNull(OrderLock::acquireNamed('', 0.0, $this->dir));
	}
}
