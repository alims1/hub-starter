-- Hub starter schema. The installer selects the database; no CREATE DATABASE / USE here.

CREATE TABLE IF NOT EXISTS users (
  idUsers INT NOT NULL AUTO_INCREMENT,
  uidUsers VARCHAR(128) NOT NULL,
  firstNameUsers VARCHAR(100) NULL,
  lastNameUsers VARCHAR(100) NULL,
  emailUsers VARCHAR(255) NOT NULL,
  pwdUsers VARCHAR(255) NOT NULL,
  created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  deleted_at DATETIME NULL,
  must_change_password TINYINT(1) NOT NULL DEFAULT 0,
  ui_version VARCHAR(8) NOT NULL DEFAULT 'v2',
  ui_theme VARCHAR(10) NOT NULL DEFAULT 'auto',
  preferred_language VARCHAR(5) DEFAULT 'en',
  created_by INT NULL,
  PRIMARY KEY (idUsers),
  UNIQUE KEY uq_uid (uidUsers),
  KEY idx_deleted_at (deleted_at),
  KEY idx_email (emailUsers)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS roles (
  role_id INT NOT NULL AUTO_INCREMENT,
  role_name VARCHAR(100) NOT NULL,
  role_description VARCHAR(500) NULL,
  is_admin TINYINT(1) DEFAULT 0,
  created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (role_id),
  UNIQUE KEY uq_role_name (role_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS user_roles (
  user_id INT NOT NULL,
  role_id INT NOT NULL,
  assigned_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id, role_id),
  KEY idx_role (role_id),
  CONSTRAINT fk_ur_user FOREIGN KEY (user_id) REFERENCES users (idUsers) ON DELETE CASCADE,
  CONSTRAINT fk_ur_role FOREIGN KEY (role_id) REFERENCES roles (role_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS menus (
  p_id INT NOT NULL,
  p_order INT NOT NULL,
  p_parent_id INT NOT NULL DEFAULT 0,
  p_title VARCHAR(255) NOT NULL,
  icon VARCHAR(40) NULL,
  search_keywords VARCHAR(255) NULL,
  p_dynamic_address VARCHAR(500) NULL,
  open_new_tab TINYINT(1) DEFAULT 0,
  PRIMARY KEY (p_id),
  KEY idx_parent (p_parent_id),
  KEY idx_parent_order (p_parent_id, p_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS role_permissions (
  role_id INT NOT NULL,
  p_id INT NOT NULL,
  PRIMARY KEY (role_id, p_id),
  KEY idx_pid (p_id),
  CONSTRAINT fk_rp_role FOREIGN KEY (role_id) REFERENCES roles (role_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS user_menu_favorites (
  user_id INT NOT NULL,
  p_id INT NOT NULL,
  sort_order INT NOT NULL DEFAULT 0,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id, p_id),
  KEY idx_user_created (user_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS pwdReset (
  pwdResetId INT NOT NULL AUTO_INCREMENT,
  pwdResetEmail VARCHAR(255) NULL,
  pwdResetSelector VARCHAR(16) NULL,
  pwdResetToken VARCHAR(255) NULL,
  pwdResetExpires VARCHAR(15) NULL,
  PRIMARY KEY (pwdResetId),
  KEY idx_selector (pwdResetSelector),
  KEY idx_email (pwdResetEmail)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
