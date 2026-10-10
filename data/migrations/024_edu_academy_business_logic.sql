-- EnixCMS 2.1.0: online-school business logic for edu_academy.
CREATE TABLE IF NOT EXISTS `{prefix}edu_courses` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `slug` VARCHAR(191) NOT NULL,
  `title` VARCHAR(255) NOT NULL,
  `short_description` TEXT NULL,
  `description` LONGTEXT NULL,
  `level` VARCHAR(32) NOT NULL DEFAULT 'beginner',
  `image_url` VARCHAR(500) NOT NULL DEFAULT '',
  `duration_minutes` INT UNSIGNED NOT NULL DEFAULT 0,
  `position` INT NOT NULL DEFAULT 100,
  `visibility` VARCHAR(32) NOT NULL DEFAULT 'public',
  `status` VARCHAR(32) NOT NULL DEFAULT 'draft',
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_edu_course_slug` (`slug`),
  KEY `idx_edu_course_public` (`status`,`visibility`,`position`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `{prefix}edu_lessons` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `course_id` INT UNSIGNED NOT NULL,
  `slug` VARCHAR(191) NOT NULL,
  `title` VARCHAR(255) NOT NULL,
  `summary` TEXT NULL,
  `content` LONGTEXT NULL,
  `video_url` VARCHAR(500) NOT NULL DEFAULT '',
  `duration_minutes` INT UNSIGNED NOT NULL DEFAULT 0,
  `position` INT NOT NULL DEFAULT 100,
  `is_preview` TINYINT(1) NOT NULL DEFAULT 0,
  `status` VARCHAR(32) NOT NULL DEFAULT 'draft',
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_edu_lesson_course_slug` (`course_id`,`slug`),
  KEY `idx_edu_lesson_course_status` (`course_id`,`status`,`position`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `{prefix}edu_students` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `display_name` VARCHAR(255) NOT NULL,
  `email` VARCHAR(255) NOT NULL,
  `status` VARCHAR(32) NOT NULL DEFAULT 'active',
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_edu_student_email` (`email`),
  KEY `idx_edu_student_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `{prefix}edu_enrollments` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `course_id` INT UNSIGNED NOT NULL,
  `student_id` INT UNSIGNED NOT NULL,
  `access_token_hash` CHAR(64) NOT NULL,
  `status` VARCHAR(32) NOT NULL DEFAULT 'active',
  `progress_percent` DECIMAL(6,2) NOT NULL DEFAULT 0,
  `enrolled_at` DATETIME NOT NULL,
  `completed_at` DATETIME NULL,
  `last_activity_at` DATETIME NULL,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_edu_enrollment_course_student` (`course_id`,`student_id`),
  UNIQUE KEY `uq_edu_enrollment_token_hash` (`access_token_hash`),
  KEY `idx_edu_enrollment_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `{prefix}edu_lesson_progress` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `enrollment_id` INT UNSIGNED NOT NULL,
  `lesson_id` INT UNSIGNED NOT NULL,
  `status` VARCHAR(32) NOT NULL DEFAULT 'completed',
  `completed_at` DATETIME NULL,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_edu_lesson_progress` (`enrollment_id`,`lesson_id`),
  KEY `idx_edu_progress_enrollment_status` (`enrollment_id`,`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `{prefix}edu_quizzes` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `lesson_id` INT UNSIGNED NOT NULL,
  `title` VARCHAR(255) NOT NULL,
  `passing_score` DECIMAL(6,2) NOT NULL DEFAULT 70,
  `status` VARCHAR(32) NOT NULL DEFAULT 'active',
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_edu_quiz_lesson_status` (`lesson_id`,`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `{prefix}edu_quiz_questions` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `quiz_id` INT UNSIGNED NOT NULL,
  `question_text` TEXT NOT NULL,
  `options_json` LONGTEXT NOT NULL,
  `correct_option_index` INT UNSIGNED NOT NULL DEFAULT 0,
  `explanation` TEXT NULL,
  `position` INT NOT NULL DEFAULT 100,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_edu_question_quiz_position` (`quiz_id`,`position`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `{prefix}edu_quiz_attempts` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `quiz_id` INT UNSIGNED NOT NULL,
  `enrollment_id` INT UNSIGNED NOT NULL,
  `score_percent` DECIMAL(6,2) NOT NULL DEFAULT 0,
  `passed` TINYINT(1) NOT NULL DEFAULT 0,
  `answers_json` LONGTEXT NOT NULL,
  `submitted_at` DATETIME NOT NULL,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_edu_attempt_enrollment_quiz` (`enrollment_id`,`quiz_id`,`submitted_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `{prefix}edu_certificates` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `enrollment_id` INT UNSIGNED NOT NULL,
  `certificate_code` VARCHAR(96) NOT NULL,
  `status` VARCHAR(32) NOT NULL DEFAULT 'active',
  `issued_at` DATETIME NOT NULL,
  `revoked_at` DATETIME NULL,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_edu_certificate_code` (`certificate_code`),
  KEY `idx_edu_certificate_enrollment_status` (`enrollment_id`,`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
