<?php
require_once __DIR__ . '/config/db.php';

$cssVer = @filemtime(__DIR__ . '/assets/css/styles.css');
if (!$cssVer) {
    $cssVer = 1;
}

$dbOk = false;
$dbMsg = '';
$stats = array('profesionales' => 0, 'en_espera' => 0, 'activos_box' => 0);

try {
    $pdo = get_db();
    $stats['profesionales'] = (int) $pdo->query('SELECT COUNT(*) FROM profesionales')->fetchColumn();
    $stats['en_espera'] = (int) $pdo->query("SELECT COUNT(*) FROM llamados_correlativos WHERE estado = 'espera'")->fetchColumn();
    $stats['activos_box'] = (int) $pdo->query("SELECT COUNT(*) FROM llamados_profesionales WHERE estado = 'llamado'")->fetchColumn();
    $dbOk = true;
} catch (Exception $e) {
    $dbMsg = $e->getMessage();
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo e(APP_NAME); ?> · <?php echo e(APP_ESTABLECIMIENTO); ?></title>
    <link rel="icon" href="assets/img/logo_cesfam.png">
    <link rel="stylesheet" href="assets/css/styles.css?v=<?php echo (int) $cssVer; ?>">
</head>
<body class="op-body">
    <header class="app-header">
        <a href="index.php" class="header-brand">
            <img src="assets/img/logo_cesfam.png" alt="CESFAM Chépica" class="header-logo-img">
            <div>
                <div class="header-title"><?php echo e(APP_ESTABLECIMIENTO); ?> · Turnos</div>
                <div class="header-subtitle">Prototipo MVP · Validación interna</div>
            </div>
        </a>
        <nav class="header-nav" aria-label="Navegación principal">
            <a href="index.php" class="nav-link active">Inicio</a>
            <a href="recepcion.php" class="nav-link">Recepción</a>
            <a href="box.php" class="nav-link">Box / Profesional</a>
            <a href="pantalla.php" target="_blank" class="nav-link nav-link-tv">Abrir Pantalla TV &#8599;</a>
        </nav>
    </header>

    <main class="op-container">
        <section class="hero-home">
            <div>
                <h1><?php echo e(APP_NAME); ?></h1>
                <p>
                    Prototipo funcional inicial para demostración y validación en <strong><?php echo e(APP_ESTABLECIMIENTO); ?></strong>.
                    Compatible con PHP 5.6+, MySQL/MariaDB y pantallas TV de sala de espera con voz en español.
                </p>
            </div>
            <div class="hero-home-logos">
                <div class="hero-home-logo">
                    <img src="assets/img/logo_cesfam.png" alt="CESFAM Chépica">
                </div>
                <div class="hero-home-logo">
                    <img src="assets/img/logo_municipalidad.png" alt="Ilustre Municipalidad de Chépica">
                </div>
            </div>
        </section>

        <?php if ($dbOk): ?>
            <div class="alert alert-success">
                <strong>Base de datos conectada correctamente</strong> (<code><?php echo e(DB_NAME); ?></code>) ·
                <?php echo $stats['profesionales']; ?> profesionales cargados ·
                <?php echo $stats['en_espera']; ?> números en espera ·
                <?php echo $stats['activos_box']; ?> llamados activos en box.
            </div>
        <?php else: ?>
            <div class="alert alert-warn">
                <strong>Base de datos pendiente de configuración:</strong>
                No se pudo conectar a <code><?php echo e(DB_NAME); ?></code> en <code><?php echo e(DB_HOST); ?>:<?php echo e(DB_PORT); ?></code>.
                Importe el archivo <code>database.sql</code> desde phpMyAdmin o línea de comandos MySQL antes de iniciar la demostración.
                <br><span class="muted" style="font-size:12px;">Detalle técnico: <?php echo e($dbMsg); ?></span>
            </div>
        <?php endif; ?>

        <section class="op-grid-3" aria-label="Módulos del sistema">
            <a href="pantalla.php" target="_blank" class="module-card">
                <div>
                    <span class="module-card-tag">Sala de espera</span>
                    <h3>Pantalla de TV</h3>
                    <p>Vista full-screen 50% / 50% con números correlativos, llamado nominal a box, actualización cada 1,5 s y anuncios de voz en cola.</p>
                </div>
                <span class="btn btn-primary btn-block">Abrir Pantalla TV &#8599;</span>
            </a>

            <a href="recepcion.php" class="module-card">
                <div>
                    <span class="module-card-tag">Módulo operativo</span>
                    <h3>Recepción / SOME</h3>
                    <p>Emita y llame el siguiente número correlativo, re-llame el turno actual, marque atendidos o llame un número específico.</p>
                </div>
                <span class="btn btn-secondary btn-block">Ir a Recepción</span>
            </a>

            <a href="box.php" class="module-card">
                <div>
                    <span class="module-card-tag">Módulo operativo</span>
                    <h3>Box / Profesional</h3>
                    <p>Seleccione su box, ingrese número y nombre del paciente, anúncielo en pantalla y repita el llamado con un solo clic.</p>
                </div>
                <span class="btn btn-secondary btn-block">Ir a Box / Profesional</span>
            </a>
        </section>

        <section class="card" style="margin-top: 20px;">
            <div class="card-header">Guía rápida para la demostración</div>
            <div class="card-body">
                <ol style="margin: 0; padding-left: 20px; line-height: 1.8;">
                    <li>Abra <strong>Pantalla de TV</strong> en el monitor o televisor de sala y presione <strong>"Activar audio y Pantalla completa"</strong>.</li>
                    <li>En otra pestaña o equipo de la red local, abra <strong>Recepción</strong> y presione <strong>"Llamar siguiente número"</strong> o <strong>"Re-llamar"</strong>.</li>
                    <li>En otra pestaña o equipo, abra <strong>Box / Profesional</strong>, elija un profesional, ingrese un turno y nombre, y presione <strong>"Llamar paciente"</strong>.</li>
                    <li>La pantalla de TV actualizará ambos paneles automáticamente sin recargar y encolará los anuncios de voz sin pisarlos.</li>
                </ol>
            </div>
        </section>
    </main>

    <footer class="op-footer">
        <?php echo e(APP_ESTABLECIMIENTO); ?> · <?php echo e(APP_SUBTITULO); ?> · Prototipo MVP (PHP 5.6+ / MySQL)
    </footer>
</body>
</html>
