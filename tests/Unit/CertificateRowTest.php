<?php

use PHPUnit\Framework\TestCase;

/* Several offices may share a RUC: the .p12 file and its password must come from the same row. */
class CertificateRowTest extends TestCase
{
    private function rows(): array
    {
        return [
            (object)['id_information' => 1, 'certification_information' => 'a.p12'],
            (object)['id_information' => 2, 'certification_information' => 'b.p12'],
        ];
    }

    private function secret(int $id): object
    {
        return (object)['status' => 200, 'results' => [(object)['id_information' => $id, 'password_certification_information' => 'pass-' . $id]]];
    }

    public function testFileAndPasswordComeFromTheSameRow(): void
    {
        $row = xmlController::filaDelCertificado($this->rows(), $this->secret(2));

        $this->assertSame('b.p12', $row->certification_information);
        $this->assertSame('pass-2', $row->password_certification_information);
    }

    public function testWithoutAMatchingSecretNoPasswordIsAttached(): void
    {
        $denied = (object)['status' => 404, 'results' => 'Not Found'];

        foreach ([null, $denied, $this->secret(99)] as $secret) {
            $row = xmlController::filaDelCertificado($this->rows(), $secret);

            $this->assertSame('a.p12', $row->certification_information);
            $this->assertObjectNotHasProperty('password_certification_information', $row);
        }
    }
}
