<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../cms/controllers/mailsettings.controller.php';

final class InvoiceRetryTest extends TestCase
{
    private const KEY = '1207202601010631644100110010010000000166460114714';

    private function settings(): array
    {
        return InvoiceRetry::settings([]);
    }

    private function row(string $status, array $over = []): array
    {
        return array_merge([
            'status_invoice'       => $status,
            'attempts_invoice'     => 1,
            'last_attempt_invoice' => '2026-12-15 10:00:00',
            'last_error_invoice'   => null,
            'queued_at_invoice'    => '2026-12-15 10:00:00',
        ], $over);
    }

    private function at(string $utc): int
    {
        return strtotime($utc . ' UTC');
    }

    /* ---------- settings ---------- */

    public function testSettingsDefaultsAndOverrides(): void
    {
        $d = InvoiceRetry::settings([]);
        $this->assertSame([60, 120, 300, 600, 1800, 3600], $d['backoff_segundos']);
        $this->assertSame(24, $d['horas_max']);
        $this->assertSame(10, $d['alerta_minutos']);

        $o = InvoiceRetry::settings(['reintentos_factura' => ['horas_max' => 6, 'alerta_minutos' => 3]]);
        $this->assertSame(6, $o['horas_max']);
        $this->assertSame(3, $o['alerta_minutos']);
        $this->assertSame([60, 120, 300, 600, 1800, 3600], $o['backoff_segundos']);
    }

    public function testInvalidSettingsFallBackToDefaults(): void
    {
        $o = InvoiceRetry::settings(['reintentos_factura' => ['horas_max' => -1, 'alerta_minutos' => 'x', 'backoff_segundos' => []]]);
        $this->assertSame(24, $o['horas_max']);
        $this->assertSame(10, $o['alerta_minutos']);
        $this->assertSame([60, 120, 300, 600, 1800, 3600], $o['backoff_segundos']);
    }

    /* ---------- backoff ---------- */

    public function testBackoffSchedule(): void
    {
        $s = $this->settings();
        $this->assertSame(60, InvoiceRetry::backoffSeconds(0, $s));
        $this->assertSame(60, InvoiceRetry::backoffSeconds(1, $s));
        $this->assertSame(120, InvoiceRetry::backoffSeconds(2, $s));
        $this->assertSame(300, InvoiceRetry::backoffSeconds(3, $s));
        $this->assertSame(600, InvoiceRetry::backoffSeconds(4, $s));
        $this->assertSame(1800, InvoiceRetry::backoffSeconds(5, $s));
        $this->assertSame(3600, InvoiceRetry::backoffSeconds(6, $s));
        $this->assertSame(3600, InvoiceRetry::backoffSeconds(99, $s));
    }

    /* ---------- eligibility ---------- */

    public function testFinalStatusesAreNeverTouched(): void
    {
        $now = $this->at('2026-12-16 09:00:00');
        $this->assertSame('final', InvoiceRetry::decide($this->row('AUTORIZADO'), $now, $this->settings()));
        $this->assertSame('final', InvoiceRetry::decide($this->row('NO AUTORIZADO'), $now, $this->settings()));
        $this->assertSame('final', InvoiceRetry::decide($this->row('NO AUTORIZADO'), $now, $this->settings(), true));
        $this->assertSame('final', InvoiceRetry::decide($this->row('AUTORIZADO'), $now, $this->settings(), true));
    }

    public function testWaitsUntilBackoffElapsed(): void
    {
        $s = $this->settings();
        $row = $this->row('PENDIENTE', ['attempts_invoice' => 2]);
        $this->assertSame('wait', InvoiceRetry::decide($row, $this->at('2026-12-15 10:01:59'), $s));
        $this->assertSame('due', InvoiceRetry::decide($row, $this->at('2026-12-15 10:02:00'), $s));
    }

