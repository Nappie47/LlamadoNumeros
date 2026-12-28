<?php
/**
 * POST /api/importar_citas.php
 * Recibe uno o varios archivos (.xlsx, .xls HTML o .csv) en formato RAYEN
 * ESTADO CITACIONES, registra profesionales/agendas automáticamente y carga
 * las citas en la tabla citas_agenda.
 * 100% compatible con PHP 5.6+.
 */

require_once dirname(__DIR__) . '/config/db.php';
require_once dirname(__DIR__) . '/config/excel_parser.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(array(
        'ok'    => false,
        'error' => 'Método no permitido. Use POST.',
    ), 405);
}

/**
 * Normaliza la estructura de $_FILES['archivos'] para manejar carga simple o múltiple.
 */
function normalize_uploaded_files()
{
    $out = array();
    $field = null;

    if (isset($_FILES['archivos'])) {
        $field = $_FILES['archivos'];
    } elseif (isset($_FILES['archivo'])) {
        $field = $_FILES['archivo'];
    } else {
        return $out;
    }

    if (is_array($field['name'])) {
        $count = count($field['name']);
        for ($i = 0; $i < $count; $i++) {
            $out[] = array(
                'name'     => (string) $field['name'][$i],
                'tmp_name' => (string) $field['tmp_name'][$i],
                'error'    => (int) $field['error'][$i],
                'size'     => (int) $field['size'][$i],
            );
        }
    } else {
        $out[] = array(
            'name'     => (string) $field['name'],
            'tmp_name' => (string) $field['tmp_name'],
            'error'    => (int) $field['error'],
            'size'     => (int) $field['size'],
        );
    }

    return $out;
}

/**
 * Busca o crea un profesional según nombre y agenda (box).
 */
function find_or_create_profesional($pdo, $nombre, $agenda, &$cache, &$creados)
{
    $nomClean = trim((string) $nombre);
    $agClean = trim((string) $agenda);
    if ($nomClean === '') {
        $nomClean = 'Profesional sin asignar';
    }
    if ($agClean === '') {
        $agClean = 'Box de atención';
    }

    $nomKey = function_exists('mb_strtolower') ? mb_strtolower($nomClean, 'UTF-8') : strtolower($nomClean);
    $agKey = function_exists('mb_strtolower') ? mb_strtolower($agClean, 'UTF-8') : strtolower($agClean);
    $cacheKey = $nomKey . '|' . $agKey;

    if (isset($cache[$cacheKey])) {
        return (int) $cache[$cacheKey];
    }

    // Buscar por coincidencia de nombre (si el usuario ya editó el box agregándole "Box 4 · ...")
    $stmtExact = $pdo->prepare(
        'SELECT id FROM profesionales WHERE LOWER(nombre) = LOWER(:nombre) LIMIT 1'
    );
    $stmtExact->execute(array(':nombre' => $nomClean));
    $row = $stmtExact->fetch();

    if ($row) {
        $pid = (int) $row['id'];
        $cache[$cacheKey] = $pid;
        return $pid;
    }

    $stmtIns = $pdo->prepare(
        'INSERT INTO profesionales (nombre, especialidad_o_box) VALUES (:nombre, :box)'
    );
    $stmtIns->execute(array(
        ':nombre' => str_sub_utf8($nomClean, 0, 120),
        ':box'    => str_sub_utf8($agClean, 0, 120),
    ));
    $pid = (int) $pdo->lastInsertId();
    $cache[$cacheKey] = $pid;
    $creados++;
    return $pid;
}

$uploads = normalize_uploaded_files();
if (empty($uploads)) {
    json_response(array(
        'ok'    => false,
        'error' => 'Seleccione al menos un archivo Excel (.xlsx, .xls) o CSV para cargar.',
    ), 400);
}

$reemplazar = (isset($_POST['reemplazar']) && (string) $_POST['reemplazar'] === '1');

