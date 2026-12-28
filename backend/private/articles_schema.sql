CREATE TABLE IF NOT EXISTS articles (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  legacy_id VARCHAR(20) DEFAULT NULL,
  wp_post_id BIGINT UNSIGNED DEFAULT NULL,
  title VARCHAR(255) NOT NULL,
  image VARCHAR(500) NOT NULL DEFAULT '',
  content MEDIUMTEXT NOT NULL,
  week TINYINT UNSIGNED DEFAULT NULL,
  share VARCHAR(500) NOT NULL DEFAULT '',
  published TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  updated_by VARCHAR(15) DEFAULT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_legacy (legacy_id),
  UNIQUE KEY uq_wp_post (wp_post_id),
  KEY idx_published (published, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Added 2026-12-28 for articles published from the WordPress site:
-- ALTER TABLE articles ADD COLUMN wp_post_id BIGINT UNSIGNED DEFAULT NULL AFTER legacy_id, ADD UNIQUE KEY uq_wp_post (wp_post_id);