    public function testNeverAttemptedUsesQueuedTime(): void
    {
        $s = $this->settings();
        $row = $this->row('PENDIENTE', ['attempts_invoice' => 0, 'last_attempt_invoice' => null]);
        $this->assertSame('wait', InvoiceRetry::decide($row, $this->at('2026-12-15 10:00:30'), $s));
        $this->assertSame('due', InvoiceRetry::decide($row, $this->at('2026-12-15 10:01:00'), $s));
    }

    /**
     * @dataProvider retryableStatuses
     */
    public function testRetryableStatusesAreDue(string $status): void
    {
        $row = $this->row($status);
        $this->assertSame('due', InvoiceRetry::decide($row, $this->at('2026-12-15 10:05:00'), $this->settings()));
    }

    public static function retryableStatuses(): array
    {
        return [['PENDIENTE'], ['ERROR'], ['RECIBIDA'], ['EN PROCESO'], ['SIN_RESPUESTA']];
    }

    public function testUnknownStatusIsNotRetried(): void
    {
        $this->assertSame('permanent', InvoiceRetry::decide($this->row('LOQUESEA'), $this->at('2026-12-15 10:05:00'), $this->settings()));
    }

    public function testGivesUpAfterConfiguredHours(): void
    {
        $s = $this->settings();
        $row = $this->row('ERROR', ['attempts_invoice' => 30, 'last_attempt_invoice' => '2026-12-16 08:59:00']);
        $this->assertSame('due', InvoiceRetry::decide($row, $this->at('2026-12-16 10:00:00'), $s));
        $this->assertSame('expired', InvoiceRetry::decide($row, $this->at('2026-12-16 10:00:01'), $s));
        // a manual resend ignores the give-up window
        $this->assertSame('due', InvoiceRetry::decide($row, $this->at('2026-12-17 10:00:01'), $s, true));
    }

    public function testForceIgnoresBackoff(): void
    {
        $row = $this->row('PENDIENTE', ['attempts_invoice' => 5]);
        $this->assertSame('wait', InvoiceRetry::decide($row, $this->at('2026-12-15 10:05:00'), $this->settings()));
        $this->assertSame('due', InvoiceRetry::decide($row, $this->at('2026-12-15 10:05:00'), $this->settings(), true));
    }

    /* ---------- DEVUELTA classification ---------- */

    public function testDevueltaForInvalidContentIsPermanent(): void
    {
        $now = $this->at('2026-12-15 12:00:00');
        $s = $this->settings();
        $row = $this->row('DEVUELTA', ['last_error_invoice' => "39 FIRMA INVALIDA La firma es invalida"]);
        $this->assertSame('permanent', InvoiceRetry::decide($row, $now, $s));
        $row = $this->row('DEVUELTA', ['last_error_invoice' => "45 ERROR SECUENCIAL REGISTRADO"]);
        $this->assertSame('permanent', InvoiceRetry::decide($row, $now, $s));
    }

    public function testLegacyDevueltaWithoutErrorIsPermanent(): void
    {
        $this->assertSame('permanent', InvoiceRetry::decide($this->row('DEVUELTA'), $this->at('2026-12-15 12:00:00'), $this->settings()));
    }

    public function testDevueltaWithTransientReasonIsRetried(): void
    {
        $row = $this->row('DEVUELTA', ['last_error_invoice' => 'SIN_RESPUESTA']);
        $this->assertSame('due', InvoiceRetry::decide($row, $this->at('2026-12-15 12:00:00'), $this->settings()));
    }

