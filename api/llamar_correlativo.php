<?php
/**
 * POST /api/llamar_correlativo.php
 * Acciones soportadas:
 *   - siguiente     : marca actual como atendido y llama el siguiente en espera (o max+1)
 *   - rellamar      : incrementa version_llamado y actualiza timestamp del actual o de `id`
 *   - atendido      : marca el llamado indicado (o los actuales) como atendido
 *   - llamar_numero : llama manualmente un número específico
 * Compatible con PHP 5.6+.
 */

require_once dirname(__DIR__) . '/config/db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(array(
        'ok'    => false,
        'error' => 'Método no permitido. Use POST.',
    ), 405);
}

$data = read_request_data();
$accion = strtolower(trim((string) arr_get($data, 'accion', 'siguiente')));
$accionesValidas = array('siguiente', 'rellamar', 'atendido', 'llamar_numero');

if (!in_array($accion, $accionesValidas, true)) {
    json_response(array(
        'ok'    => false,
        'error' => 'Acción no válida.',
    ), 400);
}

/**
 * Normaliza la fila correlativa retornada por la API.
 */
function build_correlativo_response($row)
{
    if (!is_array($row) || empty($row)) {
        return null;
    }
    $id = (int) $row['id'];
    $version = isset($row['version_llamado']) ? (int) $row['version_llamado'] : 1;
    return array(
        'id'              => $id,
        'numero'          => (int) $row['numero'],
        'estado'          => (string) $row['estado'],
        'version_llamado' => $version,
        'actualizado_en'  => (string) $row['actualizado_en'],
        'event_key'       => 'C:' . $id . ':' . $version,
    );
}