try {
    $pdo = get_db();

    $archivosProcesados = 0;
    $citasCargadas = 0;
    $citasActualizadas = 0;
    $profesionalesNuevos = 0;
    $erroresArchivos = array();
    $profCache = array();

    $allParsed = array();

    foreach ($uploads as $file) {
        if ($file['error'] === UPLOAD_ERR_NO_FILE) {
            continue;
        }
        if ($file['error'] !== UPLOAD_ERR_OK) {
            $erroresArchivos[] = 'Error al subir "' . $file['name'] . '" (código ' . $file['error'] . ').';
            continue;
        }
        if ($file['size'] <= 0 || !is_uploaded_file($file['tmp_name'])) {
            $erroresArchivos[] = 'Archivo inválido o vacío: "' . $file['name'] . '".';
            continue;
        }

        try {
            $parsed = parse_citaciones_file($file['tmp_name'], $file['name']);
            foreach ($parsed as $item) {
                $allParsed[] = $item;
            }
            $archivosProcesados++;
        } catch (Exception $ex) {
            $erroresArchivos[] = $ex->getMessage();
        }
    }

    if ($archivosProcesados === 0 || empty($allParsed)) {
        $msg = !empty($erroresArchivos)
            ? implode(' ', $erroresArchivos)
            : 'No se encontraron citas válidas en los archivos enviados.';
        json_response(array(
            'ok'    => false,
            'error' => $msg,
        ), 400);
    }

    $pdo->beginTransaction();

    if ($reemplazar) {
        $pdo->exec('DELETE FROM citas_agenda');
    }

    $stmtFindByAtencion = $pdo->prepare(
        'SELECT id FROM citas_agenda WHERE id_atencion = :id_at LIMIT 1'
    );
    $stmtUpd = $pdo->prepare(
        'UPDATE citas_agenda
         SET profesional_id = :pid,
             fecha_cita = :fecha,
             hora_cita = :hora,
             rut = :rut,
             paciente = :paciente,
             agenda = :agenda,
             tipo_atencion = :tipo,
             cargado_en = NOW()
         WHERE id = :id'
    );
    $stmtIns = $pdo->prepare(
        'INSERT INTO citas_agenda
            (id_atencion, profesional_id, fecha_cita, hora_cita, rut, paciente, agenda, tipo_atencion, estado_llamado, version_llamado, cargado_en)
         VALUES
            (:id_at, :pid, :fecha, :hora, :rut, :paciente, :agenda, :tipo, \'pendiente\', 0, NOW())'
    );

    foreach ($allParsed as $c) {
        $pid = find_or_create_profesional($pdo, $c['profesional'], $c['agenda'], $profCache, $profesionalesNuevos);
        $idAtencion = ($c['id_atencion'] !== '') ? $c['id_atencion'] : null;

        $existingId = 0;
        if ($idAtencion !== null) {
            $stmtFindByAtencion->execute(array(':id_at' => $idAtencion));
            $exRow = $stmtFindByAtencion->fetch();
            if ($exRow) {
                $existingId = (int) $exRow['id'];
            }
        }

        if ($existingId > 0) {
            $stmtUpd->execute(array(
                ':pid'      => $pid,
                ':fecha'    => $c['fecha_cita'],
                ':hora'     => $c['hora_cita'],
                ':rut'      => $c['rut'],
                ':paciente' => $c['paciente'],
                ':agenda'   => $c['agenda'],
                ':tipo'     => $c['tipo_atencion'],
                ':id'       => $existingId,
            ));
            $citasActualizadas++;
        } else {
            $stmtIns->execute(array(
                ':id_at'    => $idAtencion,
                ':pid'      => $pid,
                ':fecha'    => $c['fecha_cita'],
                ':hora'     => $c['hora_cita'],
                ':rut'      => $c['rut'],
                ':paciente' => $c['paciente'],
                ':agenda'   => $c['agenda'],
                ':tipo'     => $c['tipo_atencion'],
            ));
            $citasCargadas++;
        }
    }

    $pdo->commit();

    $stmtProfs = $pdo->query('SELECT id, nombre, especialidad_o_box FROM profesionales ORDER BY nombre ASC, id ASC');
    $profesionales = array();
    while ($p = $stmtProfs->fetch()) {
        $profesionales[] = array(
            'id'                 => (int) $p['id'],
            'nombre'             => (string) $p['nombre'],
            'especialidad_o_box' => (string) $p['especialidad_o_box'],
        );
    }

    json_response(array(
        'ok'                   => true,
        'archivos_procesados'  => $archivosProcesados,
        'citas_cargadas'       => $citasCargadas,
        'citas_actualizadas'   => $citasActualizadas,
        'profesionales_nuevos' => $profesionalesNuevos,
        'avisos'               => $erroresArchivos,
        'profesionales'        => $profesionales,
    ), 200);
} catch (Exception $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('[turnos][api/importar_citas] ' . $e->getMessage());
    json_response(array(
        'ok'    => false,
        'error' => 'Error al importar las planillas: ' . $e->getMessage(),
    ), 500);
}
