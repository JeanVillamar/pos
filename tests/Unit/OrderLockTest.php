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
}
