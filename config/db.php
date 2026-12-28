<?php
/**
 * Conexión PDO única hacia MySQL / MariaDB (convención institucional CESFAM Chépica).
 * 100% compatible con PHP 5.6+.
 */

require_once __DIR__ . '/config.php';

/**
 * Devuelve una instancia singleton de PDO con utf8mb4, excepciones
 * y prepared statements nativos.
 */
function get_db()
{
    static $pdo = null;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $dsn = sprintf(
        'mysql:host=%s;port=%s;dbname=%s;charset=%s',
        DB_HOST,
        DB_PORT,
        DB_NAME,
        DB_CHARSET
    );

    $options = array(
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    );

    $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
    ensure_schema_updated($pdo);
    return $pdo;
}

/**
 * Aplica de forma segura e idempotente la evolución de esquema para
 * citas_agenda, cita_id y hora_cita en bases de datos ya creadas.
 * Compatible con PHP 5.6+ y MySQL 5.6+ / MariaDB 10.x.
 */
function ensure_schema_updated($pdo)
{
    static $checked = false;
    if ($checked) {
        return;
    }
    $checked = true;

    try {
        $colHora = $pdo->query("SHOW COLUMNS FROM llamados_profesionales LIKE 'hora_cita'")->fetch();
        if (!$colHora) {
            $pdo->exec("ALTER TABLE llamados_profesionales ADD COLUMN hora_cita VARCHAR(10) NOT NULL DEFAULT '' AFTER numero");
        }

        $colCitaId = $pdo->query("SHOW COLUMNS FROM llamados_profesionales LIKE 'cita_id'")->fetch();
        if (!$colCitaId) {
            $pdo->exec("ALTER TABLE llamados_profesionales ADD COLUMN cita_id INT UNSIGNED NULL DEFAULT NULL AFTER profesional_id");
        }

        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS `citas_agenda` (
              `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
              `id_atencion` VARCHAR(40) NULL DEFAULT NULL,
              `profesional_id` INT UNSIGNED NOT NULL,
              `fecha_cita` VARCHAR(20) NOT NULL DEFAULT '',
              `hora_cita` VARCHAR(10) NOT NULL DEFAULT '',
              `rut` VARCHAR(25) NOT NULL DEFAULT '',
              `paciente` VARCHAR(150) NOT NULL,
              `agenda` VARCHAR(150) NOT NULL DEFAULT '',
              `tipo_atencion` VARCHAR(150) NOT NULL DEFAULT '',
              `estado_llamado` ENUM('pendiente', 'llamado', 'atendido') NOT NULL DEFAULT 'pendiente',
              `ultimo_llamado_id` INT UNSIGNED NULL DEFAULT NULL,
              `version_llamado` INT UNSIGNED NOT NULL DEFAULT 0,
              `cargado_en` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
              PRIMARY KEY (`id`),
              UNIQUE KEY `uq_cita_id_atencion` (`id_atencion`),
              KEY `idx_citas_prof_hora` (`profesional_id`, `hora_cita`),
              KEY `idx_citas_fecha_hora` (`fecha_cita`, `hora_cita`),
              CONSTRAINT `fk_citas_profesional`
                FOREIGN KEY (`profesional_id`) REFERENCES `profesionales` (`id`)
                ON DELETE CASCADE ON UPDATE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
    } catch (Exception $e) {
        error_log('[turnos][ensure_schema_updated] ' . $e->getMessage());
    }
}
