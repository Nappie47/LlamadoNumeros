<?php
require_once __DIR__ . '/config/config.php';
$cssVer = @filemtime(__DIR__ . '/assets/css/styles.css');
if (!$cssVer) {
    $cssVer = 1;
}
$jsVer = @filemtime(__DIR__ . '/assets/js/pantalla.js');
if (!$jsVer) {
    $jsVer = 1;
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pantalla de Turnos · <?php echo e(APP_ESTABLECIMIENTO); ?></title>
    <link rel="icon" href="assets/img/logo_cesfam.png">
    <link rel="stylesheet" href="assets/css/styles.css?v=<?php echo (int) $cssVer; ?>">
</head>
<body class="tv-body">
    <!-- Overlay inicial para desbloquear audio y activar pantalla completa -->
    <div id="audioUnlockOverlay" class="tv-overlay" role="dialog" aria-modal="true" aria-labelledby="overlayTitle">
        <div class="tv-overlay-card">
            <div class="tv-overlay-logos">
                <img src="assets/img/logo_cesfam.png" alt="Logo CESFAM Chépica">
                <img src="assets/img/logo_municipalidad.png" alt="Escudo Ilustre Municipalidad de Chépica">
            </div>
            <h2 id="overlayTitle">Pantalla de Llamado de Turnos</h2>
            <p>
                Para reproducir los anuncios de voz en español y mostrar el tablero a pantalla completa en el televisor, presione el botón inferior.
            </p>
            <div class="tv-overlay-actions">
                <button type="button" id="btnUnlockAudioFullscreen" class="btn btn-primary btn-xl btn-block">
                    Activar audio y Pantalla completa
                </button>
                <button type="button" id="btnUnlockAudioOnly" class="btn btn-secondary btn-lg btn-block">
                    Activar solo audio
                </button>
            </div>
        </div>
    </div>

    <div class="tv-shell">
        <!-- Encabezado institucional -->
        <header class="tv-header">
            <div class="tv-header-left">
                <div class="tv-logo-box">
                    <img src="assets/img/logo_cesfam.png" alt="CESFAM Chépica">
                </div>
                <div class="tv-brand-text">
                    <h1 class="tv-brand-title"><?php echo e(mb_strtoupper(APP_ESTABLECIMIENTO, 'UTF-8')); ?></h1>
                    <div class="tv-brand-sub"><?php echo e(APP_SUBTITULO); ?> · Llamado de Turnos</div>
                </div>
            </div>

            <div class="tv-header-right">
                <div class="tv-logo-box" title="Ilustre Municipalidad de Chépica">
                    <img src="assets/img/logo_municipalidad.png" alt="Ilustre Municipalidad de Chépica">
                </div>
                <button type="button" id="btnAudioToggle" class="tv-audio-chip is-pending" title="Activar o silenciar audio">
                    Activar audio
                </button>
                <div class="tv-clock" aria-live="off">
                    <div id="tvClockTime" class="tv-clock-time">--:--:--</div>
                    <div id="tvClockDate" class="tv-clock-date">&nbsp;</div>
                </div>
            </div>
        </header>

        <!-- Área principal dividida 50% / 50% -->
        <main class="tv-main">
            <!-- LADO IZQUIERDO: Números Correlativos -->
            <section class="tv-column tv-col-left" aria-label="Llamado de números correlativos">
                <div class="tv-column-header">
                    <h2 class="tv-column-title">
                        <span class="tv-col-dot" aria-hidden="true"></span>
                        Recepción · Números
                    </h2>
                    <span id="corrEsperaBadge" class="tv-column-badge">0 en espera</span>
                </div>

                <div id="corrHero" class="tv-hero">
                    <div class="tv-hero-top">
                        <span class="tv-hero-label">Turno actual</span>
                        <span id="corrRecallTag" class="tv-recall-tag">RE-LLAMADO</span>
                    </div>
                    <div id="corrNumero" class="tv-correlativo-number">--</div>
                    <div id="corrFoot" class="tv-hero-foot">Cargando información de turnos...</div>
                </div>

                <div class="tv-history">
                    <div class="tv-history-title">
                        <span>Últimos números llamados</span>
                        <span>Recepción</span>
                    </div>
                    <ul id="corrHistoryList" class="tv-history-list">
                        <li class="tv-hist-row is-empty">Cargando historial...</li>
                    </ul>
                </div>
            </section>

            <!-- LADO DERECHO: Llamado por Hora de Cita + Profesional / Box (sin nombre de paciente en pantalla) -->
            <section class="tv-column tv-col-right" aria-label="Llamado a box por hora de cita">
                <div class="tv-column-header">
                    <h2 class="tv-column-title">
                        <span class="tv-col-dot" aria-hidden="true"></span>
                        Llamado a Box · Citas
                    </h2>
                    <span id="profActivosBadge" class="tv-column-badge">0 llamados activos</span>
                </div>

                <div id="profHero" class="tv-hero tv-hero-prof">
                    <div class="tv-hero-top">
                        <span class="tv-hero-label">Hora de cita</span>
                        <span id="profRecallTag" class="tv-recall-tag">RE-LLAMADO</span>
                    </div>

                    <div class="tv-prof-center">
                        <div id="profHoraCita" class="tv-cita-hora">--:--</div>
                        <div id="profTurnoBadge" class="tv-cita-sub">Esperando llamado</div>
                    </div>

                    <div class="tv-prof-box-bar">
                        <div id="profBox" class="tv-prof-box-name">Box de atención</div>
                        <div id="profDoctor" class="tv-prof-doctor-name">&nbsp;</div>
                    </div>
                </div>

                <div class="tv-history">
                    <div class="tv-history-title">
                        <span>Últimos llamados a Box</span>
                        <span>Hora cita · Box</span>
                    </div>
                    <ul id="profHistoryList" class="tv-history-list">
                        <li class="tv-hist-row is-empty">Cargando historial...</li>
                    </ul>
                </div>
            </section>
        </main>

        <!-- Barra inferior de estado y controles rápidos -->
        <footer class="tv-footer">
            <div class="tv-footer-left">
                <span id="tvConnDot" class="tv-conn-dot" aria-hidden="true"></span>
                <span id="tvConnText">Conectando con servidor local...</span>
            </div>
            <div class="tv-footer-actions">
                <button type="button" id="btnTestSound" class="tv-mini-btn">Probar voz</button>
                <button type="button" id="btnFullscreen" class="tv-mini-btn">Pantalla completa</button>
            </div>
        </footer>
    </div>

    <script src="assets/js/pantalla.js?v=<?php echo (int) $jsVer; ?>"></script>
</body>
</html>