    public function testClassifyMessages(): void
    {
        $this->assertSame('registered', InvoiceRetry::classifyMessages('DEVUELTA', ['43 CLAVE ACCESO REGISTRADA']));
        $this->assertSame('registered', InvoiceRetry::classifyMessages('DEVUELTA', ['43 CLAVE ACCESO REGISTRADA Error 43']));
        $this->assertSame('registered', InvoiceRetry::classifyMessages('DEVUELTA', ['70 CLAVE ACCESO EN PROCESAMIENTO']));
        $this->assertSame('transient', InvoiceRetry::classifyMessages('SIN_RESPUESTA', []));
        $this->assertSame('permanent', InvoiceRetry::classifyMessages('DEVUELTA', ['35 ARCHIVO NO CUMPLE ESTRUCTURA XML']));
        $this->assertSame('permanent', InvoiceRetry::classifyMessages('DEVUELTA', ['45 ERROR SECUENCIAL REGISTRADO']));
        $this->assertSame('permanent', InvoiceRetry::classifyMessages('DEVUELTA', []));
        // a mixed answer containing a hard rejection is never retried
        $this->assertSame('permanent', InvoiceRetry::classifyMessages('DEVUELTA', ['43 CLAVE ACCESO REGISTRADA', '39 FIRMA INVALIDA']));
    }

    /* ---------- send vs query ---------- */

    public function testModeQueryOnlyWhenAlreadyReceived(): void
    {
        $this->assertSame('authorize', InvoiceRetry::mode($this->row('RECIBIDA')));
        $this->assertSame('authorize', InvoiceRetry::mode($this->row('EN PROCESO')));
        $this->assertSame('authorize', InvoiceRetry::mode($this->row('SIN_RESPUESTA')));
        $this->assertSame('authorize', InvoiceRetry::mode($this->row('DEVUELTA', ['last_error_invoice' => '43 CLAVE ACCESO REGISTRADA'])));
        $this->assertSame('resend', InvoiceRetry::mode($this->row('PENDIENTE')));
        $this->assertSame('resend', InvoiceRetry::mode($this->row('ERROR')));
        $this->assertSame('resend', InvoiceRetry::mode($this->row('DEVUELTA', ['last_error_invoice' => 'SIN_RESPUESTA'])));
    }

    /* ---------- access key -> signed XML ---------- */

    public function testParseAccessKey(): void
    {
        $p = InvoiceRetry::parseAccessKey(self::KEY);
        $this->assertSame('12072026', $p['fecha']);
        $this->assertSame('01', $p['tipo']);
        $this->assertSame('0106316441001', $p['ruc']);
        $this->assertSame('1', $p['ambiente']);
        $this->assertSame('001', $p['estab']);
        $this->assertSame('001', $p['pto']);
        $this->assertSame('000000016', $p['secuencial']);
    }

    public function testParseAccessKeyRejectsMalformed(): void
    {
        $this->assertNull(InvoiceRetry::parseAccessKey('123'));
        $this->assertNull(InvoiceRetry::parseAccessKey(str_repeat('a', 49)));
        $this->assertNull(InvoiceRetry::parseAccessKey(self::KEY . '0'));
        $this->assertNull(InvoiceRetry::parseAccessKey(null));
    }

    public function testSignedXmlFilename(): void
    {
        $this->assertSame('firmado_001001000000016.xml', InvoiceRetry::signedXmlFilename(self::KEY));
        $this->assertNull(InvoiceRetry::signedXmlFilename('nope'));
    }

    /* ---------- alert and UI ---------- */

    public function testStuckInvoices(): void
    {
        $now = $this->at('2026-12-15 10:10:00');
        $this->assertTrue(InvoiceRetry::isStuck($this->row('PENDIENTE'), $now, 10));
        $this->assertFalse(InvoiceRetry::isStuck($this->row('PENDIENTE'), $now - 1, 10));
        $this->assertTrue(InvoiceRetry::isStuck($this->row('DEVUELTA'), $now, 10));
        $this->assertTrue(InvoiceRetry::isStuck($this->row('ERROR'), $now, 10));
        $this->assertFalse(InvoiceRetry::isStuck($this->row('AUTORIZADO'), $now, 10));
        $this->assertFalse(InvoiceRetry::isStuck($this->row('NO AUTORIZADO'), $now, 10));
    }

