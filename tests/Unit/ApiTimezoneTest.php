<?php

use PHPUnit\Framework\TestCase;

/*=============================================
The API runs under the PHP built-in server with no php.ini date.timezone,
so it defaulted to UTC. Ecuador (America/Guayaquil, UTC-5, no DST) is the
business timezone. MySQL stays on its own session timezone on purpose:
TIMESTAMP columns and CURRENT_TIMESTAMP defaults are stored in UTC and
InvoiceRetry reads them as UTC.
=============================================*/
class ApiTimezoneTest extends TestCase
{
    private function run_php(string $code): string
    {
        $cmd = escapeshellarg(PHP_BINARY) . ' -d date.timezone=UTC -r ' . escapeshellarg($code);

        return trim((string) shell_exec($cmd));
    }

    public function testTimezoneFileSetsGuayaquil(): void
    {
        $out = $this->run_php('require "' . __DIR__ . '/../../api/config/timezone.php"; echo date_default_timezone_get(), "|", date("O", 1797000000);');

        $this->assertSame('America/Guayaquil|-0500', $out);
    }

    public function testApiEntryPointLoadsTheTimezoneBeforeAnythingElse(): void
    {
        $index = file_get_contents(__DIR__ . '/../../api/index.php');

        $this->assertMatchesRegularExpression('#require_once\s+"config/timezone\.php";#', $index);
        $this->assertLessThan(strpos($index, 'routes.controller.php'), strpos($index, 'config/timezone.php'));
    }

    public function testMysqlSessionTimezoneIsNotChangedByTheConnection(): void
    {
        $connection = file_get_contents(__DIR__ . '/../../api/models/connection.php');

        $this->assertStringNotContainsString('time_zone', strtolower($connection));
    }

    /* date_order is a UTC TIMESTAMP that changes on every update; the signed XML uses date_created_order */
    public function testOrderDocumentsShowTheSameIssueDateAsTheXml(): void
    {
        foreach (['reports.php', 'report_facturas.php'] as $file) {
            $source = file_get_contents(__DIR__ . '/../../cms/views/pages/reports/' . $file);

            $this->assertStringContainsString('strtotime($order->date_created_order)', $source, $file);
            $this->assertStringNotContainsString('$order->date_order', $source, $file);
        }
    }
}
