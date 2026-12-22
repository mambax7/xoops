SET FOREIGN_KEY_CHECKS = 0;

CREATE TABLE pttnews_category (
  category_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  slug        VARCHAR(191) NOT NULL,
  created_at  INT UNSIGNED NOT NULL,
  updated_at  INT UNSIGNED NOT NULL,
  PRIMARY KEY (category_id),
  UNIQUE KEY uniq_cat_slug (slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE pttnews_locale (
  locale_id    INT UNSIGNED NOT NULL AUTO_INCREMENT,
  tag          VARCHAR(35) NOT NULL,
  native_name  VARCHAR(100) NOT NULL DEFAULT '',
  fallback_tag VARCHAR(35) NOT NULL DEFAULT '',
  is_enabled   TINYINT(1) UNSIGNED NOT NULL DEFAULT 1,
  weight       SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (locale_id),
  UNIQUE KEY uniq_locale_tag (tag),
  KEY idx_locale_enabled (is_enabled, weight, tag)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE pttnews_category_tr (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  category_id INT UNSIGNED NOT NULL,
  locale      VARCHAR(35) NOT NULL,
  title       VARCHAR(255) NOT NULL,
  description TEXT,
  PRIMARY KEY (id),
  UNIQUE KEY uniq_cat_locale (category_id, locale)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE pttnews_article (
  article_id   INT UNSIGNED NOT NULL AUTO_INCREMENT,
  category_id  INT UNSIGNED NOT NULL,
  slug         VARCHAR(191) NOT NULL,
  uid          INT UNSIGNED NOT NULL DEFAULT 0,
  is_published TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,
  publish_at   INT UNSIGNED NOT NULL DEFAULT 0,
  created_at   INT UNSIGNED NOT NULL,
  updated_at   INT UNSIGNED NOT NULL,
  PRIMARY KEY (article_id),
  UNIQUE KEY uniq_art_slug (slug),
  KEY idx_cat_pub (category_id, is_published, publish_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE pttnews_article_tr (
  id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
  article_id       INT UNSIGNED NOT NULL,
  locale           VARCHAR(35) NOT NULL,
  title            VARCHAR(255) NOT NULL,
  summary          TEXT,
  body             LONGTEXT,
  meta_title       VARCHAR(255),
  meta_description VARCHAR(255),
  PRIMARY KEY (id),
  UNIQUE KEY uniq_art_locale (article_id, locale)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;
