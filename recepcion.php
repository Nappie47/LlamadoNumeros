<?php
require_once __DIR__ . '/config/config.php';
$cssVer = @filemtime(__DIR__ . '/assets/css/styles.css');
if (!$cssVer) {
    $cssVer = 1;
}
$jsVer = @filemtime(__DIR__ . '/assets/js/recepcion.js');
if (!$jsVer) {
    $jsVer = 1;
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Recepción · Llamado de Turnos — <?php echo e(APP_ESTABLECIMIENTO); ?></title>
    <link rel="icon" href="assets/img/logo_cesfam.png">
    <link rel="stylesheet" href="assets/css/styles.css?v=<?php echo (int) $cssVer; ?>">
</head>
<body class="op-body">
    <header class="app-header">
        <a href="index.php" class="header-brand">
            <img src="assets/img/logo_cesfam.png" alt="CESFAM Chépica" class="header-logo-img">
            <div>
                <div class="header-title"><?php echo e(APP_ESTABLECIMIENTO); ?> · Turnos</div>
                <div class="header-subtitle">Módulo de Recepción / SOME</div>
            </div>
        </a>
        <nav class="header-nav" aria-label="Navegación principal">
            <a href="index.php" class="nav-link">Inicio</a>
            <a href="recepcion.php" class="nav-link active">Recepción</a>
            <a href="box.php" class="nav-link">Box / Profesional</a>
            <a href="pantalla.php" target="_blank" class="nav-link nav-link-tv">Abrir Pantalla TV &#8599;</a>
        </nav>
    </header>

    <main class="op-container">
        <div class="page-intro">
            <h1>Recepción · Números Correlativos</h1>
            <p>Emita y llame el siguiente número correlativo o repita el llamado actual en la pantalla de TV.</p>
        </div>

        <div class="op-grid-2">
            <!-- Panel de control principal -->
            <section class="card" aria-label="Control de llamados">
                <div class="card-header">
                    <span>Control de Llamado Actual</span>
                    <span class="badge badge-llamado">Lado izquierdo TV</span>
                </div>
                <div class="card-body">
                    <div class="current-number-display">
                        <div class="current-label">Número en llamado</div>
                        <div id="recNumeroActual" class="current-big-num">--</div>
                        <div id="recMetaActual" class="current-meta">Cargando estado...</div>
                    </div>

                    <div class="stat-row">
                        <div class="stat-pill">
                            <div class="stat-pill-label">En espera</div>
                            <div id="recEnEspera" class="stat-pill-val">0</div>
                        </div>
                        <div class="stat-pill">
                            <div class="stat-pill-label">Veces llamado</div>
                            <div id="recVecesLlamado" class="stat-pill-val">0</div>
                        </div>
                    </div>

                    <div class="btn-stack">
                        <button type="button" id="btnSiguiente" class="btn btn-primary btn-xl btn-block">
                            Llamar siguiente número
                        </button>
                        <button type="button" id="btnRellamar" class="btn btn-warning btn-lg btn-block" disabled>
                            Re-llamar número actual
                        </button>
                        <button type="button" id="btnAtendido" class="btn btn-secondary btn-lg btn-block" disabled>
                            Marcar actual como atendido
                        </button>
                    </div>
                </div>
            </section>

            <!-- Columna derecha: llamada manual + historial -->
            <div>
                <section class="card" aria-label="Llamar número específico">
                    <div class="card-header">
                        <span>Llamar número específico (opcional)</span>
                    </div>
                    <div class="card-body">
                        <form id="formManualNumero" class="inline-action-form" autocomplete="off">
                            <input
                                type="number"
                                id="inputManualNumero"
                                class="form-control"
                                min="1"
                                max="99999"
                                placeholder="Ej: 25"
                                required
                            >
                            <button type="submit" class="btn btn-primary btn-lg">Llamar</button>
                        </form>
                    </div>
                </section>

                <section class="card" aria-label="Últimos llamados correlativos">
                    <div class="card-header">
                        <span>Últimos números llamados</span>
                    </div>
                    <div class="table-wrap">
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th>Número</th>
                                    <th>Estado</th>
                                    <th>Hora / Llamados</th>
                                    <th>Acción</th>
                                </tr>
                            </thead>
                            <tbody id="recHistorialBody">
                                <tr><td colspan="4" class="muted">Cargando historial...</td></tr>
                            </tbody>
                        </table>
                    </div>
                </section>
            </div>
        </div>
    </main>

    <div id="toastContainer" class="toast-container" aria-live="polite"></div>

    <script src="assets/js/recepcion.js?v=<?php echo (int) $jsVer; ?>"></script>
</body>
</html>
