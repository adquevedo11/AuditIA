-- =============================================================
-- 001 - Identidad, control de acceso (RBAC) y configuración
-- =============================================================

CREATE TABLE roles (
    id              SMALLINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    slug            VARCHAR(40)  NOT NULL,
    name            VARCHAR(80)  NOT NULL,
    description     VARCHAR(255) NULL,
    created_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT uq_roles_slug UNIQUE (slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE permissions (
    id              SMALLINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    slug            VARCHAR(60)  NOT NULL,
    name            VARCHAR(120) NOT NULL,
    module          VARCHAR(40)  NOT NULL,
    CONSTRAINT uq_permissions_slug UNIQUE (slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE role_permissions (
    role_id         SMALLINT UNSIGNED NOT NULL,
    permission_id   SMALLINT UNSIGNED NOT NULL,
    PRIMARY KEY (role_id, permission_id),
    CONSTRAINT fk_rp_role FOREIGN KEY (role_id) REFERENCES roles(id) ON DELETE CASCADE,
    CONSTRAINT fk_rp_permission FOREIGN KEY (permission_id) REFERENCES permissions(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE users (
    id                  INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    role_id             SMALLINT UNSIGNED NOT NULL,
    name                VARCHAR(120) NOT NULL,
    email               VARCHAR(190) NOT NULL,
    password_hash       VARCHAR(255) NOT NULL,
    job_title           VARCHAR(120) NULL,
    status              ENUM('active','inactive','locked') NOT NULL DEFAULT 'active',
    is_demo             TINYINT(1)   NOT NULL DEFAULT 0,
    last_login_at       DATETIME     NULL,
    password_changed_at DATETIME     NULL,
    created_at          DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at          DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT uq_users_email UNIQUE (email),
    CONSTRAINT fk_users_role FOREIGN KEY (role_id) REFERENCES roles(id),
    INDEX idx_users_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Intentos de autenticación (protección contra fuerza bruta).
-- identifier_hash = SHA-256(correo normalizado): no se guarda el correo en claro.
CREATE TABLE login_attempts (
    id              BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    identifier_hash CHAR(64)     NOT NULL,
    ip_address      VARCHAR(45)  NOT NULL,
    success         TINYINT(1)   NOT NULL DEFAULT 0,
    attempted_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_login_identifier (identifier_hash, attempted_at),
    INDEX idx_login_ip (ip_address, attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE settings (
    id              SMALLINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    setting_key     VARCHAR(80)  NOT NULL,
    setting_value   TEXT         NULL,
    value_type      ENUM('string','int','bool','text') NOT NULL DEFAULT 'string',
    label           VARCHAR(120) NOT NULL,
    description     VARCHAR(255) NULL,
    is_editable     TINYINT(1)   NOT NULL DEFAULT 1,
    updated_by      INT UNSIGNED NULL,
    updated_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT uq_settings_key UNIQUE (setting_key),
    CONSTRAINT fk_settings_user FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
