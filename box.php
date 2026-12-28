<?php
require_once __DIR__ . '/config/db.php';

$cssVer = @filemtime(__DIR__ . '/assets/css/styles.css');
if (!$cssVer) {
    $cssVer = 1;
}
$jsVer = @filemtime(__DIR__ . '/assets/js/box.js');
if (!$jsVer) {
    $jsVer = 1;
}

$profesionales = array();
$dbError = '';

try {
    $pdo = get_db();
    $stmt = $pdo->query(
        'SELECT p.id, p.nombre, p.especialidad_o_box,
                COUNT(c.id) AS total_citas
         FROM profesionales p
         LEFT JOIN citas_agenda c ON c.profesional_id = p.id
         GROUP BY p.id, p.nombre, p.especialidad_o_box
         ORDER BY total_citas DESC, p.nombre ASC, p.id ASC'
    );
    while ($row = $stmt->fetch()) {
        $profesionales[] = $row;
    }
} catch (Exception $e) {
    $dbError = 'No se pudo cargar la lista de profesionales. Verifique que MySQL esté iniciado y que haya importado database.sql.';
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Box / Enfermería · Llamado de Turnos — <?php echo e(APP_ESTABLECIMIENTO); ?></title>
    <link rel="icon" href="assets/img/logo_cesfam.png">
    <link rel="stylesheet" href="assets/css/styles.css?v=<?php echo (int) $cssVer; ?>">
</head>
<body class="op-body">
    <header class="app-header">
        <a href="index.php" class="header-brand">
            <img src="assets/img/logo_cesfam.png" alt="CESFAM Chépica" class="header-logo-img">
            <div>
                <div class="header-title"><?php echo e(APP_ESTABLECIMIENTO); ?> · Turnos</div>
                <div class="header-subtitle">Módulo de Enfermería / Box — Agenda y Llamados</div>
            </div>
        </a>
        <nav class="header-nav" aria-label="Navegación principal">
            <a href="index.php" class="nav-link">Inicio</a>
            <a href="recepcion.php" class="nav-link">Recepción</a>
            <a href="box.php" class="nav-link active">Box / Enfermería</a>
            <a href="pantalla.php" target="_blank" class="nav-link nav-link-tv">Abrir Pantalla TV &#8599;</a>
        </nav>
    </header>

    <main class="op-container">
        <div class="page-intro">
            <h1>Box / Enfermería · Agenda de Citaciones y Llamado</h1>
            <p>
                Cargue una o varias planillas <strong>RAYEN (ESTADO CITACIONES)</strong> en Excel/CSV para llamar en 1 clic.
                <strong>La pantalla de TV solo muestra la hora de la cita, el box y el profesional</strong> (el nombre del paciente se dice únicamente por voz).
            </p>
        </div>

        <?php if ($dbError !== ''): ?>
            <div class="alert alert-error" role="alert"><?php echo e($dbError); ?></div>
        <?php endif; ?>

        <!-- TARJETA 1: CARGA EXCEL + AGENDA DE CITACIONES -->
        <section class="card" aria-label="Agenda de citaciones RAYEN">
            <div class="card-header">
                <span>Agenda de citaciones del día (RAYEN Excel / CSV)</span>
                <span id="agendaCountBadge" class="badge badge-atendido">0 citas</span>
            </div>
            <div class="card-body">
                <form id="formUploadCitas" class="upload-bar" enctype="multipart/form-data">
                    <input
                        type="file"
                        id="inputExcelCitas"
                        name="archivos[]"
                        accept=".xlsx,.xls,.csv"
                        multiple
                        aria-label="Seleccionar planillas Excel o CSV de citaciones"
                    >
                    <label class="upload-check" title="Si se marca, borra las citas anteriores antes de importar">
                        <input type="checkbox" id="chkReemplazarAgenda" value="1">
                        Reemplazar agenda actual
                    </label>
                    <button type="submit" id="btnSubirCitas" class="btn btn-primary btn-sm">
                        Cargar planilla(s)
                    </button>
                    <button type="button" id="btnLimpiarAgenda" class="btn btn-secondary btn-sm">
                        Limpiar agenda
                    </button>
                </form>

                <div class="filter-bar">
                    <select id="filtroProfesionalAgenda" class="form-control" aria-label="Filtrar agenda por profesional">
                        <option value="0">— Todos los profesionales / agendas —</option>
                        <?php foreach ($profesionales as $prof): ?>
                            <option value="<?php echo (int) $prof['id']; ?>">
                                <?php echo e($prof['nombre'] . ' — ' . $prof['especialidad_o_box'] . ((int) $prof['total_citas'] > 0 ? ' (' . (int) $prof['total_citas'] . ')' : '')); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <input
                        type="text"
                        id="inputBuscarCita"
                        class="form-control"
                        placeholder="Buscar por paciente, RUT, hora (ej. 09:30) o prestación..."
                        autocomplete="off"
                    >
                    <button type="button" id="btnAbrirEditorBox" class="btn btn-secondary btn-sm" title="Editar el nombre de Box/Agenda que aparece en la TV">
                        Editar Box
                    </button>
                </div>

                <form id="formEditarBox" class="box-editor-bar" autocomplete="off">
                    <strong id="editorBoxLabel" style="font-size:12.5px;">Nombre en TV:</strong>
                    <input
                        type="text"
                        id="inputNombreBox"
                        class="form-control"
                        maxlength="120"
                        placeholder="Ej: Box 4 · Nutricionista Sector Azul"
                        required
                    >
                    <button type="submit" class="btn btn-success btn-sm">Guardar</button>
                    <button type="button" id="btnCancelarEditorBox" class="btn btn-secondary btn-sm">Cancelar</button>
                </form>
            </div>

            <div class="table-wrap agenda-table-scroll">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Hora cita</th>
                            <th>Paciente (solo visible aquí)</th>
                            <th>Profesional / Agenda</th>
                            <th>Estado</th>
                            <th>Acciones</th>
                        </tr>
                    </thead>
                    <tbody id="agendaCitasBody">
                        <tr><td colspan="5" class="muted">Cargando agenda de citaciones...</td></tr>
                    </tbody>
                </table>
            </div>
        </section>

        <!-- TARJETA 2: LLAMADO ACTUAL + LLAMADO MANUAL RÁPIDO -->
        <div class="op-grid-2">
            <!-- Paciente activo en TV -->
            <section class="card" aria-label="Último llamado en pantalla">
                <div class="card-header">
                    <span>Llamado actual en pantalla (Lado derecho TV)</span>
                </div>
                <div class="card-body">
                    <div class="current-number-display">
                        <div class="current-label">Hora de cita en TV</div>
                        <div id="boxCurHora" class="current-big-num" style="font-size: 62px;">--:--</div>
                        <div id="boxCurPaciente" class="current-patient-name">Sin paciente en llamado</div>
                        <div id="boxCurMeta" class="current-meta">Seleccione una cita o realice un llamado manual</div>
                    </div>

                    <div class="btn-stack">
                        <button type="button" id="btnRellamarPaciente" class="btn btn-warning btn-lg btn-block" disabled>
                            Re-llamar en TV (voz)
                        </button>
                        <button type="button" id="btnAtendidoPaciente" class="btn btn-success btn-lg btn-block" disabled>
                            Marcar como atendido
                        </button>
                    </div>
                </div>
            </section>

            <!-- Formulario manual rápido -->
            <section class="card" aria-label="Llamado manual rápido">
                <div class="card-header">
                    <span>Llamado manual rápido (sin Excel)</span>
                </div>
                <div class="card-body">
                    <form id="formLlamarPaciente" autocomplete="off">
                        <div class="form-group">
                            <label for="selectProfesional">Profesional / Box</label>
                            <select id="selectProfesional" class="form-control" required>
                                <option value="">— Seleccione profesional o box —</option>
                                <?php foreach ($profesionales as $prof): ?>
                                    <option value="<?php echo (int) $prof['id']; ?>">
                                        <?php echo e($prof['nombre'] . ' — ' . $prof['especialidad_o_box']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="form-row-2">
                            <div class="form-group">
                                <label for="inputHoraCita">Hora de cita</label>
                                <input
                                    type="time"
                                    id="inputHoraCita"
                                    class="form-control"
                                    required
                                >
                            </div>
                            <div class="form-group">
                                <label for="inputNombrePaciente">Nombre del paciente</label>
                                <input
                                    type="text"
                                    id="inputNombrePaciente"
                                    class="form-control"
                                    placeholder="Ej: Juan Pérez González"
                                    maxlength="150"
                                    required
                                >
                            </div>
                        </div>

                        <div class="form-group">
                            <label for="inputNumeroTurno">N° de turno (opcional)</label>
                            <input
                                type="text"
                                id="inputNumeroTurno"
                                class="form-control"
                                placeholder="Opcional, ej: 15"
                                maxlength="20"
                            >
                        </div>

                        <button type="submit" id="btnLlamarPaciente" class="btn btn-primary btn-xl btn-block">
                            Llamar paciente
                        </button>
                    </form>
                </div>
            </section>
        </div>

        <!-- Historial reciente -->
        <section class="card" aria-label="Últimos pacientes llamados">
            <div class="card-header">
                <span>Últimos llamados realizados (todos los boxes)</span>
            </div>
            <div class="table-wrap">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Hora cita</th>
                            <th>Paciente (solo aquí)</th>
                            <th>Box / Profesional</th>
                            <th>Estado</th>
                            <th>Acción</th>
                        </tr>
                    </thead>
                    <tbody id="boxHistorialBody">
                        <tr><td colspan="5" class="muted">Cargando historial...</td></tr>
                    </tbody>
                </table>
            </div>
        </section>
    </main>

    <div id="toastContainer" class="toast-container" aria-live="polite"></div>

    <script src="assets/js/box.js?v=<?php echo (int) $jsVer; ?>"></script>
</body>
</html>