    public function testCanResend(): void
    {
        foreach (['PENDIENTE', 'ERROR', 'RECIBIDA', 'EN PROCESO', 'DEVUELTA', 'SIN_RESPUESTA'] as $s) {
            $this->assertTrue(InvoiceRetry::canResend($s), $s);
        }
        $this->assertFalse(InvoiceRetry::canResend('AUTORIZADO'));
        $this->assertFalse(InvoiceRetry::canResend('NO AUTORIZADO'));
        $this->assertFalse(InvoiceRetry::canResend(null));
    }

    public function testStuckListKeepsOnlyStuckRowsOldestFirst(): void
    {
        $now = $this->at('2026-12-15 10:30:00');
        $rows = [
            $this->row('PENDIENTE', ['id_invoice' => 3, 'queued_at_invoice' => '2026-12-15 10:25:00']),
            $this->row('ERROR', ['id_invoice' => 2, 'queued_at_invoice' => '2026-12-15 10:00:00']),
            $this->row('AUTORIZADO', ['id_invoice' => 1, 'queued_at_invoice' => '2026-12-15 09:00:00']),
            $this->row('NO AUTORIZADO', ['id_invoice' => 0, 'queued_at_invoice' => '2026-12-14 09:00:00']),
        ];
        $stuck = InvoiceRetry::stuck($rows, $now, 10);
        $this->assertSame([2], array_column($stuck, 'id_invoice'));
    }

    public function testLockedDecisionSkipsDocumentsThatBecameFinal(): void
    {
        // the row re-read after taking the lock decides, not the stale candidate
        $this->assertSame(['action' => 'done', 'mode' => 'resend'], InvoiceRetry::lockedDecision($this->row('AUTORIZADO')));
        $this->assertSame(['action' => 'rejected', 'mode' => 'resend'], InvoiceRetry::lockedDecision($this->row('NO AUTORIZADO')));
        $this->assertSame(['action' => 'missing', 'mode' => 'resend'], InvoiceRetry::lockedDecision(null));
    }

    public function testLockedDecisionRefreshesTheModeFromTheFreshRow(): void
    {
        $this->assertSame(['action' => 'go', 'mode' => 'resend'], InvoiceRetry::lockedDecision($this->row('PENDIENTE')));
        $this->assertSame(['action' => 'go', 'mode' => 'authorize'], InvoiceRetry::lockedDecision($this->row('RECIBIDA')));
    }

    public function testCandidateStatusesAreTheNonFinalOnes(): void
    {
        $statuses = InvoiceRetry::candidateStatuses();

        foreach (['PENDIENTE', 'ERROR', 'RECIBIDA', 'EN PROCESO', 'SIN_RESPUESTA', 'DEVUELTA'] as $s) {
            $this->assertContains($s, $statuses);
        }
        $this->assertNotContains('AUTORIZADO', $statuses);
        $this->assertNotContains('NO AUTORIZADO', $statuses);
    }


    /* ---------- creating state / eligibility before the limit ---------- */

    public function testADocumentStillBeingCreatedIsNeverProcessedNorResent(): void
    {
        $row = $this->row('CREANDO');

        $this->assertSame('creating', InvoiceRetry::decide($row, $this->at('2026-12-15 12:00:00'), $this->settings()));
        // not even a manual run may submit a note whose items and cash link are incomplete
        $this->assertSame('creating', InvoiceRetry::decide($row, $this->at('2026-12-15 12:00:00'), $this->settings(), true));
        $this->assertFalse(InvoiceRetry::canResend('CREANDO'));
        $this->assertSame('creating', InvoiceRetry::lockedDecision($row)['action']);
        $this->assertNotContains('CREANDO', InvoiceRetry::candidateStatuses());
    }

