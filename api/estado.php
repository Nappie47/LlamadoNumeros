<?php
/**
 * GET /api/estado.php
 * Devuelve el estado actual de llamados correlativos y de profesionales/box,
 * incluyendo hora_cita y cita_id para la pantalla de TV y anuncios de voz.
 * Compatible con PHP 5.6+.
 */

require_once dirname(__DIR__) . '/config/db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET' && $_SERVER['REQUEST_METHOD'] !== 'HEAD') {
    json_response(array(
        'ok'    => false,
        'error' => 'Método no permitido. Use GET.',
    ), 405);
}

/**
 * Formatea una fila de llamados_correlativos para salida JSON.
 */
function format_correlativo_row($row)
{
    if (!is_array($row) || empty($row)) {
        return null;
    }
    $id = (int) $row['id'];
    $version = isset($row['version_llamado']) ? (int) $row['version_llamado'] : 1;
    $ts = isset($row['actualizado_en']) ? (string) $row['actualizado_en'] : '';

    return array(
        'id'              => $id,
        'numero'          => (int) $row['numero'],
        'estado'          => (string) $row['estado'],
        'version_llamado' => $version,
        'actualizado_en'  => $ts,
        'event_key'       => 'C:' . $id . ':' . $version,
    );
}

/**
 * Formatea una fila de llamados_profesionales JOIN profesionales para salida JSON.
 */
function format_profesional_row($row)
{
    if (!is_array($row) || empty($row)) {
        return null;
    }
    $id = (int) $row['id'];
    $version = isset($row['version_llamado']) ? (int) $row['version_llamado'] : 1;
    $ts = isset($row['llamado_en']) ? (string) $row['llamado_en'] : '';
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
        'llamado_en'         => $ts,
        'version_llamado'    => $version,
        'event_key'          => 'P:' . $id . ':' . $version,
    );
}

