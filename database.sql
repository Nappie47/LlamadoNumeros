-- =====================================================================
-- CESFAM Chépica · Sistema de Llamado de Turnos (MVP)
-- Base de datos MySQL / MariaDB (utf8mb4, InnoDB)
-- Compatible con MySQL 5.6.5+ / 5.7+ / 8.0+ / MariaDB 10.x (XAMPP)
-- =====================================================================

CREATE DATABASE IF NOT EXISTS `llamado_turnos_cesfam`
  DEFAULT CHARACTER SET utf8mb4
  DEFAULT COLLATE utf8mb4_unicode_ci;

USE `llamado_turnos_cesfam`;

-- ---------------------------------------------------------------------
-- 1. Llamados de números correlativos (Recepción / SOME)
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `llamados_correlativos` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `numero` INT UNSIGNED NOT NULL,
  `estado` ENUM('espera', 'llamado', 'atendido') NOT NULL DEFAULT 'espera',
  `version_llamado` INT UNSIGNED NOT NULL DEFAULT 1,
  `actualizado_en` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_corr_estado_act` (`estado`, `actualizado_en`),
  KEY `idx_corr_numero` (`numero`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 2. Profesionales / Boxes / Agendas de atención
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `profesionales` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `nombre` VARCHAR(120) NOT NULL,
  `especialidad_o_box` VARCHAR(120) NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 3. Agenda de citaciones cargada desde RAYEN (Excel / CSV)
-- ---------------------------------------------------------------------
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

-- ---------------------------------------------------------------------
-- 4. Llamados de pacientes por profesional / box
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `llamados_profesionales` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `profesional_id` INT UNSIGNED NOT NULL,
  `cita_id` INT UNSIGNED NULL DEFAULT NULL,
  `numero` VARCHAR(20) NOT NULL,
  `hora_cita` VARCHAR(10) NOT NULL DEFAULT '',
  `paciente` VARCHAR(150) NOT NULL,
  `estado` ENUM('llamado', 'atendido') NOT NULL DEFAULT 'llamado',
  `llamado_en` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `version_llamado` INT UNSIGNED NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`),
  KEY `idx_lp_estado_fecha` (`estado`, `llamado_en`),
  KEY `idx_lp_prof` (`profesional_id`),
  CONSTRAINT `fk_lp_profesional`
    FOREIGN KEY (`profesional_id`) REFERENCES `profesionales` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================================
-- DATOS DE PRUEBA (SEED) PARA DEMOSTRACIÓN INMEDIATA
-- =====================================================================

INSERT INTO `profesionales` (`id`, `nombre`, `especialidad_o_box`) VALUES
  (1, 'Dra. Carolina Muñoz',      'Medicina General · Box 1'),
  (2, 'Dr. Rodrigo Valenzuela',   'Medicina General · Box 2'),
  (3, 'Enf. Patricia Araya',      'Enfermería · Box 4'),
  (4, 'Mat. Daniela Soto',        'Matrona · Box 6'),
  (5, 'Nut. Camila Fuentes',      'Nutrición · Box 7'),
  (6, 'Klgo. Sebastián Morales',  'Kinesiología · Sala ERA/IRA'),
  (7, 'Ps. Fernanda Contreras',   'Psicología · Box 9'),
  (8, 'Odont. Mauricio Rojas',    'Odontología · Box Dental 1');

-- Correlativos: 10..13 atendidos, 14 llamado actualmente, 15..16 en espera
INSERT INTO `llamados_correlativos` (`id`, `numero`, `estado`, `version_llamado`, `actualizado_en`) VALUES
  (1, 10, 'atendido', 1, NOW() - INTERVAL 14 MINUTE),
  (2, 11, 'atendido', 1, NOW() - INTERVAL 10 MINUTE),
  (3, 12, 'atendido', 1, NOW() - INTERVAL 6 MINUTE),
  (4, 13, 'atendido', 1, NOW() - INTERVAL 3 MINUTE),
  (5, 14, 'llamado',  1, NOW() - INTERVAL 1 MINUTE),
  (6, 15, 'espera',   1, NOW()),
  (7, 16, 'espera',   1, NOW());

-- Llamados de profesionales: 4 atendidos recientes + 1 llamado activo (con hora de cita)
INSERT INTO `llamados_profesionales` (`id`, `profesional_id`, `cita_id`, `numero`, `hora_cita`, `paciente`, `estado`, `llamado_en`, `version_llamado`) VALUES
  (1, 2, NULL, '10', '08:30', 'Juan Carlos Pérez Soto',     'atendido', NOW() - INTERVAL 15 MINUTE, 1),
  (2, 3, NULL, '11', '09:00', 'Rosa Amelia Vargas Díaz',    'atendido', NOW() - INTERVAL 11 MINUTE, 1),
  (3, 4, NULL, '12', '09:30', 'Camila Paz Herrera Muñoz',   'atendido', NOW() - INTERVAL 7 MINUTE,  1),
  (4, 6, NULL, '13', '10:00', 'Luis Alberto Contreras Paz', 'atendido', NOW() - INTERVAL 3 MINUTE,  1),
  (5, 1, NULL, '14', '10:30', 'María Elena González',       'llamado',  NOW() - INTERVAL 45 SECOND, 1);