    public function testCandidateQueriesNeverUseAWholeStatusWindowForDevuelta(): void
    {
        $queries = InvoiceRetry::candidateQueries('01');

        // permanent DEVUELTA rows must not be able to fill the window and hide a transient one
        $this->assertNotContains('linkTo=status_invoice&equalTo=DEVUELTA', $queries);
        $this->assertContains('linkTo=status_invoice,last_error_invoice&equalTo=DEVUELTA,SIN_RESPUESTA', $queries);
        $this->assertContains('linkTo=last_error_invoice,status_invoice&search=' . rawurlencode('CLAVE ACCESO REGISTRADA') . ',DEVUELTA', $queries);
        $this->assertContains('linkTo=status_invoice&equalTo=PENDIENTE', $queries);
        $this->assertContains('linkTo=status_invoice&equalTo=' . rawurlencode('EN PROCESO'), $queries);
    }

    public function testCandidateQueriesUseTheCreditNoteColumns(): void
    {
        $queries = InvoiceRetry::candidateQueries('04');

        $this->assertContains('linkTo=status_credit_note,last_error_credit_note&equalTo=DEVUELTA,SIN_RESPUESTA', $queries);
        $this->assertContains('linkTo=status_credit_note&equalTo=ERROR', $queries);
    }

    public function testTransientDevueltaMarkersCoverEveryRetryableClassification(): void
    {
        foreach (InvoiceRetry::transientMarkers() as $marker) {
            $this->assertNotSame('permanent', InvoiceRetry::classifyStored($marker));
        }
    }

    public function testAuthorizedByTheSriButLocalStepFailedStaysAuthorizeCapable(): void
    {
        $fields = InvoiceRetry::localFailureFields('permission denied');
        $row = $this->row($fields['status_invoice'], ['last_error_invoice' => $fields['last_error_invoice']]);

        // retries only query the authorization (no signed XML needed) and are not final
        $this->assertSame('authorize', InvoiceRetry::mode($row));
        $this->assertSame('due', InvoiceRetry::decide($row, $this->at('2026-12-15 12:00:00'), $this->settings(), false));
        $this->assertStringContainsString('permission denied', $fields['last_error_invoice']);
    }

    public function testStoredAuthorizedMarkerIsRecognisedSoALaterQueryFailureCannotEraseIt(): void
    {
        $fields = InvoiceRetry::localFailureFields('disk full');

        $this->assertTrue(InvoiceRetry::isAuthorizedBySri($this->row($fields['status_invoice'], ['last_error_invoice' => $fields['last_error_invoice']])));
        $this->assertFalse(InvoiceRetry::isAuthorizedBySri($this->row('RECIBIDA', ['last_error_invoice' => ''])));
        $this->assertFalse(InvoiceRetry::isAuthorizedBySri($this->row('ERROR', ['last_error_invoice' => $fields['last_error_invoice']])));
        $this->assertFalse(InvoiceRetry::isAuthorizedBySri(null));
    }

    /* The wait for the email account has its own limit (MailSettings::MAX_WAITS):
       the age limit must not leave an authorized document open in the middle of it */
    public function testADocumentWaitingForItsEmailAccountDoesNotExpire(): void
    {
        $late = $this->at('2026-12-18 10:00:00');
        $wait = MailSettings::waitForLookup(new MailLookupException('sin respuesta'), '');
        $fields = InvoiceRetry::localFailureFields($wait->getMessage());
        $row = $this->row($fields['status_invoice'], ['last_error_invoice' => $fields['last_error_invoice']]);

        $this->assertSame('due', InvoiceRetry::decide($row, $late, $this->settings()));

        $other = InvoiceRetry::localFailureFields('disk full');
        $this->assertSame('expired', InvoiceRetry::decide($this->row('RECIBIDA', ['last_error_invoice' => $other['last_error_invoice']]), $late, $this->settings()));

        // Only once the SRI authorized it
        $this->assertSame('expired', InvoiceRetry::decide($this->row('ERROR', ['last_error_invoice' => $wait->getMessage()]), $late, $this->settings()));
    }
}
