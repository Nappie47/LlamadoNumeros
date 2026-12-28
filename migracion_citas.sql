-- =====================================================================
-- Migración opcional para bases de datos ya creadas:
-- Agrega soporte de hora de cita, vínculo a cita_id y tabla citas_agenda.
-- Nota: config/db.php también aplica esta migración automáticamente.
-- =====================================================================

USE `llamado_turnos_cesfam`;

CREATE TABLE IF NOT EXISTS `citas_agenda` (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Si la tabla llamados_profesionales aún no tiene estas columnas, descomente y ejecute:
-- ALTER TABLE `llamados_profesionales` ADD COLUMN `cita_id` INT UNSIGNED NULL DEFAULT NULL AFTER `profesional_id`;
-- ALTER TABLE `llamados_profesionales` ADD COLUMN `hora_cita` VARCHAR(10) NOT NULL DEFAULT '' AFTER `numero`;
