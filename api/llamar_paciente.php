<?php
/**
 * POST /api/llamar_paciente.php
 * Acciones soportadas:
 *   - llamar   : llama un paciente por cita_id (desde Excel/agenda) o ingreso manual con hora_cita/numero
 *   - rellamar : incrementa version_llamado y actualiza llamado_en para re-anunciar (por id, cita_id o profesional_id)
 *   - atendido : marca el llamado como atendido y sincroniza citas_agenda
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
$accion = strtolower(trim((string) arr_get($data, 'accion', 'llamar')));
$accionesValidas = array('llamar', 'rellamar', 'atendido');

if (!in_array($accion, $accionesValidas, true)) {
    json_response(array(
        'ok'    => false,
        'error' => 'Acción no válida.',
    ), 400);
}

/**
 * Normaliza hora a HH:MM si es válida.
 */
function clean_hora_input($raw)
{
    $s = trim((string) $raw);
    if ($s === '') {
        return '';
    }
    if (preg_match('/^(\d{1,2}):(\d{2})(?::\d{2})?/', $s, $m)) {
        $h = (int) $m[1];
        $min = (int) $m[2];
        if ($h >= 0 && $h <= 23 && $min >= 0 && $min <= 59) {
            return sprintf('%02d:%02d', $h, $min);
        }
    }
    return str_sub_utf8($s, 0, 10);
}

/**
 * Normaliza la fila de llamado de profesional retornada por la API.
 */
function build_profesional_response($row)
{
    if (!is_array($row) || empty($row)) {
        return null;
    }
    $id = (int) $row['id'];
    $version = isset($row['version_llamado']) ? (int) $row['version_llamado'] : 1;
    $citaId = (isset($row['cita_id']) && $row['cita_id'] !== null) ? (int) $row['cita_id'] : 0;
    $horaCita = isset($row['hora_cita']) ? (string) $row['hora_cita'] : '';

    return array(
        'id'                 => $id,
        'profesional_id'     => (int) $row['profesional_id'],
        'cita_id'            => $citaId,
        'profesional_nombre' => (string) $row['profesional_nombre'],
        'especialidad_o_box' => (string) $row['especialidad_o_box'],
        'numero'             => (string) $row['numero'],
        'hora_cita'          => $horaCita,
        'paciente'           => (string) $row['paciente'],
        'estado'             => (string) $row['estado'],
        'llamado_en'         => (string) $row['llamado_en'],
        'version_llamado'    => $version,
        'event_key'          => 'P:' . $id . ':' . $version,
    );
}

