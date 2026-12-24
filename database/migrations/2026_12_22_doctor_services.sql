-- MARKII — Catalogue de prestations par médecin.
-- Exécuter sur la base de développement existante, après sauvegarde.
-- Migration additive, réexécutable ; aucune donnée existante n'est modifiée.
CREATE TABLE IF NOT EXISTS doctor_services (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    doctor_id BIGINT UNSIGNED NOT NULL,
    name VARCHAR(120) NOT NULL,
    description VARCHAR(500) DEFAULT NULL,
    registration_mode ENUM('walk_in', 'appointment', 'hybrid', 'phone') NOT NULL DEFAULT 'walk_in',
    duration_minutes SMALLINT UNSIGNED DEFAULT NULL,
    daily_limit SMALLINT UNSIGNED DEFAULT NULL,
    is_public TINYINT(1) NOT NULL DEFAULT 1,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY ux_doctor_services_name (doctor_id, name),
    KEY ix_doctor_services_visibility (doctor_id, is_active, is_public),
    CONSTRAINT fk_marki_service_doctor FOREIGN KEY (doctor_id)
        REFERENCES doctor_profiles(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
