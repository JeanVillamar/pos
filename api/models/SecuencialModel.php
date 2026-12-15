<?php

require_once "connection.php";
class SecuencialModel
{

    /*=============================================
    Each SRI document type has its own counter per establishment/emission
    point: '01' invoices (default, the historical behaviour), '04' credit notes.
    =============================================*/
    public function obtenerProximoNumero($oficina, $caja, $id_office, $docType = '01')
    {

        $link = null;

        try {
            if (!in_array($docType, ['01', '04'], true)) {
                return false;
            }

            $link = Connection::connect();
            $link->beginTransaction();

            // Agregamos la condición del filtro id_office
            $sql = "SELECT * FROM secuencials 
                    WHERE oficina_secuencial = :oficina 
                    AND caja_secuencial = :caja 
                    AND office_secuencial = :id_office 
                    AND doc_type_secuencial = :doc_type
                    FOR UPDATE";
            $stmt = $link->prepare($sql);
            $stmt->bindParam(":oficina", $oficina, PDO::PARAM_INT);
            $stmt->bindParam(":caja", $caja, PDO::PARAM_INT);
            $stmt->bindParam(":id_office", $id_office, PDO::PARAM_INT);
            $stmt->bindParam(":doc_type", $docType, PDO::PARAM_STR);
            $stmt->execute();
            $result = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$result) {
                // No existe, creamos el registro con secuencial 1
                $sqlInsert = "INSERT INTO secuencials 
                              (oficina_secuencial, caja_secuencial, office_secuencial, doc_type_secuencial, ultimo_numero_secuencial) 
                              VALUES (:oficina, :caja, :id_office, :doc_type, 1)";
                $stmtInsert = $link->prepare($sqlInsert);
                $stmtInsert->bindParam(":oficina", $oficina, PDO::PARAM_INT);
                $stmtInsert->bindParam(":caja", $caja, PDO::PARAM_INT);
                $stmtInsert->bindParam(":id_office", $id_office, PDO::PARAM_INT);
                $stmtInsert->bindParam(":doc_type", $docType, PDO::PARAM_STR);
                $stmtInsert->execute();
                $nuevoSecuencial = 1;
            } else {
                // Existe, incrementamos el secuencial
                $nuevoSecuencial = $result["ultimo_numero_secuencial"] + 1;
                $sqlUpdate = "UPDATE secuencials 
                              SET ultimo_numero_secuencial = :num 
                              WHERE id_secuencial = :id";
                $stmtUpdate = $link->prepare($sqlUpdate);
                $stmtUpdate->bindParam(":num", $nuevoSecuencial, PDO::PARAM_INT);
                $stmtUpdate->bindParam(":id", $result["id_secuencial"], PDO::PARAM_INT);
                $stmtUpdate->execute();
            }

            $link->commit();
            return $nuevoSecuencial;
        } catch (Exception $e) {
            if ($link !== null && $link->inTransaction()) {
                $link->rollBack();
            }
            return false;
        }
    }
}