try {
    $pdo = get_db();
    $targetId = 0;

    if ($accion === 'siguiente') {
        $pdo->beginTransaction();

        // Cerrar llamado(s) previo(s)
        $pdo->exec("UPDATE llamados_correlativos SET estado = 'atendido' WHERE estado = 'llamado'");

        // Buscar el siguiente número en espera
        $stmtNext = $pdo->query(
            "SELECT id, numero
             FROM llamados_correlativos
             WHERE estado = 'espera'
             ORDER BY numero ASC, id ASC
             LIMIT 1
             FOR UPDATE"
        );
        $nextRow = $stmtNext->fetch();

        if ($nextRow) {
            $targetId = (int) $nextRow['id'];
            $stmtUpd = $pdo->prepare(
                "UPDATE llamados_correlativos
                 SET estado = 'llamado', version_llamado = 1, actualizado_en = NOW()
                 WHERE id = :id"
            );
            $stmtUpd->execute(array(':id' => $targetId));
        } else {
            $stmtMax = $pdo->query(
                "SELECT COALESCE(MAX(numero), 0) AS max_num FROM llamados_correlativos FOR UPDATE"
            );
            $maxRow = $stmtMax->fetch();
            $siguienteNumero = ($maxRow ? (int) $maxRow['max_num'] : 0) + 1;

            $stmtIns = $pdo->prepare(
                "INSERT INTO llamados_correlativos (numero, estado, version_llamado, actualizado_en)
                 VALUES (:numero, 'llamado', 1, NOW())"
            );
            $stmtIns->execute(array(':numero' => $siguienteNumero));
            $targetId = (int) $pdo->lastInsertId();
        }

        $pdo->commit();
    } elseif ($accion === 'rellamar') {
        $reqId = (int) arr_get($data, 'id', 0);

        $pdo->beginTransaction();

        if ($reqId > 0) {
            $stmtFind = $pdo->prepare(
                "SELECT id FROM llamados_correlativos WHERE id = :id LIMIT 1 FOR UPDATE"
            );
            $stmtFind->execute(array(':id' => $reqId));
            $found = $stmtFind->fetch();
        } else {
            $stmtFind = $pdo->query(
                "SELECT id
                 FROM llamados_correlativos
                 WHERE estado = 'llamado'
                 ORDER BY actualizado_en DESC, id DESC
                 LIMIT 1
                 FOR UPDATE"
            );
            $found = $stmtFind->fetch();
            if (!$found) {
                $stmtFind = $pdo->query(
                    "SELECT id
                     FROM llamados_correlativos
                     ORDER BY actualizado_en DESC, id DESC
                     LIMIT 1
                     FOR UPDATE"
                );
                $found = $stmtFind->fetch();
            }
        }

        if (!$found) {
            $pdo->rollBack();
            json_response(array(
                'ok'    => false,
                'error' => 'No hay ningún número correlativo para re-llamar.',
            ), 404);
        }

        $targetId = (int) $found['id'];

        // Si había otro número marcado como llamado, pasarlo a atendido
        $stmtCloseOthers = $pdo->prepare(
            "UPDATE llamados_correlativos SET estado = 'atendido' WHERE estado = 'llamado' AND id <> :id"
        );
        $stmtCloseOthers->execute(array(':id' => $targetId));

        $stmtRecall = $pdo->prepare(
            "UPDATE llamados_correlativos
             SET estado = 'llamado',
                 version_llamado = version_llamado + 1,
                 actualizado_en = NOW()
             WHERE id = :id"
        );
        $stmtRecall->execute(array(':id' => $targetId));

        $pdo->commit();
    } elseif ($accion === 'atendido') {
        $reqId = (int) arr_get($data, 'id', 0);

        if ($reqId > 0) {
            $stmtDone = $pdo->prepare(
                "UPDATE llamados_correlativos SET estado = 'atendido', actualizado_en = NOW() WHERE id = :id"
            );
            $stmtDone->execute(array(':id' => $reqId));
            $targetId = $reqId;
        } else {
            $stmtLast = $pdo->query(
                "SELECT id FROM llamados_correlativos WHERE estado = 'llamado' ORDER BY actualizado_en DESC, id DESC LIMIT 1"
            );
            $last = $stmtLast->fetch();
            if ($last) {
                $targetId = (int) $last['id'];
            }
            $pdo->exec("UPDATE llamados_correlativos SET estado = 'atendido', actualizado_en = NOW() WHERE estado = 'llamado'");
        }
    } elseif ($accion === 'llamar_numero') {
        $numRaw = trim((string) arr_get($data, 'numero', ''));
        if ($numRaw === '' || !ctype_digit($numRaw)) {
            json_response(array(
                'ok'    => false,
                'error' => 'Ingrese un número entero válido (1 a 99999).',
            ), 400);
        }
        $numero = (int) $numRaw;
        if ($numero < 1 || $numero > 99999) {
            json_response(array(
                'ok'    => false,
                'error' => 'El número debe estar entre 1 y 99999.',
            ), 400);
        }

        $pdo->beginTransaction();
        $pdo->exec("UPDATE llamados_correlativos SET estado = 'atendido' WHERE estado = 'llamado'");
        $stmtIns = $pdo->prepare(
            "INSERT INTO llamados_correlativos (numero, estado, version_llamado, actualizado_en)
             VALUES (:numero, 'llamado', 1, NOW())"
        );
        $stmtIns->execute(array(':numero' => $numero));
        $targetId = (int) $pdo->lastInsertId();
        $pdo->commit();
    }

    $llamado = null;
    if ($targetId > 0) {
        $stmtGet = $pdo->prepare(
            "SELECT id, numero, estado, version_llamado, actualizado_en
             FROM llamados_correlativos
             WHERE id = :id
             LIMIT 1"
        );
        $stmtGet->execute(array(':id' => $targetId));
        $row = $stmtGet->fetch();
        if ($row) {
            $llamado = build_correlativo_response($row);
        }
    }

    json_response(array(
        'ok'      => true,
        'accion'  => $accion,
        'llamado' => $llamado,
    ), 200);
} catch (Exception $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('[turnos][api/llamar_correlativo] ' . $e->getMessage());
    json_response(array(
        'ok'    => false,
        'error' => 'Error interno al procesar el llamado correlativo.',
    ), 500);
}
