<?php
/**
 * GET / POST /api/citas.php
 *   - GET : lista las citas de citas_agenda (filtros opcionales: profesional_id, q) y profesionales
 *   - POST:
 *       * accion = 'limpiar'        : vacía la tabla citas_agenda
 *       * accion = 'actualizar_box' : actualiza especialidad_o_box de un profesional
 * 100% compatible con PHP 5.6+.
 */

require_once dirname(__DIR__) . '/config/db.php';

try {
    $pdo = get_db();

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $data = read_request_data();
        $accion = strtolower(trim((string) arr_get($data, 'accion', '')));

        if ($accion === 'limpiar') {
            $pdo->exec('DELETE FROM citas_agenda');
            json_response(array(
                'ok'      => true,
                'mensaje' => 'Agenda de citas limpiada correctamente.',
            ), 200);
        } elseif ($accion === 'actualizar_box') {
            $profId = (int) arr_get($data, 'profesional_id', 0);
            $box = trim((string) arr_get($data, 'especialidad_o_box', ''));
            if ($profId <= 0 || $box === '') {
                json_response(array(
                    'ok'    => false,
                    'error' => 'Seleccione un profesional e ingrese el nombre del box o agenda.',
                ), 400);
            }
            $stmtUpd = $pdo->prepare(
                'UPDATE profesionales SET especialidad_o_box = :box WHERE id = :id'
            );
            $stmtUpd->execute(array(
                ':box' => str_sub_utf8($box, 0, 120),
                ':id'  => $profId,
            ));
            json_response(array(
                'ok'                 => true,
                'profesional_id'     => $profId,
                'especialidad_o_box' => str_sub_utf8($box, 0, 120),
            ), 200);
        } else {
            json_response(array(
                'ok'    => false,
                'error' => 'Acción no válida.',
            ), 400);
        }
    }

    if ($_SERVER['REQUEST_METHOD'] !== 'GET' && $_SERVER['REQUEST_METHOD'] !== 'HEAD') {
        json_response(array(
            'ok'    => false,
            'error' => 'Método no permitido.',
        ), 405);
    }

    $profFilter = isset($_GET['profesional_id']) ? (int) $_GET['profesional_id'] : 0;
    $q = isset($_GET['q']) ? trim((string) $_GET['q']) : '';

    $where = array();
    $params = array();

    if ($profFilter > 0) {
        $where[] = 'c.profesional_id = :pid';
        $params[':pid'] = $profFilter;
    }
    if ($q !== '') {
        $where[] = '(c.paciente LIKE :q1 OR c.rut LIKE :q2 OR c.hora_cita LIKE :q3 OR c.tipo_atencion LIKE :q4 OR p.nombre LIKE :q5 OR p.especialidad_o_box LIKE :q6)';
        $like = '%' . $q . '%';
        $params[':q1'] = $like;
        $params[':q2'] = $like;
        $params[':q3'] = $like;
        $params[':q4'] = $like;
        $params[':q5'] = $like;
        $params[':q6'] = $like;
    }

    $sql = "SELECT c.id, c.id_atencion, c.profesional_id, c.fecha_cita, c.hora_cita,
                   c.rut, c.paciente, c.agenda, c.tipo_atencion,
                   c.estado_llamado, c.ultimo_llamado_id, c.version_llamado,
                   p.nombre AS profesional_nombre, p.especialidad_o_box
            FROM citas_agenda c
            INNER JOIN profesionales p ON p.id = c.profesional_id";

    if (!empty($where)) {
        $sql .= ' WHERE ' . implode(' AND ', $where);
    }
    $sql .= ' ORDER BY c.hora_cita ASC, p.nombre ASC, c.id ASC';

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    $citas = array();
    while ($row = $stmt->fetch()) {
        $citas[] = array(
            'id'                 => (int) $row['id'],
            'id_atencion'        => $row['id_atencion'] !== null ? (string) $row['id_atencion'] : '',
            'profesional_id'     => (int) $row['profesional_id'],
            'profesional_nombre' => (string) $row['profesional_nombre'],
            'especialidad_o_box' => (string) $row['especialidad_o_box'],
            'fecha_cita'         => (string) $row['fecha_cita'],
            'hora_cita'          => (string) $row['hora_cita'],
            'rut'                => (string) $row['rut'],
            'paciente'           => (string) $row['paciente'],
            'agenda'             => (string) $row['agenda'],
            'tipo_atencion'      => (string) $row['tipo_atencion'],
            'estado_llamado'     => (string) $row['estado_llamado'],
            'ultimo_llamado_id'  => $row['ultimo_llamado_id'] !== null ? (int) $row['ultimo_llamado_id'] : 0,
            'version_llamado'    => (int) $row['version_llamado'],
        );
    }

    $stmtProfs = $pdo->query(
        'SELECT p.id, p.nombre, p.especialidad_o_box,
                COUNT(c.id) AS total_citas
         FROM profesionales p
         LEFT JOIN citas_agenda c ON c.profesional_id = p.id
         GROUP BY p.id, p.nombre, p.especialidad_o_box
         ORDER BY total_citas DESC, p.nombre ASC, p.id ASC'
    );
    $profesionales = array();
    while ($p = $stmtProfs->fetch()) {
        $profesionales[] = array(
            'id'                 => (int) $p['id'],
            'nombre'             => (string) $p['nombre'],
            'especialidad_o_box' => (string) $p['especialidad_o_box'],
            'total_citas'        => (int) $p['total_citas'],
        );
    }

    json_response(array(
        'ok'            => true,
        'total'         => count($citas),
        'citas'         => $citas,
        'profesionales' => $profesionales,
    ), 200);
} catch (Exception $e) {
    error_log('[turnos][api/citas] ' . $e->getMessage());
    json_response(array(
        'ok'    => false,
        'error' => 'Error al consultar o actualizar la agenda de citas.',
    ), 500);
}
