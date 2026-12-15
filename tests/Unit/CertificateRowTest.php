<?php

use PHPUnit\Framework\TestCase;

/* The .p12 file and its password come from one API row: the office that issues the document. */
class CertificateRowTest extends TestCase
{
    private function response(array $row): object
    {
        return (object)['status' => 200, 'results' => [(object)$row]];
    }

    public function testReturnsTheRowOfTheIssuingOffice(): void
    {
        $row = ['id_information' => 2, 'id_office_information' => 3, 'certification_information' => 'b.p12', 'password_certification_information' => 'x'];

        $this->assertSame('b.p12', xmlController::certificadoDeSucursal($this->response($row), 3)->certification_information);
        $this->assertNull(xmlController::certificadoDeSucursal($this->response($row), 1));
    }

    public function testRefusesAnythingElse(): void
    {
        $denied = (object)['status' => 404, 'results' => 'Not Found'];

        foreach ([null, $denied, $this->response(['id_information' => 2])] as $response) {
            $this->assertNull(xmlController::certificadoDeSucursal($response, 3));
        }
    }

    public function testFindsTheCertificateUnderAnotherColumnName(): void
    {
        $find = new ReflectionMethod(xmlController::class, 'detectarValorCertificado');
        $find->setAccessible(true);

        $this->assertSame('b.p12', $find->invoke(new xmlController(), (object)['logo_information' => 'a.png', 'certificationp12_information' => 'b.p12']));
    }
}
