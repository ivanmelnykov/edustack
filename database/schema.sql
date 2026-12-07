-- =====================================================================
-- EduStack — relational schema (MySQL 8.x / MariaDB 10.4+)
-- Thesis: "Opracowanie systemu do inteligentnego wyszukiwania
--          i agregacji kursów w branży IT" (ZUT, WI)
--
-- Usage:  mysql -u root < database/schema.sql
--         mysql -u root < database/seed.sql
-- WARNING: drops and recreates all EduStack tables.
-- =====================================================================

CREATE DATABASE IF NOT EXISTS edustack
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE edustack;

SET NAMES utf8mb4;

-- Drop in FK-safe order (children first)
DROP TABLE IF EXISTS course_technologies;
DROP TABLE IF EXISTS courses;
DROP TABLE IF EXISTS technologies;
DROP TABLE IF EXISTS platforms;
DROP TABLE IF EXISTS admins;

-- ---------------------------------------------------------------------
-- platforms: course providers (Coursera, Udemy, Pluralsight)
-- ---------------------------------------------------------------------
CREATE TABLE platforms (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name        VARCHAR(100) NOT NULL,
    website_url VARCHAR(255) NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_platforms_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- courses: aggregated course catalog
--   price  = 0.00  -> free course
--   rating = 1.0 .. 5.0
-- ---------------------------------------------------------------------
CREATE TABLE courses (
    id          INT UNSIGNED  NOT NULL AUTO_INCREMENT,
    title       VARCHAR(255)  NOT NULL,
    platform_id INT UNSIGNED  NOT NULL,
    url         VARCHAR(500)  NOT NULL,
    price       DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    rating      DECIMAL(2,1)  NOT NULL,
    duration    VARCHAR(20)   NOT NULL,
    level       ENUM('Beginner','Intermediate','Advanced') NOT NULL,
    description TEXT          NOT NULL,
    created_at  TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_courses_platform (platform_id),
    KEY idx_courses_level (level),
    KEY idx_courses_price (price),
    KEY idx_courses_rating (rating),
    CONSTRAINT fk_courses_platform
        FOREIGN KEY (platform_id) REFERENCES platforms (id)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT chk_courses_price  CHECK (price >= 0),
    CONSTRAINT chk_courses_rating CHECK (rating BETWEEN 1.0 AND 5.0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- technologies: tag dictionary used by manual filters and AI mapping
-- ---------------------------------------------------------------------
CREATE TABLE technologies (
    id   INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(50)  NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_technologies_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- course_technologies: M:N junction (courses <-> technologies)
-- ---------------------------------------------------------------------
CREATE TABLE course_technologies (
    course_id     INT UNSIGNED NOT NULL,
    technology_id INT UNSIGNED NOT NULL,
    PRIMARY KEY (course_id, technology_id),
    KEY idx_ct_technology (technology_id),
    CONSTRAINT fk_ct_course
        FOREIGN KEY (course_id) REFERENCES courses (id)
        ON DELETE CASCADE,
    CONSTRAINT fk_ct_technology
        FOREIGN KEY (technology_id) REFERENCES technologies (id)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- admins: back-office accounts (password_hash = PASSWORD_BCRYPT)
-- ---------------------------------------------------------------------
CREATE TABLE admins (
    id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    username      VARCHAR(50)  NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_admins_username (username)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