try {
    $pdo = get_db();
    $targetId = 0;

    if ($accion === 'llamar') {
        $citaId = (int) arr_get($data, 'cita_id', 0);
        $profesionalId = (int) arr_get($data, 'profesional_id', 0);
        $numero = trim((string) arr_get($data, 'numero', ''));
        $horaCita = clean_hora_input(arr_get($data, 'hora_cita', ''));
        $paciente = trim((string) arr_get($data, 'paciente', ''));

        if ($citaId > 0) {
            $stmtCita = $pdo->prepare(
                'SELECT id, profesional_id, hora_cita, paciente FROM citas_agenda WHERE id = :id LIMIT 1'
            );
            $stmtCita->execute(array(':id' => $citaId));
            $citaRow = $stmtCita->fetch();
            if (!$citaRow) {
                json_response(array(
                    'ok'    => false,
                    'error' => 'La cita seleccionada no existe en la agenda.',
                ), 404);
            }
            $profesionalId = (int) $citaRow['profesional_id'];
            $horaCita = clean_hora_input($citaRow['hora_cita']);
            $paciente = trim((string) $citaRow['paciente']);
        }

        if ($profesionalId <= 0) {
            json_response(array(
                'ok'    => false,
                'error' => 'Seleccione un profesional o box.',
            ), 400);
        }
        if ($paciente === '') {
            json_response(array(
                'ok'    => false,
                'error' => 'Ingrese el nombre del paciente.',
            ), 400);
        }
        if ($horaCita === '' && $numero === '') {
            json_response(array(
                'ok'    => false,
                'error' => 'Ingrese la hora de cita o un número de turno.',
            ), 400);
        }

        $numero = str_sub_utf8($numero, 0, 20);
        $paciente = str_sub_utf8($paciente, 0, 150);

        // Validar que el profesional exista
        $stmtProf = $pdo->prepare('SELECT id FROM profesionales WHERE id = :id LIMIT 1');
        $stmtProf->execute(array(':id' => $profesionalId));
        if (!$stmtProf->fetch()) {
            json_response(array(
                'ok'    => false,
                'error' => 'El profesional seleccionado no existe.',
            ), 400);
        }

        $pdo->beginTransaction();

        // Pasar a atendido llamados previos activos del mismo box/profesional
        $stmtClosePrev = $pdo->prepare(
            "UPDATE llamados_profesionales
             SET estado = 'atendido'
             WHERE profesional_id = :pid AND estado = 'llamado'"
        );
        $stmtClosePrev->execute(array(':pid' => $profesionalId));

        if ($citaId > 0) {
            $stmtCloseCitaPrev = $pdo->prepare(
                "UPDATE citas_agenda
                 SET estado_llamado = 'atendido'
                 WHERE profesional_id = :pid AND estado_llamado = 'llamado' AND id <> :cid"
            );
            $stmtCloseCitaPrev->execute(array(
                ':pid' => $profesionalId,
                ':cid' => $citaId,
            ));
        }

        $stmtIns = $pdo->prepare(
            "INSERT INTO llamados_profesionales
                (profesional_id, cita_id, numero, hora_cita, paciente, estado, llamado_en, version_llamado)
             VALUES
                (:pid, :cid, :numero, :hora_cita, :paciente, 'llamado', NOW(), 1)"
        );
        $stmtIns->execute(array(
            ':pid'       => $profesionalId,
            ':cid'       => ($citaId > 0 ? $citaId : null),
            ':numero'    => $numero,
            ':hora_cita' => $horaCita,
            ':paciente'  => $paciente,
        ));
        $targetId = (int) $pdo->lastInsertId();

        if ($citaId > 0) {
            $stmtUpdCita = $pdo->prepare(
                "UPDATE citas_agenda
                 SET estado_llamado = 'llamado',
                     ultimo_llamado_id = :lid,
                     version_llamado = CASE WHEN version_llamado < 1 THEN 1 ELSE version_llamado + 1 END
                 WHERE id = :cid"
            );
            $stmtUpdCita->execute(array(
                ':lid' => $targetId,
                ':cid' => $citaId,
            ));
        }

        $pdo->commit();
    } elseif ($accion === 'rellamar') {
        $reqId = (int) arr_get($data, 'id', 0);
        $citaId = (int) arr_get($data, 'cita_id', 0);
        $profesionalId = (int) arr_get($data, 'profesional_id', 0);

        $pdo->beginTransaction();
        $found = null;

        if ($reqId > 0) {
            $stmtFind = $pdo->prepare(
                "SELECT id, profesional_id, cita_id FROM llamados_profesionales WHERE id = :id LIMIT 1 FOR UPDATE"
            );
            $stmtFind->execute(array(':id' => $reqId));
            $found = $stmtFind->fetch();
        } elseif ($citaId > 0) {
            $stmtCita = $pdo->prepare(
                "SELECT id, profesional_id, hora_cita, paciente, ultimo_llamado_id
                 FROM citas_agenda WHERE id = :cid LIMIT 1 FOR UPDATE"
            );
            $stmtCita->execute(array(':cid' => $citaId));
            $cRow = $stmtCita->fetch();
            if ($cRow && (int) $cRow['ultimo_llamado_id'] > 0) {
                $stmtFind = $pdo->prepare(
                    "SELECT id, profesional_id, cita_id FROM llamados_profesionales WHERE id = :id LIMIT 1 FOR UPDATE"
                );
                $stmtFind->execute(array(':id' => (int) $cRow['ultimo_llamado_id']));
                $found = $stmtFind->fetch();
            }
            if (!$found && $cRow) {
                // Si la cita aún no tenía llamado en historial, crearlo con version_llamado = 1
                $stmtClosePrev = $pdo->prepare(
                    "UPDATE llamados_profesionales SET estado = 'atendido' WHERE profesional_id = :pid AND estado = 'llamado'"
                );
                $stmtClosePrev->execute(array(':pid' => (int) $cRow['profesional_id']));

                $stmtIns = $pdo->prepare(
                    "INSERT INTO llamados_profesionales
                        (profesional_id, cita_id, numero, hora_cita, paciente, estado, llamado_en, version_llamado)
                     VALUES
                        (:pid, :cid, '', :hora_cita, :paciente, 'llamado', NOW(), 2)"
                );
                $stmtIns->execute(array(
                    ':pid'       => (int) $cRow['profesional_id'],
                    ':cid'       => (int) $cRow['id'],
                    ':hora_cita' => clean_hora_input($cRow['hora_cita']),
                    ':paciente'  => (string) $cRow['paciente'],
                ));
                $targetId = (int) $pdo->lastInsertId();

                $stmtUpdCita = $pdo->prepare(
                    "UPDATE citas_agenda
                     SET estado_llamado = 'llamado', ultimo_llamado_id = :lid, version_llamado = 2
                     WHERE id = :cid"
                );
                $stmtUpdCita->execute(array(':lid' => $targetId, ':cid' => (int) $cRow['id']));
                $pdo->commit();
            }
        } elseif ($profesionalId > 0) {
            $stmtFind = $pdo->prepare(
                "SELECT id, profesional_id, cita_id
                 FROM llamados_profesionales
                 WHERE profesional_id = :pid AND estado = 'llamado'
                 ORDER BY llamado_en DESC, id DESC
                 LIMIT 1
                 FOR UPDATE"
            );
            $stmtFind->execute(array(':pid' => $profesionalId));
            $found = $stmtFind->fetch();

            if (!$found) {
                $stmtFind = $pdo->prepare(
                    "SELECT id, profesional_id, cita_id
                     FROM llamados_profesionales
                     WHERE profesional_id = :pid
                     ORDER BY llamado_en DESC, id DESC
                     LIMIT 1
                     FOR UPDATE"
                );
                $stmtFind->execute(array(':pid' => $profesionalId));
                $found = $stmtFind->fetch();
            }
        } else {
            $stmtFind = $pdo->query(
                "SELECT id, profesional_id, cita_id
                 FROM llamados_profesionales
                 WHERE estado = 'llamado'
                 ORDER BY llamado_en DESC, id DESC
                 LIMIT 1
                 FOR UPDATE"
            );
            $found = $stmtFind->fetch();
        }

        if ($targetId === 0) {
            if (!$found) {
                $pdo->rollBack();
                json_response(array(
                    'ok'    => false,
                    'error' => 'No hay ningún llamado de paciente para re-llamar.',
                ), 404);
            }

            $targetId = (int) $found['id'];
            $foundProfId = (int) $found['profesional_id'];
            $foundCitaId = ($found['cita_id'] !== null) ? (int) $found['cita_id'] : 0;

            $stmtCloseOthers = $pdo->prepare(
                "UPDATE llamados_profesionales
                 SET estado = 'atendido'
                 WHERE profesional_id = :pid AND estado = 'llamado' AND id <> :id"
            );
            $stmtCloseOthers->execute(array(
                ':pid' => $foundProfId,
                ':id'  => $targetId,
            ));

            $stmtRecall = $pdo->prepare(
                "UPDATE llamados_profesionales
                 SET estado = 'llamado',
                     version_llamado = version_llamado + 1,
                     llamado_en = NOW()
                 WHERE id = :id"
            );
            $stmtRecall->execute(array(':id' => $targetId));

            if ($foundCitaId > 0) {
                $stmtUpdCita = $pdo->prepare(
                    "UPDATE citas_agenda
                     SET estado_llamado = 'llamado',
                         ultimo_llamado_id = :lid,
                         version_llamado = version_llamado + 1
                     WHERE id = :cid"
                );
                $stmtUpdCita->execute(array(':lid' => $targetId, ':cid' => $foundCitaId));
            }

            $pdo->commit();
        }
    } elseif ($accion === 'atendido') {
        $reqId = (int) arr_get($data, 'id', 0);
        $citaId = (int) arr_get($data, 'cita_id', 0);
        $profesionalId = (int) arr_get($data, 'profesional_id', 0);

        if ($citaId > 0) {
            $stmtFindCita = $pdo->prepare('SELECT ultimo_llamado_id FROM citas_agenda WHERE id = :cid LIMIT 1');
            $stmtFindCita->execute(array(':cid' => $citaId));
            $cRow = $stmtFindCita->fetch();
            if ($cRow && (int) $cRow['ultimo_llamado_id'] > 0) {
                $targetId = (int) $cRow['ultimo_llamado_id'];
                $stmtDone = $pdo->prepare("UPDATE llamados_profesionales SET estado = 'atendido' WHERE id = :id");
                $stmtDone->execute(array(':id' => $targetId));
            }
            $stmtCitaDone = $pdo->prepare("UPDATE citas_agenda SET estado_llamado = 'atendido' WHERE id = :cid");
            $stmtCitaDone->execute(array(':cid' => $citaId));
        } elseif ($reqId > 0) {
            $stmtGetCita = $pdo->prepare('SELECT cita_id FROM llamados_profesionales WHERE id = :id LIMIT 1');
            $stmtGetCita->execute(array(':id' => $reqId));
            $rowCita = $stmtGetCita->fetch();

            $stmtDone = $pdo->prepare("UPDATE llamados_profesionales SET estado = 'atendido' WHERE id = :id");
            $stmtDone->execute(array(':id' => $reqId));
            $targetId = $reqId;

            if ($rowCita && $rowCita['cita_id'] !== null && (int) $rowCita['cita_id'] > 0) {
                $stmtCitaDone = $pdo->prepare("UPDATE citas_agenda SET estado_llamado = 'atendido' WHERE id = :cid");
                $stmtCitaDone->execute(array(':cid' => (int) $rowCita['cita_id']));
            }
        } elseif ($profesionalId > 0) {
            $stmtFind = $pdo->prepare(
                "SELECT id, cita_id FROM llamados_profesionales
                 WHERE profesional_id = :pid AND estado = 'llamado'
                 ORDER BY llamado_en DESC, id DESC LIMIT 1"
            );
            $stmtFind->execute(array(':pid' => $profesionalId));
            $found = $stmtFind->fetch();
            if ($found) {
                $targetId = (int) $found['id'];
            }
            $stmtDone = $pdo->prepare(
                "UPDATE llamados_profesionales SET estado = 'atendido'
                 WHERE profesional_id = :pid AND estado = 'llamado'"
            );
            $stmtDone->execute(array(':pid' => $profesionalId));
            $stmtCitaDone = $pdo->prepare(
                "UPDATE citas_agenda SET estado_llamado = 'atendido'
                 WHERE profesional_id = :pid AND estado_llamado = 'llamado'"
            );
            $stmtCitaDone->execute(array(':pid' => $profesionalId));
        } else {
            json_response(array(
                'ok'    => false,
                'error' => 'Indique el llamado, cita o profesional a marcar como atendido.',
            ), 400);
        }
    }

    $llamado = null;
    if ($targetId > 0) {
        $stmtGet = $pdo->prepare(
            "SELECT lp.id, lp.profesional_id, lp.cita_id, lp.numero, lp.hora_cita,
                    lp.paciente, lp.estado, lp.llamado_en, lp.version_llamado,
                    p.nombre AS profesional_nombre, p.especialidad_o_box
             FROM llamados_profesionales lp
             INNER JOIN profesionales p ON p.id = lp.profesional_id
             WHERE lp.id = :id
             LIMIT 1"
        );
        $stmtGet->execute(array(':id' => $targetId));
        $row = $stmtGet->fetch();
        if ($row) {
            $llamado = build_profesional_response($row);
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
    error_log('[turnos][api/llamar_paciente] ' . $e->getMessage());
    json_response(array(
        'ok'    => false,
        'error' => 'Error interno al procesar el llamado de paciente.',
    ), 500);
}