try {
    $pdo = get_db();

    // --- 1. Lado izquierdo: números correlativos ---
    $stmtCorrActual = $pdo->query(
        "SELECT id, numero, estado, version_llamado, actualizado_en
         FROM llamados_correlativos
         WHERE estado = 'llamado'
         ORDER BY actualizado_en DESC, id DESC
         LIMIT 1"
    );
    $corrActualRow = $stmtCorrActual->fetch();
    $corrActual = $corrActualRow ? format_correlativo_row($corrActualRow) : null;

    if ($corrActual !== null) {
        $stmtCorrUltimos = $pdo->prepare(
            "SELECT id, numero, estado, version_llamado, actualizado_en
             FROM llamados_correlativos
             WHERE estado IN ('llamado', 'atendido') AND id <> :id
             ORDER BY actualizado_en DESC, id DESC
             LIMIT 5"
        );
        $stmtCorrUltimos->execute(array(':id' => $corrActual['id']));
    } else {
        $stmtCorrUltimos = $pdo->query(
            "SELECT id, numero, estado, version_llamado, actualizado_en
             FROM llamados_correlativos
             WHERE estado IN ('llamado', 'atendido')
             ORDER BY actualizado_en DESC, id DESC
             LIMIT 5"
        );
    }

    $corrUltimos = array();
    while ($row = $stmtCorrUltimos->fetch()) {
        $corrUltimos[] = format_correlativo_row($row);
    }

    $stmtEspera = $pdo->query(
        "SELECT COUNT(*) AS total FROM llamados_correlativos WHERE estado = 'espera'"
    );
    $esperaRow = $stmtEspera->fetch();
    $enEspera = $esperaRow ? (int) $esperaRow['total'] : 0;

    // --- 2. Lado derecho: llamados con profesional / box ---
    $stmtProfActual = $pdo->query(
        "SELECT lp.id, lp.profesional_id, lp.cita_id, lp.numero, lp.hora_cita,
                lp.paciente, lp.estado, lp.llamado_en, lp.version_llamado,
                p.nombre AS profesional_nombre, p.especialidad_o_box
         FROM llamados_profesionales lp
         INNER JOIN profesionales p ON p.id = lp.profesional_id
         WHERE lp.estado = 'llamado'
         ORDER BY lp.llamado_en DESC, lp.id DESC
         LIMIT 1"
    );
    $profActualRow = $stmtProfActual->fetch();
    $profActual = $profActualRow ? format_profesional_row($profActualRow) : null;

    if ($profActual !== null) {
        $stmtProfUltimos = $pdo->prepare(
            "SELECT lp.id, lp.profesional_id, lp.cita_id, lp.numero, lp.hora_cita,
                    lp.paciente, lp.estado, lp.llamado_en, lp.version_llamado,
                    p.nombre AS profesional_nombre, p.especialidad_o_box
             FROM llamados_profesionales lp
             INNER JOIN profesionales p ON p.id = lp.profesional_id
             WHERE lp.estado IN ('llamado', 'atendido') AND lp.id <> :id
             ORDER BY lp.llamado_en DESC, lp.id DESC
             LIMIT 5"
        );
        $stmtProfUltimos->execute(array(':id' => $profActual['id']));
    } else {
        $stmtProfUltimos = $pdo->query(
            "SELECT lp.id, lp.profesional_id, lp.cita_id, lp.numero, lp.hora_cita,
                    lp.paciente, lp.estado, lp.llamado_en, lp.version_llamado,
                    p.nombre AS profesional_nombre, p.especialidad_o_box
             FROM llamados_profesionales lp
             INNER JOIN profesionales p ON p.id = lp.profesional_id
             WHERE lp.estado IN ('llamado', 'atendido')
             ORDER BY lp.llamado_en DESC, lp.id DESC
             LIMIT 5"
        );
    }

    $profUltimos = array();
    while ($row = $stmtProfUltimos->fetch()) {
        $profUltimos[] = format_profesional_row($row);
    }

    // Activos en orden cronológico ascendente (para no perder ningún anuncio si 2 boxes llaman casi juntos)
    $stmtActivosBox = $pdo->query(
        "SELECT lp.id, lp.profesional_id, lp.cita_id, lp.numero, lp.hora_cita,
                lp.paciente, lp.estado, lp.llamado_en, lp.version_llamado,
                p.nombre AS profesional_nombre, p.especialidad_o_box
         FROM llamados_profesionales lp
         INNER JOIN profesionales p ON p.id = lp.profesional_id
         WHERE lp.estado = 'llamado'
         ORDER BY lp.llamado_en ASC, lp.id ASC"
    );
    $activosBox = array();
    while ($row = $stmtActivosBox->fetch()) {
        $activosBox[] = format_profesional_row($row);
    }

    // --- 3. Identificador y timestamp del último evento ---
    $eventParts = array(
        $corrActual !== null ? $corrActual['event_key'] : 'C:0:0',
        $profActual !== null ? $profActual['event_key'] : 'P:0:0',
    );
    $ultimoEventoId = implode('|', $eventParts);

    $ultimoEventoTs = '';
    if ($corrActual !== null && $corrActual['actualizado_en'] !== '') {
        $ultimoEventoTs = $corrActual['actualizado_en'];
    }
    if ($profActual !== null && $profActual['llamado_en'] !== '') {
        if ($ultimoEventoTs === '' || strcmp($profActual['llamado_en'], $ultimoEventoTs) > 0) {
            $ultimoEventoTs = $profActual['llamado_en'];
        }
    }

    json_response(array(
        'ok'               => true,
        'server_time'      => date('Y-m-d H:i:s'),
        'ultimo_evento_id' => $ultimoEventoId,
        'ultimo_evento_ts' => $ultimoEventoTs,
        'correlativo'      => array(
            'actual'    => $corrActual,
            'ultimos'   => $corrUltimos,
            'en_espera' => $enEspera,
        ),
        'profesionales'    => array(
            'actual'      => $profActual,
            'ultimos'     => $profUltimos,
            'activos_box' => $activosBox,
        ),
    ), 200);
} catch (Exception $e) {
    error_log('[turnos][api/estado] ' . $e->getMessage());
    json_response(array(
        'ok'    => false,
        'error' => 'No se pudo consultar el estado de los llamados. Verifique MySQL y database.sql.',
    ), 500);
}
