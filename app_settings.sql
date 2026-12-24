-- Run once in phpMyAdmin (select your database first). Safe to run again.
-- The Ask FinCon settings screen also creates this table by itself on the first Admin save.
CREATE TABLE IF NOT EXISTS app_settings (
  setting_key VARCHAR(60) NOT NULL PRIMARY KEY,
  setting_value VARCHAR(255) NOT NULL,
  updated_by INT NULL,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
